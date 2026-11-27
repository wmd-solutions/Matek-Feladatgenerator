<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: index.php
 * Funkció: Egyetlen központi belépési pont (Front Controller).
 *          - PHP verzió fejléc (X-Powered-By) eltávolítása a válaszokból
 *          - PSR-4 autoloader (Composerrel vagy anélkül is azonnal futtatható)
 *          - Alkönyvtáras telepítés ($basePath) automatikus felismerése
 *          - Védett belső mappák (/config, /storage, /src, /database, /templates, /worksheets) HTTP 403 tiltása
 *          - Főoldal (Küldetésválasztó Dashboard) és Feladatlapok szerveroldali renderelése
 *          - /api/... REST végpontok kiszolgálása (aszinkron AI háttérmunkás, feladatgenerálás,
 *            Küldetéspajzs pontszinkron, előzmények, adminisztráció)
 * =============================================================================
 */

use App\Ai\AiJobManager;
use App\Ai\GeminiClient;
use App\Config\AppConfig;
use App\Database\DatabaseManager;
use App\Logging\DebugLogger;
use App\Security\SecurityManager;
use App\Store\ProgressService;
use App\View\PartialRenderer;
use App\Worksheet\WorksheetContext;
use App\Worksheet\WorksheetDiscovery;

// Biztonsági védelem: a PHP verziót eláruló X-Powered-By HTTP fejléc eltávolítása
if (function_exists('header_remove')) {
    @header_remove('X-Powered-By');
}

$projectRoot = __DIR__;

// 1. PSR-4 Autoloading (vendor/autoload.php ha létezik, különben beépített spl_autoload_register)
$composerAutoload = $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(static function (string $class) use ($projectRoot): void {
        $prefix = 'App\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relativeClass = substr($class, strlen($prefix));
        $file = $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
            . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

// 2. Alkönyvtár ($basePath) és útvonal ($routePath) automatikus feloldása
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$scriptDir = str_replace('\\', '/', dirname($scriptName));
$basePath = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '')
    ? '/'
    : '/' . trim($scriptDir, '/');

$rawUriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$routePath = $rawUriPath;

if ($basePath !== '/' && str_starts_with($routePath, $basePath)) {
    $routePath = substr($routePath, strlen($basePath));
}
$routePath = '/' . ltrim($routePath, '/');

if (str_starts_with($routePath, '/index.php')) {
    $routePath = '/' . ltrim(substr($routePath, strlen('/index.php')), '/');
}
if ($routePath === '/' && isset($_GET['r']) && is_string($_GET['r'])) {
    $routePath = '/' . ltrim($_GET['r'], '/');
}

// 3. Belső könyvtárak másodlagos védelme (ha a webszerver nem alkalmazná a .htaccess tiltást)
if (preg_match('#^/(config|storage|src|templates|database|worksheets|vendor)(/|$)#i', $routePath) === 1) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden - Közvetlen hozzáférés megtagadva.');
}

$isApiRequest = str_starts_with($routePath, '/api/');

// 4. Részletes naplózó inicializálása
$logger = new DebugLogger($projectRoot);
$logger->setApiMode($isApiRequest);

// 5. Telepítettség ellenőrzése -> ha még nincs telepítve, átirányítás az install.php-ra
if (!AppConfig::isInstalled($projectRoot)) {
    $installUrl = ($basePath === '/' ? '' : $basePath) . '/install.php';
    if ($isApiRequest) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'       => false,
            'error'    => 'A rendszer még nincs telepítve. Kérjük, futtasd a telepítőt!',
            'redirect' => $installUrl,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: ' . $installUrl);
    exit;
}

// 6. Konfiguráció és alapvető szolgáltatások példányosítása
$config = AppConfig::fromProjectRoot($projectRoot);
date_default_timezone_set($config->timezone);
$logger->registerGlobalHandlers($config->debug);

$dbManager = new DatabaseManager($config, $logger);
$security = new SecurityManager($config, $logger);
$renderer = new PartialRenderer($projectRoot, $basePath);
$discovery = new WorksheetDiscovery($projectRoot, $logger);
$progressService = new ProgressService($dbManager, $config);
$geminiClient = new GeminiClient($logger);
$aiJobManager = new AiJobManager($dbManager, $geminiClient, $security, $progressService, $logger);

/**
 * JSON válasz küldő segédfüggvény REST API végpontokhoz.
 *
 * @param array<string, mixed> $payload
 */
