<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/kerekites.php
 * Funkció: Drop-in feladatlap modul — Kerekítés gyakorlása háromoszlopos
 *          elrendezésben: [Bal kerekítés] [Szám] [Jobb kerekítés] (10, 100, 1000).
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'kerekites';
    }

    public function title(): string
    {
        return 'Kerekítés gyakorlása';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 60;
    }

    public function icon(): string
    {
        return 'fa-solid fa-arrows-left-right-to-line';
    }

    public function description(): string
    {
        return 'Számok kerekítése tízesekre, százasokra és ezresekre';
    }

    public function miniPreviewHtml(): string
    {
        return '<div class="mini-preview"><span class="mini-box" style="width:44px"></span> &approx; <span class="text-amber-400">73</span> &approx; <span class="mini-box" style="width:44px"></span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $bal = $ctx->enumIntParam('kerekites_bal', 10, [10, 100, 1000]);
        $jobb = $ctx->enumIntParam('kerekites_jobb', 100, [10, 100, 1000]);
        $opts = [
            10   => '10-esekre',
            100  => '100-asokra',
            1000 => '1000-esekre',
        ];

        return $this->renderSelectField('kerekites_bal', 'Bal kerekítés', $bal, $opts, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderSelectField('kerekites_jobb', 'Jobb kerekítés', $jobb, $opts, 'col-span-6 sm:col-span-4 lg:col-span-2');
    }

    public function generate(WorksheetContext $ctx): array
    {
        $balLeptek = $ctx->enumIntParam('kerekites_bal', 10, [10, 100, 1000]);
        $jobbLeptek = $ctx->enumIntParam('kerekites_jobb', 100, [10, 100, 1000]);
        $szamkor = max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];
            while (count($oldalFeladatai) < $feladatokPerOldal) {
                $szam = random_int(5, $szamkor);
                $oldalFeladatai[] = [
                    'szam'       => $szam,
                    'bal_ertek'  => (int) (round($szam / $balLeptek) * $balLeptek),
                    'jobb_ertek' => (int) (round($szam / $jobbLeptek) * $jobbLeptek),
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
                    $html .= '<div class="problem flex items-center gap-3">';
                    $html .= '<input type="number" class="answer-box" style="width:72px" data-correct="' . $f['bal_ertek'] . '" placeholder="&approx;' . $balLeptek . '">';
                    $html .= '<span class="font-extrabold text-xl text-cyan-400 print:text-black text-center min-w-[64px]">' . $f['szam'] . '</span>';
                    $html .= '<input type="number" class="answer-box" style="width:72px" data-correct="' . $f['jobb_ertek'] . '" placeholder="&approx;' . $jobbLeptek . '">';
                    $html .= '</div></div>';
                }

                $html .= '</div>';
            }
            $html .= '</div>';

            $pages[] = $html;
        }

        return [
            'pages'    => $pages,
            'subtitle' => "{$balLeptek}-es és {$jobbLeptek}-es kerekítés",
        ];
    }
};