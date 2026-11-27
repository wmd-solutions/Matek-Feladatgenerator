<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: templates/partials/worksheet_view.php
 * Funkció: Konkrét feladatlap megjelenítő felület:
 *          - Dinamikus beállító űrlap (Számkör, Oldalszám, egyedi szűrők, Nehezített/Szuper könnyű kapcsolók)
 *          - Generálás gomb és Aszinkron AI háttérmunkás élő folyamatjelző sáv (Megszakítás gombbal)
 *          - Tippelgetés („totózás”) elleni 3-pajzsos Ellenőrzés vezérlő, Megoldások, Mentés és Nyomtatás
 *          - Radar / Iránytű / Hiányzó / Lezárt visszajelző sávok és A4-es feladatoldalak
 * =============================================================================
 */

use App\Database\DatabaseManager;
use App\Worksheet\WorksheetContext;
use App\Worksheet\WorksheetInterface;

/** @var callable(mixed): string $e */
/** @var callable(string): string $url */
/** @var WorksheetInterface $worksheet */
/** @var WorksheetContext $ctx */
/** @var string $filtersHtml */
/** @var list<string> $pagesHtml */
/** @var string $pageSubtitle */

$wsId = $worksheet->id();
$isAsyncAi = $worksheet->isAsyncAi();
$supportsHard = $worksheet->supportsHard();
$supportsEasy = $worksheet->supportsSuperEasy();
$initialInstanceId = DatabaseManager::generateId();
?>
<div class="space-y-6">

    <!-- BEÁLLÍTÁSOK ÉS ESZKÖZTÁR KÁRTYA (Nyomtatásban elrejtve) -->
    <section class="glass-panel rounded-2xl p-5 sm:p-6 shadow-xl no-print">
        <form id="worksheet-settings-form"
              action="<?= $e($url('?tipus=' . rawurlencode($wsId))) ?>"
              method="POST"
              data-worksheet-id="<?= $e($wsId) ?>"
              data-async-ai="<?= $isAsyncAi ? '1' : '0' ?>"
              class="space-y-5">

            <input type="hidden" name="worksheet_id" value="<?= $e($wsId) ?>">

            <div class="grid grid-cols-12 gap-4 items-end">
                <?php if ($worksheet->usesNumberRange()): ?>
                    <!-- 1. Közös: Számkör -->
                    <div class="col-span-6 sm:col-span-4 lg:col-span-2">
                        <label for="f_szamkor" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">
                            <i class="fa-solid fa-hashtag text-cyan-400 mr-1"></i>Számkör
                        </label>
                        <input type="number" id="f_szamkor" name="szamkor" value="<?= $ctx->szamkor ?>" min="10" max="100000"
                               class="w-full rounded-xl bg-slate-900/70 border border-slate-700/80 px-3 py-2 text-sm text-white focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
                    </div>
                <?php endif; ?>

                <!-- 2. Közös: Oldalak száma -->
                <div class="col-span-6 sm:col-span-4 lg:col-span-2">
                    <label for="f_oldalak" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">
                        <i class="fa-solid fa-file-lines text-cyan-400 mr-1"></i>Oldalak
                    </label>
                    <input type="number" id="f_oldalak" name="oldalak" value="<?= $ctx->oldalak ?>" min="1" max="<?= $isAsyncAi ? 10 : 20 ?>"
                           class="w-full rounded-xl bg-slate-900/70 border border-slate-700/80 px-3 py-2 text-sm text-white focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
                </div>

                <!-- 3. Drop-in modul egyedi szűrőmezői -->
                <?= $filtersHtml ?>

                <!-- 4. Nehézségi szint kapcsolók -->
                <?php if ($supportsHard || $supportsEasy): ?>
                    <div class="col-span-12 lg:col-span-4 grid grid-cols-2 gap-2.5">
                        <div>
                            <span class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Nehézségi szint</span>
                            <label class="mode-toggle-label flex items-center justify-center gap-1.5 w-full px-3 py-2 rounded-xl border text-xs sm:text-sm font-bold cursor-pointer select-none transition <?= !$supportsHard ? 'opacity-35 pointer-events-none border-slate-800 text-slate-500' : 'border-amber-500/50 text-amber-300 hover:bg-amber-500/15' ?>">
                                <input type="checkbox" id="f_nehezebb" name="nehezebb" value="1" class="sr-only mode-toggle-checkbox"
                                       <?= $ctx->nehezebb ? 'checked' : '' ?> <?= !$supportsHard ? 'disabled' : '' ?>>
                                <i class="fa-solid fa-fire-flame-curved"></i>
                                <span class="truncate"><?= $e($worksheet->hardLabel()) ?></span>
                            </label>
                        </div>
                        <div>
                            <span class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Könnyítés</span>
                            <label class="mode-toggle-label flex items-center justify-center gap-1.5 w-full px-3 py-2 rounded-xl border text-xs sm:text-sm font-bold cursor-pointer select-none transition <?= !$supportsEasy ? 'opacity-35 pointer-events-none border-slate-800 text-slate-500' : 'border-emerald-500/50 text-emerald-300 hover:bg-emerald-500/15' ?>">
                                <input type="checkbox" id="f_szuper_konnyu" name="szuper_konnyu" value="1" class="sr-only mode-toggle-checkbox"
                                       <?= $ctx->szuperKonnyu ? 'checked' : '' ?> <?= !$supportsEasy ? 'disabled' : '' ?>>
                                <i class="fa-solid fa-feather"></i>
                                <span class="truncate">Szuper könnyű</span>
                            </label>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- 5. Generálás gomb -->
                <div class="col-span-12 sm:col-span-6 lg:col-span-2 lg:ml-auto">
                    <button type="submit" id="generate-button"
                            class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white font-extrabold text-sm shadow-lg shadow-cyan-500/20 transition">
                        <i class="fa-solid fa-arrows-rotate"></i>
                        <span>Generálás</span>
                    </button>
                </div>
            </div>

            <!-- ASZINKRON AI HÁTTÉRMUNKÁS ÁLLAPOTSÁV (Cloudflare 500/524 mentes visszajelző) -->
            <div id="ai-async-progress-panel" class="hidden p-4 rounded-xl bg-slate-900/90 border border-cyan-500/40 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-robot text-cyan-400 animate-bounce"></i>
                        <span id="ai-progress-message" class="text-xs sm:text-sm font-bold text-cyan-200">AI háttérmunkás indítása...</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span id="ai-progress-model" class="px-2.5 py-0.5 rounded-full text-[11px] font-mono bg-slate-800 text-slate-300 border border-slate-700">Gemini</span>
                        <button type="button" id="ai-cancel-job-btn" class="px-3 py-1 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 border border-rose-500/40 text-rose-300 text-xs font-bold transition">
                            <i class="fa-solid fa-stop mr-1"></i>Megszakítás
                        </button>
                    </div>
                </div>
                <div class="w-full h-2.5 rounded-full bg-slate-800 overflow-hidden">
                    <div id="ai-progress-bar" class="h-full bg-gradient-to-r from-cyan-400 via-blue-500 to-fuchsia-500 transition-all duration-500" style="width: 5%;"></div>
                </div>
            </div>

            <hr class="border-slate-800/80">

            <!-- ALSÓ ESZKÖZTÁR: ELLENŐRZÉS (PAJZZSAL), MEGOLDÁSOK, MENTÉS ÉS NYOMTATÁS -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5" id="evaluation-buttons-wrap">
                    <?php if ($worksheet->showsCheckButtons()): ?>
                        <button type="button" id="check-button"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 disabled:opacity-50 disabled:cursor-not-allowed border border-cyan-500/40 text-cyan-300 text-xs sm:text-sm font-bold transition">
                            <i class="fa-solid fa-check-double"></i> <span>Ellenőrzés</span>
                        </button>

                        <!-- Totózás elleni Küldetéspajzs kijelző -->
                        <div id="shield-status-pill"
                             title="Totózás elleni védelem: 3 ellenőrzési pajzsod van munkalaponként. 1. próba: +10p (Radar mód — csak a hibák számát jelzi), 2. próba: +6p (Iránytű mód — helyesek zárolása és hibás tippek kizárása), 3. próba: +3p (Utolsó esély)."
                             class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-900/80 border border-slate-700/80 text-xs font-bold select-none">
                            <span id="shield-icons" class="inline-flex items-center gap-1 text-cyan-400">
                                <i class="fa-solid fa-shield-halved"></i>
                                <i class="fa-solid fa-shield-halved"></i>
                                <i class="fa-solid fa-shield-halved"></i>
                            </span>
                            <span class="h-3.5 w-px bg-slate-700"></span>
                            <span id="shield-points-label" class="text-amber-300 font-extrabold">Max +10p</span>
                        </div>

                        <button type="button" id="reveal-button"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 text-xs sm:text-sm font-bold transition">
                            <i class="fa-solid fa-eye"></i> Megoldások
                        </button>
                    <?php endif; ?>

                    <button type="button" id="save-worksheet-button"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-500/15 hover:bg-indigo-500/25 border border-indigo-500/40 text-indigo-300 text-xs sm:text-sm font-bold transition">
                        <i class="fa-solid fa-bookmark"></i> Mentés későbbre
                    </button>
                </div>

                <!-- Nyomtatás vezérlő -->
                <div class="flex items-center gap-2 p-1.5 rounded-xl bg-slate-900/70 border border-slate-700/80">
                    <select id="print-style" aria-label="Nyomtatási stílus"
                            class="rounded-lg bg-slate-800 border-0 py-1.5 pl-3 pr-7 text-xs font-semibold text-slate-200 focus:ring-1 focus:ring-cyan-400">
                        <option value="tiszta" selected>Tiszta A4</option>
                        <option value="kiemelt">Kiemelt színes</option>
                    </select>
                    <button type="button" id="print-button"
                            class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs sm:text-sm font-bold shadow transition">
                        <i class="fa-solid fa-print"></i> Nyomtatás
                    </button>
                </div>
            </div>
        </form>
    </section>

    <!-- KIÉRTÉKELÉSI VISSZAJELZŐ SÁVOK (Nyomtatásban rejtve) -->
    <div id="feedback-banners" class="space-y-3 no-print">
        <!-- Hiányos kitöltés figyelmeztető (nem von le pajzsot!) -->
        <div id="incomplete-alert" class="hidden p-4 rounded-2xl bg-amber-500/15 border border-amber-500/40 text-amber-200 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-clipboard-question text-2xl text-amber-400 shrink-0"></i>
            <div>
                <h4 class="font-extrabold text-base text-amber-300">Még nincs minden feladat kitöltve!</h4>
                <p class="text-xs sm:text-sm">Először válaszolj a sárgával jelölt <strong id="incomplete-count" class="underline">0</strong> hiányzó feladatra — addig nem vonunk le ellenőrzési pajzsot!</p>
            </div>
        </div>

        <!-- 1. próba: Radar mód (nem árulja el egyenként a hibákat totózáshoz) -->
        <div id="radar-alert" class="hidden p-4 rounded-2xl bg-indigo-500/15 border border-indigo-400/40 text-indigo-100 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-satellite-dish text-2xl text-cyan-400 shrink-0"></i>
            <div>
                <h4 class="font-extrabold text-base text-cyan-300">1. Ellenőrzés (Radar mód) — Gondold át újra!</h4>
                <p class="text-xs sm:text-sm">
                    Összesen <strong id="radar-error-count" class="underline text-amber-300">0</strong> hibás választ érzékelt a radar, de elsőre még nem áruljuk el, melyik az!
                    Számolj utána figyelmesen — még <strong>2 pajzsod</strong> maradt (<strong>+6 pontért</strong>).
                </p>
            </div>
        </div>

        <!-- Sikeres teljesítés -->
        <div id="success-alert" class="hidden p-4 rounded-2xl bg-emerald-500/15 border border-emerald-500/40 text-emerald-200 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-face-laugh-beam text-2xl text-emerald-400 shrink-0"></i>
            <div>
                <h4 id="success-alert-title" class="font-extrabold text-base text-emerald-300">Gratulálok! Hibátlan megoldás!</h4>
                <p id="success-alert-detail" class="text-xs sm:text-sm">Minden feladat helyes — a küldetéspontjaid jóváírásra kerültek!</p>
            </div>
        </div>

        <!-- 2. próba: Iránytű mód (helyesek zárolva, hibás tippek kizárva, 1 utolsó esély) -->
        <div id="error-alert" class="hidden p-4 rounded-2xl bg-rose-500/15 border border-rose-500/40 text-rose-200 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-compass text-2xl text-rose-400 shrink-0"></i>
            <div>
                <h4 class="font-extrabold text-base text-rose-300">2. Ellenőrzés (Iránytű mód) — Utolsó javítási lehetőség!</h4>
                <p class="text-xs sm:text-sm">
                    A jó válaszokat <strong class="text-emerald-300">zölddel lezártuk</strong>, a fennmaradó <strong id="error-count" class="underline">0</strong> hibás elemet pedig megjelöltük.
                    Már csak <strong>1 pajzsod</strong> maradt (<strong>+3 pontért</strong>)!
                </p>
            </div>
        </div>

        <!-- 3. próba után: Pajzsok elfogytak, munkalap lezárva -->
        <div id="exhausted-alert" class="hidden p-4 rounded-2xl bg-slate-900/90 border border-rose-500/50 text-slate-200 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-lock text-2xl text-rose-400 shrink-0"></i>
            <div>
                <h4 class="font-extrabold text-base text-rose-300">Elfogyott a 3 ellenőrzési pajzs — Munkalap lezárva!</h4>
                <p class="text-xs sm:text-sm">
                    Még <strong id="exhausted-error-count" class="underline text-rose-300">0</strong> hiba maradt, így ezen a lapon már nem szerezhető pont (0p).
                    Nézd meg a <strong>Megoldások</strong> gombbal a helyes válaszokat, vagy kattints a <strong>Generálás</strong> gombra egy új küldetésért!
                </p>
            </div>
        </div>

        <!-- Puskázás jelző -->
        <div id="cheat-alert" class="hidden p-4 rounded-2xl bg-amber-500/15 border border-amber-500/40 text-amber-200 flex items-center gap-3 shadow-lg">
            <i class="fa-solid fa-face-grin-wink text-2xl text-amber-400 shrink-0"></i>
            <div>
                <h4 class="font-extrabold text-base text-amber-300">Puskázás észlelve :)</h4>
                <p id="cheat-alert-detail" class="text-xs sm:text-sm"></p>
            </div>
        </div>
    </div>

    <!-- GENERÁLT FELADATLAP OLDALAK KONTÉNERE -->
    <div id="worksheet-pages-container"
         data-instance-id="<?= $e($initialInstanceId) ?>"
         data-worksheet-title="<?= $e($worksheet->title()) ?>"
         data-worksheet-subtitle="<?= $e($pageSubtitle) ?>"
         class="space-y-8">
        <?php if ($pagesHtml === []): ?>
            <div class="glass-panel rounded-2xl p-10 text-center space-y-3 no-print">
                <i class="fa-solid fa-wand-magic-sparkles text-3xl text-cyan-400"></i>
                <h3 class="text-lg font-bold app-heading-text">Készen áll a küldetés!</h3>
                <p class="text-sm app-muted-text">Állítsd be fent a paramétereket, majd kattints a <strong>Generálás</strong> gombra a feladatlap elkészítéséhez!</p>
            </div>
        <?php else: ?>
            <?php $totalPages = count($pagesHtml); ?>
            <?php foreach ($pagesHtml as $idx => $pageContent): ?>
                <article class="worksheet glass-worksheet-card page-break rounded-2xl p-5 sm:p-8 shadow-xl">
                    <h2 class="worksheet-main-title text-center text-xl sm:text-2xl font-extrabold mb-6">
                        <?= $e($worksheet->title()) ?>
                        <?php if ($pageSubtitle !== ''): ?>
                            <small class="text-sm font-normal opacity-75 ml-1">(<?= $e($pageSubtitle) ?>)</small>
                        <?php endif; ?>
                        <?php if ($totalPages > 1): ?>
                            <span class="block text-xs font-semibold opacity-60 mt-1">(<?= $idx + 1 ?>. oldal)</span>
                        <?php endif; ?>
                    </h2>
                    <?= $pageContent ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>