$sendJson = static function (array $payload, int $statusCode = 200) use ($logger): never {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Request-Id: ' . $logger->getRequestId());
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

/**
 * JSON kérés-törzs (body) beolvasása.
 *
 * @return array<string, mixed>
 */
$readJsonBody = static function (): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
};

/**
 * Teljes abszolút URL előállítása a belső loopback háttérmunkás számára.
 */
$buildAbsoluteUrl = static function (string $relativeRoute) use ($renderer): string {
    $scheme = SecurityManager::isHttps() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '127.0.0.1');
    return $scheme . '://' . $host . $renderer->url($relativeRoute);
};

// =============================================================================
// 7. REST API VÉGPONTOK KEZELÉSE (/api/...)
// =============================================================================
if ($isApiRequest) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $adminPassHeader = $_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? null;

    // 7.1 Leválasztott (detached) AI háttérmunkás végpont (HMAC tokennel védett, session nélkül fut!)
    if ($routePath === '/api/ai/worker/run' && $method === 'POST') {
        $body = $readJsonBody();
        $jobId = trim((string) ($body['job_id'] ?? ''));
        $workerToken = trim((string) ($body['worker_token'] ?? ''));

        if ($jobId === '' || !$security->verifyWorkerToken($jobId, $workerToken)) {
            $sendJson(['ok' => false, 'error' => 'Érvénytelen worker token.'], 403);
        }

        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        $security->releaseSessionLock();

        $ack = (string) json_encode(['ok' => true, 'status' => 'worker_started']);
        if (!headers_sent()) {
            http_response_code(202);
            header('Content-Type: application/json; charset=utf-8');
            header('Connection: close');
            header('Content-Length: ' . strlen($ack));
        }
        echo $ack;

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            if (ob_get_level() > 0) {
                @ob_end_flush();
            }
            @flush();
        }

        $aiJobManager->runDetachedLoop($jobId, $workerToken);
        exit;
    }

    // Minden egyéb API végponthoz elindítjuk a biztonságos munkamenetet
    $security->startSecureSession($basePath);
    $clientToken = $security->getOrCreateClientToken($basePath);

    // Módosító kérések (POST/PUT/DELETE) kötelező CSRF ellenőrzése
    if (in_array($method, ['POST', 'PUT', 'DELETE'], true) && !str_starts_with($routePath, '/api/admin/')) {
        if (!$security->verifyCsrfToken($csrfHeader)) {
            $sendJson([
                'ok'    => false,
                'error' => 'Érvénytelen vagy lejárt biztonsági (CSRF) token. Kérjük, frissítsd az oldalt!',
            ], 403);
        }
    }

    // 7.2 Publikus feladatlap-katalógus lekérdezése
    if ($routePath === '/api/worksheets' && $method === 'GET') {
        $sendJson([
            'ok'         => true,
            'worksheets' => $discovery->toPublicMetadata(),
        ]);
    }

    // 7.3 Szinkron feladatlap dinamikus AJAX generálása (oldalfrissítés nélkül)
    if ($routePath === '/api/worksheets/generate' && $method === 'POST') {
        $body = $readJsonBody();
        $wsId = trim((string) ($body['worksheet_id'] ?? $body['tipus'] ?? ''));
        $worksheet = $discovery->get($wsId);

        if ($worksheet === null) {
            $sendJson(['ok' => false, 'error' => 'A kért feladattípus nem található.'], 404);
        }

        if ($worksheet->isAsyncAi()) {
            $sendJson(['ok' => false, 'error' => 'Az AI feladatlapot az /api/ai/jobs aszinkron végponton kell indítani.'], 400);
        }

        $aiSettings = $progressService->getEffectiveAiSettings();
        $enrichedInput = array_merge($body, [
            '_ai_models'  => $aiSettings['models'],
            '_ai_has_key' => $aiSettings['has_key'],
        ]);

        $ctx = WorksheetContext::fromInput(
            input: $enrichedInput,
            supportsHard: $worksheet->supportsHard(),
            supportsSuperEasy: $worksheet->supportsSuperEasy(),
            isInitialLoad: false,
        );

        $generated = $worksheet->generate($ctx);

        $sendJson([
            'ok'                => true,
            'worksheet_id'      => $worksheet->id(),
            'instance_id'       => DatabaseManager::generateId(),
            'title'             => $worksheet->title(),
            'subtitle'          => $generated['subtitle'] ?? '',
            'print_orientation' => $worksheet->printOrientation(),
            'pages_html'        => $generated['pages'],
            'params'            => $ctx->toSerializableParams(),
        ]);
    }

    // 7.4 Aszinkron AI feladat létrehozása (202 Accepted)
    if ($routePath === '/api/ai/jobs' && $method === 'POST') {
        $body = $readJsonBody();
        $security->releaseSessionLock();

        $workerUrl = $buildAbsoluteUrl('api/ai/worker/run');
        $result = $aiJobManager->createJob($body, $clientToken, $workerUrl);

        if (!$result['ok']) {
            $sendJson($result, 400);
        }
        $sendJson($result, 202);
    }

    // 7.5 Aszinkron AI feladat állapotának lekérdezése (gyors poll végpont)
    if (preg_match('#^/api/ai/jobs/([a-zA-Z0-9_\-]+)$#', $routePath, $m) === 1 && $method === 'GET') {
        $security->releaseSessionLock();
        $status = $aiJobManager->getJobStatus($m[1]);
        if ($status === null) {
            $sendJson(['ok' => false, 'error' => 'Az AI feladat nem található.'], 404);
        }
        $sendJson($status);
    }

    // 7.6 Futó AI feladat megszakítása
    if (preg_match('#^/api/ai/jobs/([a-zA-Z0-9_\-]+)/cancel$#', $routePath, $m) === 1 && $method === 'POST') {
        $security->releaseSessionLock();
        $cancelled = $aiJobManager->cancelJob($m[1]);
        $sendJson([
            'ok'        => true,
            'cancelled' => $cancelled,
        ]);
    }

    // 7.7 Rövid ciklusú (< 16 mp) AI mikro-lépés végrehajtó (ha a tárhely tiltja a háttér-loopbacket)
    if ($routePath === '/api/ai/worker/step' && $method === 'POST') {
        $body = $readJsonBody();
        $jobId = trim((string) ($body['job_id'] ?? ''));
        if ($jobId === '') {
            $sendJson(['ok' => false, 'error' => 'Hiányzó job_id paraméter.'], 400);
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(25);
        }
        $security->releaseSessionLock();

        $stepResult = $aiJobManager->executeNextMicroStep($jobId);
        $sendJson($stepResult);
    }

    // 7.8 Pontszám és kiértékelés szinkronizálása (Tipp-pajzs + egyszeri jóváírás védelemmel)
    if ($routePath === '/api/progress/sync' && $method === 'POST') {
        $body = $readJsonBody();
        $wsId = trim((string) ($body['worksheet_id'] ?? 'unknown'));
        $wsTitle = trim((string) ($body['worksheet_title'] ?? 'Feladatlap'));
        $instanceId = trim((string) ($body['instance_id'] ?? ''));
        $attemptNumber = max(1, min(10, (int) ($body['attempt_number'] ?? 1)));
        $errors = max(0, (int) ($body['error_count'] ?? 0));
        $cheated = !empty($body['cheated']);

        $claimedMap = is_array($_SESSION['claimed_worksheet_instances'] ?? null)
            ? $_SESSION['claimed_worksheet_instances']
            : [];

        if ($instanceId !== '' && isset($claimedMap[$instanceId])) {
            $sendJson([
                'ok'              => true,
                'already_claimed' => true,
                'awarded_points'  => 0,
                'profile'         => $progressService->getProfile($clientToken),
            ]);
        }

        // Csökkenő pontskála az ellenőrzési próbálkozások száma alapján (1. próba: 10p, 2.: 6p, 3.: 3p)
        $allowedPoints = ($errors === 0 && !$cheated)
            ? match ($attemptNumber) {
                1       => 10,
                2       => 6,
                3       => 3,
                default => 0,
            }
            : 0;

        if ($instanceId !== '' && ($errors === 0 || $attemptNumber >= 3 || $cheated)) {
            $claimedMap[$instanceId] = time();
            if (count($claimedMap) > 100) {
                $claimedMap = array_slice($claimedMap, -80, null, true);
            }
            $_SESSION['claimed_worksheet_instances'] = $claimedMap;
        }

        $profile = $progressService->recordEvaluation($clientToken, $wsId, $wsTitle, $allowedPoints, $errors, $cheated);
        $sendJson([
            'ok'             => true,
            'awarded_points' => $allowedPoints,
            'profile'        => $profile,
        ]);
    }

    // 7.9 Mentett feladatlapok szakaszos lekérdezése (IntersectionObserver végtelen görgetéshez)
    if ($routePath === '/api/history' && $method === 'GET') {
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $limit = max(1, min(24, (int) ($_GET['limit'] ?? 10)));
        $list = $progressService->listSavedWorksheets($clientToken, $offset, $limit);
        $sendJson(array_merge(['ok' => true], $list));
    }

    // 7.10 Konkrét mentett feladatlap betöltése
    if (preg_match('#^/api/history/([a-zA-Z0-9_\-]+)$#', $routePath, $m) === 1 && $method === 'GET') {
        $saved = $progressService->getSavedWorksheetById($m[1]);
        if ($saved === null) {
            $sendJson(['ok' => false, 'error' => 'A mentett feladatlap nem található.'], 404);
        }
        $wsObj = $discovery->get((string) $saved['worksheet_id']);
        $saved['print_orientation'] = $wsObj?->printOrientation() ?? 'portrait';
        $saved['shows_check_buttons'] = $wsObj?->showsCheckButtons() ?? true;

        $sendJson([
            'ok'   => true,
            'item' => $saved,
        ]);
    }

    // 7.11 Aktuális feladatlap mentése az előzményekbe
    if ($routePath === '/api/history/save' && $method === 'POST') {
        $body = $readJsonBody();
        $wsId = trim((string) ($body['worksheet_id'] ?? ''));
        $worksheet = $discovery->get($wsId);
        if ($worksheet === null) {
            $sendJson(['ok' => false, 'error' => 'Ismeretlen feladattípus.'], 400);
        }

        $pagesHtml = is_array($body['pages_html'] ?? null)
            ? array_values(array_map('strval', $body['pages_html']))
            : [];
        if ($pagesHtml === []) {
            $sendJson(['ok' => false, 'error' => 'Nincs elmenthető feladatoldal.'], 400);
        }

        $params = is_array($body['params'] ?? null) ? $body['params'] : [];
        $savedId = $progressService->saveWorksheet(
            clientToken: $clientToken,
            worksheetId: $worksheet->id(),
            worksheetTitle: $worksheet->title(),
            category: $worksheet->category(),
            params: $params,
            pagesHtml: $pagesHtml,
        );

        $sendJson([
            'ok'       => true,
            'saved_id' => $savedId,
            'message'  => 'A feladatlap sikeresen bekerült a Mentett feladatlapok közé!',
        ]);
    }

    // 7.12 Adminisztrátori műveletek (X-CSRF-Token + X-Admin-Password + Brute-force védelem)
    if (str_starts_with($routePath, '/api/admin/')) {
        $authCheck = $security->verifyAdminRequest($csrfHeader, $adminPassHeader);
        if (!$authCheck['ok']) {
            $sendJson([
                'ok'          => false,
                'error'       => $authCheck['error'] ?? 'Hozzáférés megtagadva.',
                'retry_after' => $authCheck['retry_after'] ?? null,
            ], $authCheck['status']);
        }

        $body = $readJsonBody();

        if ($routePath === '/api/admin/settings') {
            $action = (string) ($body['action'] ?? 'get');
            if ($action === 'save') {
                $newKey = isset($body['gemini_api_key']) ? trim((string) $body['gemini_api_key']) : null;
                $rawModels = (string) ($body['gemini_models'] ?? '');
                $models = [];
                foreach (preg_split('/[\r\n,]+/', $rawModels) ?: [] as $mItem) {
                    $clean = trim($mItem);
                    if ($clean !== '' && !in_array($clean, $models, true)) {
                        $models[] = $clean;
                    }
                }
                if ($models === []) {
                    $models = AppConfig::DEFAULT_GEMINI_MODELS;
                }
                $timeout = max(6, min(18, (int) ($body['gemini_timeout'] ?? 16)));

                $progressService->updateAiSettings($newKey, $models, $timeout);
                $logger->info('AI beállítások frissítve az admin felületen.');
            }

            $effective = $progressService->getEffectiveAiSettings();
            $sendJson([
                'ok'         => true,
                'has_key'    => $effective['has_key'],
                'masked_key' => $effective['masked_key'],
                'models'     => $effective['models'],
                'timeout'    => $effective['timeout'],
                'message'    => $action === 'save' ? 'Az AI beállítások sikeresen elmentve!' : 'Beállítások betöltve.',
            ]);
        }

        if ($routePath === '/api/admin/logs') {
            $action = (string) ($body['action'] ?? 'tail');
            if ($action === 'clear') {
                $logger->clear();
            }
            $sendJson([
                'ok'         => true,
                'lines'      => $logger->tail(150),
                'db_driver'  => $dbManager->getDriver(),
                'curl_ready' => extension_loaded('curl'),
            ]);
        }

        if ($routePath === '/api/admin/delete-worksheet') {
            $id = trim((string) ($body['id'] ?? ''));
            if ($id === '') {
                $sendJson(['ok' => false, 'error' => 'Hiányzó feladatlap azonosító.'], 400);
            }
            $deleted = $progressService->deleteSavedWorksheet($id);
            $sendJson([
                'ok'      => true,
                'deleted' => $deleted,
                'message' => $deleted ? 'A mentett feladatlap törölve lett.' : 'A kért elem már nem létezett.',
            ]);
        }
    }

    $sendJson(['ok' => false, 'error' => 'Ismeretlen API végpont: ' . $routePath], 404);
}

