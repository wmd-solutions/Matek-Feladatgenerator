<?php

declare(strict_types=1);

/**
 * Fájl: install.php
 * Funkció: Webes telepítő varázsló (PHP 8.5, Tailwind v3 CDN, glassmorphism sötét mód).
 *          - Rendszerkövetelmény-ellenőrzés
 *          - SQLite (nulla konfiguráció) és MariaDB/MySQL választó + „Kapcsolat tesztelése” gomb
 *          - Kötelező Argon2id adminisztrátori / törlési jelszó beállítása
 *          - Telepítés után jelszóval védett Környezet-reset és `install.php` önmegsemmisítő törlés
 *          - alert() és confirm() szigorúan mellőzve!
 */

use App\Config\AppConfig;
use App\Installer\SetupWizardManager;
use App\Logging\DebugLogger;
use App\Security\SecurityManager;

$projectRoot = __DIR__;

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

$scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php')));
$basePath = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '') ? '/' : '/' . trim($scriptDir, '/');
$appHomeUrl = $basePath === '/' ? '/' : $basePath . '/';

$logger = new DebugLogger($projectRoot);
$wizard = new SetupWizardManager($projectRoot, $logger);
$existingConfig = $wizard->isInstalled() ? AppConfig::fromProjectRoot($projectRoot) : null;
$security = new SecurityManager($existingConfig, $logger);
$security->startSecureSession($basePath);
$csrfToken = $security->getCsrfToken();

