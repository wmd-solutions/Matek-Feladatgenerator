<?php

declare(strict_types=1);

/**
 * Fájl: src/Security/SecurityManager.php
 * Funkció: Session-alapú CSRF védelem (Strict SameSite, HttpOnly), Argon2id jelszókezelés,
 *          brute-force elleni munkamenet-zárolás (5 hiba után 5 perc tiltás), kliens profil
 *          token és HMAC aláírt aszinkron háttérmunkás token kezelése.
 */

namespace App\Security;

use App\Config\AppConfig;
use App\Logging\DebugLogger;

final class SecurityManager
{
    public const int MAX_FAILED_ADMIN_ATTEMPTS = 5;
    public const int LOCKOUT_SECONDS           = 300; // 5 perc
    public const string CLIENT_COOKIE_NAME     = 'matek_profile_id';

    public function __construct(
        private readonly ?AppConfig $config,
        private readonly DebugLogger $logger,
    ) {
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
            return true;
        }
        $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return $proto === 'https';
    }

    public function startSecureSession(string $basePath = '/'): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $cookiePath = rtrim($basePath, '/') . '/';

        if (!headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            session_name('MATEKSESSID');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => $cookiePath,
                'domain'   => '',
                'secure'   => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }

        @session_start();

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || strlen($_SESSION['csrf_token']) < 32) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    /**
     * Azonnal feloldja a PHP munkamenet-fájl zárolását (hosszú AI API hívások előtt kötelező!).
     */
    public function releaseSessionLock(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function getCsrfToken(): string
    {
        $this->startSecureSession();
        return (string) ($_SESSION['csrf_token'] ?? '');
    }

    public function verifyCsrfToken(?string $providedToken): bool
    {
        $this->startSecureSession();
        $expected = (string) ($_SESSION['csrf_token'] ?? '');
        if ($expected === '' || $providedToken === null || $providedToken === '') {
            return false;
        }
        return hash_equals($expected, trim($providedToken));
    }

    /**
     * Névtelen, tartós kliens-azonosító sütikezelése a mentett feladatlapokhoz és pontokhoz.
     */
    public function getOrCreateClientToken(string $basePath = '/'): string
    {
        $existing = trim((string) ($_COOKIE[self::CLIENT_COOKIE_NAME] ?? ''));
        if (preg_match('/^[a-f0-9]{32}$/', $existing) === 1) {
            return $existing;
        }

        $this->startSecureSession();
        if (isset($_SESSION['client_profile_token']) && preg_match('/^[a-f0-9]{32}$/', (string) $_SESSION['client_profile_token']) === 1) {
            return (string) $_SESSION['client_profile_token'];
        }

        $token = bin2hex(random_bytes(16));
        $_SESSION['client_profile_token'] = $token;

        if (!headers_sent()) {
            setcookie(self::CLIENT_COOKIE_NAME, $token, [
                'expires'  => time() + (365 * 86400),
                'path'     => rtrim($basePath, '/') . '/',
                'domain'   => '',
                'secure'   => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }

        return $token;
    }

    /**
     * Jelszó hash-elése Argon2id-vel (tartalék: PASSWORD_DEFAULT).
     */
    public static function hashPassword(string $plainPassword): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plainPassword, PASSWORD_ARGON2ID);
        }
        return password_hash($plainPassword, PASSWORD_DEFAULT);
    }

    /**
     * Ellenőrzi a destruktív / admin műveletek jogosultságát:
     * POST metódus + X-CSRF-Token + X-Admin-Password + Brute-force védelem (5 hiba -> 5 perc tiltás).
     *
     * @return array{ok: bool, status: int, error?: string, retry_after?: int}
     */
    public function verifyAdminRequest(?string $csrfToken, ?string $adminPassword, ?string $overrideHash = null): array
    {
        $this->startSecureSession();

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'POST') {
            return [
                'ok'     => false,
                'status' => 405,
                'error'  => 'Admin művelet kizárólag POST kéréssel indítható.',
            ];
        }

        if (!$this->verifyCsrfToken($csrfToken)) {
            return [
                'ok'     => false,
                'status' => 403,
                'error'  => 'Érvénytelen vagy lejárt CSRF biztonsági token. Frissítsd az oldalt!',
            ];
        }

        $now = time();
        $authState = is_array($_SESSION['admin_brute_guard'] ?? null)
            ? $_SESSION['admin_brute_guard']
            : ['failures' => 0, 'locked_until' => 0];

        $lockedUntil = (int) ($authState['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            $remaining = $lockedUntil - $now;
            return [
                'ok'          => false,
                'status'      => 429,
                'error'       => "Túl sok hibás jelszó-próbálkozás! Próbáld újra {$remaining} másodperc múlva.",
                'retry_after' => $remaining,
            ];
        }

        $targetHash = $overrideHash ?? ($this->config?->adminPasswordHash ?? '');
        if ($targetHash === '') {
            return [
                'ok'     => false,
                'status' => 500,
                'error'  => 'Nincs beállítva adminisztrátori jelszó a konfigurációban.',
            ];
        }

        $candidate = (string) ($adminPassword ?? '');
        if ($candidate === '' || !password_verify($candidate, $targetHash)) {
            $failures = ((int) ($authState['failures'] ?? 0)) + 1;
            $newLock = 0;

            if ($failures >= self::MAX_FAILED_ADMIN_ATTEMPTS) {
                $newLock = $now + self::LOCKOUT_SECONDS;
                $failures = 0;
                $this->logger->warning('Admin hozzáférés ideiglenesen zárolva brute-force védelem miatt.', [
                    'ip'           => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'locked_until' => $newLock,
                ]);
            } else {
                $this->logger->warning('Sikertelen admin jelszó-ellenőrzés.', [
                    'ip'       => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'failures' => $failures,
                ]);
            }

            $_SESSION['admin_brute_guard'] = [
                'failures'     => $failures,
                'locked_until' => $newLock,
            ];

            if ($newLock > 0) {
                return [
                    'ok'          => false,
                    'status'      => 429,
                    'error'       => '5 sikertelen próbálkozás miatt a művelet 5 percre zárolva lett!',
                    'retry_after' => self::LOCKOUT_SECONDS,
                ];
            }

            $left = self::MAX_FAILED_ADMIN_ATTEMPTS - $failures;
            return [
                'ok'     => false,
                'status' => 401,
                'error'  => "Hibás adminisztrátori jelszó! (Még {$left} próbálkozás maradt a zárolásig.)",
            ];
        }

        // Sikeres hitelesítés -> számláló nullázása
        $_SESSION['admin_brute_guard'] = ['failures' => 0, 'locked_until' => 0];

        return [
            'ok'     => true,
            'status' => 200,
        ];
    }

    /**
     * HMAC-SHA256 munkás-token előállítása az aszinkron AI háttérmunkáshoz.
     */
    public function createWorkerToken(string $jobId): string
    {
        $secret = $this->config?->appSecret ?? 'default_fallback_secret';
        return hash_hmac('sha256', 'ai_worker:' . $jobId, $secret);
    }

    public function verifyWorkerToken(string $jobId, ?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }
        $expected = $this->createWorkerToken($jobId);
        return hash_equals($expected, trim($token));
    }
}