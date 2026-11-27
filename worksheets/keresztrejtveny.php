<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/keresztrejtveny.php
 * Funkció: Drop-in feladatlap modul — Egymást keresztező matematikai egyenletekből
 *          felépülő keresztrejtvény generátor (5, 8, 12 vagy 16 egyenletes méretben).
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'keresztrejtveny';
    }

    public function title(): string
    {
        return 'Matek Keresztrejtvény';
    }

    public function category(): string
    {
        return 'Kaland és Játék';
    }

    public function order(): int
    {
        return 40;
    }

    public function icon(): string
    {
        return 'fa-solid fa-table-cells';
    }

    public function description(): string
    {
        return 'Egymást vízszintesen és függőlegesen keresztező matematikai egyenletek';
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
<div class="mini-preview flex items-center justify-center gap-1 text-base">
    <span class="mini-box flex items-center justify-center text-cyan-400" style="width:28px;height:28px;border-style:solid">8</span>
    <span>&middot;</span>
    <span class="mini-box flex items-center justify-center text-cyan-400" style="width:28px;height:28px;border-style:solid">4</span>
    <span>=</span>
    <span class="mini-box flex items-center justify-center text-emerald-400" style="width:32px;height:28px"></span>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $meret = $ctx->enumIntParam('cw_meret', 8, [5, 8, 12, 16]);
        $ops = $ctx->stringListParam('cw_muveletek', ['+', '-', '*', '/'], ['+', '-']);

        $sizeOpts = [
            5  => 'Kicsi (5 egyenlet)',
            8  => 'Közepes (8 egyenlet)',
            12 => 'Nagy (12 egyenlet)',
            16 => 'Óriás (16 egyenlet)',
        ];

        return $this->renderSelectField('cw_meret', 'Rejtvény mérete', $meret, $sizeOpts, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderOperationsCheckboxes('cw_muveletek', $ops);
    }

    public function generate(WorksheetContext $ctx): array
    {
        $cwMeret = $ctx->enumIntParam('cw_meret', 8, [5, 8, 12, 16]);
        $ops = $ctx->stringListParam('cw_muveletek', ['+', '-', '*', '/'], ['+', '-']);

        $limit = $ctx->szamkor;
        if ($ctx->szuperKonnyu) {
            $limit = min($limit, 50);
        } elseif ($ctx->nehezebb) {
            $limit = min(200_000, $limit * 2);
        }
        $limit = max(10, $limit);

        $feladatokPerOldal = ($cwMeret >= 12) ? 2 : 4;
        $colClass = ($cwMeret >= 12)
            ? 'grid-cols-1 print:grid-cols-2'
            : 'grid-cols-1 lg:grid-cols-2 print:grid-cols-2';

        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];

            while (count($oldalFeladatai) < $feladatokPerOldal) {
                $h = 25;
                $w = 25;
                /** @var array<int, array<int, int|string|null>> $grid */
                $grid = array_fill(0, $h, array_fill(0, $w, null));
                $placedEqs = [];
                $anchors = [];

                $eq = $this->generateRandomEquation($ops, $limit);
                $startR = intdiv($h, 2);
                $startC = intdiv($w, 2) - 2;
                $this->placeEquation($grid, $eq, $startR, $startC, 0);
                $placedEqs[] = ['r' => $startR, 'c' => $startC, 'dir' => 0, 'eq' => $eq];

                foreach ([0, 2, 4] as $pos) {
                    $anchors[] = [
                        'r'   => $startR,
                        'c'   => $startC + $pos,
                        'val' => (int) $eq[$pos],
                        'dir' => 0,
                    ];
                }

                $placed = 1;
                $attempts = 0;

                while ($placed < $cwMeret && $attempts < 1000 && $anchors !== []) {
                    $attempts++;
                    $anchorIdx = array_rand($anchors);
                    $anchor = $anchors[$anchorIdx];

                    $newDir = 1 - $anchor['dir'];
                    $positions = [0, 2, 4];
                    $newPos = $positions[array_rand($positions)];

                    $candR = $anchor['r'] - ($newDir === 1 ? $newPos : 0);
                    $candC = $anchor['c'] - ($newDir === 0 ? $newPos : 0);

                    if (
                        $candR < 0 || $candC < 0
                        || $candR + ($newDir === 1 ? 4 : 0) >= $h
                        || $candC + ($newDir === 0 ? 4 : 0) >= $w
                    ) {
                        continue;
                    }

                    $candEq = $this->generateEquationForTarget((int) $anchor['val'], $newPos, $ops, $limit);
                    if ($candEq === null) {
                        continue;
                    }

                    if ($this->canPlace($grid, $candEq, $candR, $candC, $newDir, $h, $w)) {
                        $this->placeEquation($grid, $candEq, $candR, $candC, $newDir);
                        $placedEqs[] = ['r' => $candR, 'c' => $candC, 'dir' => $newDir, 'eq' => $candEq];

                        foreach ([0, 2, 4] as $pos) {
                            if ($pos !== $newPos) {
                                $anchors[] = [
                                    'r'   => $candR + ($newDir === 1 ? $pos : 0),
                                    'c'   => $candC + ($newDir === 0 ? $pos : 0),
                                    'val' => (int) $candEq[$pos],
                                    'dir' => $newDir,
                                ];
                            }
                        }

                        unset($anchors[$anchorIdx]);
                        $placed++;
                    }
                }

                // Bounding box meghatározása
                $minR = $h;
                $maxR = 0;
                $minC = $w;
                $maxC = 0;

                for ($r = 0; $r < $h; $r++) {
                    for ($c = 0; $c < $w; $c++) {
                        if ($grid[$r][$c] !== null) {
                            $minR = min($minR, $r);
                            $maxR = max($maxR, $r);
                            $minC = min($minC, $c);
                            $maxC = max($maxC, $c);
                        }
                    }
                }

                if ($minR > $maxR) {
                    continue;
                }

                $hiddenCells = [];
                foreach ($placedEqs as $eqData) {
                    $positions = [0, 2, 4];
                    $pos = $ctx->szuperKonnyu ? 4 : $positions[array_rand($positions)];
                    $hr = $eqData['r'] + ($eqData['dir'] === 1 ? $pos : 0);
                    $hc = $eqData['c'] + ($eqData['dir'] === 0 ? $pos : 0);
                    $hiddenCells["{$hr},{$hc}"] = true;
                }

                $cellSize = ($cwMeret >= 12) ? '36px' : '44px';
                $cwNum = count($oldalFeladatai) + 1;
                $colsSpan = $maxC - $minC + 1;

                $cwHtml = '<div class="page-break-avoid">';
                $cwHtml .= '<h4 class="text-center text-xs font-bold uppercase tracking-wider opacity-75 mb-2">Rejtvény #' . $cwNum . '</h4>';
                $cwHtml .= '<div class="cw-container">';
                $cwHtml .= '<div class="cw-grid" style="grid-template-columns: repeat(' . $colsSpan . ', ' . $cellSize . '); grid-auto-rows: ' . $cellSize . ';">';

                for ($r = $minR; $r <= $maxR; $r++) {
                    for ($c = $minC; $c <= $maxC; $c++) {
                        $val = $grid[$r][$c];
                        if ($val === null) {
                            $cwHtml .= '<div class="cw-empty"></div>';
                        } elseif (is_int($val) || is_numeric((string) $val)) {
                            if (isset($hiddenCells["{$r},{$c}"])) {
                                $cwHtml .= '<div class="cw-cell cw-num"><input type="text" inputmode="numeric" class="answer-box" data-correct="' . $val . '" autocomplete="off"></div>';
                            } else {
                                $cwHtml .= '<div class="cw-cell cw-num">' . $val . '</div>';
                            }
                        } else {
                            $dispOp = str_replace(['*', '/'], ['&middot;', ':'], (string) $val);
                            $cwHtml .= '<div class="cw-cell cw-op">' . $dispOp . '</div>';
                        }
                    }
                }

                $cwHtml .= '</div></div></div>';
                $oldalFeladatai[] = $cwHtml;
            }

            $html = '<div class="grid ' . $colClass . ' gap-6 items-start">'
                . implode('', $oldalFeladatai)
                . '</div>';

            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @param list<string> $ops
     * @return array{0: int, 1: string, 2: int, 3: string, 4: int}
     */
    private function generateRandomEquation(array $ops, int $limit): array
    {
        $op = $ops[array_rand($ops)];
        if ($op === '+') {
            $res = random_int(2, $limit);
            $a = random_int(1, $res - 1);
            return [$a, '+', $res - $a, '=', $res];
        }
        if ($op === '-') {
            $a = random_int(2, $limit);
            $b = random_int(1, $a - 1);
            return [$a, '-', $b, '=', $a - $b];
        }
        if ($op === '*') {
            $maxF = max(2, (int) floor(sqrt($limit)));
            $a = random_int(2, $maxF);
            $b = random_int(2, max(2, intdiv($limit, $a)));
            return [$a, '*', $b, '=', $a * $b];
        }

        $maxF = max(2, (int) floor(sqrt($limit)));
        $b = random_int(2, $maxF);
        $res = random_int(2, max(2, intdiv($limit, $b)));
        return [$b * $res, '/', $b, '=', $res];
    }

    /**
     * @param list<string> $ops
     * @return array{0: int, 1: string, 2: int, 3: string, 4: int}|null
     */
    private function generateEquationForTarget(int $target, int $pos, array $ops, int $limit): ?array
    {
        if ($target < 1) {
            return null;
        }

        $valid = [];
        foreach ($ops as $op) {
            if ($op === '+') {
                if ($pos === 0 && $target < $limit) {
                    $b = random_int(1, $limit - $target);
                    $valid[] = [$target, '+', $b, '=', $target + $b];
                } elseif ($pos === 2 && $target < $limit) {
                    $a = random_int(1, $limit - $target);
                    $valid[] = [$a, '+', $target, '=', $a + $target];
                } elseif ($pos === 4 && $target > 1) {
                    $a = random_int(1, $target - 1);
                    $valid[] = [$a, '+', $target - $a, '=', $target];
                }
            } elseif ($op === '-') {
                if ($pos === 0 && $target > 1) {
                    $b = random_int(1, $target - 1);
                    $valid[] = [$target, '-', $b, '=', $target - $b];
                } elseif ($pos === 2 && $limit > $target) {
                    $c = random_int(1, $limit - $target);
                    $valid[] = [$target + $c, '-', $target, '=', $c];
                } elseif ($pos === 4 && $limit > $target) {
                    $a = random_int($target + 1, $limit);
                    $valid[] = [$a, '-', $a - $target, '=', $target];
                }
            } elseif ($op === '*') {
                if ($pos === 0 && $target <= intdiv($limit, 2)) {
                    $maxB = intdiv($limit, $target);
                    if ($maxB >= 2) {
                        $b = random_int(2, $maxB);
                        $valid[] = [$target, '*', $b, '=', $target * $b];
                    }
                } elseif ($pos === 2 && $target <= intdiv($limit, 2)) {
                    $maxA = intdiv($limit, $target);
                    if ($maxA >= 2) {
                        $a = random_int(2, $maxA);
                        $valid[] = [$a, '*', $target, '=', $a * $target];
                    }
                } elseif ($pos === 4) {
                    $factors = $this->findDivisors($target);
                    if ($factors !== []) {
                        $a = $factors[array_rand($factors)];
                        $valid[] = [$a, '*', intdiv($target, $a), '=', $target];
                    }
                }
            } elseif ($op === '/') {
                if ($pos === 0) {
                    $factors = $this->findDivisors($target);
                    if ($factors !== []) {
                        $b = $factors[array_rand($factors)];
                        $valid[] = [$target, '/', $b, '=', intdiv($target, $b)];
                    }
                } elseif ($pos === 2 && $target * 2 <= $limit) {
                    $maxC = intdiv($limit, $target);
                    if ($maxC >= 2) {
                        $c = random_int(2, $maxC);
                        $valid[] = [$target * $c, '/', $target, '=', $c];
                    }
                } elseif ($pos === 4 && $target * 2 <= $limit) {
                    $maxB = intdiv($limit, $target);
                    if ($maxB >= 2) {
                        $b = random_int(2, $maxB);
                        $valid[] = [$target * $b, '/', $b, '=', $target];
                    }
                }
            }
        }

        return $valid === [] ? null : $valid[array_rand($valid)];
    }

    /**
     * @return list<int>
     */
    private function findDivisors(int $n): array
    {
        $factors = [];
        $sq = (int) floor(sqrt($n));
        for ($i = 2; $i <= $sq; $i++) {
            if ($n % $i === 0) {
                $factors[] = $i;
                $other = intdiv($n, $i);
                if ($other !== $i) {
                    $factors[] = $other;
                }
            }
        }
        return $factors;
    }

    /**
     * @param array<int, array<int, int|string|null>> $grid
     * @param array{0: int, 1: string, 2: int, 3: string, 4: int} $eq
     */
    private function canPlace(array &$grid, array $eq, int $r, int $c, int $dir, int $h, int $w): bool
    {
        for ($i = 0; $i < 5; $i++) {
            $cr = $r + ($dir === 1 ? $i : 0);
            $cc = $c + ($dir === 0 ? $i : 0);

            if ($cr < 0 || $cr >= $h || $cc < 0 || $cc >= $w) {
                return false;
            }

            if ($grid[$cr][$cc] !== null) {
                if ((string) $grid[$cr][$cc] !== (string) $eq[$i]) {
                    return false;
                }
            } else {
                if ($dir === 0) {
                    if ($cr > 0 && $grid[$cr - 1][$cc] !== null) {
                        return false;
                    }
                    if ($cr < $h - 1 && $grid[$cr + 1][$cc] !== null) {
                        return false;
                    }
                } else {
                    if ($cc > 0 && $grid[$cr][$cc - 1] !== null) {
                        return false;
                    }
                    if ($cc < $w - 1 && $grid[$cr][$cc + 1] !== null) {
                        return false;
                    }
                }
            }
        }

        if ($dir === 0) {
            if ($c > 0 && $grid[$r][$c - 1] !== null) {
                return false;
            }
            if ($c + 5 < $w && $grid[$r][$c + 5] !== null) {
                return false;
            }
        } else {
            if ($r > 0 && $grid[$r - 1][$c] !== null) {
                return false;
            }
            if ($r + 5 < $h && $grid[$r + 5][$c] !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, array<int, int|string|null>> $grid
     * @param array{0: int, 1: string, 2: int, 3: string, 4: int} $eq
     */
    private function placeEquation(array &$grid, array $eq, int $r, int $c, int $dir): void
    {
        for ($i = 0; $i < 5; $i++) {
            $cr = $r + ($dir === 1 ? $i : 0);
            $cc = $c + ($dir === 0 ? $i : 0);
            $grid[$cr][$cc] = $eq[$i];
        }
    }
};