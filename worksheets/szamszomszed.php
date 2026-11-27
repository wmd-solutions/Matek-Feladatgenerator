<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/szamszomszed.php
 * Funkció: Drop-in feladatlap modul — Számszomszédok keresése
 *          választható (10-es, 100-as, 1000-es) léptékkel: [Alsó] < [Szám] < [Felső].
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'szamszomszed';
    }

    public function title(): string
    {
        return 'Számszomszédok';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 70;
    }

    public function icon(): string
    {
        return 'fa-solid fa-code-compare';
    }

    public function description(): string
    {
        return 'Tízes, százas és ezres alsó-felső számszomszédok meghatározása';
    }

    public function miniPreviewHtml(): string
    {
        return '<div class="mini-preview"><span class="mini-box" style="width:40px"></span> &lt; <span class="text-amber-400">156</span> &lt; <span class="mini-box" style="width:40px"></span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $leptek = $ctx->enumIntParam('szomszed_leptek', 10, [10, 100, 1000]);
        $opts = [
            10   => '10-es szomszédok',
            100  => '100-as szomszédok',
            1000 => '1000-es szomszédok',
        ];

        return $this->renderSelectField('szomszed_leptek', 'Számszomszéd lépték', $leptek, $opts, 'col-span-12 sm:col-span-6 lg:col-span-3');
    }

    public function generate(WorksheetContext $ctx): array
    {
        $leptek = $ctx->enumIntParam('szomszed_leptek', 10, [10, 100, 1000]);
        $szamkor = max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];

            while (count($oldalFeladatai) < $feladatokPerOldal) {
                $minVal = $leptek + 1;
                $maxVal = $szamkor - 1;

                $szam = ($maxVal < $minVal)
                    ? random_int(1, $szamkor)
                    : random_int($minVal, $maxVal);

                if ($szam % $leptek === 0) {
                    $szam += random_int(1, $leptek - 1);
                    if ($szam > $szamkor && $szam > $leptek) {
                        $szam -= $leptek;
                    }
                }

                $also = (int) (floor($szam / $leptek) * $leptek);
                $felso = (int) (ceil($szam / $leptek) * $leptek);
                if ($also === $felso) {
                    $felso += $leptek;
                }

                $oldalFeladatai[] = [
                    'szam'  => $szam,
                    'also'  => $also,
                    'felso' => $felso,
                ];
            }

            $half = (int) ceil(count($oldalFeladatai) / 2);
            $columns = array_chunk($oldalFeladatai, max(1, $half));

            $html = '<div class="grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 gap-x-8">';
            foreach ($columns as $colIdx => $colTasks) {
                $borderCls = $colIdx === 0 ? 'md:border-r md:border-slate-700/50 md:pr-4 print:border-r print:border-slate-300 print:pr-4' : 'md:pl-4 print:pl-4';
                $html .= '<div class="' . $borderCls . '">';

                foreach ($colTasks as $f) {
                    $html .= '<div class="problem-row flex items-center justify-center">';
                    $html .= '<div class="problem flex items-center gap-2.5">';
                    $html .= '<input type="number" class="answer-box" style="width:72px" data-correct="' . $f['also'] . '" placeholder="&lt;">';
                    $html .= '<span class="font-extrabold text-xl text-cyan-400 print:text-black text-center min-w-[70px]">' . $f['szam'] . '</span>';
                    $html .= '<input type="number" class="answer-box" style="width:72px" data-correct="' . $f['felso'] . '" placeholder="&gt;">';
                    $html .= '</div></div>';
                }

                $html .= '</div>';
            }
            $html .= '</div>';

            $pages[] = $html;
        }

        return [
            'pages'    => $pages,
            'subtitle' => "{$leptek}-es lépték",
        ];
    }
};