<?php

declare(strict_types=1);

/**
 * Fájl: src/Store/ProgressService.php
 * Funkció: Szerveroldali ProjectStore pontkezelés, mentett feladatlapok tárolása,
 *          szakaszos (IntersectionObserver-kompatibilis) előzmény-lekérdezés,
 *          valamint az admin felületről módosítható AI beállítások kezelése.
 */

namespace App\Store;

use App\Config\AppConfig;
use App\Database\DatabaseManager;
use PDO;

final readonly class ProgressService
{
    public function __construct(
        private DatabaseManager $db,
        private AppConfig $config,
    ) {
    }

    /**
     * Visszaadja a kliens profil pontszámát és statisztikáit.
     *
     * @return array{points: int, streaks: int, completed_count: int}
     */
    public function getProfile(string $clientToken): array
    {
        $stmt = $this->db->connection()->prepare(
            'SELECT points, streaks, completed_count FROM progress_profiles WHERE client_token = :t LIMIT 1'
        );
        $stmt->execute([':t' => $clientToken]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return ['points' => 0, 'streaks' => 0, 'completed_count' => 0];
        }

        return [
            'points'          => (int) $row['points'],
            'streaks'         => (int) $row['streaks'],
            'completed_count' => (int) $row['completed_count'],
        ];
    }

    /**
     * Jóváírja a sikeres feladatmegoldásért járó pontokat és naplózza az aktivitást.
     *
     * @return array{points: int, streaks: int, completed_count: int}
     */
    public function recordEvaluation(
        string $clientToken,
        string $worksheetId,
        string $worksheetTitle,
        int $pointsAwarded,
        int $errorCount,
        bool $cheated
    ): array {
        $pdo = $this->db->connection();
        $now = date('c');
        $safePoints = $cheated ? 0 : max(0, min(50, $pointsAwarded));

        $current = $this->getProfile($clientToken);
        $newPoints = $current['points'] + $safePoints;
        $newStreak = ($errorCount === 0 && !$cheated) ? ($current['streaks'] + 1) : 0;
        $newCompleted = $current['completed_count'] + ($errorCount === 0 ? 1 : 0);

        $chk = $pdo->prepare('SELECT 1 FROM progress_profiles WHERE client_token = :t LIMIT 1');
        $chk->execute([':t' => $clientToken]);

        if ($chk->fetchColumn()) {
            $upd = $pdo->prepare(
                'UPDATE progress_profiles SET points = :p, streaks = :s, completed_count = :c, updated_at = :u WHERE client_token = :t'
            );
            $upd->execute([
                ':p' => $newPoints,
                ':s' => $newStreak,
                ':c' => $newCompleted,
                ':u' => $now,
                ':t' => $clientToken,
            ]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO progress_profiles (client_token, points, streaks, completed_count, updated_at) VALUES (:t, :p, :s, :c, :u)'
            );
            $ins->execute([
                ':t' => $clientToken,
                ':p' => $newPoints,
                ':s' => $newStreak,
                ':c' => $newCompleted,
                ':u' => $now,
            ]);
        }

        $logStmt = $pdo->prepare(
            'INSERT INTO activity_logs (id, client_token, worksheet_id, worksheet_title, points_awarded, error_count, cheated, created_at)
             VALUES (:id, :t, :ws, :title, :pts, :err, :cheat, :created)'
        );
        $logStmt->execute([
            ':id'      => DatabaseManager::generateId(),
            ':t'       => $clientToken,
            ':ws'      => $worksheetId,
            ':title'   => mb_substr($worksheetTitle, 0, 140),
            ':pts'     => $safePoints,
            ':err'     => max(0, $errorCount),
            ':cheat'   => $cheated ? 1 : 0,
            ':created' => $now,
        ]);

        return [
            'points'          => $newPoints,
            'streaks'         => $newStreak,
            'completed_count' => $newCompleted,
        ];
    }

    /**
     * Elment egy legenerált feladatlapot a `saved_worksheets` táblába későbbi visszatöltéshez / nyomtatáshoz.
     *
     * @param array<string, mixed> $params
     * @param list<string> $pagesHtml
     */
    public function saveWorksheet(
        string $clientToken,
        string $worksheetId,
        string $worksheetTitle,
        string $category,
        array $params,
        array $pagesHtml
    ): string {
        $id = DatabaseManager::generateId();
        $cleanParams = $params;
        unset($cleanParams['client_token'], $cleanParams['model_queue']);

        $stmt = $this->db->connection()->prepare(
            'INSERT INTO saved_worksheets (
                id, client_token, worksheet_id, worksheet_title, category, page_count, params_json, pages_html_json, created_at
            ) VALUES (
                :id, :t, :ws, :title, :cat, :cnt, :params, :pages, :created
            )'
        );

        $stmt->execute([
            ':id'      => $id,
            ':t'       => $clientToken,
            ':ws'      => $worksheetId,
            ':title'   => mb_substr($worksheetTitle, 0, 140),
            ':cat'     => mb_substr($category, 0, 95),
            ':cnt'     => count($pagesHtml),
            ':params'  => (string) json_encode($cleanParams, JSON_UNESCAPED_UNICODE),
            ':pages'   => (string) json_encode($pagesHtml, JSON_UNESCAPED_UNICODE),
            ':created' => date('c'),
        ]);

        return $id;
    }

    /**
     * Szakaszos (végtelen görgetéshez optimalizált) lista a mentett feladatlapokról.
     *
     * @return array{items: list<array<string, mixed>>, has_more: bool, next_offset: int}
     */
    public function listSavedWorksheets(string $clientToken, int $offset = 0, int $limit = 12, bool $allClientsForAdmin = false): array
    {
        $safeOffset = max(0, $offset);
        $safeLimit = max(1, min(30, $limit));
        $fetchLimit = $safeLimit + 1;

        $pdo = $this->db->connection();
        if ($allClientsForAdmin) {
            $stmt = $pdo->prepare(
                'SELECT id, worksheet_id, worksheet_title, category, page_count, created_at
                 FROM saved_worksheets
                 ORDER BY id DESC
                 LIMIT :lim OFFSET :off'
            );
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, worksheet_id, worksheet_title, category, page_count, created_at
                 FROM saved_worksheets
                 WHERE client_token = :t
                 ORDER BY id DESC
                 LIMIT :lim OFFSET :off'
            );
            $stmt->bindValue(':t', $clientToken, PDO::PARAM_STR);
        }

        $stmt->bindValue(':lim', $fetchLimit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $safeOffset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > $safeLimit;
        $sliced = array_slice($rows, 0, $safeLimit);

        return [
            'items'       => $sliced,
            'has_more'    => $hasMore,
            'next_offset' => $safeOffset + count($sliced),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSavedWorksheetById(string $id): ?array
    {
        $stmt = $this->db->connection()->prepare('SELECT * FROM saved_worksheets WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return [
            'id'              => (string) $row['id'],
            'worksheet_id'    => (string) $row['worksheet_id'],
            'worksheet_title' => (string) $row['worksheet_title'],
            'category'        => (string) $row['category'],
            'page_count'      => (int) $row['page_count'],
            'params'          => json_decode((string) $row['params_json'], true) ?: [],
            'pages_html'      => json_decode((string) $row['pages_html_json'], true) ?: [],
            'created_at'      => (string) $row['created_at'],
        ];
    }

    public function deleteSavedWorksheet(string $id): bool
    {
        $stmt = $this->db->connection()->prepare('DELETE FROM saved_worksheets WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Kombinálja a `config/config.php` alapbeállításait az `app_settings` táblában mentett felülbírálásokkal.
     *
     * @return array{api_key: string, has_key: bool, masked_key: string, models: list<string>, timeout: int}
     */
    public function getEffectiveAiSettings(): array
    {
        $pdo = $this->db->connection();
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('gemini_api_key', 'gemini_models', 'gemini_timeout')");
        $overrides = [];
        if ($stmt !== false) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $overrides[(string) $r['setting_key']] = (string) $r['setting_value'];
            }
        }

        $apiKey = isset($overrides['gemini_api_key']) && trim($overrides['gemini_api_key']) !== ''
            ? trim($overrides['gemini_api_key'])
            : $this->config->geminiApiKey;

        if ($apiKey === 'IDE_IRD_A_GEMINI_API_KULCSODAT') {
            $apiKey = '';
        }

        $models = $this->config->geminiModels;
        if (isset($overrides['gemini_models'])) {
            $decoded = json_decode($overrides['gemini_models'], true);
            if (is_array($decoded) && $decoded !== []) {
                $models = array_values(array_filter(array_map('strval', $decoded)));
            }
        }

        $timeout = isset($overrides['gemini_timeout'])
            ? max(6, min(18, (int) $overrides['gemini_timeout']))
            : max(6, min(18, $this->config->geminiTimeout));

        $len = strlen($apiKey);
        $masked = $len > 10
            ? (substr($apiKey, 0, 6) . '...' . substr($apiKey, -4) . " ({$len} kar.)")
            : ($len > 0 ? 'Rövid kulcs' : 'Nincs megadva');

        return [
            'api_key'    => $apiKey,
            'has_key'    => $len >= 16,
            'masked_key' => $masked,
            'models'     => $models,
            'timeout'    => $timeout,
        ];
    }

    /**
     * Elmenti az adminisztrátori felületen frissített AI beállításokat az adatbázisba.
     *
     * @param list<string> $models
     */
    public function updateAiSettings(?string $newApiKey, array $models, int $timeout): void
    {
        $pdo = $this->db->connection();
        $now = date('c');

        $pairs = [
            'gemini_models'  => (string) json_encode(array_values($models), JSON_UNESCAPED_UNICODE),
            'gemini_timeout' => (string) max(6, min(18, $timeout)),
        ];

        if ($newApiKey !== null && trim($newApiKey) !== '') {
            $pairs['gemini_api_key'] = trim($newApiKey);
        }

        foreach ($pairs as $key => $val) {
            $chk = $pdo->prepare('SELECT 1 FROM app_settings WHERE setting_key = :k LIMIT 1');
            $chk->execute([':k' => $key]);
            if ($chk->fetchColumn()) {
                $upd = $pdo->prepare('UPDATE app_settings SET setting_value = :v, updated_at = :u WHERE setting_key = :k');
                $upd->execute([':v' => $val, ':u' => $now, ':k' => $key]);
            } else {
                $ins = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_at) VALUES (:k, :v, :u)');
                $ins->execute([':k' => $key, ':v' => $val, ':u' => $now]);
            }
        }
    }
}