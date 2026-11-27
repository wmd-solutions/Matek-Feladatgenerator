<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/labirintus_c.php
 * Funkció: Drop-in feladatlap modul — Számolós matematikai labirintus (C: Akkumulátor).
 *          A START mező számértékét lépésről lépésre módosítják az érintett cellák
 *          műveletei, amíg pontosan a CÉL mező számát nem kapjuk.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array INSTRUCTIONS = [
        "Indulj a <strong class='text-cyan-400 print:text-black'>START</strong> mezőn lévő számmal! Minden lépésnél végezd el az új mezőn látható műveletet úgy, hogy a végén pontosan a <strong class='text-emerald-400 print:text-black'>CÉL</strong>-ban lévő számot kapd!",
        "Göngyölítsd a számokat! A <strong class='text-cyan-400 print:text-black'>START</strong> számmal indulva a mezők folyamatosan növelik, csökkentik, szorozzák vagy osztják az értéked, amíg el nem éred a <strong class='text-emerald-400 print:text-black'>CÉL</strong> értékét!",
        "Akkumulátor küldetés: Kezdd a <strong class='text-cyan-400 print:text-black'>START</strong> számtól, és haladj szomszédos lépésekkel úgy, hogy az utolsó művelet után a <strong class='text-emerald-400 print:text-black'>CÉL</strong> száma jöjjön ki!",
    ];

    public function id(): string
    {
        return 'labirintus_c';
    }

    public function title(): string
    {
        return 'Labirintus (Akkumulátor)';
    }

    public function category(): string
    {
        return 'Kaland és Játék';
    }

    public function order(): int
    {
        return 30;
    }

    public function icon(): string
    {
        return 'fa-solid fa-battery-three-quarters';
    }

    public function description(): string
    {
        return 'Göngyölítsd a kezdőszámot lépésről lépésre a CÉL-ban megadott végeredményig';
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
    <div class="start"></div><div class="path"></div><div class="path"></div>
    <div></div><div></div><div class="path"></div>
    <div></div><div></div><div class="target"></div>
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
        $limit = $ctx->szuperKonnyu ? min($ctx->szamkor, 50) : max(12, $ctx->szamkor);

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
                $startVal = random_int(5, max(6, min($limit, 50)));
                $acc = $startVal;
                $pathLen = count($path);

                for ($i = 0; $i < $pathLen; $i++) {
                    [$cr, $cc] = $path[$i];
                    $grid[$cr][$cc]['is_path'] = 1;

                    if ($i === 0) {
                        $grid[$cr][$cc]['entry'] = 'START';
                        $grid[$cr][$cc]['math'] = (string) $startVal;
                    } elseif ($i === $pathLen - 1) {
                        $grid[$cr][$cc]['entry'] = 'CÉL';
                        $grid[$cr][$cc]['math'] = (string) $acc;
                    } else {
                        $opData = $this->getNextOperation($acc, $ops, $limit);
                        $grid[$cr][$cc]['math'] = $opData['str'];
                        $acc = $opData['new_acc'];
                    }
                }

                for ($cr = 0; $cr < $rows; $cr++) {
                    for ($cc = 0; $cc < $cols; $cc++) {
                        if (!isset($grid[$cr][$cc]['is_path'])) {
                            $grid[$cr][$cc]['is_path'] = 0;
                            $randOp = $ops[array_rand($ops)];
                            $randVal = ($randOp === '*' || $randOp === '/') ? random_int(2, 9) : random_int(1, 20);
                            $strOp = str_replace(['*', '/'], ['&middot;', ':'], $randOp);
                            $grid[$cr][$cc]['math'] = "{$strOp} {$randVal}";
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
                        $entryLabel = $cell['entry'] ?? null;

                        $selectedCls = ($entryLabel === 'START') ? ' user-selected' : '';
                        $html .= '<div class="maze-cell' . $selectedCls . '" data-is-path="' . $isPath . '">';

                        if ($entryLabel !== null) {
                            $entryCls = ($entryLabel === 'START') ? 'is-start' : 'is-goal';
                            $html .= '<div class="maze-entry ' . $entryCls . '">' . $this->esc($entryLabel) . '</div>';
                            $html .= '<div class="maze-math font-extrabold text-xl">' . $mathStr . '</div>';
                        } else {
                            $html .= '<div class="maze-math text-lg">' . $mathStr . '</div>';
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
     * @return array{str: string, new_acc: int}
     */
    private function getNextOperation(int $acc, array $ops, int $limit): array
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $op = $ops[array_rand($ops)];
            $val = 1;
            $newAcc = $acc;

            if ($op === '+') {
                if ($acc >= $limit) {
                    continue;
                }
                $val = random_int(1, max(1, $limit - $acc));
                $newAcc = $acc + $val;
            } elseif ($op === '-') {
                if ($acc <= 1) {
                    continue;
                }
                $val = random_int(1, $acc - 1);
                $newAcc = $acc - $val;
            } elseif ($op === '*') {
                if ($acc <= 1 || $acc > intdiv($limit, 2)) {
                    continue;
                }
                $maxMul = intdiv($limit, $acc);
                if ($maxMul < 2) {
                    continue;
                }
                $val = random_int(2, $maxMul);
                $newAcc = $acc * $val;
            } else {
                $divisors = [];
                for ($i = 2; $i <= $acc; $i++) {
                    if ($acc % $i === 0) {
                        $divisors[] = $i;
                    }
                }
                if ($divisors === []) {
                    continue;
                }
                $val = $divisors[array_rand($divisors)];
                $newAcc = intdiv($acc, $val);
            }

            if ($newAcc > 0 && $newAcc <= $limit) {
                $strOp = str_replace(['*', '/'], ['&middot;', ':'], $op);
                return [
                    'str'     => "{$strOp} {$val}",
                    'new_acc' => $newAcc,
                ];
            }
        }

        if ($acc > 2) {
            return ['str' => '- 1', 'new_acc' => $acc - 1];
        }
        return ['str' => '+ 1', 'new_acc' => $acc + 1];
    }
};