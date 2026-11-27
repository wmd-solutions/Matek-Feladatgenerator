<?php

declare(strict_types=1);

/**
 * Fájl: src/Worksheet/AbstractWorksheet.php
 * Funkció: Kényelmi alaposztály a `worksheets/*.php` modulokhoz:
 *          - Alapértelmezett metaadatok és kategória-sorrendek
 *          - Tailwind v3 kompatibilis dinamikus űrlapmező-renderelők
 *          - `eval()`-mentes, biztonságos Shunting-Yard matematikai kifejezés-kiértékelő (+, -, *, /, zárójelek)
 */

namespace App\Worksheet;

abstract class AbstractWorksheet implements WorksheetInterface
{
    private string $fallbackId = 'custom';

    public function setFallbackId(string $id): void
    {
        $this->fallbackId = $id;
    }

    public function id(): string
    {
        return $this->fallbackId;
    }

    public function categoryOrder(): int
    {
        return match ($this->category()) {
            'Óvodás Feladatok' => 10,
            'Kaland és Játék'  => 20,
            'Matek Gyakorlás'  => 30,
            default            => 40,
        };
    }

    public function order(): int
    {
        return 50;
    }

    public function badge(): string
    {
        if (str_contains($this->category(), 'Óvod')) {
            return 'Óvoda';
        }
        if (str_contains($this->category(), 'Kaland')) {
            return 'Kaland';
        }
        return 'Matek';
    }

    public function icon(): string
    {
        return 'fa-solid fa-gamepad';
    }

    public function description(): string
    {
        return $this->title();
    }

    public function supportsHard(): bool
    {
        return false;
    }

    public function hardLabel(): string
    {
        return 'Nehezített';
    }

    public function supportsSuperEasy(): bool
    {
        return false;
    }

    public function usesNumberRange(): bool
    {
        return true;
    }

    public function showsCheckButtons(): bool
    {
        return true;
    }

    public function isAsyncAi(): bool
    {
        return false;
    }

    public function printOrientation(): string
    {
        return 'portrait';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        return '';
    }

