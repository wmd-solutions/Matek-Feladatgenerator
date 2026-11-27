<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/pontosszekoto.php
 * Funkció: Drop-in óvodás feladatlap modul — Pontösszekötő és mintamásoló
 *          3×3 – 8×8-as, pontosan 1 cm-es SVG pontrácson, interaktív rajzolással
 *          és sorszámhoz (4–7 sor) igazodó A4 portré nyomtatással.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'pontosszekoto';
    }

    public function title(): string
    {
        return 'Pontösszekötő (Másolás)';
    }

    public function category(): string
    {
        return 'Óvodás Feladatok';
    }

    public function order(): int
    {
        return 20;
    }

    public function icon(): string
    {
        return 'fa-solid fa-bezier-curve';
    }

    public function description(): string
    {
        return 'Térbeli tájékozódást fejlesztő mintamásolás 1 cm-es pontrácson';
    }

    public function usesNumberRange(): bool
    {
        return false;
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-preview">
    <svg viewBox="0 0 80 80" width="68" height="68" class="mx-auto" xmlns="http://www.w3.org/2000/svg">
        <circle cx="20" cy="20" r="4" fill="#22d3ee"/><circle cx="40" cy="20" r="4" fill="#22d3ee"/><circle cx="60" cy="20" r="4" fill="#22d3ee"/>
        <circle cx="20" cy="40" r="4" fill="#22d3ee"/><circle cx="40" cy="40" r="4" fill="#22d3ee"/><circle cx="60" cy="40" r="4" fill="#22d3ee"/>
        <circle cx="20" cy="60" r="4" fill="#22d3ee"/><circle cx="40" cy="60" r="4" fill="#22d3ee"/><circle cx="60" cy="60" r="4" fill="#22d3ee"/>
        <path d="M 20 20 L 40 40 L 60 20 L 60 60" fill="none" stroke="#facc15" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $pontSzam = $ctx->intParam('pont_szam', 4, 3, 8);
        $defaultSorok = ($pontSzam === 3) ? 6 : (($pontSzam >= 5) ? 4 : 5);
        $sorokSzama = $ctx->enumIntParam('sorok_szama', $defaultSorok, [4, 5, 6, 7]);
        $defaultOszlopok = ($pontSzam >= 5) ? 1 : 2;
        $oszlopokSzama = $ctx->enumIntParam('oszlopok_szama', $defaultOszlopok, [1, 2]);

        $gridOpts = [];
        for ($i = 3; $i <= 8; $i++) {
            $desc = $i === 3 ? 'Kezdő' : ($i === 4 ? 'Könnyű' : ($i <= 6 ? 'Közepes' : 'Haladó'));
            $gridOpts[$i] = "{$i} × {$i} pontos rács ({$desc})";
        }

        $rowOpts = [
            4 => '4 sor / oldal',
            5 => '5 sor / oldal',
            6 => '6 sor / oldal',
            7 => '7 sor / oldal (3×3 kompakt)',
        ];

        $colOpts = [
            1 => '1 feladat / sor (Tágas)',
            2 => '2 feladat / sor (2 oszlop)',
        ];

        return $this->renderSelectField('pont_szam', 'Rács mérete', $pontSzam, $gridOpts, 'col-span-12 sm:col-span-4 lg:col-span-3', 'Ponttávolság: 1 cm')
            . $this->renderSelectField('sorok_szama', 'Sorok száma', $sorokSzama, $rowOpts, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderSelectField('oszlopok_szama', 'Elrendezés', $oszlopokSzama, $colOpts, 'col-span-6 sm:col-span-4 lg:col-span-3');
    }

    public function generate(WorksheetContext $ctx): array
    {
        $pontSzam = $ctx->intParam('pont_szam', 4, 3, 8);
        $defaultSorok = ($pontSzam === 3) ? 6 : (($pontSzam >= 5) ? 4 : 5);
        $sorokSzama = $ctx->enumIntParam('sorok_szama', $defaultSorok, [4, 5, 6, 7]);
        $defaultOszlopok = ($pontSzam >= 5) ? 1 : 2;
        $oszlopokSzama = $ctx->enumIntParam('oszlopok_szama', $defaultOszlopok, [1, 2]);

        $feladatokPerOldal = $sorokSzama * $oszlopokSzama;
        $spacing = 38; // 1 cm = 37.8px @ 96 DPI
        $padding = 12;
        $svgDim = ($pontSzam - 1) * $spacing + (2 * $padding);

        $printRowGap = $sorokSzama >= 7 ? '3px' : ($sorokSzama === 6 ? '4px' : ($sorokSzama === 5 ? '6px' : '10px'));
        $printCardPad = $sorokSzama >= 6 ? '2px 8px' : '4px 10px';
        $printColsRule = $oszlopokSzama === 2 ? '1fr 1fr' : '1fr';

        $printCss = <<<HTML
<style>
@media print {
    .dot-print-grid {
        display: grid !important;
        grid-template-columns: {$printColsRule} !important;
        row-gap: {$printRowGap} !important;
        column-gap: 12px !important;
    }
    .dot-task-wrap {
        border: 1.5px solid #000 !important;
        padding: {$printCardPad} !important;
        background: transparent !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }
}
</style>
HTML;

        $gridColsCls = $oszlopokSzama === 2
            ? 'grid-cols-1 md:grid-cols-2'
            : 'grid-cols-1 max-w-2xl mx-auto';

        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $html = $p === 0 ? $printCss : '';
            $html .= '<div class="dot-print-grid grid ' . $gridColsCls . ' gap-3">';

            for ($tIdx = 0; $tIdx < $feladatokPerOldal; $tIdx++) {
                $lines = $this->generateDotPatternLines($pontSzam);
                $taskId = 'dot_' . $p . '_' . $tIdx;

                // Bal oldali Minta SVG
                $svgPattern = '<svg class="dot-task-svg mx-auto block" width="' . $svgDim . '" height="' . $svgDim . '" viewBox="0 0 ' . $svgDim . ' ' . $svgDim . '" xmlns="http://www.w3.org/2000/svg">';
                $svgPattern .= '<g class="dot-grid">';
                for ($y = 0; $y < $pontSzam; $y++) {
                    for ($x = 0; $x < $pontSzam; $x++) {
                        $cx = $padding + $x * $spacing;
                        $cy = $padding + $y * $spacing;
                        $svgPattern .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="4.5"/>';
                    }
                }
                $svgPattern .= '</g><g class="pattern-lines">';
                foreach ($lines as $ln) {
                    $x1 = $padding + $ln['x1'] * $spacing;
                    $y1 = $padding + $ln['y1'] * $spacing;
                    $x2 = $padding + $ln['x2'] * $spacing;
                    $y2 = $padding + $ln['y2'] * $spacing;
                    $svgPattern .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="#0ea5e9" stroke-width="3.5" stroke-linecap="round" class="pattern-line-seg"/>';
                }
                $svgPattern .= '</g></svg>';

                // Jobb oldali Interaktív Másolat SVG
                $svgEmpty = '<svg class="dot-task-svg copy-interactive-svg mx-auto block" style="touch-action:none;" id="svg_' . $taskId . '" width="' . $svgDim . '" height="' . $svgDim . '" viewBox="0 0 ' . $svgDim . ' ' . $svgDim . '" data-task-id="' . $taskId . '" xmlns="http://www.w3.org/2000/svg">';
                $svgEmpty .= '<g class="copy-sol-layer" id="sol_' . $taskId . '" style="display:none;">';
                foreach ($lines as $ln) {
                    $x1 = $padding + $ln['x1'] * $spacing;
                    $y1 = $padding + $ln['y1'] * $spacing;
                    $x2 = $padding + $ln['x2'] * $spacing;
                    $y2 = $padding + $ln['y2'] * $spacing;
                    $svgEmpty .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" class="user-sol-line"/>';
                }
                $svgEmpty .= '</g>';
                $svgEmpty .= '<g class="copy-user-layer" id="user_' . $taskId . '"></g>';
                $svgEmpty .= '<g class="dot-grid copy-dots">';
                for ($y = 0; $y < $pontSzam; $y++) {
                    for ($x = 0; $x < $pontSzam; $x++) {
                        $cx = $padding + $x * $spacing;
                        $cy = $padding + $y * $spacing;
                        $svgEmpty .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="5.2" class="copy-dot-node" data-x="' . $x . '" data-y="' . $y . '" data-cx="' . $cx . '" data-cy="' . $cy . '"/>';
                    }
                }
                $svgEmpty .= '</g></svg>';

                $linesJson = $this->esc((string) json_encode($lines));

                $html .= '<div class="dot-task-wrap rounded-xl border border-slate-700/60 bg-slate-900/20 p-3 flex items-center justify-around gap-2 transition" id="wrap_' . $taskId . '" data-target-lines="' . $linesJson . '" data-task-id="' . $taskId . '">';
                $html .= '  <div class="flex-1 flex flex-col items-center border-r border-slate-700/50 print:border-black pr-2">';
                $html .= '      <span class="text-[11px] font-bold uppercase tracking-wider opacity-70 mb-1"><i class="fa-solid fa-eye text-cyan-400 mr-1 no-print"></i>Minta</span>';
                $html .=        $svgPattern;
                $html .= '  </div>';
                $html .= '  <div class="flex-1 flex flex-col items-center pl-2">';
                $html .= '      <span class="text-[11px] font-bold uppercase tracking-wider opacity-70 mb-1"><i class="fa-solid fa-pencil text-emerald-400 mr-1 no-print"></i>Másolatod</span>';
                $html .=        $svgEmpty;
                $html .= '      <button type="button" class="dot-clear-btn no-print mt-1 text-[11px] font-semibold text-slate-400 hover:text-rose-400 transition" data-target="' . $taskId . '"><i class="fa-solid fa-eraser mr-1"></i>Újrarajzol</button>';
                $html .= '  </div>';
                $html .= '</div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @return list<array{x1: int, y1: int, x2: int, y2: int}>
     */
    private function generateDotPatternLines(int $n): array
    {
        $lines = [];
        $numSteps = max(3, min($n * 2, (int) floor($n * 1.5) + 1));

        $cx = random_int(0, $n - 1);
        $cy = random_int(0, $n - 1);
        $visitedEdges = [];
        $visitedNodes = ["{$cx},{$cy}" => true];

        $dirs = [
            [1, 0], [-1, 0], [0, 1], [0, -1],
            [1, 1], [1, -1], [-1, 1], [-1, -1],
        ];

        for ($step = 0; $step < $numSteps; $step++) {
            shuffle($dirs);
            $found = false;

            foreach ($dirs as [$dx, $dy]) {
                $nx = $cx + $dx;
                $ny = $cy + $dy;
                if ($nx >= 0 && $nx < $n && $ny >= 0 && $ny < $n) {
                    $edge = min("{$cx},{$cy}-{$nx},{$ny}", "{$nx},{$ny}-{$cx},{$cy}");
                    if (!isset($visitedEdges[$edge])) {
                        $visitedEdges[$edge] = true;
                        $lines[] = ['x1' => $cx, 'y1' => $cy, 'x2' => $nx, 'y2' => $ny];
                        $cx = $nx;
                        $cy = $ny;
                        $visitedNodes["{$cx},{$cy}"] = true;
                        $found = true;
                        break;
                    }
                }
            }

            if (!$found) {
                $nodes = array_keys($visitedNodes);
                shuffle($nodes);
                foreach ($nodes as $nStr) {
                    [$tx, $ty] = array_map('intval', explode(',', $nStr));
                    foreach ($dirs as [$dx, $dy]) {
                        $nx = $tx + $dx;
                        $ny = $ty + $dy;
                        if ($nx >= 0 && $nx < $n && $ny >= 0 && $ny < $n) {
                            $edge = min("{$tx},{$ty}-{$nx},{$ny}", "{$nx},{$ny}-{$tx},{$ty}");
                            if (!isset($visitedEdges[$edge])) {
                                $visitedEdges[$edge] = true;
                                $lines[] = ['x1' => $tx, 'y1' => $ty, 'x2' => $nx, 'y2' => $ny];
                                $cx = $nx;
                                $cy = $ny;
                                $visitedNodes["{$cx},{$cy}"] = true;
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        if (count($lines) < 2) {
            return [
                ['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 1],
                ['x1' => 1, 'y1' => 1, 'x2' => 0, 'y2' => 1],
            ];
        }

        return $lines;
    }
};