<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: templates/partials/dashboard.php
 * Funkció: Automatikusan felderített küldetésválasztó kezdőképernyő:
 *          - Böngésző-autofill ellen védett, ékezet-független azonnali keresőmező
 *          - A `worksheets/` mappából dinamikusan felépülő kategóriák és játékkártyák
 * =============================================================================
 */

use App\Worksheet\WorksheetInterface;

/** @var callable(mixed): string $e */
/** @var callable(string): string $url */
/** @var array<string, list<WorksheetInterface>> $groupedWorksheets */

$totalCount = 0;
foreach ($groupedWorksheets as $items) {
    $totalCount += count($items);
}
?>
<div class="space-y-8 pb-8">
    <!-- Hero fejléc és ékezet-független keresősáv -->
    <section class="glass-panel rounded-2xl p-6 sm:p-8 shadow-xl relative overflow-hidden">
        <div class="absolute -top-24 -right-24 w-64 h-64 rounded-full bg-cyan-500/10 blur-3xl pointer-events-none"></div>
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-1.5">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-cyan-500/15 border border-cyan-500/30 text-cyan-300 text-xs font-bold uppercase tracking-wider">
                    <i class="fa-solid fa-rocket"></i> <?= $totalCount ?> aktív küldetésmodul
                </div>
                <h1 class="text-2xl sm:text-3xl font-black tracking-tight app-heading-text">
                    Válassz Matematikai Küldetést!
                </h1>
                <p class="text-sm app-muted-text max-w-2xl">
                    Interaktív képernyős gyakorlás azonnali ellenőrzéssel, pontgyűjtéssel és egykattintásos A4-es munkalap nyomtatással.
                </p>
            </div>

            <!-- Böngésző automatikus kitöltés (autofill) ellen védett keresőmező -->
            <div class="w-full lg:w-80">
                <div class="relative" role="search">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm pointer-events-none"></i>
                    <input type="search"
                           id="mission-search-input"
                           name="mission_filter_q"
                           value=""
                           readonly
                           autocomplete="off"
                           autocorrect="off"
                           autocapitalize="off"
                           spellcheck="false"
                           aria-label="Küldetés keresése"
                           data-lpignore="true"
                           data-1p-ignore="true"
                           data-bwignore="true"
                           data-form-type="other"
                           placeholder="Keresés (pl. óra, labirintus, zrínyi...)"
                           class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-slate-900/80 border border-slate-700 text-sm text-white placeholder-slate-400 cursor-text focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
                </div>
            </div>
        </div>

        <!-- Dinamikus kategória gyorsgombok -->
        <div class="relative z-10 flex flex-wrap gap-2 mt-5 pt-4 border-t border-slate-800/70" id="category-filter-pills">
            <button type="button" data-category="all"
                    class="cat-pill active px-3.5 py-1.5 rounded-lg text-xs font-bold bg-cyan-500 text-slate-950 transition">
                Összes (<?= $totalCount ?>)
            </button>
            <?php foreach ($groupedWorksheets as $catName => $catItems): ?>
                <button type="button" data-category="<?= $e($catName) ?>"
                        class="cat-pill px-3.5 py-1.5 rounded-lg text-xs font-bold bg-slate-800/80 hover:bg-slate-700 text-slate-300 border border-slate-700 transition">
                    <?= $e($catName) ?> (<?= count($catItems) ?>)
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Nincs találat visszajelző -->
    <div id="mission-empty-state" class="hidden glass-panel rounded-2xl p-10 text-center space-y-2">
        <i class="fa-solid fa-compass text-3xl text-cyan-400"></i>
        <h3 class="text-lg font-bold app-heading-text">Nincs a keresésnek megfelelő küldetés</h3>
        <p class="text-sm app-muted-text">Próbálj más kulcsszót írni, vagy kapcsold vissza az „Összes” kategóriát!</p>
    </div>

    <!-- Automatikusan felderített kategóriák és feladat-kártyák -->
    <?php foreach ($groupedWorksheets as $categoryName => $worksheets): ?>
        <section class="mission-category-section space-y-4" data-category-section="<?= $e($categoryName) ?>">
            <div class="flex items-center gap-3 border-b border-slate-800 pb-2.5">
                <h2 class="text-lg sm:text-xl font-extrabold tracking-tight app-heading-text">
                    <?= $e($categoryName) ?>
                </h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-800 text-cyan-300 border border-slate-700">
                    <?= count($worksheets) ?>
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($worksheets as $ws): ?>
                    <?php
                    $wsId = $ws->id();
                    $searchBlob = $ws->title() . ' ' . $ws->category() . ' ' . $ws->badge() . ' ' . $ws->description();
                    ?>
                    <a href="<?= $e($url('?tipus=' . rawurlencode($wsId))) ?>"
                       data-mission-card
                       data-category="<?= $e($categoryName) ?>"
                       data-search="<?= $e($searchBlob) ?>"
                       class="game-card group rounded-2xl flex flex-col justify-between overflow-hidden focus:outline-none focus:ring-2 focus:ring-cyan-400">
                        <!-- Kártya fejléc -->
                        <div class="game-card-header px-5 py-3.5 flex items-center justify-between gap-2">
                            <h3 class="font-bold text-base truncate flex items-center gap-2.5">
                                <i class="<?= $e($ws->icon()) ?> text-cyan-400 group-hover:scale-110 transition-transform"></i>
                                <span class="truncate"><?= $e($ws->title()) ?></span>
                            </h3>
                            <?php if ($ws->isAsyncAi()): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-fuchsia-500/20 text-fuchsia-300 border border-fuchsia-500/40">AI</span>
                            <?php endif; ?>
                        </div>

                        <!-- Miniatűr előnézet -->
                        <div class="game-card-body px-4 py-7 flex-1 flex items-center justify-center">
                            <?= $ws->miniPreviewHtml() ?>
                        </div>

                        <!-- Kártya lábléc -->
                        <div class="game-card-footer px-5 py-3 flex items-center justify-between">
                            <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold bg-slate-900/70 text-slate-300 border border-slate-700/80">
                                <?= $e($ws->badge()) ?>
                            </span>
                            <span class="play-btn text-xs sm:text-sm inline-flex items-center gap-1.5">
                                INDÍTÁS <i class="fa-solid fa-play text-[11px] group-hover:translate-x-0.5 transition-transform"></i>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>