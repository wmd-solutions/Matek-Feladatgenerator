<?php

declare(strict_types=1);

/**
 * Fájl: src/Config/AppConfig.php
 * Funkció: Szigorúan típusos, readonly alkalmazás-konfiguráció betöltése,
 *          alapértelmezett modell-lista kezelése és atomikus konfiguráció-mentés.
 */

namespace App\Config;

use RuntimeException;

final readonly class AppConfig
{
    public const array DEFAULT_GEMINI_MODELS = [
        'gemini-3.8-flash',
        'gemini-3.8-flash-lite',
        'gemini-3-flash',
        'gemini-3.8-pro',
        'gemma-4-31b',
        'gemma-4-26b-a4b',
        'gemma-3-27b',
        'gemma-3-12b',
        'gemma-3-4b',
        'gemma-3-2b',
        'gemma-3-1b',
    ];

    public const int DEFAULT_GEMINI_TIMEOUT = 18;

    /**
     * @param list<string> $geminiModels
     */
    public function __construct(
        public string $projectRoot,
        public string $appName,
        public string $environment,
        public bool $debug,
        public string $timezone,
        public string $dbDriver,
        public string $sqlitePath,
        public string $mysqlHost,
        public int $mysqlPort,
        public string $mysqlDatabase,
        public string $mysqlUsername,
        public string $mysqlPassword,
        public string $adminPasswordHash,
        public string $appSecret,
        public string $geminiApiKey,
        public array $geminiModels,
        public int $geminiTimeout,
    ) {
    }

    public static function isInstalled(string $projectRoot): bool
    {
        $root = rtrim($projectRoot, '/\\');
        $configFile = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
        $lockFile = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'installed.lock';

        return is_file($configFile) && is_file($lockFile);
    }

    public static function fromProjectRoot(string $projectRoot): self
    {
        $root = rtrim($projectRoot, '/\\');
        $configFile = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';

        if (!is_file($configFile) || !is_readable($configFile)) {
            throw new RuntimeException('A konfigurációs fájl (config/config.php) nem található vagy nem olvasható.');
        }

        if (!defined('APP_CONFIG_LOADED')) {
            define('APP_CONFIG_LOADED', true);
        }

        /** @var mixed $raw */
        $raw = require $configFile;
        if (!is_array($raw)) {
            throw new RuntimeException('A config/config.php fájlnak tömböt kell visszaadnia.');
        }

        return self::fromArray($root, $raw);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(string $projectRoot, array $raw): self
    {
        $driver = strtolower(trim((string) ($raw['db_driver'] ?? 'sqlite')));
        $normalizedDriver = match ($driver) {
            'mysql', 'mariadb' => 'mysql',
            default            => 'sqlite',
        };

        $models = [];
        if (isset($raw['gemini_models']) && is_array($raw['gemini_models'])) {
            foreach ($raw['gemini_models'] as $modelItem) {
                $clean = trim((string) $modelItem);
                if ($clean !== '' && !in_array($clean, $models, true)) {
                    $models[] = $clean;
                }
            }
        }
        if ($models === []) {
            $models = self::DEFAULT_GEMINI_MODELS;
        }

        $timeout = (int) ($raw['gemini_timeout'] ?? self::DEFAULT_GEMINI_TIMEOUT);
        $safeTimeout = max(6, min(25, $timeout));

        $secret = trim((string) ($raw['app_secret'] ?? ''));
        if (strlen($secret) < 32) {
            $secret = hash('sha256', $projectRoot . '|' . ($raw['admin_password_hash'] ?? 'fallback'));
        }

        return new self(
            projectRoot: rtrim($projectRoot, '/\\'),
            appName: trim((string) ($raw['app_name'] ?? 'Matek Küldetés Generátor')) ?: 'Matek Küldetés Generátor',
            environment: trim((string) ($raw['environment'] ?? 'production')) ?: 'production',
            debug: (bool) ($raw['debug'] ?? false),
            timezone: trim((string) ($raw['timezone'] ?? 'Europe/Budapest')) ?: 'Europe/Budapest',
            dbDriver: $normalizedDriver,
            sqlitePath: trim((string) ($raw['sqlite_path'] ?? 'storage/database/app.sqlite')) ?: 'storage/database/app.sqlite',
            mysqlHost: trim((string) ($raw['mysql_host'] ?? '127.0.0.1')) ?: '127.0.0.1',
            mysqlPort: max(1, min(65535, (int) ($raw['mysql_port'] ?? 3306))),
            mysqlDatabase: trim((string) ($raw['mysql_database'] ?? '')),
            mysqlUsername: trim((string) ($raw['mysql_username'] ?? '')),
            mysqlPassword: (string) ($raw['mysql_password'] ?? ''),
            adminPasswordHash: (string) ($raw['admin_password_hash'] ?? ''),
            appSecret: $secret,
            geminiApiKey: trim((string) ($raw['gemini_api_key'] ?? '')),
            geminiModels: $models,
            geminiTimeout: $safeTimeout,
        );
    }

    public function resolvePath(string $relativePath): string
    {
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
        return $this->projectRoot . DIRECTORY_SEPARATOR . $normalized;
    }

    public function hasValidGeminiKey(): bool
    {
        return $this->geminiApiKey !== ''
            && $this->geminiApiKey !== 'IDE_IRD_A_GEMINI_API_KULCSODAT'
            && strlen($this->geminiApiKey) >= 16;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'app_name'            => $this->appName,
            'environment'         => $this->environment,
            'debug'               => $this->debug,
            'timezone'            => $this->timezone,
            'db_driver'           => $this->dbDriver,
            'sqlite_path'         => $this->sqlitePath,
            'mysql_host'          => $this->mysqlHost,
            'mysql_port'          => $this->mysqlPort,
            'mysql_database'      => $this->mysqlDatabase,
            'mysql_username'      => $this->mysqlUsername,
            'mysql_password'      => $this->mysqlPassword,
            'admin_password_hash' => $this->adminPasswordHash,
            'app_secret'          => $this->appSecret,
            'gemini_api_key'      => $this->geminiApiKey,
            'gemini_models'       => $this->geminiModels,
            'gemini_timeout'      => $this->geminiTimeout,
        ];
    }

    /**
     * Atomikusan kiírja a védett `config/config.php` fájlt HTTP 403 közvetlen hozzáférés-védelemmel.
     *
     * @param array<string, mixed> $configData
     */
    public static function writeConfigFile(string $projectRoot, array $configData): void
    {
        $root = rtrim($projectRoot, '/\\');
        $configDir = $root . DIRECTORY_SEPARATOR . 'config';
        if (!is_dir($configDir) && !@mkdir($configDir, 0755, true) && !is_dir($configDir)) {
            throw new RuntimeException('Nem sikerült létrehozni a config/ könyvtárat.');
        }

        $htaccessPath = $configDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccessPath)) {
            @file_put_contents($htaccessPath, "Require all denied\n", LOCK_EX);
        }

        $exported = var_export($configData, true);
        $phpContent = <<<PHP
<?php

declare(strict_types=1);

/**
 * Fájl: config/config.php
 * Funkció: Generált alkalmazás-konfiguráció. Közvetlen HTTP elérés esetén 403-at ad.
 */

if (!defined('APP_CONFIG_LOADED')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

return {$exported};

PHP;

        $targetFile = $configDir . DIRECTORY_SEPARATOR . 'config.php';
        $tmpFile = $targetFile . '.tmp.' . bin2hex(random_bytes(4));

        if (@file_put_contents($tmpFile, $phpContent, LOCK_EX) === false) {
            throw new RuntimeException('Nem sikerült írni a config/config.php fájlt. Ellenőrizd a mappa jogosultságait!');
        }

        if (!@rename($tmpFile, $targetFile)) {
            @unlink($tmpFile);
            if (@file_put_contents($targetFile, $phpContent, LOCK_EX) === false) {
                throw new RuntimeException('Nem sikerült véglegesíteni a config/config.php fájlt.');
            }
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($targetFile, true);
        }
    }
}