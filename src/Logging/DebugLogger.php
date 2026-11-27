<?php

declare(strict_types=1);

/**
 * Fájl: src/Logging/DebugLogger.php
 * Funkció: Globális hiba-, kivétel- és shutdown-naplózó `storage/logs/debug.log` fájlba,
 *          egyedi kérés-azonosítóval (request_id), futási idővel, csúcs memóriával
 *          és automatikus 5 MB-os log-rotációval.
 */

namespace App\Logging;

use Throwable;

final class DebugLogger
{
    public const int MAX_LOG_BYTES = 5_242_880; // 5 MB
    public const int MAX_ARCHIVES  = 2;

    private readonly string $requestId;
    private readonly int $startHrTime;
    private readonly string $logFilePath;
    private bool $isApiRequest = false;
    private bool $handlersRegistered = false;

    public function __construct(string $projectRoot)
    {
        $this->requestId = bin2hex(random_bytes(6));
        $this->startHrTime = hrtime(true);

        $logDir = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $htaccess = $logDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_dir($logDir) && !is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n", LOCK_EX);
        }

        if (is_dir($logDir) && is_writable($logDir)) {
            $this->logFilePath = $logDir . DIRECTORY_SEPARATOR . 'debug.log';
        } else {
            $this->logFilePath = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'matek_debug.log';
        }
    }

    public function setApiMode(bool $isApi): void
    {
        $this->isApiRequest = $isApi;
    }

    public function getRequestId(): string
    {
        return $this->requestId;
    }

    public function getLogFilePath(): string
    {
        return $this->logFilePath;
    }

    public function getElapsedMs(): float
    {
        return round((hrtime(true) - $this->startHrTime) / 1_000_000, 2);
    }

    public function getPeakMemoryMb(): float
    {
        return round(memory_get_peak_usage(true) / 1_048_576, 2);
    }

    public function registerGlobalHandlers(bool $displayDebugDetails = false): void
    {
        if ($this->handlersRegistered) {
            return;
        }
        $this->handlersRegistered = true;

        set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
            // PHP 8+ @ operátorral elnyomott figyelmeztetések kihagyása
            if (!(error_reporting() & $severity)) {
                return false;
            }

            $level = match ($severity) {
                E_USER_ERROR, E_RECOVERABLE_ERROR => 'ERROR',
                E_WARNING, E_USER_WARNING         => 'WARNING',
                E_DEPRECATED, E_USER_DEPRECATED   => 'DEPRECATED',
                default                           => 'NOTICE',
            };

            $this->log($level, $message, [
                'file' => $this->relativizePath($file),
                'line' => $line,
            ]);

            return false;
        });

        set_exception_handler(function (Throwable $exception) use ($displayDebugDetails): void {
            $this->log('CRITICAL', 'Nem kezelt kivétel: ' . $exception->getMessage(), [
                'exception' => $exception::class,
                'file'      => $this->relativizePath($exception->getFile()),
                'line'      => $exception->getLine(),
                'trace'     => array_slice(explode("\n", $exception->getTraceAsString()), 0, 8),
            ]);

            $this->renderFatalResponse($exception->getMessage(), $displayDebugDetails);
        });

        register_shutdown_function(function () use ($displayDebugDetails): void {
            $err = error_get_last();
            if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $this->log('FATAL', 'Végzetes leállási hiba: ' . $err['message'], [
                    'type' => $err['type'],
                    'file' => $this->relativizePath($err['file']),
                    'line' => $err['line'],
                ]);

                $this->renderFatalResponse($err['message'], $displayDebugDetails);
            }
        });
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log('DEBUG', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('WARNING', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $this->rotateIfNeeded();

        $now = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', microtime(true)));
        $timestamp = $now !== false ? $now->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s.v') : date('Y-m-d H:i:s');
        $elapsed = sprintf('%.2fms', $this->getElapsedMs());
        $mem = sprintf('%.2fMB', $this->getPeakMemoryMb());

        $contextSuffix = '';
        if ($context !== []) {
            $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $contextSuffix = ' | ' . $json;
            }
        }

        $line = sprintf(
            "[%s] [req:%s] [%s] [%s | %s] %s%s\n",
            $timestamp,
            $this->requestId,
            strtoupper($level),
            $elapsed,
            $mem,
            $message,
            $contextSuffix
        );

        @file_put_contents($this->logFilePath, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Visszaadja a naplófájl utolsó N sorát.
     *
     * @return list<string>
     */
    public function tail(int $maxLines = 120): array
    {
        if (!is_file($this->logFilePath) || !is_readable($this->logFilePath)) {
            return [];
        }

        $lines = @file($this->logFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        return array_slice($lines, -max(1, min(500, $maxLines)));
    }

    public function clear(): void
    {
        if (is_file($this->logFilePath)) {
            @file_put_contents($this->logFilePath, '', LOCK_EX);
        }
        $this->info('A debug naplófájl kiürítve.');
    }

    private function rotateIfNeeded(): void
    {
        clearstatcache(true, $this->logFilePath);
        if (!is_file($this->logFilePath)) {
            return;
        }

        $size = @filesize($this->logFilePath);
        if ($size === false || $size < self::MAX_LOG_BYTES) {
            return;
        }

        for ($i = self::MAX_ARCHIVES; $i >= 1; $i--) {
            $older = $this->logFilePath . '.' . $i;
            if ($i === self::MAX_ARCHIVES && is_file($older)) {
                @unlink($older);
            } elseif (is_file($older)) {
                @rename($older, $this->logFilePath . '.' . ($i + 1));
            }
        }

        @rename($this->logFilePath, $this->logFilePath . '.1');
    }

    private function relativizePath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $pos = strrpos($normalized, '/src/');
        if ($pos !== false) {
            return substr($normalized, $pos + 1);
        }
        $posWs = strrpos($normalized, '/worksheets/');
        if ($posWs !== false) {
            return substr($normalized, $posWs + 1);
        }
        return basename($normalized);
    }

    private function renderFatalResponse(string $detail, bool $showDetail): void
    {
        if (!headers_sent()) {
            http_response_code(500);
        }

        $safeMessage = $showDetail
            ? $detail
            : 'Váratlan szerverhiba történt. A részletek rögzítésre kerültek a naplóban.';

        if ($this->isApiRequest) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok'         => false,
                'error'      => $safeMessage,
                'request_id' => $this->requestId,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $escapedMsg = htmlspecialchars($safeMessage, ENT_QUOTES, 'UTF-8');
        $escapedReq = htmlspecialchars($this->requestId, ENT_QUOTES, 'UTF-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="hu" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rendszerhiba — Matek Generátor</title>
    <style>
        body { margin:0; min-height:100dvh; display:flex; align-items:center; justify-content:center; background:#0b0f19; color:#e2e8f0; font-family:system-ui,-apple-system,sans-serif; padding:1.5rem; }
        .box { max-width:520px; width:100%; background:rgba(30,41,59,0.85); border:1px solid rgba(148,163,184,0.2); border-radius:16px; padding:2rem; box-shadow:0 20px 50px rgba(0,0,0,0.5); }
        h1 { margin:0 0 0.75rem 0; font-size:1.35rem; color:#f87171; }
        p { margin:0 0 1rem 0; line-height:1.55; color:#cbd5e1; }
        code { display:inline-block; background:#0f172a; padding:0.25rem 0.6rem; border-radius:6px; font-size:0.85rem; color:#38bdf8; }
    </style>
</head>
<body>
    <div class="box">
        <h1>Váratlan hiba történt</h1>
        <p>{$escapedMsg}</p>
        <p>Kérés-azonosító: <code>{$escapedReq}</code></p>
    </div>
</body>
</html>
HTML;
    }
}