<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/c
 * Funkció: Drop-in feladatlap modul — Több tényezős összeadás (2–6 tag).
 *          - Szuper könnyű mód: számok helyiérték szerinti bontása (pl. 100 + 20 + 3)
 *          - Nehezített mód: hiányzó tag pótlása az összeg ismeretében
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'osszeadas';
    }

    public function title(): string
    {
        return 'Több tényezős összeadás';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 30;
    }

    public function icon(): string
    {
        return 'fa-solid fa-plus';
    }

    public function description(): string
    {
        return '2–6 tagú összeadások, helyiérték-bontás és hiányzó tag keresése';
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
        return '<div class="mini-preview"><span class="text-cyan-400">12</span> + <span class="text-cyan-400">34</span> + <span class="mini-box"></span> = <span class="text-emerald-400">68</span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $tenyezok = $ctx->intParam('tenyezok', 3, 2, 6);
        return $this->renderNumberField('tenyezok', 'Tagok száma', $tenyezok, 2, 6);
    }

    public function generate(WorksheetContext $ctx): array
    {
        $tenyezokSzama = $ctx->intParam('tenyezok', 3, 2, 6);
        $szamkor = max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];
            $attempts = 0;

            while (count($oldalFeladatai) < $feladatokPerOldal && $attempts < 2500) {
                $attempts++;
                $aktualisTenyezok = [];
                $aktualisOsszeg = 0;

                if ($ctx->szuperKonnyu) {
                    // Helyiértékekre bontás (ezres, százas, tízes, egyes)
                    $randomNum = random_int(10, $szamkor);
                    $ezres = intdiv($randomNum, 1000) * 1000;
                    $szazas = intdiv($randomNum % 1000, 100) * 100;
                    $tizes = intdiv($randomNum % 100, 10) * 10;
                    $egyes = $randomNum % 10;

                    if ($ezres > 0) {
                        $aktualisTenyezok[] = $ezres;
                    }
                    if ($szazas > 0) {
                        $aktualisTenyezok[] = $szazas;
                    }
                    if ($tizes > 0) {
                        $aktualisTenyezok[] = $tizes;
                    }
                    if ($egyes > 0) {
                        $aktualisTenyezok[] = $egyes;
                    }

                    // Ha kerek szám miatt csak 1 tag lenne (pl. 100), felezzük ketté
                    if (count($aktualisTenyezok) < 2) {
                        $half = intdiv($randomNum, 2);
                        $aktualisTenyezok = [$half, $randomNum - $half];
                    }

                    $aktualisOsszeg = $randomNum;
                } else {
                    for ($i = 0; $i < $tenyezokSzama; $i++) {
                        $remainingTags = $tenyezokSzama - $i - 1;
                        $maradekHely = $szamkor - $aktualisOsszeg - $remainingTags;
                        if ($maradekHely < 1) {
                            $maradekHely = 1;
                        }

                        if ($i === $tenyezokSzama - 1) {
                            $max = max(1, $szamkor - $aktualisOsszeg);
                        } else {
                            $max = max(1, (int) floor($maradekHely / 1.4));
                        }

                        $szam = random_int(1, $max);
                        $aktualisTenyezok[] = $szam;
                        $aktualisOsszeg += $szam;
                    }
                }

                if ($aktualisOsszeg <= $szamkor && ($aktualisOsszeg >= max(4, intdiv($szamkor, 5)) || $ctx->szuperKonnyu || $attempts > 1500)) {
                    $hianyzoIndex = $ctx->nehezebb
                        ? random_int(0, count($aktualisTenyezok) - 1)
                        : -1;

                    $oldalFeladatai[] = [
                        'tenyezok'      => $aktualisTenyezok,
                        'osszeg'        => $aktualisOsszeg,
                        'hianyzo_index' => $hianyzoIndex,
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
                    $html .= '<div class="problem flex items-center flex-wrap justify-center gap-1.5">';

                    $lastIdx = count($f['tenyezok']) - 1;
                    foreach ($f['tenyezok'] as $idx => $szam) {
                        if ($idx === $f['hianyzo_index']) {
                            $html .= '<input type="number" class="answer-box" data-correct="' . $szam . '">';
                        } else {
                            $html .= '<span>' . $szam . '</span>';
                        }
                        if ($idx < $lastIdx) {
                            $html .= '<span>+</span>';
                        }
                    }

                    $html .= '<span>=</span>';

                    if ($f['hianyzo_index'] === -1) {
                        $html .= '<input type="number" class="answer-box" data-correct="' . $f['osszeg'] . '">';
                    } else {
                        $html .= '<span class="font-extrabold text-cyan-400 print:text-black">' . $f['osszeg'] . '</span>';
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