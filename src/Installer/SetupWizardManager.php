<?php

declare(strict_types=1);

/**
 * Fájl: src/Installer/SetupWizardManager.php
 * Funkció: Webes telepítő varázsló üzleti logikája:
 *          - Rendszerkövetelmények ellenőrzése (PHP 8.5, PDO, mappajogosultságok)
 *          - SQLite / MariaDB-MySQL adatbázis-kapcsolat tesztelése
 *          - Kötelező Argon2id adminisztrátori jelszó és `config/config.php` generálása
 *          - `storage/installed.lock` létrehozása
 *          - Jelszóval védett környezet-reset és `install.php` önmegsemmisítő törlése
 */

namespace App\Installer;

use App\Config\AppConfig;
use App\Database\DatabaseManager;
use App\Logging\DebugLogger;
use App\Security\SecurityManager;
use RuntimeException;

final readonly class SetupWizardManager
{
    public function __construct(
        private string $projectRoot,
        private DebugLogger $logger,
    ) {
    }

    public function isInstalled(): bool
    {
        return AppConfig::isInstalled($this->projectRoot);
    }

    /**
     * Biztosítja a belső `storage/` almappák és `.htaccess` védelmek meglétét.
     */
    public function prepareStorageDirectories(): void
    {
        $root = rtrim($this->projectRoot, '/\\');
        $dirs = [
            $root . DIRECTORY_SEPARATOR . 'config',
            $root . DIRECTORY_SEPARATOR . 'storage',
            $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'database',
            $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs',
            $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache',
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
                if (!is_file($ht)) {
                    @file_put_contents($ht, "Require all denied\n", LOCK_EX);
                }
            }
        }
    }

    /**
     * Rendszerkövetelmények tételes ellenőrzése a telepítő felülethez.
     *
     * @return array{ready: bool, items: list<array{label: string, ok: bool, required: bool, detail: string}>}
     */
    public function checkRequirements(): array
    {
        $this->prepareStorageDirectories();
        $root = rtrim($this->projectRoot, '/\\');

        $phpOk = PHP_VERSION_ID >= 80300;
        $isPhp85 = PHP_VERSION_ID >= 80500;
        $hasSqlite = extension_loaded('pdo_sqlite');
        $hasMysql = extension_loaded('pdo_mysql');
        $hasAnyDb = $hasSqlite || $hasMysql;

        $items = [
            [
                'label'    => 'PHP verzió (Cél: PHP 8.5+)',
                'ok'       => $phpOk,
                'required' => true,
                'detail'   => PHP_VERSION . ($isPhp85 ? ' (PHP 8.5+ aktív)' : ' (Kompatibilis futtatókörnyezet)'),
            ],
            [
                'label'    => 'PDO adatbázis alapmodul',
                'ok'       => extension_loaded('pdo'),
                'required' => true,
                'detail'   => extension_loaded('pdo') ? 'Betöltve' : 'Hiányzik (ext-pdo)',
            ],
            [
                'label'    => 'Adatbázis meghajtó (SQLite vagy MySQL/MariaDB)',
                'ok'       => $hasAnyDb,
                'required' => true,
                'detail'   => sprintf(
                    'pdo_sqlite: %s | pdo_mysql: %s',
                    $hasSqlite ? 'Igen' : 'Nem',
                    $hasMysql ? 'Igen' : 'Nem'
                ),
            ],
            [
                'label'    => 'JSON és Mbstring kiterjesztések',
                'ok'       => extension_loaded('json') && extension_loaded('mbstring'),
                'required' => true,
                'detail'   => (extension_loaded('json') && extension_loaded('mbstring')) ? 'Betöltve' : 'Hiányzó ext-json / ext-mbstring',
            ],
            [
                'label'    => 'Session és OpenSSL modulok',
                'ok'       => extension_loaded('session') && extension_loaded('openssl'),
                'required' => true,
                'detail'   => (extension_loaded('session') && extension_loaded('openssl')) ? 'Betöltve' : 'Hiányzó session / openssl',
            ],
            [
                'label'    => 'cURL HTTP kliens (Gemini AI hívásokhoz ajánlott)',
                'ok'       => extension_loaded('curl') || (bool) ini_get('allow_url_fopen'),
                'required' => false,
                'detail'   => extension_loaded('curl') ? 'cURL aktív' : ((bool) ini_get('allow_url_fopen') ? 'Stream fallback aktív' : 'Kimenő HTTP tiltva'),
            ],
            [
                'label'    => 'config/ mappa írhatósága',
                'ok'       => is_dir($root . '/config') && is_writable($root . '/config'),
                'required' => true,
                'detail'   => is_writable($root . '/config') ? 'Írható' : 'Nem írható (chmod 755/775 szükséges)',
            ],
            [
                'label'    => 'storage/database/ és storage/logs/ írhatósága',
                'ok'       => is_writable($root . '/storage/database') && is_writable($root . '/storage/logs'),
                'required' => true,
                'detail'   => (is_writable($root . '/storage/database') && is_writable($root . '/storage/logs')) ? 'Írható' : 'Nem írható',
            ],
        ];

        $ready = true;
        foreach ($items as $item) {
            if ($item['required'] && !$item['ok']) {
                $ready = false;
                break;
            }
        }

        return [
            'ready' => $ready,
            'items' => $items,
        ];
    }

    /**
     * Adatbázis-kapcsolat tesztelése mentés nélkül.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, server_version?: string}
     */
    public function testDatabaseConnection(array $input): array
    {
        $this->prepareStorageDirectories();
        return DatabaseManager::testConnection($this->projectRoot, $input);
    }

    /**
     * Végrehajtja a teljes telepítést, létrehozza az adatbázis sémát, a `config/config.php`-t és a lock fájlt.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function performInstall(array $input): array
    {
        if ($this->isInstalled()) {
            return [
                'ok'      => false,
                'message' => 'A rendszer már telepítve van! Újratelepítéshez használd a jelszóval védett Környezet-reset funkciót.',
            ];
        }

        $reqs = $this->checkRequirements();
        if (!$reqs['ready']) {
            return [
                'ok'      => false,
                'message' => 'A szerver nem teljesíti a kötelező rendszerkövetelményeket.',
            ];
        }

        $adminPass = (string) ($input['admin_password'] ?? '');
        $adminPassConfirm = (string) ($input['admin_password_confirm'] ?? '');

        if (mb_strlen($adminPass) < 8) {
            return [
                'ok'      => false,
                'message' => 'Az adminisztrátori / törlési jelszónak legalább 8 karakter hosszúnak kell lennie!',
            ];
        }

        if ($adminPass !== $adminPassConfirm) {
            return [
                'ok'      => false,
                'message' => 'A megadott két adminisztrátori jelszó nem egyezik meg!',
            ];
        }

        $dbTest = $this->testDatabaseConnection($input);
        if (!$dbTest['ok']) {
            return $dbTest;
        }

        $driver = strtolower(trim((string) ($input['db_driver'] ?? 'sqlite'))) === 'mysql' ? 'mysql' : 'sqlite';
        $rawModels = trim((string) ($input['gemini_models'] ?? ''));
        $modelsList = [];
        if ($rawModels !== '') {
            foreach (preg_split('/[\r\n,]+/', $rawModels) ?: [] as $m) {
                $clean = trim($m);
                if ($clean !== '' && !in_array($clean, $modelsList, true)) {
                    $modelsList[] = $clean;
                }
            }
        }
        if ($modelsList === []) {
            $modelsList = AppConfig::DEFAULT_GEMINI_MODELS;
        }

        $configArray = [
            'app_name'            => trim((string) ($input['app_name'] ?? 'Matek Küldetés Generátor')) ?: 'Matek Küldetés Generátor',
            'environment'         => 'production',
            'debug'               => !empty($input['debug']),
            'timezone'            => trim((string) ($input['timezone'] ?? 'Europe/Budapest')) ?: 'Europe/Budapest',
            'db_driver'           => $driver,
            'sqlite_path'         => trim((string) ($input['sqlite_path'] ?? 'storage/database/app.sqlite')) ?: 'storage/database/app.sqlite',
            'mysql_host'          => trim((string) ($input['mysql_host'] ?? '127.0.0.1')) ?: '127.0.0.1',
            'mysql_port'          => max(1, min(65535, (int) ($input['mysql_port'] ?? 3306))),
            'mysql_database'      => trim((string) ($input['mysql_database'] ?? '')),
            'mysql_username'      => trim((string) ($input['mysql_username'] ?? '')),
            'mysql_password'      => (string) ($input['mysql_password'] ?? ''),
            'admin_password_hash' => SecurityManager::hashPassword($adminPass),
            'app_secret'          => bin2hex(random_bytes(32)),
            'gemini_api_key'      => trim((string) ($input['gemini_api_key'] ?? '')),
            'gemini_models'       => $modelsList,
            'gemini_timeout'      => max(8, min(25, (int) ($input['gemini_timeout'] ?? 18))),
        ];

        AppConfig::writeConfigFile($this->projectRoot, $configArray);

        // Séma létrehozása és tesztelése
        $appConfig = AppConfig::fromArray($this->projectRoot, $configArray);
        $dbManager = new DatabaseManager($appConfig, $this->logger);
        $dbManager->connection();
        $dbManager->ensureSchema();

        $lockFile = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'installed.lock';
        $lockPayload = json_encode([
            'installed_at' => date('c'),
            'php_version'  => PHP_VERSION,
            'db_driver'    => $driver,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if (@file_put_contents($lockFile, (string) $lockPayload, LOCK_EX) === false) {
            throw new RuntimeException('Nem sikerült létrehozni a storage/installed.lock zárolófájlt.');
        }

        $this->logger->info('A rendszer sikeresen telepítve lett.', ['db_driver' => $driver]);

        return [
            'ok'      => true,
            'message' => 'A telepítés sikeresen befejeződött! Az adatbázis séma és a védett konfiguráció létrejött.',
        ];
    }

    /**
     * Jelszóval védett környezet-visszaállítás (Reset).
     *
     * @return array{ok: bool, status: int, message: string}
     */
    public function resetEnvironment(SecurityManager $security, ?string $csrfToken, ?string $adminPassword): array
    {
        if (!$this->isInstalled()) {
            return ['ok' => false, 'status' => 400, 'message' => 'A rendszer még nincs telepítve.'];
        }

        $config = AppConfig::fromProjectRoot($this->projectRoot);
        $verification = $security->verifyAdminRequest($csrfToken, $adminPassword, $config->adminPasswordHash);
        if (!$verification['ok']) {
            return [
                'ok'      => false,
                'status'  => $verification['status'],
                'message' => $verification['error'] ?? 'Hitelesítési hiba.',
            ];
        }

        // Ha SQLite, töröljük az adatbázis fájlt és a WAL/SHM fájlokat
        if ($config->dbDriver === 'sqlite') {
            $sqliteFull = $config->resolvePath($config->sqlitePath);
            foreach ([$sqliteFull, $sqliteFull . '-wal', $sqliteFull . '-shm'] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        } else {
            try {
                $db = new DatabaseManager($config, $this->logger);
                $pdo = $db->connection();
                foreach (['ai_jobs', 'saved_worksheets', 'progress_profiles', 'activity_logs', 'app_settings'] as $tbl) {
                    $pdo->exec("DROP TABLE IF EXISTS {$tbl}");
                }
            } catch (\Throwable $e) {
                $this->logger->warning('MySQL táblák törlése reset közben részlegesen sikerült: ' . $e->getMessage());
            }
        }

        $lockFile = $config->resolvePath('storage/installed.lock');
        $cfgFile = $config->resolvePath('config/config.php');
        if (is_file($lockFile)) {
            @unlink($lockFile);
        }
        if (is_file($cfgFile)) {
            @unlink($cfgFile);
        }

        $this->logger->warning('A környezet alaphelyzetbe lett állítva admin jelszóval.');

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'A környezet sikeresen alaphelyzetbe állt! Most már újra elvégezheted a telepítést.',
        ];
    }

    /**
     * Az `install.php` önmegsemmisítő törlése admin jelszó ellenőrzése után.
     *
     * @return array{ok: bool, status: int, message: string}
     */
    public function selfDestructInstaller(SecurityManager $security, ?string $csrfToken, ?string $adminPassword): array
    {
        if (!$this->isInstalled()) {
            return [
                'ok'      => false,
                'status'  => 400,
                'message' => 'Az install.php csak sikeres telepítés után törölhető!',
            ];
        }

        $config = AppConfig::fromProjectRoot($this->projectRoot);
        $verification = $security->verifyAdminRequest($csrfToken, $adminPassword, $config->adminPasswordHash);
        if (!$verification['ok']) {
            return [
                'ok'      => false,
                'status'  => $verification['status'],
                'message' => $verification['error'] ?? 'Hitelesítési hiba.',
            ];
        }

        $installScript = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'install.php';
        if (is_file($installScript) && !@unlink($installScript)) {
            return [
                'ok'      => false,
                'status'  => 500,
                'message' => 'Nem sikerült törölni az install.php fájlt a fájlrendszerből. Kérjük, töröld FTP/ispmanager segítségével!',
            ];
        }

        $this->logger->info('Az install.php telepítőfájl önmegsemmisítő törlése sikeresen megtörtént.');

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Az install.php biztonságosan törölve lett! Átirányítás a főoldalra...',
        ];
    }
}