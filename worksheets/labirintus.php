<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/a
 * Funkció: Drop-in feladatlap modul — Számolós matematikai labirintus (A: Követő).
 *          A mezőn lévő művelet eredménye adja meg a következő szomszédos mező
 *          belépőszámát a START-tól a CÉL-ig. Fekvő A4 nyomtatásra optimalizálva.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array INSTRUCTIONS = [
        "Indulj a <strong class='text-cyan-400 print:text-black'>START</strong> mezőről! Számold ki az ott lévő műveletet, majd lépj a helyes eredményt tartalmazó szomszédos (fel, le, balra, jobbra) mezőre a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ig!",
        "Készen állsz? A <strong class='text-cyan-400 print:text-black'>START</strong> celláról indulva minden mezőn egy feladatot találsz. A helyes válasz megmutatja, merre kell tovább lépned a <strong class='text-emerald-400 print:text-black'>CÉL</strong> felé!",
        "Kövesd a helyes számokat! A <strong class='text-cyan-400 print:text-black'>START</strong>-tól kezdve végezd el a műveleteket. Csak arra a szomszédos cellára léphetsz, amelyik a feladatod helyes eredményét mutatja.",
        "Matematikai küldetés: Indulj a <strong class='text-cyan-400 print:text-black'>START</strong> felirattól, számolj pontosan, és kövesd az eredményeket a mezőkön keresztül a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ig!",
        "Vigyázz a zsákutcákkal! Oldd meg a műveletet a <strong class='text-cyan-400 print:text-black'>START</strong> cellán, majd lépj arra a szomszédos mezőre, ahol az eredményt látod. A hibás számok tévútra visznek!",
        "A matematika az iránytűd! A <strong class='text-cyan-400 print:text-black'>START</strong> mező művelete megadja, merre léphetsz. Keresd meg a szomszédok között a helyes választ, amíg el nem éred a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-t!",
    ];

    public function id(): string
    {
        return 'labirintus';
    }

    public function title(): string
    {
        return 'Labirintus (Követő)';
    }

    public function category(): string
    {
        return 'Kaland és Játék';
    }

    public function order(): int
    {
        return 10;
    }

    public function icon(): string
    {
        return 'fa-solid fa-route';
    }

    public function description(): string
    {
        return 'Kövesd a műveletek eredményeit a szomszédos mezőkön a START-tól a CÉL-ig';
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
    <div class="start"></div><div class="path"></div><div></div>
    <div></div><div class="path"></div><div></div>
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

                // Monoton út generálása (0,0) -> (rows-1, cols-1)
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
                    $next = $choices[array_rand($choices)];
                    [$r, $c] = $next;
                    $path[] = [$r, $c];
                }

                $grid = array_fill(0, $rows, array_fill(0, $cols, []));
                $pathLen = count($path);

                for ($i = 0; $i < $pathLen; $i++) {
                    [$cr, $cc] = $path[$i];
                    $grid[$cr][$cc]['is_path'] = 1;

                    if ($i === 0) {
                        $grid[$cr][$cc]['entry_num'] = 'START';
                    } else {
                        [$pr, $pc] = $path[$i - 1];
                        $grid[$cr][$cc]['entry_num'] = $grid[$pr][$pc]['correct_answer'];
                    }

                    if ($i === $pathLen - 1) {
                        $grid[$cr][$cc]['math'] = 'CÉL';
                        $grid[$cr][$cc]['correct_answer'] = 0;
                    } else {
                        $math = $this->generateSimpleMath($ops, $limit);
                        $grid[$cr][$cc]['math'] = $math['str'];
                        $grid[$cr][$cc]['correct_answer'] = $math['res'];
                    }
                }

                // Zsákutca / csali mezők kitöltése úgy, hogy ne vezessenek félre egyértelműen
                for ($cr = 0; $cr < $rows; $cr++) {
                    for ($cc = 0; $cc < $cols; $cc++) {
                        if (isset($grid[$cr][$cc]['is_path'])) {
                            continue;
                        }
                        $grid[$cr][$cc]['is_path'] = 0;
                        $math = $this->generateSimpleMath($ops, $limit);
                        $grid[$cr][$cc]['math'] = $math['str'];
                        $grid[$cr][$cc]['correct_answer'] = $math['res'];

                        $forbidden = [];
                        $neighbors = [];
                        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as $d) {
                            $nr = $cr + $d[0];
                            $nc = $cc + $d[1];
                            if ($nr >= 0 && $nr < $rows && $nc >= 0 && $nc < $cols) {
                                $neighbors[] = [$nr, $nc];
                                if (isset($grid[$nr][$nc]['correct_answer'])) {
                                    $forbidden[] = (int) $grid[$nr][$nc]['correct_answer'];
                                }
                            }
                        }

                        $pn = $neighbors[array_rand($neighbors)];
                        $targetRes = (int) ($grid[$pn[0]][$pn[1]]['correct_answer'] ?? random_int(5, $limit));
                        if ($targetRes <= 0) {
                            $targetRes = random_int(5, $limit);
                        }

                        $fakeAns = $targetRes + 3;
                        for ($tries = 0; $tries < 50; $tries++) {
                            if ($ctx->nehezebb) {
                                $diffs = [-10, -2, -1, 1, 2, 10];
                                $cand = $targetRes + $diffs[array_rand($diffs)];
                            } else {
                                $diff = random_int(3, 10);
                                $cand = random_int(0, 1) === 0 ? ($targetRes + $diff) : ($targetRes - $diff);
                            }
                            if ($cand <= 0) {
                                $cand = $targetRes + random_int(1, 6);
                            }
                            if (!in_array($cand, $forbidden, true)) {
                                $fakeAns = $cand;
                                break;
                            }
                            if ($tries === 49) {
                                $fakeAns = $limit + random_int(50, 250) + $cr + $cc;
                            }
                        }

                        $grid[$cr][$cc]['entry_num'] = $fakeAns;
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
                        $entry = (string) $cell['entry_num'];
                        $mathStr = (string) $cell['math'];

                        $selectedCls = ($entry === 'START') ? ' user-selected' : '';
                        $html .= '<div class="maze-cell' . $selectedCls . '" data-is-path="' . $isPath . '">';

                        if ($entry === 'START') {
                            $html .= '<div class="maze-entry is-start">START</div>';
                        } else {
                            $html .= '<div class="maze-entry">' . $this->esc($entry) . '</div>';
                        }

                        if ($mathStr === 'CÉL') {
                            $html .= '<div class="maze-math is-goal font-black">CÉL</div>';
                        } else {
                            $html .= '<div class="maze-math">' . $mathStr . '</div>';
                        }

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
     * @return array{str: string, res: int}
     */
    private function generateSimpleMath(array $ops, int $limit): array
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

        $strOp = str_replace(['*', '/'], ['&middot;', ':'], $op);
        return [
            'str' => "{$a} {$strOp} {$b}",
            'res' => $res,
        ];
    }
};