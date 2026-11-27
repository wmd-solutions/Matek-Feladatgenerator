<?php

declare(strict_types=1);

/**
 * Fájl: src/Ai/AiJobManager.php
 * Funkció: Cloudflare 500/524 időtúllépés ellen védett aszinkron AI feladat-sor és háttérmunkás:
 *          1. Azonnali (< 40 ms) job-létrehozás (`202 Accepted`) az `ai_jobs` táblában.
 *          2. Nem-blokkoló háttérmunkás indítása (`/api/ai/worker/run` + `fastcgi_finish_request()`).
 *          3. Automatikus mikro-lépéses tartalék vezérlés (`/api/ai/worker/step`, max 16 mp / kérés)
 *             arra az esetre, ha a megosztott tárhely / tűzfal blokkolja a belső loopback socketet.
 *          4. Atomikus adatbázis-zárolás (`locked_until`), hogy a két mód sose ütközzön.
 */

namespace App\Ai;

use App\Database\DatabaseManager;
use App\Logging\DebugLogger;
use App\Security\SecurityManager;
use App\Store\ProgressService;
use PDO;

final readonly class AiJobManager
{
    public const int STEP_LOCK_TTL_SECONDS = 22;

    public function __construct(
        private DatabaseManager $db,
        private GeminiClient $gemini,
        private SecurityManager $security,
        private ProgressService $progress,
        private DebugLogger $logger,
    ) {
    }

    /**
     * Létrehoz egy új aszinkron AI generálási feladatot, és megkísérli elindítani a háttérmunkást.
     *
     * @param array<string, mixed> $params
     * @return array{ok: bool, job_id?: string, status?: string, error?: string}
     */
    public function createJob(array $params, string $clientToken, string $workerEndpointUrl): array
    {
        $runtimeAi = $this->progress->getEffectiveAiSettings();
        if ($runtimeAi['api_key'] === '') {
            return [
                'ok'    => false,
                'error' => 'Nincs beállítva érvényes Gemini API kulcs! Kattints a felső sávban a Beállítások (fogaskerék) gombra a kulcs megadásához.',
            ];
        }

        $this->cleanupOldJobs();

        $jobId = DatabaseManager::generateId();
        $totalPages = max(1, min(10, (int) ($params['oldalak'] ?? 1)));
        $workerToken = $this->security->createWorkerToken($jobId);
        $nowIso = date('c');

        $preferredModel = trim((string) ($params['ai_modell'] ?? 'auto'));
        $modelQueue = $runtimeAi['models'];
        if ($preferredModel !== '' && $preferredModel !== 'auto') {
            $modelQueue = array_values(array_unique(array_merge([$preferredModel], $modelQueue)));
        }

        $storedParams = [
            'szamkor'        => max(10, min(100_000, (int) ($params['szamkor'] ?? 100))),
            'oldalak'        => $totalPages,
            'ai_db'          => max(1, min(15, (int) ($params['ai_db'] ?? 6))),
            'ai_evfolyam'    => (string) ($params['ai_evfolyam'] ?? '3-4'),
            'ai_temavilag'   => (string) ($params['ai_temavilag'] ?? 'vegyes'),
            'ai_egyedi_tema' => mb_substr(trim((string) ($params['ai_egyedi_tema'] ?? '')), 0, 220),
            'ai_modell'      => $preferredModel,
            'nehezebb'       => !empty($params['nehezebb']),
            'szuper_konnyu'  => !empty($params['szuper_konnyu']),
            'client_token'   => $clientToken,
            'model_queue'    => $modelQueue,
            'discovery_done' => false,
        ];

        $pdo = $this->db->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO ai_jobs (
                id, worksheet_id, status, progress, total_pages, completed_pages,
                current_model, model_attempt_idx, status_message, params_json,
                pages_json, used_models_json, error_message, worker_token,
                locked_until, heartbeat_at, created_at, updated_at
            ) VALUES (
                :id, :ws, :status, :progress, :total, 0,
                :model, 0, :msg, :params,
                :pages, :used_models, NULL, :token,
                0, :hb, :created, :updated
            )'
        );

        $firstModel = $modelQueue[0] ?? 'gemini-3-flash';
        $stmt->execute([
            ':id'          => $jobId,
            ':ws'          => 'ai_asszisztens',
            ':status'      => 'pending',
            ':progress'    => 4,
            ':total'       => $totalPages,
            ':model'       => $firstModel,
            ':msg'         => 'Küldetés előkészítése a háttérmunkás számára...',
            ':params'      => (string) json_encode($storedParams, JSON_UNESCAPED_UNICODE),
            ':pages'       => '[]',
            ':used_models' => '[]',
            ':token'       => $workerToken,
            ':hb'          => time(),
            ':created'     => $nowIso,
            ':updated'     => $nowIso,
        ]);

        // Nem-blokkoló loopback háttérmunkás indítási kísérlet (0.35 mp socket timeout)
        $this->dispatchNonBlockingLoopback($workerEndpointUrl, $jobId, $workerToken);

        return [
            'ok'     => true,
            'job_id' => $jobId,
            'status' => 'pending',
        ];
    }

    /**
     * Lekérdezi egy AI feladat pillanatnyi állapotát (gyors, < 10 ms olvasás).
     *
     * @return array<string, mixed>|null
     */
    public function getJobStatus(string $jobId): ?array
    {
        $pdo = $this->db->connection();
        $stmt = $pdo->prepare('SELECT * FROM ai_jobs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        $status = (string) $row['status'];
        $lockedUntil = (int) $row['locked_until'];
        $now = time();

        // Ha a feladat még nincs kész, és épp egyetlen háttérmunkás sem tartja zárolva,
        // a kliens biztonságosan meghajthat egy < 16 mp-es mikro-lépést (/api/ai/worker/step).
        $needsClientStep = in_array($status, ['pending', 'running'], true) && $lockedUntil <= $now;

        $pages = json_decode((string) ($row['pages_json'] ?? '[]'), true);
        if (!is_array($pages)) {
            $pages = [];
        }

        return [
            'ok'              => true,
            'job_id'          => (string) $row['id'],
            'status'          => $status,
            'progress'        => (int) $row['progress'],
            'total_pages'     => (int) $row['total_pages'],
            'completed_pages' => (int) $row['completed_pages'],
            'current_model'   => (string) ($row['current_model'] ?? ''),
            'status_message'  => (string) ($row['status_message'] ?? ''),
            'error_message'   => $row['error_message'] !== null ? (string) $row['error_message'] : null,
            'needs_step'      => $needsClientStep,
            'pages_html'      => $status === 'completed' ? $pages : [],
        ];
    }

    public function cancelJob(string $jobId): bool
    {
        $pdo = $this->db->connection();
        $stmt = $pdo->prepare(
            "UPDATE ai_jobs SET status = 'cancelled', status_message = 'A generálást a felhasználó megszakította.', locked_until = 0, updated_at = :u WHERE id = :id AND status IN ('pending', 'running')"
        );
        $stmt->execute([':u' => date('c'), ':id' => $jobId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Leválasztott (`detached`) háttérmunkás hurok: az összes hátralévő oldalt feldolgozza,
     * miután a HTTP kapcsolat már lezárult a kliens felé.
     */
    public function runDetachedLoop(string $jobId, string $providedToken): void
    {
        if (!$this->security->verifyWorkerToken($jobId, $providedToken)) {
            $this->logger->warning('Érvénytelen worker token a háttérmunkás hívásakor.', ['job_id' => $jobId]);
            return;
        }

        $maxIterations = 35;
        for ($i = 0; $i < $maxIterations; $i++) {
            $stepResult = $this->executeNextMicroStep($jobId);
            $st = (string) ($stepResult['status'] ?? 'failed');
            if (in_array($st, ['completed', 'failed', 'cancelled', 'locked'], true)) {
                break;
            }
        }
    }

    /**
     * Egyetlen, legfeljebb ~15 másodperces mikro-lépést hajt végre atomikus zárolás mellett:
     * - Egyetlen AI modell-kísérletet indít a következő hiányzó oldalhoz.
     * - Ha a modell túlterhelt / időtúllépéses, lépteti a modell-indexet és azonnal visszatér!
     * - Ha sikeres, elmenti az elkészült oldalt (és ha minden oldal kész, lezárja a feladatot).
     *
     * @return array<string, mixed>
     */
    public function executeNextMicroStep(string $jobId): array
    {
        $pdo = $this->db->connection();
        $now = time();
        $lockUntil = $now + self::STEP_LOCK_TTL_SECONDS;

        // Atomikus zárolás megszerzése (megakadályozza a párhuzamos dupla futást)
        $lockStmt = $pdo->prepare(
            "UPDATE ai_jobs
             SET locked_until = :lock, heartbeat_at = :hb, status = 'running', updated_at = :u
             WHERE id = :id AND status IN ('pending', 'running') AND locked_until <= :now"
        );
        $lockStmt->execute([
            ':lock' => $lockUntil,
            ':hb'   => $now,
            ':u'    => date('c'),
            ':id'   => $jobId,
            ':now'  => $now,
        ]);

        if ($lockStmt->rowCount() === 0) {
            $current = $this->getJobStatus($jobId);
            return $current ?? ['ok' => false, 'status' => 'locked'];
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM ai_jobs WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $jobId]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($job) || (string) $job['status'] === 'cancelled') {
                $this->releaseJobLock($jobId);
                return $this->getJobStatus($jobId) ?? ['ok' => false, 'status' => 'cancelled'];
            }

            $totalPages = max(1, (int) $job['total_pages']);
            $completedPages = (int) $job['completed_pages'];
            $attemptIdx = (int) $job['model_attempt_idx'];
            /** @var array<string, mixed> $params */
            $params = json_decode((string) $job['params_json'], true) ?: [];
            /** @var list<string> $pages */
            $pages = json_decode((string) ($job['pages_json'] ?? '[]'), true) ?: [];
            /** @var list<string> $usedModels */
            $usedModels = json_decode((string) ($job['used_models_json'] ?? '[]'), true) ?: [];

            if ($completedPages >= $totalPages) {
                $this->markCompleted($jobId, $pages, $usedModels, $params);
                return $this->getJobStatus($jobId) ?? ['ok' => true, 'status' => 'completed'];
            }

            $runtimeAi = $this->progress->getEffectiveAiSettings();
            /** @var list<string> $modelQueue */
            $modelQueue = is_array($params['model_queue'] ?? null) && $params['model_queue'] !== []
                ? array_values($params['model_queue'])
                : $runtimeAi['models'];

            // Ha a konfigurált modellek elfogytak, egyszer lekérdezzük az API-tól a kulcshoz elérhető modelleket
            if ($attemptIdx >= count($modelQueue) && empty($params['discovery_done'])) {
                $params['discovery_done'] = true;
                $discovered = $this->gemini->discoverAvailableModels($runtimeAi['api_key']);
                foreach ($discovered as $dm) {
                    if (!in_array($dm, $modelQueue, true)) {
                        $modelQueue[] = $dm;
                    }
                }
                $params['model_queue'] = $modelQueue;
            }

            if ($attemptIdx >= count($modelQueue)) {
                $errMsg = 'Minden elérhető Gemini/Gemma modell túlterhelt vagy hibát jelzett. Kérjük, próbáld újra pár másodperc múlva!';
                $this->markFailed($jobId, $errMsg);
                return $this->getJobStatus($jobId) ?? ['ok' => false, 'status' => 'failed'];
            }

            $activeModel = (string) $modelQueue[$attemptIdx];
            $nextPageNum = $completedPages + 1;
            $baseProgress = (int) round(($completedPages / $totalPages) * 85) + 8;

            $this->updateRunningMessage(
                $jobId,
                $activeModel,
                min(92, $baseProgress),
                "{$nextPageNum}/{$totalPages}. oldal generálása folyamatban ({$activeModel})..."
            );

            $res = $this->gemini->generateSingleModelAttempt(
                apiKey: $runtimeAi['api_key'],
                model: $activeModel,
                timeoutSec: $runtimeAi['timeout'],
                params: $params,
            );

            // Ellenőrizzük, nem szakította-e meg közben a felhasználó
            $chk = $pdo->prepare('SELECT status FROM ai_jobs WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $jobId]);
            if ((string) $chk->fetchColumn() === 'cancelled') {
                $this->releaseJobLock($jobId);
                return $this->getJobStatus($jobId) ?? ['ok' => true, 'status' => 'cancelled'];
            }

            if (!$res['ok']) {
                $isRetryable = (bool) ($res['retryable'] ?? false);
                if (!$isRetryable) {
                    $this->markFailed($jobId, (string) ($res['error'] ?? 'Végzetes AI API hiba.'));
                    return $this->getJobStatus($jobId) ?? ['ok' => false, 'status' => 'failed'];
                }

                // Továbblépés a következő tartalék modellre a következő mikro-lépésben!
                $nextIdx = $attemptIdx + 1;
                $nextModelName = $modelQueue[$nextIdx] ?? 'tartalék modell';
                $upd = $pdo->prepare(
                    'UPDATE ai_jobs
                     SET model_attempt_idx = :idx, current_model = :cm, status_message = :msg,
                         params_json = :params, locked_until = 0, updated_at = :u
                     WHERE id = :id'
                );
                $upd->execute([
                    ':idx'    => $nextIdx,
                    ':cm'     => $nextModelName,
                    ':msg'    => "A(z) {$activeModel} nem válaszolt, automatikus váltás: {$nextModelName}...",
                    ':params' => (string) json_encode($params, JSON_UNESCAPED_UNICODE),
                    ':u'      => date('c'),
                    ':id'     => $jobId,
                ]);

                return $this->getJobStatus($jobId) ?? ['ok' => true, 'status' => 'running'];
            }

            // Sikeres oldalgenerálás!
            $usedModel = (string) ($res['model'] ?? $activeModel);
            $pageHtml = $this->renderAiTasksPageHtml($res['tasks'] ?? [], $usedModel);
            $pages[] = $pageHtml;
            $usedModels[] = $usedModel;
            $newCompleted = $completedPages + 1;

            if ($newCompleted >= $totalPages) {
                $this->markCompleted($jobId, $pages, $usedModels, $params);
            } else {
                $newProg = (int) round(($newCompleted / $totalPages) * 90) + 5;
                $upd = $pdo->prepare(
                    'UPDATE ai_jobs
                     SET completed_pages = :cp, progress = :prog, model_attempt_idx = :idx,
                         pages_json = :pages, used_models_json = :used,
                         status_message = :msg, locked_until = 0, updated_at = :u
                     WHERE id = :id'
                );
                // Sikeres modellnél maradunk a következő oldalhoz is ($attemptIdx megtartása)
                $upd->execute([
                    ':cp'    => $newCompleted,
                    ':prog'  => $newProg,
                    ':idx'   => $attemptIdx,
                    ':pages' => (string) json_encode($pages, JSON_UNESCAPED_UNICODE),
                    ':used'  => (string) json_encode($usedModels, JSON_UNESCAPED_UNICODE),
                    ':msg'   => "{$newCompleted}/{$totalPages}. oldal elkészült ({$usedModel})...",
                    ':u'     => date('c'),
                    ':id'    => $jobId,
                ]);
            }

            return $this->getJobStatus($jobId) ?? ['ok' => true, 'status' => 'running'];
        } catch (\Throwable $e) {
            $this->logger->error('Kivétel az AI mikro-lépés végrehajtása közben: ' . $e->getMessage());
            $this->markFailed($jobId, 'Belső hiba az AI generálás közben: ' . $e->getMessage());
            return $this->getJobStatus($jobId) ?? ['ok' => false, 'status' => 'failed'];
        }
    }

    /**
     * Rendereli az AI által generált Zrínyi-feladatok HTML kártyáit (kompatibilis az univerzális ellenőrzővel és A4 nyomtatással).
     *
     * @param list<array<string, mixed>> $tasks
     */
    public function renderAiTasksPageHtml(array $tasks, string $usedModel): string
    {
        $eModel = htmlspecialchars($usedModel, ENT_QUOTES, 'UTF-8');
        $html = '<div class="flex justify-end mb-3 no-print">'
            . '<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">'
            . '<i class="fa-solid fa-microchip"></i> Generálva: ' . $eModel
            . '</span></div>';

        $html .= '<div class="mc-worksheet ai-worksheet space-y-4" data-interactive="mc-cards">';

        foreach ($tasks as $idx => $task) {
            $num = $idx + 1;
            $qEsc = nl2br(htmlspecialchars((string) ($task['question'] ?? ''), ENT_QUOTES, 'UTF-8'));
            $expEsc = nl2br(htmlspecialchars((string) ($task['explanation'] ?? ''), ENT_QUOTES, 'UTF-8'));
            $catEsc = htmlspecialchars((string) ($task['category'] ?? 'AI Matek'), ENT_QUOTES, 'UTF-8');
            $themeEsc = htmlspecialchars((string) ($task['story_theme'] ?? 'Kihívás'), ENT_QUOTES, 'UTF-8');
            $correctLetter = htmlspecialchars((string) ($task['correct_letter'] ?? 'A'), ENT_QUOTES, 'UTF-8');
            /** @var array<string, string> $options */
            $options = is_array($task['options'] ?? null) ? $task['options'] : [];

            $html .= '<div class="mc-task-card ai-task-card" data-task-num="' . $num . '">';
            $html .= '  <div class="mc-task-header">';
            $html .= '      <div class="flex items-center gap-2 flex-wrap">';
            $html .= '          <span class="mc-task-badge">' . $num . '. feladat</span>';
            $html .= '          <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 no-print"><i class="fa-solid fa-wand-magic-sparkles mr-1"></i>' . $catEsc . '</span>';
            $html .= '          <span class="px-2 py-0.5 rounded-md text-xs bg-slate-700/60 text-slate-300 border border-slate-600/60 no-print">' . $themeEsc . '</span>';
            $html .= '      </div>';
            $html .= '      <div class="flex items-center gap-2 no-print">';
            $html .= '          <span class="hidden px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-400 text-slate-900 mc-cheat-badge"><i class="fa-solid fa-face-grin-wink mr-1"></i>Puskázott :)</span>';
            $html .= '          <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-800 text-slate-300 border border-slate-700">1 pont</span>';
            $html .= '      </div>';
            $html .= '  </div>';
            $html .= '  <div class="mc-question">' . $qEsc . '</div>';
            $html .= '  <input type="hidden" class="mc-answer-input" data-correct="' . $correctLetter . '" value="">';
            $html .= '  <div class="mc-options">';

            foreach ($options as $letter => $optText) {
                $eLetter = htmlspecialchars((string) $letter, ENT_QUOTES, 'UTF-8');
                $eOpt = htmlspecialchars((string) $optText, ENT_QUOTES, 'UTF-8');
                $html .= '<button type="button" class="mc-opt-btn" data-letter="' . $eLetter . '">';
                $html .= '  <span class="mc-opt-letter">' . $eLetter . '</span>';
                $html .= '  <span>' . $eOpt . '</span>';
                $html .= '</button>';
            }

            $html .= '  </div>';
            $html .= '  <details class="mc-explanation no-print">';
            $html .= '      <summary><i class="fa-solid fa-lightbulb mr-1.5 text-amber-400"></i> AI Magyarázat / levezetés</summary>';
            $html .= '      <div class="mc-explanation-body">';
            $html .= '          <div class="hidden mb-2 px-3 py-1.5 rounded-lg bg-amber-500/20 border border-amber-400/40 text-amber-200 text-xs font-bold mc-cheat-note"><i class="fa-solid fa-face-grin-wink mr-1"></i>Puskázott :) A levezetést még a kiértékelés előtt nyitottad le!</div>';
            $html .=            $expEsc;
            $html .= '      </div>';
            $html .= '  </details>';
            $html .= '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    private function dispatchNonBlockingLoopback(string $workerUrl, string $jobId, string $workerToken): void
    {
        $parts = parse_url($workerUrl);
        if (!is_array($parts) || empty($parts['host'])) {
            return;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $host = (string) $parts['host'];
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $path = (string) ($parts['path'] ?? '/api/ai/worker/run');
        if (!empty($parts['query'])) {
            $path .= '?' . $parts['query'];
        }

        $transport = ($scheme === 'https' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);

        $fp = @stream_socket_client($transport, $errno, $errstr, 0.35, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($fp)) {
            $this->logger->debug('Háttér loopback socket nem nyitható (a kliens step-driver fogja vezérelni).', [
                'errno' => $errno,
                'error' => $errstr,
            ]);
            return;
        }

        $body = (string) json_encode([
            'job_id'       => $jobId,
            'worker_token' => $workerToken,
        ]);

        $req = "POST {$path} HTTP/1.1\r\n"
            . "Host: {$host}\r\n"
            . "Content-Type: application/json\r\n"
            . 'Content-Length: ' . strlen($body) . "\r\n"
            . "Connection: close\r\n\r\n"
            . $body;

        stream_set_blocking($fp, false);
        @fwrite($fp, $req);
        @fclose($fp);
    }

    private function updateRunningMessage(string $jobId, string $model, int $progress, string $message): void
    {
        $stmt = $this->db->connection()->prepare(
            'UPDATE ai_jobs SET current_model = :m, progress = :p, status_message = :msg, heartbeat_at = :hb, updated_at = :u WHERE id = :id'
        );
        $stmt->execute([
            ':m'   => $model,
            ':p'   => $progress,
            ':msg' => $message,
            ':hb'  => time(),
            ':u'   => date('c'),
            ':id'  => $jobId,
        ]);
    }

    /**
     * @param list<string> $pages
     * @param list<string> $usedModels
     * @param array<string, mixed> $params
     */
    private function markCompleted(string $jobId, array $pages, array $usedModels, array $params): void
    {
        $stmt = $this->db->connection()->prepare(
            "UPDATE ai_jobs
             SET status = 'completed', progress = 100, completed_pages = :cp,
                 pages_json = :pages, used_models_json = :used,
                 status_message = 'AI feladatsor sikeresen elkészült!',
                 locked_until = 0, updated_at = :u
             WHERE id = :id"
        );
        $stmt->execute([
            ':cp'    => count($pages),
            ':pages' => (string) json_encode($pages, JSON_UNESCAPED_UNICODE),
            ':used'  => (string) json_encode($usedModels, JSON_UNESCAPED_UNICODE),
            ':u'     => date('c'),
            ':id'    => $jobId,
        ]);

        // Automatikusan elmentjük a generált AI feladatlapot a felhasználó előzményeibe
        $clientToken = (string) ($params['client_token'] ?? '');
        if ($clientToken !== '' && $pages !== []) {
            $this->progress->saveWorksheet(
                clientToken: $clientToken,
                worksheetId: 'ai_asszisztens',
                worksheetTitle: 'AI Asszisztens (Zrínyi)',
                category: 'Matek Gyakorlás',
                params: $params,
                pagesHtml: $pages,
            );
        }
    }

    private function markFailed(string $jobId, string $errorMessage): void
    {
        $stmt = $this->db->connection()->prepare(
            "UPDATE ai_jobs
             SET status = 'failed', error_message = :err, status_message = 'Hiba történt a generálás közben.',
                 locked_until = 0, updated_at = :u
             WHERE id = :id"
        );
        $stmt->execute([
            ':err' => $errorMessage,
            ':u'   => date('c'),
            ':id'  => $jobId,
        ]);
    }

    private function releaseJobLock(string $jobId): void
    {
        $stmt = $this->db->connection()->prepare('UPDATE ai_jobs SET locked_until = 0 WHERE id = :id');
        $stmt->execute([':id' => $jobId]);
    }

    private function cleanupOldJobs(): void
    {
        $cutoff = date('c', time() - 86400);
        $stmt = $this->db->connection()->prepare('DELETE FROM ai_jobs WHERE created_at < :cutoff');
        $stmt->execute([':cutoff' => $cutoff]);
    }
}