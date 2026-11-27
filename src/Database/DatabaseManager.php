<?php

declare(strict_types=1);

/**
 * Fájl: src/Database/DatabaseManager.php
 * Funkció: Hibrid PDO adatbázis-kapcsolat kezelő (SQLite WAL + MariaDB/MySQL utf8mb4),
 *          automatikus sémalétrehozással, kapcsolat-tesztelővel és rendezhető azonosító-generátorral.
 */

namespace App\Database;

use App\Config\AppConfig;
use App\Logging\DebugLogger;
use PDO;
use PDOException;
use RuntimeException;

final class DatabaseManager
{
    private ?PDO $pdo = null;
    private bool $schemaVerified = false;

    public function __construct(
        private readonly AppConfig $config,
        private readonly DebugLogger $logger,
    ) {
    }

    public function getDriver(): string
    {
        return $this->config->dbDriver;
    }

    public function connection(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $this->pdo = match ($this->config->dbDriver) {
            'mysql' => $this->connectMysql(
                host: $this->config->mysqlHost,
                port: $this->config->mysqlPort,
                database: $this->config->mysqlDatabase,
                username: $this->config->mysqlUsername,
                password: $this->config->mysqlPassword,
            ),
            default => $this->connectSqlite(
                $this->config->resolvePath($this->config->sqlitePath)
            ),
        };

        if (!$this->schemaVerified) {
            $this->ensureSchema();
            $this->schemaVerified = true;
        }

        return $this->pdo;
    }

    /**
     * Automatikusan létrehozza a táblákat a `database/schema.sql` alapján, ha még nem léteznek.
     */
    public function ensureSchema(): void
    {
        $pdo = $this->pdo ?? $this->connection();
        $schemaPath = $this->config->resolvePath('database/schema.sql');

        if (!is_file($schemaPath) || !is_readable($schemaPath)) {
            throw new RuntimeException('Az adatbázis sémafájl (database/schema.sql) nem található.');
        }

        // Gyors ellenőrzés: ha már létezik az ai_jobs és app_settings tábla, nem futtatjuk újra minden kéréskor
        if ($this->tableExists($pdo, 'ai_jobs') && $this->tableExists($pdo, 'app_settings')) {
            return;
        }

        $rawSql = (string) file_get_contents($schemaPath);
        self::executeSchemaSql($pdo, $this->config->dbDriver, $rawSql, $this->logger);
    }

    /**
     * Telepítő varázsló kapcsolat-tesztelő segédfüggvénye.
     *
     * @param array<string, mixed> $params
     * @return array{ok: bool, message: string, server_version?: string}
     */
    public static function testConnection(string $projectRoot, array $params): array
    {
        $driver = strtolower(trim((string) ($params['db_driver'] ?? 'sqlite')));

        try {
            if ($driver === 'mysql') {
                $host = trim((string) ($params['mysql_host'] ?? '127.0.0.1'));
                $port = max(1, min(65535, (int) ($params['mysql_port'] ?? 3306)));
                $db   = trim((string) ($params['mysql_database'] ?? ''));
                $user = trim((string) ($params['mysql_username'] ?? ''));
                $pass = (string) ($params['mysql_password'] ?? '');

                if ($db === '' || $user === '') {
                    return [
                        'ok'      => false,
                        'message' => 'MySQL módban az adatbázis neve és a felhasználónév kötelező!',
                    ];
                }

                if (!extension_loaded('pdo_mysql')) {
                    return [
                        'ok'      => false,
                        'message' => 'A szerveren nincs betöltve a pdo_mysql PHP kiterjesztés.',
                    ];
                }

                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $db);
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_TIMEOUT            => 5,
                ]);
                $ver = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

