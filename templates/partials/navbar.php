<?php

declare(strict_types=1);

/**
 * Fájl: templates/c/navbar.php
 * Funkció: Felső reszponzív glassmorphism navigációs sáv:
 *          - Márkanév és gyors visszalépés a Küldetésválasztóra
 *          - ProjectStore animált pontgyűjtő jelvény
 *          - Mentett feladatlapok (Előzmények fiók) gomb
 *          - Admin & AI Beállítások modál gomb
 *          - Sötét / Világos téma váltó
 */

/** @var callable(mixed): string $e */
/** @var callable(string): string $url */
/** @var string $appName */
/** @var string $pageTitle */
/** @var bool $isDashboard */
/** @var array{points: int, streaks: int, completed_count: int} $profile */
/** @var bool $installerStillPresent */
?>
<header class="sticky top-0 z-30 glass-panel border-b border-slate-800/80 shadow-lg no-print">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex flex-wrap items-center justify-between gap-3">
        <!-- Bal oldal: Logó + Aktuális cím -->
        <div class="flex items-center gap-3 min-w-0">
            <a href="<?= $e($url('')) ?>" class="flex items-center gap-3 group focus:outline-none">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-cyan-400 to-blue-600 flex items-center justify-center text-slate-950 font-black text-lg shadow-md shadow-cyan-500/20 group-hover:scale-105 transition">
                    <i class="fa-solid fa-calculator"></i>
                </div>
                <div class="truncate">
                    <span class="block text-base sm:text-lg font-extrabold tracking-tight app-heading-text truncate"><?= $e($appName) ?></span>
                    <?php if (!$isDashboard): ?>
                        <span class="block text-xs font-semibold text-cyan-400 truncate"><?= $e($pageTitle) ?></span>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- Jobb oldal: Pontok és vezérlőgombok -->
        <div class="flex items-center gap-2 sm:gap-2.5 ml-auto">
            <?php if (!empty($installerStillPresent)): ?>
                <a href="<?= $e($url('install.php')) ?>" title="Az install.php még létezik — kattints a biztonságos törléshez!"
                   class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/40 text-amber-300 text-xs font-bold transition">
                    <i class="fa-solid fa-triangle-exclamation"></i> Telepítő törlése
                </a>
            <?php endif; ?>

            <!-- ProjectStore Pontgyűjtő Jelvény -->
            <div id="project-store-badge" title="Összegyűjtött küldetéspontjaid"
                 class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-amber-400/15 border border-amber-400/40 text-amber-300 text-sm font-extrabold shadow-sm transition-all duration-300">
                <i class="fa-solid fa-star text-amber-400"></i>
                <span id="store-user-points"><?= (int) ($profile['points'] ?? 0) ?></span>
                <span class="text-[10px] uppercase tracking-wider opacity-80 hidden sm:inline">pont</span>
            </div>

            <!-- Mentett feladatlapok (Végtelen görgetéses fiók) -->
            <button type="button" id="btn-open-history" title="Mentett feladatlapok és előzmények"
                    class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700 text-slate-200 text-xs sm:text-sm font-semibold transition">
                <i class="fa-solid fa-folder-open text-cyan-400"></i>
                <span class="hidden md:inline">Mentett lapok</span>
            </button>

            <?php if (!$isDashboard): ?>
                <a href="<?= $e($url('')) ?>"
                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white text-xs sm:text-sm font-bold shadow-md shadow-cyan-500/20 transition">
                    <i class="fa-solid fa-gamepad"></i>
                    <span class="hidden sm:inline">Küldetések</span>
                </a>
            <?php endif; ?>

            <!-- Admin & AI Konfiguráció gomb -->
            <button type="button" id="btn-open-admin" title="AI Kulcs, Modellek és Rendszernapló"
                    class="w-9 h-9 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700 flex items-center justify-center text-slate-300 hover:text-cyan-300 transition">
                <i class="fa-solid fa-sliders"></i>
            </button>

            <!-- Sötét / Világos téma váltó -->
            <button type="button" id="theme-toggle-btn" title="Sötét / Világos téma váltása"
                    class="w-9 h-9 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700 flex items-center justify-center text-amber-300 transition">
                <i class="fa-solid fa-sun"></i>
            </button>
        </div>
    </div>
</header>