// =============================================================================
// 8. WEBOLDAL NÉZETEK RENDERELÉSE (DASHBOARD VAGY KONKRÉT FELADATLAP)
// =============================================================================
$security->startSecureSession($basePath);
$clientToken = $security->getOrCreateClientToken($basePath);
$csrfToken = $security->getCsrfToken();
$profile = $progressService->getProfile($clientToken);
$aiEffective = $progressService->getEffectiveAiSettings();

$requestedType = isset($_GET['tipus']) && is_string($_GET['tipus']) ? trim($_GET['tipus']) : '';
if ($requestedType === '' && preg_match('#^/feladat/([a-zA-Z0-9_\-]+)$#', $routePath, $m) === 1) {
    $requestedType = $m[1];
}

$activeWorksheet = ($requestedType !== '' && $requestedType !== 'dashboard')
    ? $discovery->get($requestedType)
    : null;

$isDashboard = ($activeWorksheet === null);
$installerStillPresent = is_file($projectRoot . DIRECTORY_SEPARATOR . 'install.php');

if ($isDashboard) {
    $htmlOutput = $renderer->renderLayout('dashboard', [
        'appName'               => $config->appName,
        'pageTitle'             => 'Küldetésválasztó',
        'isDashboard'           => true,
        'groupedWorksheets'     => $discovery->groupedByCategory(),
        'worksheetsMeta'        => $discovery->toPublicMetadata(),
        'csrfToken'             => $csrfToken,
        'profile'               => $profile,
        'aiSettings'            => $aiEffective,
        'installerStillPresent' => $installerStillPresent,
        'printOrientation'      => 'portrait',
    ]);
} else {
    $isPostGenerate = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    $rawInput = $isPostGenerate ? $_POST : $_GET;
    $enrichedInput = array_merge($rawInput, [
        '_ai_models'  => $aiEffective['models'],
        '_ai_has_key' => $aiEffective['has_key'],
    ]);

    $ctx = WorksheetContext::fromInput(
        input: $enrichedInput,
        supportsHard: $activeWorksheet->supportsHard(),
        supportsSuperEasy: $activeWorksheet->supportsSuperEasy(),
        isInitialLoad: !$isPostGenerate,
    );

    $generated = $activeWorksheet->generate($ctx);
    $filtersHtml = $activeWorksheet->renderFiltersHtml($ctx);

    $htmlOutput = $renderer->renderLayout('worksheet_view', [
        'appName'               => $config->appName,
        'pageTitle'             => $activeWorksheet->title(),
        'pageSubtitle'          => $generated['subtitle'] ?? '',
        'isDashboard'           => false,
        'worksheet'             => $activeWorksheet,
        'ctx'                   => $ctx,
        'filtersHtml'           => $filtersHtml,
        'pagesHtml'             => $generated['pages'],
        'worksheetsMeta'        => $discovery->toPublicMetadata(),
        'csrfToken'             => $csrfToken,
        'profile'               => $profile,
        'aiSettings'            => $aiEffective,
        'installerStillPresent' => $installerStillPresent,
        'printOrientation'      => $activeWorksheet->printOrientation(),
    ]);
}

header('Content-Type: text/html; charset=utf-8');
echo $htmlOutput;