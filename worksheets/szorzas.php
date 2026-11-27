<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/szorzas.php
 * Funkció: Drop-in feladatlap modul — Szorzás gyakorlása a megadott számkörön belül.
 *          - Nehezített mód: valamelyik szorzótényező hiányzik az eredmény helyett
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'szorzas';
    }

    public function title(): string
    {
        return 'Szorzás gyakorlása';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 50;
    }

    public function icon(): string
    {
        return 'fa-solid fa-xmark';
    }

    public function description(): string
    {
        return 'Szorzótábla és két tényezős szorzások, nehezítettben hiányzó tényezővel';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function miniPreviewHtml(): string
    {
        return '<div class="mini-preview"><span class="text-cyan-400">8</span> &middot; <span class="mini-box"></span> = <span class="text-emerald-400">56</span></div>';
    }

    public function generate(WorksheetContext $ctx): array
    {
        $szamkor = max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];
            $attempts = 0;

            while (count($oldalFeladatai) < $feladatokPerOldal && $attempts < 2500) {
                $attempts++;
                $upperA = max(2, intdiv($szamkor, 2));
                $a = random_int(2, $upperA);
                $maxB = intdiv($szamkor, $a);

                if ($maxB >= 2) {
                    $b = random_int(2, $maxB);
                    $c = $a * $b;
                    $hianyzo = $ctx->nehezebb ? random_int(0, 1) : -1;

                    $oldalFeladatai[] = [
                        'A'       => $a,
                        'B'       => $b,
                        'C'       => $c,
                        'hianyzo' => $hianyzo,
                    ];
                }
            }

            $half = (int) ceil(count($oldalFeladatai) / 2);
            $columns = array_chunk($oldalFeladatai, max(1, $half));

            $html = '<div class="grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 gap-x-8">';
            foreach ($columns as $colIdx => $colTasks) {
                $borderCls = $colIdx === 0 ? 'md:border-r md:border-slate-700/50 md:pr-4 print:border-r print:border-slate-300 print:pr-4' : 'md:pl-4 print:pl-4';
                $html .= '<div class="' . $borderCls . '">';

                foreach ($colTasks as $f) {
                    $html .= '<div class="problem-row flex items-center justify-center">';
                    $html .= '<div class="problem flex items-center gap-2">';

                    if ($f['hianyzo'] === 0) {
                        $html .= '<input type="number" class="answer-box" data-correct="' . $f['A'] . '">';
                    } else {
                        $html .= '<span>' . $f['A'] . '</span>';
                    }

                    $html .= '<span>&middot;</span>';

                    if ($f['hianyzo'] === 1) {
                        $html .= '<input type="number" class="answer-box" data-correct="' . $f['B'] . '">';
                    } else {
                        $html .= '<span>' . $f['B'] . '</span>';
                    }

                    $html .= '<span>=</span>';

                    if ($f['hianyzo'] === -1) {
                        $html .= '<input type="number" class="answer-box" data-correct="' . $f['C'] . '">';
                    } else {
                        $html .= '<span class="font-extrabold text-cyan-400 print:text-black">' . $f['C'] . '</span>';
                    }

                    $html .= '</div></div>';
                }

                $html .= '</div>';
            }
            $html .= '</div>';

            $pages[] = $html;
        }

        return ['pages' => $pages];
    }
};