// AJAX API hívások kezelése a telepítőn belül
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $rawBody = file_get_contents('php://input');
    $payload = ($rawBody !== false && trim($rawBody) !== '')
        ? (json_decode($rawBody, true) ?: $_POST)
        : $_POST;

    $action = (string) ($payload['action'] ?? '');
    $headerCsrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? null);
    $headerAdminPass = $_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? ($payload['admin_password'] ?? null);

    if ($action === 'test_db') {
        if (!$security->verifyCsrfToken($headerCsrf)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Érvénytelen CSRF token. Frissítsd az oldalt!'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $res = $wizard->testDatabaseConnection($payload);
        http_response_code($res['ok'] ? 200 : 400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'install') {
        if (!$security->verifyCsrfToken($headerCsrf)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Érvénytelen CSRF token. Frissítsd az oldalt!'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $res = $wizard->performInstall($payload);
            http_response_code($res['ok'] ? 200 : 400);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Telepítési hiba: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'reset') {
        $res = $wizard->resetEnvironment($security, $headerCsrf, $headerAdminPass);
        http_response_code($res['status']);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'self_destruct') {
        $res = $wizard->selfDestructInstaller($security, $headerCsrf, $headerAdminPass);
        http_response_code($res['status']);
        echo json_encode(array_merge($res, ['redirect' => $appHomeUrl]), JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Ismeretlen telepítői művelet.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$isInstalled = $wizard->isInstalled();
$reqCheck = $wizard->checkRequirements();
$defaultModelsStr = implode("\n", AppConfig::DEFAULT_GEMINI_MODELS);
$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="hu" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telepítő Varázsló — Matek Küldetés Generátor</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body { min-height: 100dvh; background: radial-gradient(circle at top right, #0f172a 0%, #020617 100%); }
        .glass-panel {
            background: rgba(15, 23, 42, 0.78);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(148, 163, 184, 0.16);
        }
    </style>
</head>
<body class="text-slate-100 antialiased selection:bg-cyan-500 selection:text-slate-950 py-8 px-4">

<!-- Nem-blokkoló Toast konténer -->
<div id="toast-box" class="fixed top-4 right-4 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none"></div>

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Fejléc -->
    <header class="glass-panel rounded-2xl p-6 shadow-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-cyan-400 to-blue-600 flex items-center justify-center text-slate-950 text-xl font-black shadow-lg shadow-cyan-500/20">
                <i class="fa-solid fa-rocket"></i>
            </div>
            <div>
                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white">Matek Küldetés Generátor</h1>
                <p class="text-xs sm:text-sm text-slate-400">PHP 8.5 Keretrendszer- és Build-mentes Telepítő Varázsló</p>
            </div>
        </div>
        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold border <?= $isInstalled ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-amber-500/15 text-amber-300 border-amber-500/30' ?>">
            <i class="fa-solid <?= $isInstalled ? 'fa-circle-check' : 'fa-screwdriver-wrench' ?>"></i>
            <?= $isInstalled ? 'Telepítve (installed.lock aktív)' : 'Telepítésre vár' ?>
        </span>
    </header>

    <?php if ($isInstalled): ?>
        <!-- TELEPÍTÉS UTÁNI VÉDETT KEZELŐFELÜLET -->
        <section class="glass-panel rounded-2xl p-6 sm:p-8 shadow-2xl space-y-6">
            <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/30 flex items-start gap-3">
                <i class="fa-solid fa-shield-halved text-emerald-400 text-xl mt-0.5"></i>
                <div>
                    <h2 class="font-bold text-emerald-300">Az alkalmazás készen áll a használatra!</h2>
                    <p class="text-sm text-slate-300 mt-1">
                        Éles tárhelyen (ispmanager / Apache) biztonsági okokból javasolt törölni az <code class="text-cyan-300">install.php</code> fájlt az alábbi önmegsemmisítő gombbal.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <a href="<?= $e($appHomeUrl) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white font-bold shadow-lg shadow-cyan-500/20 transition">
                    <i class="fa-solid fa-gamepad"></i> Tovább a Küldetésválasztóra
                </a>
            </div>

            <hr class="border-slate-800">

            <div class="space-y-4">
                <h3 class="text-base font-bold text-rose-400 flex items-center gap-2">
                    <i class="fa-solid fa-lock"></i> Adminisztrátori műveletek (Jelszóval védett)
                </h3>
                <div class="max-w-md">
                    <label for="maint_admin_pass" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Adminisztrátori jelszó</label>
                    <input type="password" id="maint_admin_pass" placeholder="Add meg a telepítéskor beállított jelszót..."
                           class="w-full rounded-xl bg-slate-900/90 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400">
                </div>

                <!-- Kétlépcsős megerősítő sáv (confirm() helyett!) -->
                <div id="inline-confirm-bar" class="hidden p-4 rounded-xl bg-rose-950/60 border border-rose-500/40 space-y-3">
                    <p id="inline-confirm-text" class="text-sm font-semibold text-rose-200"></p>
                    <div class="flex gap-3">
                        <button type="button" id="inline-confirm-yes" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition">
                            Igen, végrehajtom
                        </button>
                        <button type="button" id="inline-confirm-no" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition">
                            Mégse
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap gap-3 pt-1">
                    <button type="button" id="btn-self-destruct" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 border border-amber-500/40 text-amber-200 text-sm font-bold transition">
                        <i class="fa-solid fa-fire-burner"></i> install.php önmegsemmisítő törlése
                    </button>
                    <button type="button" id="btn-env-reset" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-rose-500/20 hover:bg-rose-500/30 border border-rose-500/40 text-rose-300 text-sm font-bold transition">
                        <i class="fa-solid fa-rotate-left"></i> Környezet teljes visszaállítása (Reset)
                    </button>
                </div>
            </div>
        </section>
    <?php else: ?>
        <!-- 1. RENDSZERKÖVETELMÉNYEK -->
        <section class="glass-panel rounded-2xl p-6 shadow-xl space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-clipboard-check text-cyan-400"></i> 1. Rendszerkövetelmények ellenőrzése
                </h2>
                <span class="text-xs font-bold px-2.5 py-1 rounded-md <?= $reqCheck['ready'] ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' ?>">
                    <?= $reqCheck['ready'] ? 'Minden kötelező feltétel teljesül' : 'Hiányzó feltétel!' ?>
                </span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php foreach ($reqCheck['items'] as $item): ?>
                    <div class="flex items-start gap-3 p-3 rounded-xl bg-slate-900/60 border <?= $item['ok'] ? 'border-slate-800' : ($item['required'] ? 'border-rose-500/50' : 'border-amber-500/40') ?>">
                        <i class="fa-solid <?= $item['ok'] ? 'fa-circle-check text-emerald-400' : ($item['required'] ? 'fa-circle-xmark text-rose-400' : 'fa-triangle-exclamation text-amber-400') ?> mt-0.5"></i>
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-bold text-slate-200"><?= $e($item['label']) ?></div>
                            <div class="text-[11px] text-slate-400 truncate"><?= $e($item['detail']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 2. KONFIGURÁCIÓS ŰRLAP -->
        <form id="install-form" class="glass-panel rounded-2xl p-6 sm:p-8 shadow-2xl space-y-6">
            <h2 class="text-lg font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-database text-cyan-400"></i> 2. Adatbázis és Alkalmazás Beállítások
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Alkalmazás neve</label>
                    <input type="text" name="app_name" value="Matek Küldetés Generátor" required
                           class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white focus:border-cyan-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Adatbázis motor</label>
                    <select name="db_driver" id="db_driver"
                            class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white focus:border-cyan-400">
                        <option value="sqlite" selected>SQLite 3 (Nulla-konfigurációs, ajánlott)</option>
                        <option value="mysql">MariaDB / MySQL (ispmanager adatbázis)</option>
                    </select>
                </div>
            </div>

            <!-- SQLite mező -->
            <div id="sqlite-fields" class="p-4 rounded-xl bg-slate-900/50 border border-slate-800 space-y-2">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300">SQLite adatbázis fájl útvonala</label>
                <input type="text" name="sqlite_path" value="storage/database/app.sqlite"
                       class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-sm text-cyan-300 font-mono">
                <p class="text-xs text-slate-400">A fájl automatikusan létrejön WAL módban és közvetlen HTTP elérés ellen védett.</p>
            </div>

            <!-- MySQL mezők -->
            <div id="mysql-fields" class="hidden p-4 rounded-xl bg-slate-900/50 border border-slate-800 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1">MySQL Host</label>
                    <input type="text" name="mysql_host" value="127.0.0.1" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1">Port</label>
                    <input type="number" name="mysql_port" value="3306" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1">Adatbázis neve</label>
                    <input type="text" name="mysql_database" placeholder="pl. matek_db" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1">Felhasználónév</label>
                    <input type="text" name="mysql_username" placeholder="pl. matek_user" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1">Adatbázis jelszó</label>
                    <input type="password" name="mysql_password" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button type="button" id="btn-test-db" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-600 text-cyan-300 text-xs font-bold transition">
                    <i class="fa-solid fa-plug-circle-check"></i> Kapcsolat tesztelése
                </button>
                <span id="db-test-status" class="text-xs text-slate-400"></span>
            </div>

            <hr class="border-slate-800">

            <!-- 3. BIZTONSÁG ÉS GEMINI AI -->
            <h2 class="text-lg font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-key text-amber-400"></i> 3. Admin Jelszó és Gemini AI (Opcionális)
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Adminisztrátori / törlési jelszó (min. 8 kar.) *</label>
                    <input type="password" name="admin_password" minlength="8" required
                           class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white focus:border-cyan-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Admin jelszó megerősítése *</label>
                    <input type="password" name="admin_password_confirm" minlength="8" required
                           class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white focus:border-cyan-400">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Google Gemini API Kulcs (később is megadható)</label>
                    <input type="password" name="gemini_api_key" placeholder="AIzaSy..."
                           class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">AI hívás limit (mp)</label>
                    <input type="number" name="gemini_timeout" value="15" min="8" max="18"
                           class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-sm text-white">
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">AI Modellek prioritási listája (soronként egy)</label>
                    <textarea name="gemini_models" rows="4"
                              class="w-full rounded-xl bg-slate-900/80 border border-slate-700 px-3.5 py-2 text-xs text-slate-200 font-mono"><?= $e($defaultModelsStr) ?></textarea>
                </div>
            </div>

            <div class="pt-2 flex justify-end">
                <button type="submit" id="btn-install-submit" <?= !$reqCheck['ready'] ? 'disabled' : '' ?>
                        class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 disabled:opacity-40 text-white font-extrabold shadow-xl shadow-cyan-500/20 transition">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Rendszer Telepítése Most
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
(() => {
    const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    const HOME_URL = <?= json_encode($appHomeUrl) ?>;

    function showToast(message, type = 'info') {
        const box = document.getElementById('toast-box');
        const colors = {
            success: 'bg-emerald-950/95 border-emerald-500/50 text-emerald-200',
            error: 'bg-rose-950/95 border-rose-500/50 text-rose-200',
            info: 'bg-slate-900/95 border-cyan-500/50 text-cyan-200'
        };
        const el = document.createElement('div');
        el.className = `pointer-events-auto p-3.5 rounded-xl border shadow-xl text-xs font-semibold flex items-start gap-2.5 transition ${colors[type] || colors.info}`;
        el.innerHTML = `<i class="fa-solid ${type === 'success' ? 'fa-circle-check' : (type === 'error' ? 'fa-triangle-exclamation' : 'fa-circle-info')} mt-0.5"></i><span></span>`;
        el.querySelector('span').textContent = message;
        box.appendChild(el);
        setTimeout(() => el.remove(), 5000);
    }

    async function postAction(data, extraHeaders = {}) {
        const res = await fetch(window.location.href, {
            method: 'POST',
            headers: Object.assign({
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            }, extraHeaders),
            body: JSON.stringify(data)
        });
        const json = await res.json();
        return { status: res.status, json };
    }

    // Adatbázis típus váltó
    const driverSel = document.getElementById('db_driver');
    if (driverSel) {
        driverSel.addEventListener('change', () => {
            const isMysql = driverSel.value === 'mysql';
            document.getElementById('sqlite-fields').classList.toggle('hidden', isMysql);
            document.getElementById('mysql-fields').classList.toggle('hidden', !isMysql);
        });
    }

    // Kapcsolat tesztelése
    const testBtn = document.getElementById('btn-test-db');
    if (testBtn) {
        testBtn.addEventListener('click', async () => {
            const form = document.getElementById('install-form');
            const fd = Object.fromEntries(new FormData(form).entries());
            fd.action = 'test_db';
            const statusSpan = document.getElementById('db-test-status');
            statusSpan.textContent = 'Kapcsolódás tesztelése...';
            statusSpan.className = 'text-xs text-cyan-300';

            try {
                const { json } = await postAction(fd);
                statusSpan.textContent = json.message;
                statusSpan.className = json.ok ? 'text-xs font-bold text-emerald-400' : 'text-xs font-bold text-rose-400';
                showToast(json.message, json.ok ? 'success' : 'error');
            } catch (err) {
                showToast('Hálózati hiba a kapcsolat tesztelésekor.', 'error');
            }
        });
    }

    // Telepítés űrlap beküldése
    const installForm = document.getElementById('install-form');
    if (installForm) {
        installForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('btn-install-submit');
            submitBtn.disabled = true;
            const fd = Object.fromEntries(new FormData(installForm).entries());
            fd.action = 'install';

            try {
                const { json } = await postAction(fd);
                if (json.ok) {
                    showToast(json.message, 'success');
                    setTimeout(() => window.location.reload(), 1000);
                } else {
                    showToast(json.message || 'Sikertelen telepítés.', 'error');
                    submitBtn.disabled = false;
                }
            } catch (err) {
                showToast('Váratlan hiba a telepítés során.', 'error');
                submitBtn.disabled = false;
            }
        });
    }

    // Telepítés utáni védett gombok (inline megerősítő sávval, confirm() nélkül!)
    let pendingAdminAction = null;
    const confirmBar = document.getElementById('inline-confirm-bar');
    const confirmText = document.getElementById('inline-confirm-text');

    function askInlineConfirm(text, actionName) {
        const pass = document.getElementById('maint_admin_pass')?.value || '';
        if (!pass) {
            showToast('Először írd be az adminisztrátori jelszót!', 'error');
            return;
        }
        pendingAdminAction = actionName;
        confirmText.textContent = text;
        confirmBar.classList.remove('hidden');
    }

    document.getElementById('btn-self-destruct')?.addEventListener('click', () => {
        askInlineConfirm('Biztosan véglegesen törlöd az install.php fájlt a szerverről?', 'self_destruct');
    });

    document.getElementById('btn-env-reset')?.addEventListener('click', () => {
        askInlineConfirm('FIGYELEM: Biztosan törlöd a konfigurációt és alaphelyzetbe állítod az adatbázist?', 'reset');
    });

    document.getElementById('inline-confirm-no')?.addEventListener('click', () => {
        confirmBar.classList.add('hidden');
        pendingAdminAction = null;
    });

    document.getElementById('inline-confirm-yes')?.addEventListener('click', async () => {
        if (!pendingAdminAction) return;
        const pass = document.getElementById('maint_admin_pass')?.value || '';
        confirmBar.classList.add('hidden');

        try {
            const { json } = await postAction({ action: pendingAdminAction }, { 'X-Admin-Password': pass });
            if (json.ok) {
                showToast(json.message, 'success');
                setTimeout(() => {
                    window.location.href = json.redirect || window.location.href;
                }, 1100);
            } else {
                showToast(json.message || 'Sikertelen művelet.', 'error');
            }
        } catch (err) {
            showToast('Hiba történt a művelet végrehajtása közben.', 'error');
        }
    });
})();
</script>
</body>
</html>