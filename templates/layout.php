<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: templates/layout.php
 * Funkció: Fő HTML5 keretsablon:
 *          - FOUC-mentes téma-inicializálás (alapértelmezett: sötét glassmorphism mód)
 *          - Tailwind CSS v3 CDN (szigorúan v3 osztályokkal) + Font Awesome 6 CDN + Konva.js CDN
 *          - Dinamikus, filemtime-verziózott ES Modul `<script type="importmap">`
 *          - Nyomtatási A4 oldaltájolás (`portrait` / `landscape`) dinamikus injektálása
 * =============================================================================
 */

/** @var callable(mixed): string $e */
/** @var callable(string): string $url */
/** @var callable(string): string $asset */
/** @var callable(string, array<string, mixed>=): string $partial */
/** @var string $importMap */
/** @var string $basePath */
/** @var string $appName */
/** @var string $pageTitle */
/** @var string $content */
/** @var bool $isDashboard */
/** @var string $csrfToken */
/** @var array{points: int, streaks: int, completed_count: int} $profile */
/** @var list<array<string, mixed>> $worksheetsMeta */
/** @var string $printOrientation */

$orientation = ($printOrientation ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
$clientConfig = [
    'basePath'         => $basePath,
    'csrfToken'        => $csrfToken,
    'isDashboard'      => $isDashboard,
    'profile'          => $profile,
    'printOrientation' => $orientation,
    'worksheets'       => $worksheetsMeta ?? [],
];
?>
<!DOCTYPE html>
<html lang="hu" class="dark" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= $e($csrfToken) ?>">
    <title><?= $e($pageTitle) ?> — <?= $e($appName) ?></title>

    <!-- FOUC-mentes sötét/világos téma betöltése -->
    <script>
        (() => {
            const saved = localStorage.getItem('matek_theme') || 'dark';
            const root = document.documentElement;
            if (saved === 'light') {
                root.classList.remove('dark');
                root.setAttribute('data-theme', 'light');
            } else {
                root.classList.add('dark');
                root.setAttribute('data-theme', 'dark');
            }
        })();
    </script>

    <!-- Tailwind CSS v3 CDN -->
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
                        mono: ['JetBrains Mono', 'Consolas', 'Courier New', 'monospace']
                    }
                }
            }
        };
    </script>

    <!-- Font Awesome 6 CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Konva.js 2D rajzvászon motor (óvodás szabadkézi halmazképzőhöz) -->
    <script src="https://cdn.jsdelivr.net/npm/konva@9.3.14/konva.min.js" defer></script>

    <!-- Alkalmazás stíluslap (filemtime cache-busting verziózással) -->
    <link rel="stylesheet" href="<?= $e($asset('assets/css/app.css')) ?>">

    <!-- Dinamikus A4 nyomtatási tájolás -->
    <style id="dynamic-page-print">
        @media print {
            @page { size: A4 <?= $e($orientation) ?>; margin: 1cm; }
        }
    </style>

    <!-- Szerveroldali konfiguráció átadása az ES moduloknak -->
    <script>
        window.__APP_CONFIG__ = <?= json_encode($clientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>

    <!-- Dinamikus ES Modul Importmap (?v=filemtime cache-bustinggal) -->
    <?= $importMap . "\n" ?>
</head>
<body class="min-h-[100dvh] flex flex-col antialiased selection:bg-cyan-500 selection:text-slate-950 transition-colors duration-300">

    <!-- Nem-blokkoló Toast értesítési sáv -->
    <div id="toast-container" class="fixed top-4 right-4 z-50 flex flex-col gap-2.5 w-full max-w-sm pointer-events-none px-4 sm:px-0 no-print"></div>

    <!-- Felső Navigációs Sáv -->
    <?= $partial('navbar') ?>

    <!-- Fő tartalom -->
    <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <?= $content ?>
    </main>

    <!-- Lábléc (Nyomtatásban rejtve, verziószivárgás nélkül) -->
    <footer class="mt-auto py-5 border-t border-slate-800/60 text-center text-xs text-slate-400 no-print">
        <div class="max-w-7xl mx-auto px-4 flex items-center justify-center">
            <span><i class="fa-solid fa-cubes text-cyan-400 mr-1.5"></i><?= $e($appName) ?></span>
        </div>
    </footer>

    <!-- Modálok és Előzmény fiók -->
    <?= $partial('modals') ?>

    <!-- Natív ES Modul belépési pont (filemtime cache-busting verziózással) -->
    <script type="module" src="<?= $e($asset('assets/js/app.js')) ?>"></script>
</body>
</html>