                return [
                    'ok'             => true,
                    'message'        => "Sikeres MySQL / MariaDB kapcsolat ({$ver})!",
                    'server_version' => $ver,
                ];
            }

            if (!extension_loaded('pdo_sqlite')) {
                return [
                    'ok'      => false,
                    'message' => 'A szerveren nincs betöltve a pdo_sqlite PHP kiterjesztés.',
                ];
            }

            $relPath = trim((string) ($params['sqlite_path'] ?? 'storage/database/app.sqlite')) ?: 'storage/database/app.sqlite';
            $fullPath = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relPath, '/\\'));
            $dir = dirname($fullPath);

            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return [
                    'ok'      => false,
                    'message' => 'A SQLite adatbázis mappája nem hozható létre: ' . $relPath,
                ];
            }

            if (!is_writable($dir)) {
                return [
                    'ok'      => false,
                    'message' => 'A SQLite mappa nem írható: ' . $relPath,
                ];
            }

            $pdo = new PDO('sqlite:' . $fullPath, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL;');
            $ver = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

            return [
                'ok'             => true,
                'message'        => "Sikeres SQLite kapcsolat (SQLite {$ver}, WAL mód aktív)!",
                'server_version' => $ver,
            ];
        } catch (PDOException $e) {
            return [
                'ok'      => false,
                'message' => 'Adatbázis kapcsolódási hiba: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Időrendben rendezhető, ütközésmentes 28 karakteres azonosító generálása.
     */
    public static function generateId(): string
    {
        $ms = (int) floor(microtime(true) * 1000);
        return sprintf('%012x%s', $ms, bin2hex(random_bytes(8)));
    }

    public static function executeSchemaSql(PDO $pdo, string $driver, string $rawSql, ?DebugLogger $logger = null): void
    {
        // Egysoros SQL kommentek eltávolítása
        $cleanLines = [];
        foreach (explode("\n", $rawSql) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $cleanLines[] = $line;
        }

        $statements = array_filter(array_map('trim', explode(';', implode("\n", $cleanLines))));

        foreach ($statements as $stmt) {
            $adapted = $stmt;

            if ($driver === 'mysql') {
                if (preg_match('/^CREATE\s+TABLE/i', $adapted) === 1 && stripos($adapted, 'ENGINE=') === false) {
                    $adapted .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
                }
            } elseif ($driver === 'sqlite') {
                $adapted = (string) preg_replace('/^CREATE\s+INDEX\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE INDEX IF NOT EXISTS ', $adapted);
            }

            try {
                $pdo->exec($adapted);
            } catch (PDOException $e) {
                $errorInfo = $e->errorInfo;
                $driverCode = (int) ($errorInfo[1] ?? 0);
                // MySQL 1061 = Duplicate key name (ha az index már létezik)
                if ($driver === 'mysql' && $driverCode === 1061) {
                    continue;
                }
                $logger?->error('Séma végrehajtási hiba.', [
                    'sql'   => $adapted,
                    'error' => $e->getMessage(),
                ]);
                throw new RuntimeException('Adatbázis séma inicializálási hiba: ' . $e->getMessage(), 0, $e);
            }
        }

        $logger?->info('Adatbázis séma sikeresen ellenőrizve / létrehozva.', ['driver' => $driver]);
    }

    private function connectSqlite(string $fullPath): PDO
    {
        $dir = dirname($fullPath);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Nem sikerült létrehozni a SQLite könyvtárat: ' . $dir);
        }

        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n", LOCK_EX);
        }

        $pdo = new PDO('sqlite:' . $fullPath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);

        // WAL naplózás és 5 mp-es busy_timeout az aszinkron háttérmunkás párhuzamos írásaihoz
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        return $pdo;
    }

    private function connectMysql(
        string $host,
        int $port,
        string $database,
        string $username,
        string $password
    ): PDO {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 8,
        ]);
    }

    private function tableExists(PDO $pdo, string $tableName): bool
    {
        try {
            if ($this->config->dbDriver === 'mysql') {
                $stmt = $pdo->prepare(
                    'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1'
                );
                $stmt->execute([':table' => $tableName]);
                return (bool) $stmt->fetchColumn();
            }

            $stmt = $pdo->prepare(
                "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1"
            );
            $stmt->execute([':table' => $tableName]);
            return (bool) $stmt->fetchColumn();
        } catch (PDOException) {
            return false;
        }
    }
}