    protected function esc(mixed $val): string
    {
        return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Segédmetódus egységes Tailwind számmező generálásához az egyedi szűrősávba.
     */
    protected function renderNumberField(
        string $name,
        string $label,
        int $value,
        int $min,
        int $max,
        string $hint = ''
    ): string {
        $eName = $this->esc($name);
        $eLabel = $this->esc($label);
        $hintHtml = $hint !== '' ? '<p class="text-[11px] text-slate-400 mt-1">' . $this->esc($hint) . '</p>' : '';

        return <<<HTML
<div class="col-span-6 sm:col-span-4 lg:col-span-2">
    <label for="f_{$eName}" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">{$eLabel}</label>
    <input type="number" id="f_{$eName}" name="{$eName}" value="{$value}" min="{$min}" max="{$max}"
           class="w-full rounded-xl bg-slate-900/70 border border-slate-700/80 px-3 py-2 text-sm text-white focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
    {$hintHtml}
</div>
HTML;
    }

    /**
     * Segédmetódus egységes Tailwind lenyíló lista generálásához.
     *
     * @param array<int|string, string> $options
     */
    protected function renderSelectField(
        string $name,
        string $label,
        int|string $selectedValue,
        array $options,
        string $colSpan = 'col-span-12 sm:col-span-6 lg:col-span-3',
        string $hint = ''
    ): string {
        $eName = $this->esc($name);
        $eLabel = $this->esc($label);
        $optsHtml = '';

        foreach ($options as $val => $text) {
            $isSelected = ((string) $val === (string) $selectedValue) ? ' selected' : '';
            $optsHtml .= '<option value="' . $this->esc($val) . '"' . $isSelected . '>' . $this->esc($text) . '</option>';
        }

        $hintHtml = $hint !== '' ? '<p class="text-[11px] text-slate-400 mt-1">' . $this->esc($hint) . '</p>' : '';

        return <<<HTML
<div class="{$colSpan}">
    <label for="f_{$eName}" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">{$eLabel}</label>
    <select id="f_{$eName}" name="{$eName}"
            class="w-full rounded-xl bg-slate-900/70 border border-slate-700/80 px-3 py-2 text-sm text-white focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
        {$optsHtml}
    </select>
    {$hintHtml}
</div>
HTML;
    }

    /**
     * Segédmetódus matematikai művelet-választó (+, −, ·, :) jelölőnégyzet-csoport rendereléséhez.
     *
     * @param list<string> $selectedOps
     */
    protected function renderOperationsCheckboxes(string $fieldName, array $selectedOps, string $extraHtml = ''): string
    {
        $opsMap = [
            '+' => '+',
            '-' => '−',
            '*' => '·',
            '/' => ':',
        ];

        $items = '';
        foreach ($opsMap as $opVal => $opSymbol) {
            $checked = in_array($opVal, $selectedOps, true) ? ' checked' : '';
            $id = 'op_' . md5($fieldName . $opVal);
            $eField = $this->esc($fieldName);
            $eVal = $this->esc($opVal);
            $items .= <<<HTML
<label for="{$id}" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-800/80 border border-slate-700 hover:border-cyan-500/60 cursor-pointer select-none text-sm font-bold text-slate-100 transition">
    <input type="checkbox" id="{$id}" name="{$eField}[]" value="{$eVal}"{$checked} class="rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
    <span>{$opSymbol}</span>
</label>
HTML;
        }

        return <<<HTML
<div class="col-span-12 lg:col-span-6">
    <span class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Műveletek és opciók</span>
    <div class="flex flex-wrap items-center gap-2 p-2 rounded-xl bg-slate-900/50 border border-slate-800">
        {$items}
        {$extraHtml}
    </div>
</div>
HTML;
    }

    /**
     * Biztonságos, `eval()`-mentes Shunting-Yard matematikai kifejezés-kiértékelő.
     * Támogatja a pozitív egész/lebegőpontos számokat, a +, -, *, / műveleteket és a zárójeleket.
     * Nullával való osztás vagy érvénytelen szintaxis esetén `null`-t ad vissza.
     */
    protected static function evaluateMathExpression(string $expression): ?float
    {
        $clean = preg_replace('/\s+/', '', $expression);
        if ($clean === null || $clean === '' || preg_match('/[^0-9+\-*\/().]/', $clean) === 1) {
            return null;
        }

        $tokens = [];
        $len = strlen($clean);
        $i = 0;

        while ($i < $len) {
            $ch = $clean[$i];
            if (ctype_digit($ch) || $ch === '.') {
                $numStr = '';
                while ($i < $len && (ctype_digit($clean[$i]) || $clean[$i] === '.')) {
                    $numStr .= $clean[$i];
                    $i++;
                }
                if (!is_numeric($numStr)) {
                    return null;
                }
                $tokens[] = (float) $numStr;
                continue;
            }

            if (in_array($ch, ['+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = $ch;
                $i++;
                continue;
            }

            return null;
        }

        $precedence = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];
        $outputQueue = [];
        $opStack = [];

        foreach ($tokens as $token) {
            if (is_float($token)) {
                $outputQueue[] = $token;
            } elseif (isset($precedence[$token])) {
                while ($opStack !== []) {
                    $top = $opStack[count($opStack) - 1];
                    if (isset($precedence[$top]) && $precedence[$top] >= $precedence[$token]) {
                        $outputQueue[] = array_pop($opStack);
                    } else {
                        break;
                    }
                }
                $opStack[] = $token;
            } elseif ($token === '(') {
                $opStack[] = $token;
            } elseif ($token === ')') {
                $foundOpen = false;
                while ($opStack !== []) {
                    $top = array_pop($opStack);
                    if ($top === '(') {
                        $foundOpen = true;
                        break;
                    }
                    $outputQueue[] = $top;
                }
                if (!$foundOpen) {
                    return null;
                }
            }
        }

        while ($opStack !== []) {
            $top = array_pop($opStack);
            if ($top === '(' || $top === ')') {
                return null;
            }
            $outputQueue[] = $top;
        }

        // Fordított lengyel jelölés (RPN) kiértékelése
        $evalStack = [];
        foreach ($outputQueue as $item) {
            if (is_float($item)) {
                $evalStack[] = $item;
                continue;
            }

            if (count($evalStack) < 2) {
                return null;
            }

            $b = (float) array_pop($evalStack);
            $a = (float) array_pop($evalStack);

            if ($item === '/' && abs($b) < 1e-9) {
                return null;
            }

            $evalStack[] = match ($item) {
                '+' => $a + $b,
                '-' => $a - $b,
                '*' => $a * $b,
                '/' => $a / $b,
                default => 0.0,
            };
        }

        if (count($evalStack) !== 1) {
            return null;
        }

        return $evalStack[0];
    }
}