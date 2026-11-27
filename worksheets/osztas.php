<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/osztas.php
 * Funkció: Drop-in feladatlap modul — Maradékos osztás és szorzásos ellenőrzés.
 *          - Normál mód: az ellenőrzésben a hányados előre meg van adva segítségként
 *          - Nehezített mód: az ellenőrzésben a hányadost és a maradékot is önállóan kell pótolni
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'osztas';
    }

    public function title(): string
    {
        return 'Maradékos osztás';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 40;
    }

    public function icon(): string
    {
        return 'fa-solid fa-divide';
    }

    public function description(): string
    {
        return 'Maradékos osztás gyakorlása visszaszorzásos ellenőrzéssel';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function miniPreviewHtml(): string
    {
        return '<div class="mini-preview"><span class="text-cyan-400">45</span> : <span class="text-cyan-400">7</span> = <span class="mini-box"></span> m. <span class="mini-box"></span></div>';
    }

    public function generate(WorksheetContext $ctx): array
    {
        $szamkor = max(12, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];
            $attempts = 0;

            while (count($oldalFeladatai) < $feladatokPerOldal && $attempts < 3000) {
                $attempts++;
                $maxDivisor = min(10, $szamkor - 1);
                $b = random_int(2, max(2, $maxDivisor));
                $a = random_int($b + 1, $szamkor);

                if ($a % $b !== 0) {
                    $oldalFeladatai[] = [
                        'A' => $a,
                        'B' => $b,
                        'E' => intdiv($a, $b),
                        'M' => $a % $b,
                    ];
                }
            }

            $html = '<div class="space-y-1">';
            foreach ($oldalFeladatai as $f) {
                $html .= '<div class="problem-row grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 items-center gap-y-2 gap-x-6">';

                // 1. Oszlop: Maradékos osztás
                $html .= '<div class="md:border-r md:border-slate-700/50 md:pr-4 print:border-r print:border-slate-300 print:pr-4 flex justify-center">';
                $html .= '<div class="problem flex items-center gap-1.5">';
                $html .= '<span>' . $f['A'] . ' : ' . $f['B'] . ' =</span>';
                $html .= '<input type="number" class="answer-box" style="width:52px" data-correct="' . $f['E'] . '">';
                $html .= '<span class="text-xs font-semibold opacity-70 mx-0.5">mar.</span>';
                $html .= '<input type="number" class="answer-box" style="width:48px" data-correct="' . $f['M'] . '">';
                $html .= '</div></div>';

                // 2. Oszlop: Szorzásos ellenőrzés
                $html .= '<div class="md:pl-4 print:pl-4 flex justify-center">';
                $html .= '<div class="problem flex items-center gap-1.5">';
                if ($ctx->nehezebb) {
                    $html .= '<input type="number" class="answer-box" style="width:52px" data-correct="' . $f['E'] . '">';
                    $html .= '<span>&middot; ' . $f['B'] . ' +</span>';
                    $html .= '<input type="number" class="answer-box" style="width:48px" data-correct="' . $f['M'] . '">';
                    $html .= '<span>= ' . $f['A'] . '</span>';
                } else {
                    $html .= '<span class="font-extrabold text-cyan-400 print:text-black">' . $f['E'] . '</span>';
                    $html .= '<span>&middot; ' . $f['B'] . ' +</span>';
                    $html .= '<input type="number" class="answer-box" style="width:48px" data-correct="' . $f['M'] . '">';
                    $html .= '<span>= ' . $f['A'] . '</span>';
                }
                $html .= '</div></div>';

                $html .= '</div>';
            }
            $html .= '</div>';

            $pages[] = $html;
        }

        return ['pages' => $pages];
    }
};