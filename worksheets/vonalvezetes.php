<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/vonalvezetes.php
 * Funkció: Drop-in óvodás grafomotoros vonalvezető feladatlap:
 *          - Hullámvonalak, ferde cikk-cakkok, bástyafokok és lépcsős formák
 *          - HTML5 Canvas képernyős gyakorlás + tiszta szaggatott A4 nyomtatás
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array ICON_PAIRS = [
        ['🐰', '🥕'], ['🚗', '🏠'], ['🚀', '🪐'], ['🐝', '🌸'],
        ['🐸', '🪷'], ['🐱', '🥛'], ['🦋', '🌺'], ['🐿️', '🌰'],
        ['🐶', '🦴'], ['⛵', '🏝️'], ['🐵', '🍌'], ['🐻', '🍯'],
        ['🐥', '🌾'], ['🚂', '🚉'], ['🦁', '🥩'], ['🛸', '⭐'],
    ];

    public function id(): string
    {
        return 'vonalvezetes';
    }

    public function title(): string
    {
        return 'Vonalvezetés (Kézügyesség)';
    }

    public function category(): string
    {
        return 'Óvodás Feladatok';
    }

    public function order(): int
    {
        return 30;
    }

    public function icon(): string
    {
        return 'fa-solid fa-signature';
    }

    public function description(): string
    {
        return 'Grafomotoros finommotorika-fejlesztő hullám-, csúcsos és bástyavonalak';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function hardLabel(): string
    {
        return 'Vegyes vonalak';
    }

    public function supportsSuperEasy(): bool
    {
        return true;
    }

    public function usesNumberRange(): bool
    {
        return false;
    }

    public function showsCheckButtons(): bool
    {
        return false;
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-preview">
    <svg viewBox="0 0 100 40" width="96" height="42" class="mx-auto" xmlns="http://www.w3.org/2000/svg">
        <path d="M 8 20 Q 28 -4, 50 20 T 92 20" fill="none" stroke="#10b981" stroke-width="3.2" stroke-dasharray="5,5" stroke-linecap="round"/>
    </svg>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $tipus = $ctx->stringParam('vonal_tipus', 'vegyes', ['hullam', 'csucsos', 'bastya', 'vegyes']);
        $opts = [
            'hullam'  => 'Hullámvonalak (Lágy ívek)',
            'csucsos' => 'Csúcsos vonalak (Ferde cikk-cakk)',
            'bastya'  => 'Bástyavonalak (Függőleges és vízszintes)',
            'vegyes'  => 'Vegyes (Minden forma kombinálva)',
        ];

        return $this->renderSelectField(
            'vonal_tipus',
            'Vonalvezetés típusa',
            $tipus,
            $opts,
            'col-span-12 sm:col-span-6 lg:col-span-4',
            'Szuper könnyű = kiscsoportos ívek | Vegyes vonalak = sűrű nagycsoportos váltások'
        );
    }

    public function generate(WorksheetContext $ctx): array
    {
        $vonalTipus = $ctx->stringParam('vonal_tipus', 'vegyes', ['hullam', 'csucsos', 'bastya', 'vegyes']);
        $sorokSzama = 6;
        $pages = [];

        $printCss = <<<HTML
<style>
@media print {
    .trace-card { border: 1.2px solid #000 !important; padding: 6px 12px !important; margin-bottom: 10px !important; background: #fff !important; page-break-inside: avoid !important; }
    .trace-svg-wrap { height: 78px !important; }
    .trace-path-bg { stroke: #000 !important; stroke-width: 3 !important; stroke-dasharray: 5, 6 !important; }
    .trace-canvas { display: none !important; }
}
</style>
HTML;

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $html = $p === 0 ? $printCss : '';
            $html .= '<div class="max-w-4xl mx-auto space-y-3">';

            $pairs = self::ICON_PAIRS;
            shuffle($pairs);

            for ($s = 0; $s < $sorokSzama; $s++) {
                [$startEmoji, $goalEmoji] = $pairs[$s % count($pairs)];
                $svgId = 'trace_' . $p . '_' . $s;
                [$pathD, $periodCount] = $this->generateTracePath(700, 85, $vonalTipus, $ctx->nehezebb, $ctx->szuperKonnyu);

                if ($ctx->nehezebb && !$ctx->szuperKonnyu) {
                    $sorInfo = "Bástyák, ferdék & hullámok ({$periodCount} váltás)";
                } elseif ($ctx->szuperKonnyu && $ctx->nehezebb) {
                    $sorInfo = "Elnyújtott vegyes vonal ({$periodCount} ív)";
                } elseif ($ctx->szuperKonnyu) {
                    $sorInfo = "Tágas ívek ({$periodCount} ív)";
                } else {
                    $sorInfo = match ($vonalTipus) {
                        'bastya'  => 'Bástyavonal',
                        'csucsos' => 'Csúcsos cikk-cakk',
                        'hullam'  => 'Hullámvonal',
                        default   => "Vegyes mintázat ({$periodCount} ív)",
                    };
                }

                $html .= '<div class="trace-card rounded-xl border border-slate-700/60 bg-slate-900/25 p-3">';
                $html .= '  <div class="flex items-center justify-between text-xs sm:text-sm mb-1.5">';
                $html .= '      <span class="font-bold text-cyan-400 print:text-black flex items-center gap-2"><span class="text-2xl leading-none">' . $startEmoji . '</span> Vezesd el a célba!</span>';
                $html .= '      <span class="no-print px-2 py-0.5 rounded-md bg-slate-800 text-slate-300 text-[11px] font-semibold mr-auto ml-3">' . $this->esc($sorInfo) . '</span>';
                $html .= '      <span class="text-2xl leading-none">' . $goalEmoji . '</span>';
                $html .= '  </div>';
                $html .= '  <div class="trace-svg-wrap relative w-full h-[90px]">';
                $html .= '      <svg class="w-full h-full rounded-lg border border-dashed border-slate-700/60 print:border-0 block" viewBox="0 0 700 85" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">';
                $html .= '          <path d="' . $pathD . '" fill="none" stroke="#94a3b8" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="6,7" class="trace-path-bg"/>';
                $html .= '      </svg>';
                $html .= '      <canvas class="trace-canvas absolute inset-0 w-full h-full cursor-crosshair rounded-lg" style="touch-action:none;" id="cv_' . $svgId . '"></canvas>';
                $html .= '  </div>';
                $html .= '  <div class="text-right mt-1 no-print">';
                $html .= '      <button type="button" class="trace-clear-btn text-[11px] font-semibold text-slate-400 hover:text-rose-400 transition" data-target="cv_' . $svgId . '"><i class="fa-solid fa-eraser mr-1"></i>Újrarajzol</button>';
                $html .= '  </div>';
                $html .= '</div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function generateTracePath(int $width, int $height, string $type, bool $isHard, bool $isSuperEasy): array
    {
        $yMid = $height / 2.0;
        $xStart = 35.0;
        $usableW = ($width - 35.0) - $xStart;

        if ($isSuperEasy && !$isHard) {
            $periods = random_int(3, 4);
            $baseAmp = random_int(16, 20);
        } elseif ($isSuperEasy && $isHard) {
            $periods = random_int(4, 5);
            $baseAmp = random_int(18, 22);
        } elseif (!$isSuperEasy && $isHard) {
            $periods = random_int(10, 12);
            $baseAmp = random_int(24, 28);
        } else {
            $periods = random_int(5, 7);
            $baseAmp = random_int(20, 24);
        }

        $step = $usableW / $periods;
        $d = "M {$xStart} {$yMid} ";
        $curDir = random_int(0, 1) === 0 ? -1 : 1;

        if ($isHard && !$isSuperEasy) {
            $available = ['hullam', 'bastya', 'csucsos', 'lepcsos'];
        } elseif ($isSuperEasy && $isHard) {
            $available = ['hullam', 'csucsos'];
        } elseif ($type === 'vegyes') {
            $available = ['hullam', 'csucsos', 'bastya'];
        } else {
            $available = [$type];
        }

        $prevType = '';

        for ($i = 0; $i < $periods; $i++) {
            $xs = $xStart + $i * $step;
            $xe = $xStart + ($i + 1) * $step;

            if (count($available) > 1) {
                $cands = array_values(array_filter($available, static fn(string $t): bool => $t !== $prevType));
                $segType = $cands !== [] ? $cands[array_rand($cands)] : $available[array_rand($available)];
            } else {
                $segType = $available[0];
            }
            $prevType = $segType;

            $amp = $baseAmp * (random_int(85, 115) / 100.0);
            $dir = $curDir;
            $curDir = -$curDir;

            if ($segType === 'hullam') {
                $c1 = random_int(24, 32) / 100.0;
                $c2 = random_int(68, 76) / 100.0;
                $x1 = round($xs + $step * $c1, 1);
                $x2 = round($xs + $step * $c2, 1);
                $yCtrl = round($yMid + ($dir * $amp * 1.35), 1);
                $d .= "C {$x1} {$yCtrl}, {$x2} {$yCtrl}, " . round($xe, 1) . " {$yMid} ";
            } elseif ($segType === 'csucsos') {
                $peak = random_int(46, 54) / 100.0;
                $xPeak = round($xs + $step * $peak, 1);
                $yPeak = round($yMid + ($dir * $amp), 1);
                $d .= "L {$xPeak} {$yPeak} L " . round($xe, 1) . " {$yMid} ";
            } elseif ($segType === 'bastya') {
                $w1 = random_int(18, 25) / 100.0;
                $w2 = random_int(75, 82) / 100.0;
                $xw1 = round($xs + $step * $w1, 1);
                $xw2 = round($xs + $step * $w2, 1);
                $yWall = round($yMid + ($dir * $amp), 1);
                $d .= "L {$xw1} {$yMid} L {$xw1} {$yWall} L {$xw2} {$yWall} L {$xw2} {$yMid} L " . round($xe, 1) . " {$yMid} ";
            } else {
                $xm1 = round($xs + $step * 0.33, 1);
                $xm2 = round($xs + $step * 0.66, 1);
                $ys1 = round($yMid + ($dir * $amp * 0.55), 1);
                $ys2 = round($yMid + ($dir * $amp), 1);
                $d .= "L {$xm1} {$yMid} L {$xm1} {$ys1} L {$xm2} {$ys1} L {$xm2} {$ys2} L " . round($xe, 1) . " {$yMid} ";
            }
        }

        return [$d, $periods];
    }
};