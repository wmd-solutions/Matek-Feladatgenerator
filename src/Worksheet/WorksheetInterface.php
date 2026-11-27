<?php

declare(strict_types=1);

/**
 * Fájl: src/Worksheet/WorksheetInterface.php
 * Funkció: Egységes szerződés (contract) a `worksheets/` mappába bemásolható,
 *          automatikusan felderülő feladatlap-modulok számára.
 */

namespace App\Worksheet;

interface WorksheetInterface
{
    /** Egyedi URL azonosító (pl. 'osszeadas'). */
    public function id(): string;

    /** Megjelenített magyar cím (pl. 'Több tényezős összeadás'). */
    public function title(): string;

    /** Kategória neve a Küldetésválasztón (pl. 'Matek Gyakorlás'). Új kategória automatikusan megjelenik! */
    public function category(): string;

    /** Kategória rendezési súlya (kisebb szám előrébb kerül). */
    public function categoryOrder(): int;

    /** Feladatlap rendezési súlya a kategórián belül. */
    public function order(): int;

    /** Rövid jelvény a kártya alján (pl. 'Matek', 'Kaland', 'Óvoda', 'AI'). */
    public function badge(): string;

    /** FontAwesome ikonosztály (pl. 'fa-solid fa-plus'). */
    public function icon(): string;

    /** Rövid leírás a kártyához és az ékezet-független keresőhöz. */
    public function description(): string;

    /** Miniatűr HTML/SVG előnézet a Dashboard kártya közepén. */
    public function miniPreviewHtml(): string;

    /** Támogatja-e a Nehezített módot. */
    public function supportsHard(): bool;

    /** A Nehezített gomb felirata (pl. 'Nehezített' vagy 'Vegyes vonalak'). */
    public function hardLabel(): string;

    /** Támogatja-e a Szuper könnyű módot. */
    public function supportsSuperEasy(): bool;

    /** Megjelenjen-e a Számkör bemeneti mező az űrlapon. */
    public function usesNumberRange(): bool;

    /** Megjelenjenek-e az Ellenőrzés és Megoldások gombok az eszköztáron. */
    public function showsCheckButtons(): bool;

    /** Aszinkron AI háttérmunkást használ-e a feladatlap. */
    public function isAsyncAi(): bool;

    /** A4 nyomtatási tájolás: 'portrait' vagy 'landscape'. */
    public function printOrientation(): string;

    /** Egyedi beállító űrlapmezők HTML kódjának előállítása. */
    public function renderFiltersHtml(WorksheetContext $ctx): string;

    /**
     * Legenerálja a feladatlap oldalait a megadott kontextus alapján.
     *
     * @return array{pages: list<string>, subtitle?: string}
     */
    public function generate(WorksheetContext $ctx): array;
}