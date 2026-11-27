<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/c
 * Funkció: Drop-in feladatlap modul — Code.org stílusú vizuális blokkprogramozás
 *          rakéta-irányítással, beágyazható Lépj előre és ciklusblokkokkal,
 *          nehezített módban időre menő matematikai csapda-hatástalanítással,
 *          valamint A4-es nyomtatható „papíros algoritmus” munkalappal!
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'blokkprogram';
    }

    public function title(): string
    {
        return 'Blokkprogramozás';
    }

    public function category(): string
    {
        return 'Kaland és Játék';
    }

    public function order(): int
    {
        return 50;
    }

    public function icon(): string
    {
        return 'fa-solid fa-cubes-stacked';
    }

    public function description(): string
    {
        return 'Code.org stílusú vizuális algoritmusépítés ciklusokkal és csapdákkal';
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

    public function showsCheckButtons(): bool
    {
        return false;
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-preview">
    <div style="display:grid;grid-template-columns:repeat(3,18px);gap:3px;width:60px;margin:0 auto;">
        <div style="background:#10b981;border-radius:3px;height:18px;"></div>
        <div style="background:#334155;border-radius:3px;height:18px;"></div>
        <div style="background:#1e293b;border-radius:3px;height:18px;"></div>
        <div style="background:#334155;border-radius:3px;height:18px;display:flex;align-items:center;justify-content:center;font-size:10px;">🚀</div>
        <div style="background:#f59e0b;border-radius:3px;height:18px;"></div>
        <div style="background:#ef4444;border-radius:3px;height:18px;"></div>
    </div>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $meret = $ctx->intParam('meret', 5, 4, 8);
        $opts = [
            4 => '4 × 4 pálya',
            5 => '5 × 5 pálya',
            6 => '6 × 6 pálya',
            7 => '7 × 7 pálya',
            8 => '8 × 8 pálya',
        ];

        return $this->renderSelectField(
            'meret',
            'Labirintus mérete',
            $meret,
            $opts,
            'col-span-12 sm:col-span-6 lg:col-span-3',
            'Nehezített módban elektromos csapdák (⚡) kerülnek a pályára!'
        );
    }

    public function generate(WorksheetContext $ctx): array
    {
        $meret = $ctx->intParam('meret', 5, 4, 8);
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $w = $meret;
            $h = $meret;
            $grid = array_fill(0, $h, array_fill(0, $w, 1));

            $path = [[0, 0]];
            $x = 0;
            $y = 0;
            while ($x < $w - 1 || $y < $h - 1) {
                if ($x >= $w - 1) {
                    $y++;
                } elseif ($y >= $h - 1) {
                    $x++;
                } elseif (random_int(0, 1) === 0) {
                    $x++;
                } else {
                    $y++;
                }
                $path[] = [$x, $y];
            }

            foreach ($path as [$px, $py]) {
                $grid[$py][$px] = 0;
            }

            // Zsákutcák nyitása
            for ($cy = 0; $cy < $h; $cy++) {
                for ($cx = 0; $cx < $w; $cx++) {
                    if ($grid[$cy][$cx] === 1 && random_int(0, 3) === 0) {
                        $adj = 0;
                        foreach ([[0, 1], [0, -1], [1, 0], [-1, 0]] as [$dx, $dy]) {
                            $nx = $cx + $dx;
                            $ny = $cy + $dy;
                            if ($nx >= 0 && $nx < $w && $ny >= 0 && $ny < $h && $grid[$ny][$nx] === 0) {
                                $adj++;
                            }
                        }
                        if ($adj === 1) {
                            $grid[$cy][$cx] = 0;
                        }
                    }
                }
            }

            // Csapdák elhelyezése nehezített módban
            $traps = [];
            $trapLookup = [];
            if ($ctx->nehezebb) {
                $available = max(0, count($path) - 2);
                $trapCount = max(0, min(4, intdiv(count($path), 3), $available));
                if ($trapCount > 0) {
                    $middleSlice = array_slice($path, 1, $available);
                    $pickedKeys = (array) array_rand($middleSlice, min($trapCount, count($middleSlice)));
                    foreach ($pickedKeys as $ti) {
                        $a = random_int(10, 50);
                        $b = random_int(5, 40);
                        $op = random_int(0, 1) === 0 ? '+' : '-';
                        if ($op === '-' && $a < $b) {
                            [$a, $b] = [$b, $a];
                        }
                        $ans = $op === '+' ? ($a + $b) : ($a - $b);

                        $options = [$ans];
                        while (count($options) < 3) {
                            $fake = $ans + random_int(-12, 12);
                            if ($fake > 0 && !in_array($fake, $options, true)) {
                                $options[] = $fake;
                            }
                        }
                        shuffle($options);

                        $tx = $middleSlice[$ti][0];
                        $ty = $middleSlice[$ti][1];
                        $trapLookup[$ty * $w + $tx] = true;

                        $traps[] = [
                            'x'        => $tx,
                            'y'        => $ty,
                            'question' => "{$a} {$op} {$b} = ?",
                            'answer'   => $ans,
                            'options'  => $options,
                            'time'     => $ctx->szuperKonnyu ? 20 : 15,
                        ];
                    }
                }
            }

            $mazeJson = $this->esc((string) json_encode([
                'grid'  => $grid,
                'w'     => $w,
                'h'     => $h,
                'start' => [0, 0],
                'goal'  => [$w - 1, $h - 1],
            ], JSON_UNESCAPED_UNICODE));
            $trapsJson = $this->esc((string) json_encode($traps, JSON_UNESCAPED_UNICODE));
            $hardFlag = $ctx->nehezebb ? '1' : '0';

            // 1. KÉPERNYŐS INTERAKTÍV DRAG & DROP FELÜLET
            $html = '<div class="bp-instance space-y-4 no-print" data-bp-maze="' . $mazeJson . '" data-bp-traps="' . $trapsJson . '" data-bp-hard="' . $hardFlag . '">';
            $html .= '<div class="bp-wrap">';

            // Bal oldal: Pálya
            $html .= '<div class="bp-maze-container">';
            $html .= '<div class="bp-maze-grid" style="grid-template-columns: repeat(' . $w . ', 55px);">';
            for ($cy = 0; $cy < $h; $cy++) {
                for ($cx = 0; $cx < $w; $cx++) {
                    $cls = $grid[$cy][$cx] === 1 ? 'wall' : 'path';
                    $key = $cy * $w + $cx;
                    $isTrap = isset($trapLookup[$key]);
                    if ($cx === 0 && $cy === 0) {
                        $cls .= ' start';
                    } elseif ($cx === $w - 1 && $cy === $h - 1) {
                        $cls .= ' goal';
                    } elseif ($isTrap) {
                        $cls .= ' trap';
                    }

                    $wasTrapAttr = $isTrap ? ' data-was-trap="1"' : '';
                    $label = ($cx === 0 && $cy === 0) ? 'START' : (($cx === $w - 1 && $cy === $h - 1) ? '🏁' : ($isTrap ? '⚡' : ''));
                    $html .= '<div class="bp-cell ' . $cls . '" data-x="' . $cx . '" data-y="' . $cy . '"' . $wasTrapAttr . '>' . $label . '</div>';
                }
            }
            $html .= '<div class="bp-robot facing-right" style="left:9px;top:9px;">🚀</div>';
            $html .= '</div></div>';

            // Jobb oldal: Eszköztár + Munkaterület
            $html .= '<div class="bp-editor">';
            $html .= '<div class="bp-toolbox">';
            $html .= '<div class="text-xs font-extrabold uppercase tracking-wider text-cyan-300 mb-1">Parancsblokkok</div>';
            $html .= '<div class="bp-block-item forward-action" draggable="true" data-type="forward"><div class="loop-header">Lépj előre 👣</div></div>';
            $html .= '<div class="bp-block-item action" draggable="true" data-type="turn_left">Fordulj balra ↩️</div>';
            $html .= '<div class="bp-block-item action" draggable="true" data-type="turn_right">Fordulj jobbra ↪️</div>';
            if ($ctx->nehezebb) {
                $html .= '<div class="bp-block-item action trap-action" draggable="true" data-type="solve_trap">Hatástalanítás ⚡</div>';
            }
            $html .= '<div class="bp-block-item loop" draggable="true" data-type="repeat_n"><div class="loop-header">Ismételd <input type="number" class="repeat-num" value="3" min="1" max="15">-ször 🔁</div></div>';
            $html .= '<div class="bp-block-item loop" draggable="true" data-type="repeat_until"><div class="loop-header">Ismételd amíg 🏁</div></div>';
            $html .= '</div>';

            $html .= '<div class="flex-1 flex flex-col">';
            $html .= '<div class="text-xs font-extrabold uppercase tracking-wider opacity-75 mb-1.5">Munkaterület <span class="font-normal lowercase">(ide húzd a blokkokat)</span></div>';
            $html .= '<div class="bp-workspace"></div>';
            $html .= '</div>';
            $html .= '</div>'; // bp-editor
            $html .= '</div>'; // bp-wrap

            // Vezérlősáv
            $html .= '<div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-slate-900/60 border border-slate-700/80">';
            $html .= '<div class="bp-hp flex items-center gap-1"></div>';
            $html .= '<span class="bp-status text-sm font-bold text-cyan-300 mr-auto">Készen áll a kódolásra!</span>';
            $html .= '<div class="flex items-center gap-2.5">';
            $html .= '<button type="button" class="bp-reset-btn px-4 py-2 rounded-xl bg-slate-700 hover:bg-slate-600 text-white text-xs sm:text-sm font-bold transition"><i class="fa-solid fa-rotate-left mr-1.5"></i>Vissza</button>';
            $html .= '<button type="button" class="bp-run-btn px-5 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 text-sm font-black shadow-lg transition"><i class="fa-solid fa-play mr-1.5"></i>Futtatás</button>';
            $html .= '</div></div>';
            $html .= '</div>'; // bp-instance

            // 2. NYOMTATHATÓ "UNPLUGGED" PAPÍROS ALGORITMUS MUNKALAP
            $html .= '<div class="hidden print:block space-y-4">';
            $html .= '<p class="text-sm"><strong>Feladat:</strong> A rakéta a <strong>START</strong> mezőről indul és jobbra (→) néz. Írd le parancsokkal (<strong>E</strong> = Lépj előre, <strong>B</strong> = Fordulj balra, <strong>J</strong> = Fordulj jobbra), hogyan jut el a <strong>CÉL</strong> (🏁) mezőre a falak (■) kikerülésével!</p>';
            $html .= '<div class="flex items-start gap-8">';
            $html .= '<div style="display:grid;grid-template-columns:repeat(' . $w . ', 44px);gap:2px;border:2px solid #000;padding:4px;">';
            for ($cy = 0; $cy < $h; $cy++) {
                for ($cx = 0; $cx < $w; $cx++) {
                    $isWall = $grid[$cy][$cx] === 1;
                    $bg = $isWall ? '#cbd5e1' : '#ffffff';
                    $txt = ($cx === 0 && $cy === 0) ? '🚀→' : (($cx === $w - 1 && $cy === $h - 1) ? '🏁' : ($isWall ? '■' : ''));
                    $html .= '<div style="width:44px;height:44px;border:1px solid #555;background:' . $bg . ';display:flex;align-items:center;justify-content:center;font-weight:bold;font-size:14px;-webkit-print-color-adjust:exact;print-color-adjust:exact;">' . $txt . '</div>';
                }
            }
            $html .= '</div>';
            $html .= '<div style="flex:1;border:1.5px dashed #333;border-radius:8px;padding:12px;min-height:220px;"><strong>Az én programom (lépések sorrendje):</strong></div>';
            $html .= '</div></div>';

            $pages[] = $html;
        }

        return ['pages' => $pages];
    }
};