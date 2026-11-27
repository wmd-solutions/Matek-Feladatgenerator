<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/ora.php
 * Funkció: Drop-in feladatlap modul — Analóg (SVG számlapos) és Digitális (24h -> 12h + DE/DU)
 *          óra leolvasásának gyakorlása, szigorú 5×2-es A4 nyomtatási ráccsal.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'ora';
    }

    public function title(): string
    {
        return 'Óra gyakorlás';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 100;
    }

    public function icon(): string
    {
        return 'fa-regular fa-clock';
    }

    public function description(): string
    {
        return 'Analóg óramutatók leolvasása és 24 órás digitális idő átváltása (DE / DU)';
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
<div class="mini-preview">
    <svg viewBox="0 0 80 80" width="68" height="68" class="mx-auto" xmlns="http://www.w3.org/2000/svg">
        <circle cx="40" cy="40" r="35" fill="none" stroke="currentColor" stroke-width="2.5" opacity="0.7"/>
        <line x1="40" y1="40" x2="53" y2="26" stroke="#22d3ee" stroke-width="3.5" stroke-linecap="round"/>
        <line x1="40" y1="40" x2="54" y2="51" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        <circle cx="40" cy="40" r="3" fill="#22d3ee"/>
    </svg>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $oraTipus = $ctx->stringParam('ora_tipus', 'analog', ['analog', 'digital', 'vegyes']);
        $opts = [
            'analog'  => 'Analóg óra (mutatók → számok)',
            'digital' => 'Digitális óra (24h → 12h)',
            'vegyes'  => 'Vegyes (Analóg + Digitális)',
        ];

        return $this->renderSelectField(
            'ora_tipus',
            'Óra típusa',
            $oraTipus,
            $opts,
            'col-span-12 sm:col-span-6 lg:col-span-4',
            'Nehezített módban 1 perces pontossággal!'
        );
    }

    public function generate(WorksheetContext $ctx): array
    {
        $oraTipus = $ctx->stringParam('ora_tipus', 'analog', ['analog', 'digital', 'vegyes']);
        $feladatokPerOldal = 10;
        $pages = [];
        $probCounter = 0;

        $printCss = <<<HTML
<style>
@media print {
    .clock-grid-wrap { display: grid !important; grid-template-columns: 1fr 1fr !important; gap: 14px 18px !important; }
    .clock-svg { width: 108px !important; height: 108px !important; }
    .del-radio + .del-pill::before { content: "☐ "; }
    .del-radio:checked + .del-pill::before { content: "☑ "; }
}
</style>
HTML;

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $html = $p === 0 ? $printCss : '';
            $html .= '<div class="clock-grid-wrap grid grid-cols-1 md:grid-cols-2 gap-4">';

            for ($i = 0; $i < $feladatokPerOldal; $i++) {
                $mode = $oraTipus === 'vegyes'
                    ? (random_int(0, 1) === 0 ? 'analog' : 'digital')
                    : $oraTipus;

                if ($ctx->szuperKonnyu) {
                    $perc = 0;
                } elseif ($ctx->nehezebb) {
                    $perc = random_int(0, 59);
                } else {
                    $perc = random_int(0, 11) * 5;
                }

                $ora = random_int(0, 23);
                $delElott = ($ora < 12);
                $delLabel = $delElott ? 'DE' : 'DU';
                $delIcon = $delElott ? 'fa-sun text-amber-400' : 'fa-moon text-indigo-400';

                $html .= '<div class="problem-row border border-slate-700/40 print:border-slate-300 rounded-xl p-3 flex items-center justify-center gap-3 flex-wrap">';

                if ($mode === 'analog') {
                    $oraStr = str_pad((string) $ora, 2, '0', STR_PAD_LEFT);
                    $percStr = str_pad((string) $perc, 2, '0', STR_PAD_LEFT);

                    $html .= $this->buildClockSvg($ora, $perc);
                    $html .= '<div class="flex items-center gap-1.5">';
                    $html .= '<span class="px-2 py-1 rounded-md text-xs font-extrabold bg-slate-800 text-slate-200 border border-slate-700 print:bg-white print:text-black print:border-black"><i class="fa-solid ' . $delIcon . ' mr-1 print:hidden"></i>' . $delLabel . '</span>';
                    $html .= '<input type="number" class="answer-box" style="width:46px" min="0" max="23" data-correct="' . $oraStr . '" placeholder="ó">';
                    $html .= '<span class="font-black text-lg">:</span>';
                    $html .= '<input type="number" class="answer-box" style="width:46px" min="0" max="59" data-correct="' . $percStr . '" placeholder="pp">';
                    $html .= '</div>';
                } else {
                    $ora12 = $ora % 12;
                    if ($ora12 === 0) {
                        $ora12 = 12;
                    }
                    $ora24Str = str_pad((string) $ora, 2, '0', STR_PAD_LEFT);
                    $percStr = str_pad((string) $perc, 2, '0', STR_PAD_LEFT);
                    $delFull = $delElott ? 'délelőtt' : 'délután';
                    $uid = 'del_' . $p . '_' . $probCounter;

                    $html .= '<div class="digital-display print:bg-white print:text-black print:border-black">' . $ora24Str . ':' . $percStr . '</div>';
                    $html .= '<span class="font-bold opacity-60">→</span>';
                    $html .= '<div class="flex items-center gap-1.5 flex-wrap justify-center">';
                    $html .= '<input type="number" class="answer-box" style="width:44px" min="1" max="12" data-correct="' . $ora12 . '" placeholder="ó">';
                    $html .= '<span class="font-black text-lg">:</span>';
                    $html .= '<input type="number" class="answer-box" style="width:44px" min="0" max="59" data-correct="' . $percStr . '" placeholder="pp">';

                    $html .= '<div class="del-selector inline-flex items-center gap-1 ml-1">';
                    $html .= '<input type="hidden" class="del-input" data-correct="' . $delFull . '" value="">';
                    $html .= '<label class="cursor-pointer"><input type="radio" name="' . $uid . '" value="délelőtt" class="sr-only del-radio peer"><span class="del-pill px-2 py-1 rounded-md text-xs font-bold border border-slate-600 peer-checked:bg-amber-500 peer-checked:text-slate-950 peer-checked:border-amber-400 print:border-black print:text-black">DE</span></label>';
                    $html .= '<label class="cursor-pointer"><input type="radio" name="' . $uid . '" value="délután" class="sr-only del-radio peer"><span class="del-pill px-2 py-1 rounded-md text-xs font-bold border border-slate-600 peer-checked:bg-indigo-500 peer-checked:text-white peer-checked:border-indigo-400 print:border-black print:text-black">DU</span></label>';
                    $html .= '</div></div>';
                }

                $html .= '</div>';
                $probCounter++;
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    private function buildClockSvg(int $hour, int $minute): string
    {
        $cx = 110;
        $cy = 110;
        $r = 100;
        $hourAngle = ($hour % 12) * 30 + $minute * 0.5;
        $minAngle = $minute * 6;

        $svg = '<svg class="clock-svg" viewBox="0 0 220 220" xmlns="http://www.w3.org/2000/svg">';
        $svg .= '<circle cx="110" cy="110" r="100" class="clock-face"/>';
        $svg .= '<circle cx="110" cy="110" r="98" class="clock-face-inner"/>';

        for ($i = 1; $i <= 12; $i++) {
            $angle = deg2rad($i * 30 - 90);
            $x = round($cx + ($r - 24) * cos($angle), 1);
            $y = round($cy + ($r - 24) * sin($angle), 1);
            $svg .= '<text x="' . $x . '" y="' . $y . '" text-anchor="middle" dominant-baseline="central" class="clock-number">' . $i . '</text>';

            $tx1 = round($cx + ($r - 2) * cos($angle), 1);
            $ty1 = round($cy + ($r - 2) * sin($angle), 1);
            $tx2 = round($cx + ($r - 12) * cos($angle), 1);
            $ty2 = round($cy + ($r - 12) * sin($angle), 1);
            $svg .= '<line x1="' . $tx1 . '" y1="' . $ty1 . '" x2="' . $tx2 . '" y2="' . $ty2 . '" class="clock-tick"/>';
        }

        for ($m = 0; $m < 60; $m++) {
            if ($m % 5 === 0) {
                continue;
            }
            $angle = deg2rad($m * 6 - 90);
            $tx1 = round($cx + ($r - 2) * cos($angle), 1);
            $ty1 = round($cy + ($r - 2) * sin($angle), 1);
            $tx2 = round($cx + ($r - 6) * cos($angle), 1);
            $ty2 = round($cy + ($r - 6) * sin($angle), 1);
            $svg .= '<line x1="' . $tx1 . '" y1="' . $ty1 . '" x2="' . $tx2 . '" y2="' . $ty2 . '" class="clock-tick-min"/>';
        }

        $hRad = deg2rad($hourAngle - 90);
        $hx = round($cx + ($r * 0.55) * cos($hRad), 1);
        $hy = round($cy + ($r * 0.55) * sin($hRad), 1);
        $svg .= '<line x1="110" y1="110" x2="' . $hx . '" y2="' . $hy . '" class="clock-hand-hour"/>';

        $mRad = deg2rad($minAngle - 90);
        $mx = round($cx + ($r * 0.82) * cos($mRad), 1);
        $my = round($cy + ($r * 0.82) * sin($mRad), 1);
        $svg .= '<line x1="110" y1="110" x2="' . $mx . '" y2="' . $my . '" class="clock-hand-minute"/>';

        $svg .= '<circle cx="110" cy="110" r="6" class="clock-center"/>';
        $svg .= '<circle cx="110" cy="110" r="2" class="clock-center-dot"/>';
        $svg .= '</svg>';

        return $svg;
    }
};