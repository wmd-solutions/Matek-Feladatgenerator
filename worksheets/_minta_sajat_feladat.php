<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/_minta_sajat_feladat.php
 * Funkció: Drop-in bővítési minta (sablon) új feladattípusok létrehozásához.
 *
 * HOGYAN ADJ HOZZÁ ÚJ FELADATTÍPUST KÓDMÓDOSÍTÁS NÉLKÜL?
 * 1. Másold le ezt a fájlt a `worksheets/` mappán belül `_` előtag NÉLKÜL
 *    (pl. `worksheets/tortek.php`)!
 * 2. Írd át az `id()`, `title()`, `category()` és `generate()` metódusokat.
 * 3. Kész! A `WorksheetDiscovery` automatikusan megjeleníti a Dashboardon
 *    (akár teljesen új kategóriát is létrehozva), beköti az univerzális
 *    ellenőrzőbe (`input[data-correct]`), a pontgyűjtőbe és az A4 nyomtatásba!
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'minta_feladat';
    }

    public function title(): string
    {
        return 'Saját Minta Feladatlap';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 120;
    }

    public function icon(): string
    {
        return 'fa-solid fa-puzzle-piece';
    }

    public function description(): string
    {
        return 'Rövid leírás, amelyre a Küldetésválasztó keresője is szűr';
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
        return '<div class="mini-preview"><span class="text-cyan-400">2x</span> + <span class="text-cyan-400">4</span> = <span class="text-emerald-400">14</span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $darab = $ctx->intParam('sorok_db', 12, 4, 24);
        return $this->renderNumberField('sorok_db', 'Feladatok száma', $darab, 4, 24);
    }

    public function generate(WorksheetContext $ctx): array
    {
        $darab = $ctx->intParam('sorok_db', 12, 4, 24);
        $maxX = $ctx->szuperKonnyu ? 10 : max(10, intdiv($ctx->szamkor, 5));
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $html = '<div class="grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 gap-x-8">';

            for ($i = 0; $i < $darab; $i++) {
                $a = random_int(2, $ctx->nehezebb ? 9 : 5);
                $x = random_int(1, $maxX);
                $b = random_int(1, 20);
                $res = $a * $x + $b;

                $html .= '<div class="problem-row flex items-center justify-center">';
                $html .= '<div class="problem flex items-center gap-2">';
                $html .= '<span>' . $a . ' &middot;</span>';
                $html .= '<input type="number" class="answer-box" data-correct="' . $x . '" placeholder="x">';
                $html .= '<span>+ ' . $b . ' = <strong>' . $res . '</strong></span>';
                $html .= '</div></div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }
};