<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/labirintus_b.php
 * Funkció: Drop-in feladatlap modul — Számolós matematikai labirintus (B: Igaz/Hamis).
 *          Csak a matematikailag helyes egyenleteket tartalmazó szomszédos mezőkön
 *          lépkedve lehet eljutni a START-tól a CÉL-ig.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array INSTRUCTIONS = [
        "Indulj a <strong class='text-cyan-400 print:text-black'>START</strong> mezőről! Csak olyan szomszédos (fel, le, balra, jobbra) mezőre léphetsz, ahol az egyenlet IGAZ. Keresd meg az utat a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ig!",
        "Keresd az igazságot! Haladj a <strong class='text-cyan-400 print:text-black'>START</strong>-tól a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ig úgy, hogy mindig csak helyes egyenletre lépsz. A hibás állítások tévútra visznek!",
        "Igaz vagy Hamis? Zárd ki a hibás matematikai állításokat, és haladj végig a tökéletesen kiszámolt egyenleteken a <strong class='text-cyan-400 print:text-black'>START</strong>-tól a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ig!",
    ];

    public function id(): string
    {
        return 'labirintus_b';
    }

    public function title(): string
    {
        return 'Labirintus (Igaz/Hamis)';
    }

    public function category(): string
    {
        return 'Kaland és Játék';
    }

    public function order(): int
    {
        return 20;
    }

    public function icon(): string
    {
        return 'fa-solid fa-scale-balanced';
    }

    public function description(): string
    {
        return 'Lépkedj kizárólag az igaz matematikai egyenleteken a CÉL-ig';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function supportsSuperEasy(): bool
    {
        return true;
    }

    public function printOrientation(): string
    {
        return 'landscape';
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-maze">
    <div class="start"></div><div></div><div></div>
    <div class="path"></div><div class="path"></div><div></div>
    <div></div><div class="path"></div><div class="target"></div>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $meret = $ctx->enumIntParam('lab_meret', 5, [4, 5, 6, 7]);
        $ops = $ctx->stringListParam('lab_muveletek', ['+', '-', '*', '/'], ['+', '-']);

        $sizeOpts = [
            4 => '4 × 4 (Kicsi)',
            5 => '5 × 5 (Közepes)',
            6 => '6 × 6 (Nagy)',
            7 => '7 × 7 (Óriás)',
        ];

        return $this->renderSelectField('lab_meret', 'Rács mérete', $meret, $sizeOpts, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderOperationsCheckboxes('lab_muveletek', $ops);
    }

    public function generate(WorksheetContext $ctx): array
    {
        $labMeret = $ctx->enumIntParam('lab_meret', 5, [4, 5, 6, 7]);
        $ops = $ctx->stringListParam('lab_muveletek', ['+', '-', '*', '/'], ['+', '-']);
        $limit = $ctx->szuperKonnyu ? min($ctx->szamkor, 30) : max(10, $ctx->szamkor);

        $feladatokPerOldal = ($labMeret >= 6) ? 4 : 6;
        $gridColsClass = ($labMeret >= 6)
            ? 'grid-cols-1 md:grid-cols-2 print:grid-cols-2'
            : 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3 print:grid-cols-3';

        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $instrukcio = self::INSTRUCTIONS[array_rand(self::INSTRUCTIONS)];

            $html = '<div class="mb-4 p-3 rounded-xl bg-cyan-500/10 border-l-4 border-cyan-400 text-xs sm:text-sm print:border-black print:bg-transparent print:p-1 print:mb-2">'
                . '<strong class="mr-1"><i class="fa-solid fa-compass text-cyan-400 mr-1 no-print"></i>Szabály:</strong>'
                . $instrukcio
                . '</div>';

            $html .= '<div class="grid ' . $gridColsClass . ' gap-5 print:gap-3">';

            for ($idx = 0; $idx < $feladatokPerOldal; $idx++) {
                $rows = $labMeret;
                $cols = $labMeret;

                $path = [[0, 0]];
                $r = 0;
                $c = 0;
                while ($r < $rows - 1 || $c < $cols - 1) {
                    $choices = [];
                    if ($r < $rows - 1) {
                        $choices[] = [$r + 1, $c];
                    }
                    if ($c < $cols - 1) {
                        $choices[] = [$r, $c + 1];
                    }
                    [$r, $c] = $choices[array_rand($choices)];
                    $path[] = [$r, $c];
                }

                $grid = array_fill(0, $rows, array_fill(0, $cols, []));
                $pathLen = count($path);

                for ($i = 0; $i < $pathLen; $i++) {
                    [$cr, $cc] = $path[$i];
                    $grid[$cr][$cc]['is_path'] = 1;

                    if ($i === 0) {
                        $grid[$cr][$cc]['math'] = 'START';
                    } elseif ($i === $pathLen - 1) {
                        $grid[$cr][$cc]['math'] = 'CÉL';
                    } else {
                        $grid[$cr][$cc]['math'] = $this->generateEquation($ops, $limit, true, $ctx->nehezebb);
                    }
                }

                for ($cr = 0; $cr < $rows; $cr++) {
                    for ($cc = 0; $cc < $cols; $cc++) {
                        if (!isset($grid[$cr][$cc]['is_path'])) {
                            $grid[$cr][$cc]['is_path'] = 0;
                            $grid[$cr][$cc]['math'] = $this->generateEquation($ops, $limit, false, $ctx->nehezebb);
                        }
                    }
                }

                $labNum = $idx + 1;
                $html .= '<div class="page-break-avoid">';
                $html .= '<h4 class="text-center text-xs font-bold uppercase tracking-wider opacity-75 mb-1.5">Labirintus #' . $labNum . '</h4>';
                $html .= '<div class="maze-grid grid gap-1.5 print:gap-0.5" style="grid-template-columns: repeat(' . $cols . ', minmax(0, 1fr));">';

                for ($cr = 0; $cr < $rows; $cr++) {
                    for ($cc = 0; $cc < $cols; $cc++) {
                        $cell = $grid[$cr][$cc];
                        $isPath = (int) $cell['is_path'];
                        $mathStr = (string) $cell['math'];

                        $selectedCls = ($mathStr === 'START') ? ' user-selected' : '';
                        $mathExtraCls = $mathStr === 'START'
                            ? ' bg-slate-900 text-white font-black'
                            : ($mathStr === 'CÉL' ? ' is-goal font-black' : '');

                        $html .= '<div class="maze-cell' . $selectedCls . '" data-is-path="' . $isPath . '">';
                        $html .= '<div class="maze-math' . $mathExtraCls . '" style="font-size:0.98rem;">' . $mathStr . '</div>';
                        $html .= '</div>';
                    }
                }

                $html .= '</div></div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @param list<string> $ops
     */
    private function generateEquation(array $ops, int $limit, bool $isCorrect, bool $isHard): string
    {
        $op = $ops[array_rand($ops)];
        $safeLimit = max(4, $limit);

        if ($op === '+') {
            $res = random_int(2, $safeLimit);
            $a = random_int(1, $res - 1);
            $b = $res - $a;
        } elseif ($op === '-') {
            $a = random_int(2, $safeLimit);
            $b = random_int(1, $a - 1);
            $res = $a - $b;
        } elseif ($op === '*') {
            $maxF = max(2, (int) floor(sqrt($safeLimit)));
            $a = random_int(2, $maxF);
            $b = random_int(2, max(2, intdiv($safeLimit, $a)));
            $res = $a * $b;
        } else {
            $maxF = max(2, (int) floor(sqrt($safeLimit)));
            $b = random_int(2, $maxF);
            $res = random_int(2, max(2, intdiv($safeLimit, $b)));
            $a = $b * $res;
        }

        $actualRes = $res;
        if (!$isCorrect) {
            if ($isHard) {
                $diffs = [-10, -2, -1, 1, 2, 10];
                $res += $diffs[array_rand($diffs)];
            } else {
                $diff = random_int(2, 6);
                $res += random_int(0, 1) === 0 ? $diff : -$diff;
            }
            if ($res <= 0 || $res === $actualRes) {
                $res = $actualRes + random_int(1, 5);
            }
        }

        $strOp = str_replace(['*', '/'], ['&middot;', ':'], $op);
        return "{$a} {$strOp} {$b} = {$res}";
    }
};