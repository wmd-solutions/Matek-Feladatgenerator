<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/alapmuveletek.php
 * Funkció: Drop-in feladatlap modul — Összetett alapműveletek (+, -, *, /)
 *          zárójelezéssel, `eval()` NÉLKÜLI Shunting-Yard kifejezés-kiértékelővel!
 *          - Nehezített mód: triviális műveletek (*1, /1, +0) szűrése és hiányzó tag keresése
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'alapmuveletek';
    }

    public function title(): string
    {
        return 'Alapvető műveletek';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 90;
    }

    public function icon(): string
    {
        return 'fa-solid fa-square-root-variable';
    }

    public function description(): string
    {
        return '3–6 tagú vegyes alapműveletek műveleti sorrenddel és zárójelekkel';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function supportsSuperEasy(): bool
    {
        return true;
    }

    public function miniPreviewHtml(): string
    {
        return '<div class="mini-preview"><span class="text-cyan-400">5</span> &middot; ( <span class="mini-box"></span> - <span class="text-cyan-400">2</span> ) = <span class="text-emerald-400">15</span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $ops = $ctx->stringListParam('am_muveletek', ['+', '-', '*', '/'], ['+']);
        $tagok = $ctx->intParam('am_tagok', 3, 3, 6);
        $zarojelek = $ctx->boolParam('am_zarojelek', false);
        $mindenMuvelet = $ctx->boolParam('am_minden_muvelet', false);

        if ($mindenMuvelet && $tagok < count($ops) + 1) {
            $tagok = min(6, count($ops) + 1);
        }

        $zChecked = $zarojelek ? ' checked' : '';
        $mChecked = $mindenMuvelet ? ' checked' : '';

        $extraHtml = <<<HTML
<span class="h-5 w-px bg-slate-700 mx-1"></span>
<label for="f_am_zarojelek" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-800/80 border border-slate-700 cursor-pointer text-xs font-semibold text-slate-200">
    <input type="checkbox" id="f_am_zarojelek" name="am_zarojelek" value="1"{$zChecked} class="rounded border-slate-600 bg-slate-900 text-cyan-500">
    <span>Zárójelek ( )</span>
</label>
<label for="f_am_minden" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-rose-500/10 border border-rose-500/30 cursor-pointer text-xs font-bold text-rose-300">
    <input type="checkbox" id="f_am_minden" name="am_minden_muvelet" value="1"{$mChecked} class="rounded border-slate-600 bg-slate-900 text-rose-500">
    <span>Mind szerepeljen!</span>
</label>
HTML;

        return $this->renderNumberField('am_tagok', 'Tagok száma', $tagok, 3, 6)
            . $this->renderOperationsCheckboxes('am_muveletek', $ops, $extraHtml);
    }

    public function generate(WorksheetContext $ctx): array
    {
        $ops = $ctx->stringListParam('am_muveletek', ['+', '-', '*', '/'], ['+']);
        $tagok = $ctx->intParam('am_tagok', 3, 3, 6);
        $zarojelek = $ctx->boolParam('am_zarojelek', false);
        $mindenMuvelet = $ctx->boolParam('am_minden_muvelet', false);

        if ($mindenMuvelet && $tagok < count($ops) + 1) {
            $tagok = min(6, count($ops) + 1);
        }

        $limit = $ctx->szuperKonnyu ? min($ctx->szamkor, 20) : max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];

            while (count($oldalFeladatai) < $feladatokPerOldal) {
                $task = $this->generateValidExpression($tagok, $ops, $zarojelek, $limit, $mindenMuvelet, $ctx->nehezebb);

                if ($ctx->nehezebb) {
                    preg_match_all('/([0-9]+)|([^0-9]+)/u', $task['str'], $matches, PREG_SET_ORDER);
                    $chunks = [];
                    $numIndices = [];

                    foreach ($matches as $idx => $m) {
                        $val = $m[0];
                        $isNum = is_numeric($val);
                        $chunks[] = ['val' => $val, 'is_num' => $isNum];
                        if ($isNum) {
                            $numIndices[] = $idx;
                        }
                    }

                    $hideIdx = $numIndices[array_rand($numIndices)];
                    $correctVal = (int) $chunks[$hideIdx]['val'];
                    $disp = '';

                    foreach ($chunks as $idx => $ch) {
                        if ($idx === $hideIdx) {
                            $disp .= '<input type="number" class="answer-box mx-1" style="width:52px" data-correct="' . $correctVal . '">';
                        } else {
                            $disp .= '<span>' . $ch['val'] . '</span>';
                        }
                    }
                    $disp .= '<span>=</span><span class="font-extrabold text-cyan-400 print:text-black ml-1">' . $task['result'] . '</span>';
                } else {
                    $disp = '<span>' . $task['str'] . ' =</span>'
                        . '<input type="number" class="answer-box ml-1.5" style="width:60px" data-correct="' . $task['result'] . '">';
                }

                $oldalFeladatai[] = $disp;
            }

            $half = (int) ceil(count($oldalFeladatai) / 2);
            $columns = array_chunk($oldalFeladatai, max(1, $half));

            $html = '<div class="grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 gap-x-6">';
            foreach ($columns as $colIdx => $colTasks) {
                $borderCls = $colIdx === 0 ? 'md:border-r md:border-slate-700/50 md:pr-3 print:border-r print:border-slate-300 print:pr-3' : 'md:pl-3 print:pl-3';
                $html .= '<div class="' . $borderCls . '">';

                foreach ($colTasks as $dispHtml) {
                    $plainLen = mb_strlen(strip_tags($dispHtml));
                    $fontStyle = $plainLen > 20 ? 'font-size:1.05rem;' : 'font-size:1.22rem;';
                    $html .= '<div class="problem-row flex items-center justify-center">';
                    $html .= '<div class="problem flex items-center flex-wrap justify-center gap-1" style="' . $fontStyle . '">';
                    $html .= $dispHtml;
                    $html .= '</div></div>';
                }

                $html .= '</div>';
            }
            $html .= '</div>';

            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @param list<string> $ops
     * @return array{str: string, result: int}
     */
    private function generateValidExpression(
        int $tagok,
        array $ops,
        bool $useBracket,
        int $limit,
        bool $forceAllOps,
        bool $isHard
    ): array {
        $hasMulDiv = in_array('*', $ops, true) || in_array('/', $ops, true);
        $localMax = max(2, $hasMulDiv ? intdiv($limit, 4) : $limit);

        for ($attempt = 0; $attempt < 1000; $attempt++) {
            $operators = [];
            if ($forceAllOps) {
                $operators = $ops;
                while (count($operators) < $tagok - 1) {
                    $operators[] = $ops[array_rand($ops)];
                }
                shuffle($operators);
            } else {
                for ($t = 0; $t < $tagok - 1; $t++) {
                    $operators[] = $ops[array_rand($ops)];
                }
            }

            $nums = [];
            $minVal = ($isHard && $hasMulDiv) ? 2 : 1;
            $numCap = in_array('/', $ops, true) ? max($minVal, min(24, $localMax)) : max($minVal, $localMax);

            for ($t = 0; $t < $tagok; $t++) {
                $nums[] = random_int($minVal, $numCap);
            }

            $openIdx = -1;
            $closeIdx = -1;
            if ($useBracket && $tagok >= 3) {
                $openIdx = random_int(0, $tagok - 2);
                $closeIdx = random_int($openIdx + 1, $tagok - 1);
                if ($openIdx === 0 && $closeIdx === $tagok - 1) {
                    $openIdx = -1;
                }
            }

            $expr = '';
            for ($t = 0; $t < $tagok; $t++) {
                if ($t === $openIdx) {
                    $expr .= '(';
                }
                $expr .= $nums[$t];
                if ($t === $closeIdx) {
                    $expr .= ')';
                }
                if ($t < $tagok - 1) {
                    $expr .= ' ' . $operators[$t] . ' ';
                }
            }

            if ($isHard) {
                if (
                    str_contains($expr, ' / 1')
                    || str_contains($expr, ' * 1')
                    || str_contains($expr, ' - 0')
                    || str_contains($expr, ' + 0')
                ) {
                    continue;
                }
            }

            // Biztonságos Shunting-Yard kiértékelés (eval() NÉLKÜL!)
            $evaluated = self::evaluateMathExpression($expr);
            if ($evaluated === null || abs($evaluated - round($evaluated)) > 0.0001) {
                continue;
            }

            $intRes = (int) round($evaluated);
            if ($intRes < 0 || $intRes > $limit) {
                continue;
            }

            if ($useBracket && $openIdx !== -1 && $isHard) {
                $p1 = strpos($expr, '(');
                $p2 = strpos($expr, ')');
                if ($p1 !== false && $p2 !== false) {
                    $inner = substr($expr, $p1 + 1, $p2 - $p1 - 1);
                    $innerVal = self::evaluateMathExpression($inner);
                    if ($innerVal !== null && (abs($innerVal) < 0.0001 || abs($innerVal - 1.0) < 0.0001)) {
                        continue;
                    }
                }
            }

            return [
                'str'    => str_replace(['*', '/'], ['&middot;', ':'], $expr),
                'result' => $intRes,
            ];
        }

        return [
            'str'    => '2 + 3 + 4',
            'result' => 9,
        ];
    }
};