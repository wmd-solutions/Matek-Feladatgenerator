<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/szamolokez.php
 * Funkció: Drop-in óvodás kézjel-számoló, mentális rotációs minta-kereső és
 *          Konva.js alapú halmazképző feladatlap.
 *          - Sugaras, szétnyitott anatómiai SVG kézfej (1–10 ujjig) + dominó segéd
 *          - Garantáltan megjelenő, színezhető (`currentColor`) beépített SVG + FA6 ikonok
 *          - Dinamikus A4 lapkitöltés (2–12 sor / lap), egy sorban maradó 10 ikonnal
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'szamolokez';
    }

    public function title(): string
    {
        return 'Kézjelek & Számolás (Óvoda)';
    }

    public function category(): string
    {
        return 'Óvodás Feladatok';
    }

    public function order(): int
    {
        return 10;
    }

    public function icon(): string
    {
        return 'fa-solid fa-hand-sparkles';
    }

    public function description(): string
    {
        return 'Ujj-számlálás, mentális forgatásos minta-kereső és szabadkézi halmazképzés';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function supportsSuperEasy(): bool
    {
        return true;
    }

    public function usesNumberRange(): bool
    {
        return false;
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-preview flex items-center justify-center gap-2.5 text-2xl">
    <span>🖐️</span>
    <span class="text-slate-500 font-bold">|</span>
    <i class="fa-solid fa-apple-whole text-rose-400"></i>
    <i class="fa-solid fa-cat text-amber-400"></i>
    <i class="fa-solid fa-car text-cyan-400"></i>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $feladatMod = $ctx->stringParam('feladat_mod', 'szinezo', ['szinezo', 'ikonkereso', 'halmaz', 'vegyes']);
        $ikonTema = $ctx->stringParam('ikon_tema', 'allatok', ['allatok', 'gyumolcs', 'jarmu', 'termeszet', 'vegyes']);
        $defaultSorok = ($feladatMod === 'halmaz') ? 3 : 5;
        $sorokSzama = $ctx->enumIntParam('sorok_szama', $defaultSorok, [2, 3, 4, 5, 6, 7, 8, 10, 12]);

        $modOpts = [
            'szinezo'    => 'Kézjel-színező (Mennyiség-absztrakció)',
            'ikonkereso' => 'Minta-kereső (Forma & Térbeli forgatás)',
            'halmaz'     => 'Halmazképzés (Szabadkézi hurkolás)',
            'vegyes'     => 'Vegyes (Minden típus váltakozva)',
        ];

        $temaOpts = [
            'allatok'   => '🐾 Kedves Állatok (Maci, Cica, Nyuszi...)',
            'gyumolcs'  => '🍎 Gyümölcsök és Finomságok',
            'jarmu'     => '🚗 Járművek és Utazás',
            'termeszet' => '🌸 Virágok és Természet',
            'vegyes'    => '🎲 Minden téma vegyesen',
        ];

        $sorOpts = [
            2  => '2 sor (Óriás A4 felület, 35–45 kör)',
            3  => '3 sor (Tágas halmazképző & nagy ikonok)',
            4  => '4 sor (Kényelmes óvodás méret)',
            5  => '5 sor (Kiegyensúlyozott standard)',
            6  => '6 sor (Kompakt gyakorló)',
            7  => '7 sor (Sűrű gyakorló)',
            8  => '8 sor (Maximális kihasználtság)',
            10 => '10 sor (Intenzív felmérő lap)',
            12 => '12 sor (Mikro-ikonos szűrés)',
        ];

        return $this->renderSelectField('feladat_mod', 'Feladat jellege', $feladatMod, $modOpts, 'col-span-12 sm:col-span-4 lg:col-span-3')
            . $this->renderSelectField('ikon_tema', 'Ikonok témaköre', $ikonTema, $temaOpts, 'col-span-12 sm:col-span-4 lg:col-span-3')
            . $this->renderSelectField('sorok_szama', 'Sorok száma / lap', $sorokSzama, $sorOpts, 'col-span-12 sm:col-span-4 lg:col-span-2');
    }

    public function generate(WorksheetContext $ctx): array
    {
        $feladatMod = $ctx->stringParam('feladat_mod', 'szinezo', ['szinezo', 'ikonkereso', 'halmaz', 'vegyes']);
        $ikonTema = $ctx->stringParam('ikon_tema', 'allatok', ['allatok', 'gyumolcs', 'jarmu', 'termeszet', 'vegyes']);
        $defaultSorok = ($feladatMod === 'halmaz') ? 3 : 5;
        $sorokSzama = $ctx->enumIntParam('sorok_szama', $defaultSorok, [2, 3, 4, 5, 6, 7, 8, 10, 12]);

        $iconSets = $this->getIconCatalog();

        $printCardHeightMm = max(18.0, round(258 / $sorokSzama - 2.5, 1));
        $screenCardMinH = $sorokSzama <= 2 ? 320 : ($sorokSzama === 3 ? 250 : ($sorokSzama === 4 ? 200 : ($sorokSzama <= 6 ? 155 : ($sorokSzama <= 8 ? 118 : 92))));
        $canvasHScreen = $sorokSzama <= 2 ? 290 : ($sorokSzama === 3 ? 220 : ($sorokSzama === 4 ? 175 : ($sorokSzama <= 6 ? 135 : 96)));
        $canvasHPrintMm = max(13.5, round($printCardHeightMm - 11, 1));

        $avatarSize = $sorokSzama <= 2 ? '88px' : ($sorokSzama === 3 ? '76px' : ($sorokSzama === 4 ? '66px' : ($sorokSzama <= 6 ? '54px' : '42px')));
        $avatarFont = $sorokSzama <= 2 ? '3.3rem' : ($sorokSzama === 3 ? '2.8rem' : ($sorokSzama === 4 ? '2.3rem' : ($sorokSzama <= 6 ? '1.9rem' : '1.45rem')));
        $itemSize = $sorokSzama <= 2 ? '80px' : ($sorokSzama === 3 ? '70px' : ($sorokSzama === 4 ? '60px' : ($sorokSzama <= 6 ? '50px' : '38px')));
        $itemFont = $sorokSzama <= 2 ? '3.1rem' : ($sorokSzama === 3 ? '2.6rem' : ($sorokSzama === 4 ? '2.1rem' : ($sorokSzama <= 6 ? '1.75rem' : '1.35rem')));
        $itemSize10 = $sorokSzama <= 2 ? '56px' : ($sorokSzama === 3 ? '50px' : ($sorokSzama === 4 ? '44px' : ($sorokSzama <= 6 ? '37px' : '30px')));
        $itemFont10 = $sorokSzama <= 2 ? '2.1rem' : ($sorokSzama === 3 ? '1.85rem' : ($sorokSzama === 4 ? '1.6rem' : ($sorokSzama <= 6 ? '1.3rem' : '1.05rem')));
        $circleSize = $sorokSzama <= 2 ? '34px' : ($sorokSzama === 3 ? '30px' : ($sorokSzama === 4 ? '26px' : '22px'));

        $styleBlock = <<<HTML
<style>
.hand-task-card {
    min-height: {$screenCardMinH}px;
    border: 2px solid var(--card-border);
    background: var(--card-bg-1);
    border-radius: 16px;
    display: flex;
    align-items: center;
    gap: 14px;
    page-break-inside: avoid;
    break-inside: avoid;
}
.hand-side-box {
    min-width: 132px;
    padding-right: 12px;
    border-right: 2.5px dashed #64748b;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.target-icon-avatar {
    width: {$avatarSize}; height: {$avatarSize};
    border-radius: 16px; border: 2.5px solid #0284c7;
    background: rgba(14, 165, 233, 0.14); color: #38bdf8;
    display: flex; align-items: center; justify-content: center;
    font-size: {$avatarFont};
}
html:not(.dark) .target-icon-avatar { color: #0369a1; }
.colorable-items-grid {
    display: flex; align-items: center; justify-content: space-evenly;
    flex-wrap: nowrap !important; gap: 8px; width: 100%; min-width: 0;
}
.colorable-item {
    width: {$itemSize}; height: {$itemSize}; font-size: {$itemFont};
    border-radius: 14px; border: 2.5px solid #64748b;
    background: #ffffff; color: #1e293b;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; flex-shrink: 0; transition: transform 0.15s ease, border-color 0.15s ease;
}
.colorable-items-grid.items-dense .colorable-item {
    width: {$itemSize10}; height: {$itemSize10}; font-size: {$itemFont10};
    border-radius: 11px; border-width: 2px;
}
.colorable-item:hover { border-color: #0ea5e9; }
.halmaz-circles-container {
    position: relative; width: 100%; height: {$canvasHScreen}px;
    background: rgba(148, 163, 184, 0.08); border: 2px dashed #64748b;
    border-radius: 14px; overflow: hidden; touch-action: none;
}
.empty-circle-item {
    position: absolute; width: {$circleSize}; height: {$circleSize};
    border-radius: 9999px; border: 2.8px solid #334155; background: #ffffff;
    transform: translate(-50%, -50%); cursor: pointer; z-index: 1;
}
.empty-circle-item.circled-active { background: #38bdf8 !important; border-color: #0284c7 !important; }
.konva-halmaz-stage { position: absolute; inset: 0; z-index: 2; cursor: crosshair; }

@media print {
    .hand-task-card {
        border: 1.6px solid #000 !important; background: #fff !important;
        height: {$printCardHeightMm}mm !important; min-height: {$printCardHeightMm}mm !important;
        padding: 2mm 4mm !important; margin-bottom: 2.5mm !important;
    }
    .hand-side-box { border-right: 1.8px solid #000 !important; min-width: 28mm !important; }
    .target-icon-avatar { border: 1.6px solid #000 !important; background: transparent !important; color: #000 !important; }
    .colorable-item { border: 1.6px solid #000 !important; background: #fff !important; color: #000 !important; }
    .halmaz-circles-container { border: 1.4px solid #000 !important; background: transparent !important; height: {$canvasHPrintMm}mm !important; }
    .empty-circle-item { border: 2px solid #000 !important; background: #fff !important; }
    .konva-halmaz-stage, .domino-badge-svg { display: none !important; }
}
</style>
HTML;

        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $html = $p === 0 ? $styleBlock : '';
            $html .= '<div class="max-w-5xl mx-auto space-y-3">';

            if ($p === 0) {
                $html .= <<<HTML
<div class="no-print flex flex-wrap items-center justify-between gap-3 p-3 rounded-xl bg-slate-900/60 border border-slate-700/80">
    <div class="flex items-center gap-2.5">
        <span class="text-xs font-bold uppercase tracking-wider text-slate-300"><i class="fa-solid fa-palette text-cyan-400 mr-1"></i>Ceruzád színe:</span>
        <div class="crayon-bar" id="global-crayons">
            <span class="crayon-dot active" style="background:#ef4444;" data-color="#ef4444" title="Piros"></span>
            <span class="crayon-dot" style="background:#3b82f6;" data-color="#3b82f6" title="Kék"></span>
            <span class="crayon-dot" style="background:#22c55e;" data-color="#22c55e" title="Zöld"></span>
            <span class="crayon-dot" style="background:#eab308;" data-color="#eab308" title="Sárga"></span>
            <span class="crayon-dot" style="background:#f97316;" data-color="#f97316" title="Narancs"></span>
            <span class="crayon-dot" style="background:#a855f7;" data-color="#a855f7" title="Lila"></span>
            <span class="crayon-dot" style="background:#ec4899;" data-color="#ec4899" title="Rózsaszín"></span>
            <span class="crayon-dot" style="background:#ffffff;border:1px solid #94a3b8;" data-color="#ffffff" title="Radír"></span>
        </div>
    </div>
    <span class="text-xs text-slate-400 hidden md:inline">Kattints az ikonokra a színezéshez, vagy karikázd körbe a halmazokat!</span>
</div>
HTML;
            }

            for ($s = 0; $s < $sorokSzama; $s++) {
                $taskId = 'htask_' . $p . '_' . $s;

                $submode = $feladatMod;
                if ($feladatMod === 'vegyes') {
                    $modes = ['szinezo', 'ikonkereso', 'halmaz'];
                    $submode = $modes[$s % 3];
                } elseif ($ctx->szuperKonnyu && $feladatMod === 'szinezo') {
                    $submode = 'ikonkereso';
                }

                $themeKey = $ikonTema === 'vegyes' ? array_rand($iconSets) : $ikonTema;
                $currentIcons = $iconSets[$themeKey];
                shuffle($currentIcons);

                $leftHtml = '';
                $rowIconsData = [];
                $targetNumber = 1;

                if ($submode === 'ikonkereso') {
                    $targetNumber = $ctx->nehezebb ? random_int(2, 4) : random_int(1, 3);
                    $targetIcon = $currentIcons[0];
                    $iconCount = $ctx->nehezebb ? ($sorokSzama <= 4 ? 8 : 7) : 5;

                    $leftHtml .= '<div class="target-icon-avatar">' . $targetIcon['glyph'] . '</div>';
                    $leftHtml .= '<span class="mt-1.5 px-2.5 py-0.5 rounded-md text-xs font-extrabold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 print:border-black print:text-black">' . $targetNumber . ' db ' . $this->esc($targetIcon['name']) . '</span>';

                    $rotChoices = ['rot-0', 'rot-90', 'rot-180', 'rot-270', 'rot-flip'];
                    for ($t = 0; $t < $targetNumber; $t++) {
                        $rot = $ctx->nehezebb ? $rotChoices[array_rand($rotChoices)] : 'rot-0';
                        $rowIconsData[] = array_merge($targetIcon, ['is_target' => 1, 'rot' => $rot]);
                    }

                    $others = array_slice($currentIcons, 1);
                    shuffle($others);
                    $distCount = max(1, $iconCount - $targetNumber);
                    for ($d = 0; $d < $distCount; $d++) {
                        $rot = $ctx->nehezebb ? $rotChoices[array_rand($rotChoices)] : 'rot-0';
                        $rowIconsData[] = array_merge($others[$d % count($others)], ['is_target' => 0, 'rot' => $rot]);
                    }
                    shuffle($rowIconsData);
                } elseif ($ctx->nehezebb && !$ctx->szuperKonnyu) {
                    $targetNumber = random_int(6, 10);
                    $leftHtml .= '<div class="flex items-center gap-1">' . $this->renderHandSvg(5, true, 52) . $this->renderHandSvg($targetNumber - 5, false, 52) . '</div>';
                    $leftHtml .= '<span class="mt-1 px-2.5 py-0.5 rounded-md text-xs font-extrabold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 print:border-black print:text-black">' . $targetNumber . ' ujj</span>';

                    $rowIcon = $currentIcons[0];
                    for ($i = 0; $i < 10; $i++) {
                        $rowIconsData[] = array_merge($rowIcon, ['is_target' => ($i < $targetNumber ? 1 : 0), 'rot' => 'rot-0']);
                    }
                } else {
                    $targetNumber = $ctx->szuperKonnyu ? random_int(1, 3) : random_int(1, 5);
                    $leftHtml .= $this->renderHandSvg($targetNumber, false, 64);
                    $leftHtml .= '<div class="flex items-center gap-1.5 mt-1">';
                    $leftHtml .= '<span class="px-2.5 py-0.5 rounded-md text-xs font-extrabold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 print:border-black print:text-black">' . $targetNumber . ' ujj</span>';
                    $leftHtml .= $this->renderDominoDots($targetNumber);
                    $leftHtml .= '</div>';

                    $rowIcon = $currentIcons[0];
                    for ($i = 0; $i < 5; $i++) {
                        $rowIconsData[] = array_merge($rowIcon, ['is_target' => ($i < $targetNumber ? 1 : 0), 'rot' => 'rot-0']);
                    }
                }

                $padCls = $sorokSzama <= 3 ? 'p-4' : ($sorokSzama <= 5 ? 'p-3' : 'p-2');
                $html .= '<div class="hand-task-card ' . $padCls . '" id="card_' . $taskId . '" data-target-num="' . $targetNumber . '" data-task-id="' . $taskId . '" data-submode="' . $submode . '">';
                $html .= '<div class="hand-side-box">' . $leftHtml . '</div>';
                $html .= '<div class="flex-1 min-w-0 flex flex-col justify-center gap-1.5">';

                if ($submode === 'ikonkereso' || $submode === 'szinezo') {
                    $denseCls = count($rowIconsData) >= 7 ? ' items-dense' : '';
                    $instr = $submode === 'ikonkereso'
                        ? ('Keresd meg és színezd ki mind a <strong>' . $targetNumber . ' db ' . $this->esc($currentIcons[0]['name']) . '</strong> figurát!')
                        : ('Színezz ki pontosan <strong>' . $targetNumber . ' db ' . $this->esc($rowIconsData[0]['name']) . '</strong> figurát a kéz szerint!');

                    $html .= '<div class="flex items-center justify-between text-xs opacity-85">';
                    $html .= '<span>' . $instr . '</span>';
                    $html .= '<button type="button" class="reset-row-color no-print text-[11px] font-semibold text-slate-400 hover:text-rose-400" data-target="' . $taskId . '"><i class="fa-solid fa-rotate-left mr-1"></i>Törlés</button>';
                    $html .= '</div>';

                    $html .= '<div class="colorable-items-grid' . $denseCls . '" id="grid_' . $taskId . '">';
                    foreach ($rowIconsData as $idx => $ic) {
                        $html .= '<div class="colorable-item ' . $ic['rot'] . '" data-index="' . $idx . '" data-is-target="' . $ic['is_target'] . '" title="' . $this->esc($ic['name']) . '">'
                            . $ic['glyph']
                            . '</div>';
                    }
                    $html .= '</div>';
                } else {
                    // Halmazképzés
                    $mult = $sorokSzama <= 2 ? random_int(7, 9) : ($sorokSzama <= 3 ? random_int(5, 7) : random_int(4, 5));
                    $desired = max(12, min(42, $targetNumber * $mult));
                    $positions = $this->generateScatteredPositions($desired, 46, 700, $canvasHScreen);
                    $adj = intdiv(count($positions), $targetNumber) * $targetNumber;
                    if ($adj >= $targetNumber) {
                        $positions = array_slice($positions, 0, $adj);
                    }

                    $html .= '<div class="flex items-center justify-between text-xs opacity-85">';
                    $html .= '<span>Karikázd be <strong>' . $targetNumber . '</strong>-esével a szétszórt köröket! (' . count($positions) . ' kör)</span>';
                    $html .= '<button type="button" class="clear-konva-btn no-print text-[11px] font-semibold text-slate-400 hover:text-rose-400" data-target="' . $taskId . '"><i class="fa-solid fa-eraser mr-1"></i>Újrakarikáz</button>';
                    $html .= '</div>';

                    $html .= '<div class="halmaz-circles-container" id="wrap_' . $taskId . '">';
                    foreach ($positions as $cIdx => $pos) {
                        $html .= '<div class="empty-circle-item" data-idx="' . $cIdx . '" style="left:' . $pos['x'] . '%;top:' . $pos['y'] . '%;"></div>';
                    }
                    $html .= '<div class="konva-halmaz-stage" id="konva_' . $taskId . '"></div>';
                    $html .= '</div>';
                }

                $html .= '</div></div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * Garantáltan megjelenő (FA6 Free + Saját vektoros SVG) ikonkatalógus `currentColor` örökléssel.
     *
     * @return array<string, list<array{name: string, glyph: string}>>
     */
    private function getIconCatalog(): array
    {
        $svgWrap = static fn(string $inner): string => '<svg viewBox="0 0 64 64" width="1em" height="1em" fill="currentColor" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg>';

        return [
            'allatok' => [
                ['name' => 'Maci',     'glyph' => $svgWrap('<circle cx="18" cy="18" r="9"/><circle cx="46" cy="18" r="9"/><circle cx="32" cy="36" r="20"/><circle cx="25" cy="32" r="2.5" fill="#fff"/><circle cx="39" cy="32" r="2.5" fill="#fff"/><ellipse cx="32" cy="41" rx="6" ry="4" fill="#fff"/>')],
                ['name' => 'Nyuszi',   'glyph' => $svgWrap('<ellipse cx="23" cy="18" rx="5" ry="15"/><ellipse cx="41" cy="18" rx="5" ry="15"/><circle cx="32" cy="42" r="16"/><circle cx="26" cy="39" r="2.3" fill="#fff"/><circle cx="38" cy="39" r="2.3" fill="#fff"/>')],
                ['name' => 'Pillangó', 'glyph' => $svgWrap('<ellipse cx="18" cy="24" rx="13" ry="11"/><ellipse cx="46" cy="24" rx="13" ry="11"/><ellipse cx="21" cy="44" rx="10" ry="9"/><ellipse cx="43" cy="44" rx="10" ry="9"/><rect x="29" y="14" width="6" height="38" rx="3"/>')],
                ['name' => 'Cica',     'glyph' => '<i class="fa-solid fa-cat"></i>'],
                ['name' => 'Kutyus',   'glyph' => '<i class="fa-solid fa-dog"></i>'],
                ['name' => 'Halacska', 'glyph' => '<i class="fa-solid fa-fish"></i>'],
                ['name' => 'Béka',     'glyph' => '<i class="fa-solid fa-frog"></i>'],
                ['name' => 'Lovacska', 'glyph' => '<i class="fa-solid fa-horse"></i>'],
                ['name' => 'Madárka',  'glyph' => '<i class="fa-solid fa-dove"></i>'],
                ['name' => 'Víziló',   'glyph' => '<i class="fa-solid fa-hippo"></i>'],
                ['name' => 'Mancs',    'glyph' => '<i class="fa-solid fa-paw"></i>'],
            ],
            'gyumolcs' => [
                ['name' => 'Alma',       'glyph' => '<i class="fa-solid fa-apple-whole"></i>'],
                ['name' => 'Répa',       'glyph' => '<i class="fa-solid fa-carrot"></i>'],
                ['name' => 'Citrom',     'glyph' => '<i class="fa-solid fa-lemon"></i>'],
                ['name' => 'Cseresznye', 'glyph' => $svgWrap('<circle cx="20" cy="46" r="11"/><circle cx="44" cy="46" r="11"/><path d="M20 35 Q28 14 40 10 M44 35 Q42 20 40 10" stroke="currentColor" stroke-width="4" fill="none" stroke-linecap="round"/>')],
                ['name' => 'Körte',      'glyph' => $svgWrap('<path d="M32 10 C25 10 23 22 19 30 C13 40 16 54 32 54 C48 54 51 40 45 30 C41 22 39 10 32 10 Z"/><path d="M32 4 L35 10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>')],
                ['name' => 'Fagyi',      'glyph' => '<i class="fa-solid fa-ice-cream"></i>'],
                ['name' => 'Süti',       'glyph' => '<i class="fa-solid fa-cookie"></i>'],
                ['name' => 'Torta',      'glyph' => '<i class="fa-solid fa-cake-candles"></i>'],
                ['name' => 'Pizza',      'glyph' => '<i class="fa-solid fa-pizza-slice"></i>'],
                ['name' => 'Sajt',       'glyph' => '<i class="fa-solid fa-cheese"></i>'],
            ],
            'jarmu' => [
                ['name' => 'Autó',       'glyph' => '<i class="fa-solid fa-car-side"></i>'],
                ['name' => 'Repülő',     'glyph' => '<i class="fa-solid fa-plane"></i>'],
                ['name' => 'Rakéta',     'glyph' => '<i class="fa-solid fa-rocket"></i>'],
                ['name' => 'Hajó',       'glyph' => '<i class="fa-solid fa-ship"></i>'],
                ['name' => 'Bicikli',    'glyph' => '<i class="fa-solid fa-bicycle"></i>'],
                ['name' => 'Busz',       'glyph' => '<i class="fa-solid fa-bus-simple"></i>'],
                ['name' => 'Vonat',      'glyph' => '<i class="fa-solid fa-train"></i>'],
                ['name' => 'Helikopter', 'glyph' => '<i class="fa-solid fa-helicopter"></i>'],
                ['name' => 'Teherautó',  'glyph' => '<i class="fa-solid fa-truck"></i>'],
                ['name' => 'Traktor',    'glyph' => '<i class="fa-solid fa-tractor"></i>'],
                ['name' => 'Vitorlás',   'glyph' => '<i class="fa-solid fa-sailboat"></i>'],
            ],
            'termeszet' => [
                ['name' => 'Virág',     'glyph' => $svgWrap('<circle cx="32" cy="16" r="10"/><circle cx="47" cy="27" r="10"/><circle cx="41" cy="45" r="10"/><circle cx="23" cy="45" r="10"/><circle cx="17" cy="27" r="10"/><circle cx="32" cy="32" r="7" fill="#fff"/>')],
                ['name' => 'Tulipán',   'glyph' => $svgWrap('<path d="M16 14 L24 26 L32 12 L40 26 L48 14 C50 32 44 42 32 42 C20 42 14 32 16 14 Z"/><rect x="29" y="40" width="6" height="18" rx="2"/>')],
                ['name' => 'Napocska',  'glyph' => '<i class="fa-solid fa-sun"></i>'],
                ['name' => 'Holdacska', 'glyph' => '<i class="fa-solid fa-moon"></i>'],
                ['name' => 'Csillag',   'glyph' => '<i class="fa-solid fa-star"></i>'],
                ['name' => 'Felhő',     'glyph' => '<i class="fa-solid fa-cloud"></i>'],
                ['name' => 'Fa',        'glyph' => '<i class="fa-solid fa-tree"></i>'],
                ['name' => 'Levél',     'glyph' => '<i class="fa-solid fa-leaf"></i>'],
                ['name' => 'Lóhere',    'glyph' => '<i class="fa-solid fa-clover"></i>'],
                ['name' => 'Hópehely',  'glyph' => '<i class="fa-solid fa-snowflake"></i>'],
            ],
        ];
    }

    private function renderHandSvg(int $fingers, bool $isLeft = false, int $size = 68): string
    {
        $fingers = max(0, min(5, $fingers));
        $transform = $isLeft ? 'transform="scale(-1, 1) translate(-120, 0)"' : '';

        $f1Up = ($fingers === 5);
        $f2Up = ($fingers >= 1);
        $f3Up = ($fingers >= 2);
        $f4Up = ($fingers >= 3);
        $f5Up = ($fingers >= 4);

        $svg = '<svg viewBox="0 0 120 125" width="' . $size . '" height="' . $size . '" class="counting-hand-svg" xmlns="http://www.w3.org/2000/svg"><g ' . $transform . '>';
        $svg .= '<path d="M 46 106 L 46 122 L 74 122 L 74 106" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.8" stroke-linejoin="round"/>';

        if ($f2Up) {
            $svg .= '<g transform="translate(42, 54) rotate(-22)"><path d="M -6.5 0 L -6.5 -44 C -6.5 -50, 6.5 -50, 6.5 -44 L 6.5 0 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.6"/><circle cx="0" cy="-44" r="3.2" fill="#ff7043"/></g>';
        }
        if ($f3Up) {
            $svg .= '<g transform="translate(56, 50) rotate(-2)"><path d="M -6.5 0 L -6.5 -48 C -6.5 -54, 6.5 -54, 6.5 -48 L 6.5 0 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.6"/><circle cx="0" cy="-48" r="3.2" fill="#ff7043"/></g>';
        }
        if ($f4Up) {
            $svg .= '<g transform="translate(70, 54) rotate(20)"><path d="M -6.5 0 L -6.5 -43 C -6.5 -49, 6.5 -49, 6.5 -43 L 6.5 0 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.6"/><circle cx="0" cy="-43" r="3.2" fill="#ff7043"/></g>';
        }
        if ($f5Up) {
            $svg .= '<g transform="translate(83, 62) rotate(42)"><path d="M -5.5 0 L -5.5 -33 C -5.5 -38.5, 5.5 -38.5, 5.5 -33 L 5.5 0 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.6"/><circle cx="0" cy="-33" r="2.8" fill="#ff7043"/></g>';
        }
        if ($f1Up) {
            $svg .= '<g transform="translate(35, 78) rotate(-55)"><path d="M -6.5 0 L -6.5 -35 C -6.5 -41, 6.5 -41, 6.5 -35 L 6.5 0 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.6"/><circle cx="0" cy="-35" r="3.2" fill="#ff7043"/></g>';
        }

        $svg .= '<path d="M 33 66 C 29 86, 37 107, 60 107 C 83 107, 91 86, 87 66 C 85 52, 75 48, 60 48 C 45 48, 35 52, 33 66 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="2.8"/>';

        if (!$f2Up) {
            $svg .= '<g transform="translate(42, 54) rotate(-22)"><path d="M -6.5 0 C -6.5 -12, 6.5 -12, 6.5 0 Z" fill="#ffd199" stroke="#d7a15c" stroke-width="2.2"/></g>';
        }
        if (!$f3Up) {
            $svg .= '<g transform="translate(56, 50) rotate(-2)"><path d="M -6.5 0 C -6.5 -12, 6.5 -12, 6.5 0 Z" fill="#ffd199" stroke="#d7a15c" stroke-width="2.2"/></g>';
        }
        if (!$f4Up) {
            $svg .= '<g transform="translate(70, 54) rotate(20)"><path d="M -6.5 0 C -6.5 -12, 6.5 -12, 6.5 0 Z" fill="#ffd199" stroke="#d7a15c" stroke-width="2.2"/></g>';
        }
        if (!$f5Up) {
            $svg .= '<g transform="translate(83, 62) rotate(42)"><path d="M -5.5 0 C -5.5 -10, 5.5 -10, 5.5 0 Z" fill="#ffd199" stroke="#d7a15c" stroke-width="2.2"/></g>';
        }
        if (!$f1Up) {
            $svg .= '<path d="M 33 76 C 29 66, 44 65, 47 73 C 48 80, 40 82, 33 76 Z" fill="#ffd199" stroke="#d7a15c" stroke-width="2.4"/>';
        }

        $svg .= '</g></svg>';
        return $svg;
    }

    private function renderDominoDots(int $num): string
    {
        $posMap = [
            1 => [[50, 50]],
            2 => [[30, 30], [70, 70]],
            3 => [[25, 25], [50, 50], [75, 75]],
            4 => [[28, 28], [72, 28], [28, 72], [72, 72]],
            5 => [[25, 25], [75, 25], [50, 50], [25, 75], [75, 75]],
        ];
        $dots = '';
        foreach ($posMap[$num] ?? [[50, 50]] as [$cx, $cy]) {
            $dots .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="8" fill="#0284c7"/>';
        }
        return '<svg viewBox="0 0 100 100" width="26" height="26" class="domino-badge-svg" xmlns="http://www.w3.org/2000/svg"><rect width="94" height="94" x="3" y="3" rx="16" fill="#f0f9ff" stroke="#bae6fd" stroke-width="5"/>' . $dots . '</svg>';
    }

    /**
     * @return list<array{x: float, y: float}>
     */
    private function generateScatteredPositions(int $count, int $minDistPx, int $w, int $h): array
    {
        $rawList = [];
        $out = [];
        $mx = 30;
        $my = 24;

        for ($i = 0; $i < $count; $i++) {
            for ($tries = 0; $tries < 350; $tries++) {
                $x = random_int($mx, max($mx + 10, $w - $mx));
                $y = random_int($my, max($my + 10, $h - $my));
                $ok = true;
                foreach ($rawList as [$rx, $ry]) {
                    $dx = $x - $rx;
                    $dy = $y - $ry;
                    if (($dx * $dx + $dy * $dy) < ($minDistPx * $minDistPx)) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    $rawList[] = [$x, $y];
                    $out[] = [
                        'x' => round(($x / $w) * 100, 2),
                        'y' => round(($y / $h) * 100, 2),
                    ];
                    break;
                }
            }
        }

        return $out;
    }
};