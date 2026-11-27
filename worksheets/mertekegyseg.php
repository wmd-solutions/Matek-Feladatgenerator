<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/mertekegyseg.php
 * Funkció: Drop-in feladatlap modul — Hosszúság, Űrtartalom és Tömeg mértékegységek
 *          összehasonlítása (<, >, =) és átváltásos műveletei (+, -).
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array UNIT_DATA = [
        'hossz' => [
            'nev'      => 'Hosszúság',
            'egysegek' => [
                'mm' => 1,
                'cm' => 10,
                'dm' => 100,
                'm'  => 1_000,
                'km' => 1_000_000,
            ],
        ],
        'urtartalom' => [
            'nev'      => 'Űrtartalom',
            'egysegek' => [
                'ml' => 1,
                'cl' => 10,
                'dl' => 100,
                'l'  => 1_000,
                'hl' => 100_000,
            ],
        ],
        'tomeg' => [
            'nev'      => 'Tömeg',
            'egysegek' => [
                'mg'  => 1,
                'g'   => 1_000,
                'dkg' => 10_000,
                'kg'  => 1_000_000,
                'q'   => 100_000_000,
                't'   => 1_000_000_000,
            ],
        ],
    ];

    private const array TASK_MODES = [
        'vegyes'          => 'Vegyes feladatok',
        'osszehasonlitas' => 'Összehasonlítás (<, >, =)',
        'muvelet'         => 'Műveletek (+, -)',
    ];

    public function id(): string
    {
        return 'mertekegyseg';
    }

    public function title(): string
    {
        return 'Mértékegységek';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 80;
    }

    public function icon(): string
    {
        return 'fa-solid fa-ruler-combined';
    }

    public function description(): string
    {
        return 'Hosszúság, űrtartalom és tömeg átváltása, relációk és műveletek';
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
        return '<div class="mini-preview"><span class="text-cyan-400">4m</span> + <span class="text-cyan-400">30cm</span> = <span class="mini-box" style="width:45px"></span> <span class="text-emerald-400">cm</span></div>';
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $mertekTipus = $ctx->stringParam('mertek_tipus', 'hossz', array_keys(self::UNIT_DATA));
        $feladatMod = $ctx->stringParam('feladat_mod', 'vegyes', array_keys(self::TASK_MODES));

        $allowedForCurrent = array_keys(self::UNIT_DATA[$mertekTipus]['egysegek']);
        $selectedUnits = $ctx->stringListParam('egysegek', $allowedForCurrent, $allowedForCurrent);

        $typeOptions = [];
        foreach (self::UNIT_DATA as $k => $d) {
            $typeOptions[$k] = $d['nev'];
        }

        $html = $this->renderSelectField('mertek_tipus', 'Mértékegység típus', $mertekTipus, $typeOptions, 'col-span-6 lg:col-span-2')
            . $this->renderSelectField('feladat_mod', 'Feladat típus', $feladatMod, self::TASK_MODES, 'col-span-6 lg:col-span-2');

        $html .= '<div class="col-span-12">';
        $html .= '<span class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">Használható mértékegységek</span>';
        $html .= '<div class="flex flex-wrap gap-2 p-2.5 rounded-xl bg-slate-900/50 border border-slate-800">';

        foreach (self::UNIT_DATA as $tKey => $tData) {
            $isActiveGroup = ($tKey === $mertekTipus);
            $hiddenCls = $isActiveGroup ? '' : ' hidden';
            foreach ($tData['egysegek'] as $unitName => $_factor) {
                $checked = ($isActiveGroup && in_array($unitName, $selectedUnits, true)) || !$isActiveGroup ? ' checked' : '';
                $disabled = $isActiveGroup ? '' : ' disabled';
                $id = 'unit_' . $tKey . '_' . $unitName;
                $html .= '<label for="' . $this->esc($id) . '" data-unit-group="' . $this->esc($tKey) . '" class="inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-slate-800/80 border border-slate-700 cursor-pointer text-xs font-bold text-slate-200' . $hiddenCls . '">'
                    . '<input type="checkbox" id="' . $this->esc($id) . '" name="egysegek[]" value="' . $this->esc($unitName) . '"' . $checked . $disabled . ' class="rounded border-slate-600 bg-slate-900 text-cyan-500">'
                    . '<span>' . $this->esc($unitName) . '</span>'
                    . '</label>';
            }
        }

        $html .= '</div></div>';
        return $html;
    }

    public function generate(WorksheetContext $ctx): array
    {
        $mertekTipus = $ctx->stringParam('mertek_tipus', 'hossz', array_keys(self::UNIT_DATA));
        $feladatMod = $ctx->stringParam('feladat_mod', 'vegyes', array_keys(self::TASK_MODES));
        $allUnitsMap = self::UNIT_DATA[$mertekTipus]['egysegek'];
        $selectedKeys = $ctx->stringListParam('egysegek', array_keys($allUnitsMap), array_keys($allUnitsMap));

        $aktivEgysegek = [];
        foreach ($selectedKeys as $k) {
            $aktivEgysegek[$k] = $allUnitsMap[$k];
        }

        $szamkor = max(10, $ctx->szamkor);
        $feladatokPerOldal = 24;
        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $oldalFeladatai = [];
            $probalkozasok = 0;

            while (count($oldalFeladatai) < $feladatokPerOldal && $probalkozasok < 3500) {
                $probalkozasok++;
                $aktualisTipus = $feladatMod === 'vegyes'
                    ? (random_int(0, 1) === 0 ? 'osszehasonlitas' : 'muvelet')
                    : $feladatMod;

                if ($ctx->szuperKonnyu) {
                    $kulcsok = array_keys($aktivEgysegek);
                    $fixEgyseg = $kulcsok[array_rand($kulcsok)];

                    if ($aktualisTipus === 'osszehasonlitas') {
                        $a = random_int(1, $szamkor);
                        $b = random_int(1, $szamkor);
                        $rel = $a <=> $b;
                        $sol = $rel < 0 ? '<' : ($rel > 0 ? '>' : '=');
                        $oldalFeladatai[] = ['mode' => 'se_relacio', 'A' => $a, 'B' => $b, 'egyseg' => $fixEgyseg, 'sol' => $sol];
                    } else {
                        $op = random_int(0, 1) === 0 ? '+' : '-';
                        $a = random_int(1, $szamkor);
                        $b = random_int(1, $szamkor);
                        if ($op === '-') {
                            if ($a < $b) {
                                [$a, $b] = [$b, $a];
                            }
                            $res = $a - $b;
                        } else {
                            if ($a + $b > $szamkor) {
                                $b = max(1, $szamkor - $a);
                            }
                            $res = $a + $b;
                        }
                        $oldalFeladatai[] = ['mode' => 'se_muvelet', 'A' => $a, 'B' => $b, 'op' => $op, 'egyseg' => $fixEgyseg, 'sol' => $res];
                    }
                    continue;
                }

                if ($ctx->nehezebb) {
                    $tenyezoSzamBal = random_int(3, 4);
                    $vezerKulcsok = array_keys($aktivEgysegek);
                    $vezerEgyseg = $vezerKulcsok[array_rand($vezerKulcsok)];
                    $kompatibilis = $this->filterCompatibleUnits($aktivEgysegek, $vezerEgyseg);

                    $elso = $this->generateUnitTerm($kompatibilis, $szamkor);
                    $elemekBal = [['op' => '+', 'adat' => $elso]];
                    $osszegAlap = $elso['alap'];
                    $okBal = true;

                    for ($i = 1; $i < $tenyezoSzamBal; $i++) {
                        $op = random_int(0, 1) === 0 ? '+' : '-';
                        $uj = $this->generateUnitTerm($kompatibilis, max(1, intdiv($szamkor, 4)));
                        $temp = $op === '+' ? ($osszegAlap + $uj['alap']) : ($osszegAlap - $uj['alap']);
                        if ($temp < 0) {
                            $op = '+';
                            $temp = $osszegAlap + $uj['alap'];
                        }
                        if ($temp > $szamkor * $aktivEgysegek[$vezerEgyseg] * 1.3) {
                            $okBal = false;
                            break;
                        }
                        $osszegAlap = $temp;
                        $elemekBal[] = ['op' => $op, 'adat' => $uj];
                    }

                    if (!$okBal) {
                        continue;
                    }

                    if ($aktualisTipus === 'osszehasonlitas') {
                        $modosito = random_int(-20, 20);
                        if ($modosito === 0) {
                            $modosito = 10;
                        }
                        $bAlap = max(1.0, $osszegAlap * (1 + ($modosito / 100)));
                        $joEgysegek = [];
                        foreach ($kompatibilis as $e => $v) {
                            $ertek = $bAlap / $v;
                            if ($ertek >= 1 && $ertek <= $szamkor * 1.5) {
                                $joEgysegek[] = $e;
                            }
                        }
                        if ($joEgysegek === []) {
                            continue;
                        }
                        $valEgyseg = $joEgyseg = $joEgysegek[array_rand($joEgysegek)];
                        $valto = $aktivEgysegek[$valEgyseg];
                        $bErtek = (int) round($bAlap / $valto);
                        $bVegleges = $bErtek * $valto;
                        $cmp = $osszegAlap <=> $bVegleges;
                        $sol = $cmp < 0 ? '<' : ($cmp > 0 ? '>' : '=');

                        $oldalFeladatai[] = [
                            'mode' => 'hard_relacio',
                            'bal'  => $elemekBal,
                            'jobb' => [['op' => '+', 'adat' => ['ertek' => $bErtek, 'egyseg' => $joEgyseg, 'alap' => $bVegleges]]],
                            'sol'  => $sol,
                        ];
                    } else {
                        $celok = [];
                        foreach ($kompatibilis as $e => $v) {
                            if ($osszegAlap % $v === 0 && ($osszegAlap / $v) <= $szamkor * 1.5) {
                                $celok[] = $e;
                            }
                        }
                        if ($celok === []) {
                            continue;
                        }
                        $celEgyseg = $celok[array_rand($celok)];
                        $oldalFeladatai[] = [
                            'mode'       => 'hard_muvelet',
                            'bal'        => $elemekBal,
                            'cel_egyseg' => $celEgyseg,
                            'sol'        => intdiv($osszegAlap, $aktivEgysegek[$celEgyseg]),
                        ];
                    }
                    continue;
                }

                // Normál mód
                $vezerKulcsok = array_keys($aktivEgysegek);
                $vezerEgyseg = $vezerKulcsok[array_rand($vezerKulcsok)];
                $kompatibilis = $this->filterCompatibleUnits($aktivEgysegek, $vezerEgyseg);

                $a = $this->generateUnitTerm($kompatibilis, $szamkor);
                $b = $this->generateUnitTerm($kompatibilis, $szamkor);

                if ($aktualisTipus === 'osszehasonlitas') {
                    $cmp = $a['alap'] <=> $b['alap'];
                    $sol = $cmp < 0 ? '<' : ($cmp > 0 ? '>' : '=');
                    $oldalFeladatai[] = ['mode' => 'norm_relacio', 'A' => $a, 'B' => $b, 'sol' => $sol];
                } else {
                    $op = random_int(0, 1) === 0 ? '+' : '-';
                    if ($op === '+') {
                        $resAlap = $a['alap'] + $b['alap'];
                    } else {
                        if ($a['alap'] < $b['alap']) {
                            [$a, $b] = [$b, $a];
                        }
                        $resAlap = $a['alap'] - $b['alap'];
                    }

                    $celok = [];
                    foreach ($kompatibilis as $e => $v) {
                        if ($resAlap % $v === 0 && ($resAlap / $v) <= $szamkor * 1.5) {
                            $celok[] = $e;
                        }
                    }
                    if ($celok === []) {
                        continue;
                    }
                    $celEgyseg = $celok[array_rand($celok)];
                    $oldalFeladatai[] = [
                        'mode'       => 'norm_muvelet',
                        'A'          => $a,
                        'B'          => $b,
                        'op'         => $op,
                        'cel_egyseg' => $celEgyseg,
                        'sol'        => intdiv($resAlap, $aktivEgysegek[$celEgyseg]),
                    ];
                }
            }

            $half = (int) ceil(count($oldalFeladatai) / 2);
            $columns = array_chunk($oldalFeladatai, max(1, $half));

            $html = '<div class="grid grid-cols-1 md:grid-cols-2 print:grid-cols-2 gap-x-6">';
            foreach ($columns as $colIdx => $colTasks) {
                $borderCls = $colIdx === 0 ? 'md:border-r md:border-slate-700/50 md:pr-3 print:border-r print:border-slate-300 print:pr-3' : 'md:pl-3 print:pl-3';
                $html .= '<div class="' . $borderCls . '">';

                foreach ($colTasks as $f) {
                    $sizeStyle = str_starts_with($f['mode'], 'hard') ? 'font-size:0.95rem;' : 'font-size:1.1rem;';
                    $html .= '<div class="problem-row flex items-center justify-center">';
                    $html .= '<div class="problem flex items-center flex-wrap justify-center gap-1.5" style="' . $sizeStyle . '">';

                    if ($f['mode'] === 'se_relacio') {
                        $html .= "<span>{$f['A']} {$f['egyseg']}</span>";
                        $html .= '<input type="text" class="answer-box" style="width:42px" data-correct="' . $this->esc($f['sol']) . '">';
                        $html .= "<span>{$f['B']} {$f['egyseg']}</span>";
                    } elseif ($f['mode'] === 'se_muvelet') {
                        $html .= "<span>{$f['A']} {$f['egyseg']} {$f['op']} {$f['B']} {$f['egyseg']} =</span>";
                        $html .= '<input type="number" class="answer-box" style="width:58px" data-correct="' . $f['sol'] . '">';
                        $html .= "<span>{$f['egyseg']}</span>";
                    } elseif ($f['mode'] === 'norm_relacio') {
                        $html .= "<span>{$f['A']['ertek']} {$f['A']['egyseg']}</span>";
                        $html .= '<input type="text" class="answer-box" style="width:42px" data-correct="' . $this->esc($f['sol']) . '">';
                        $html .= "<span>{$f['B']['ertek']} {$f['B']['egyseg']}</span>";
                    } elseif ($f['mode'] === 'norm_muvelet') {
                        $html .= "<span>{$f['A']['ertek']} {$f['A']['egyseg']} {$f['op']} {$f['B']['ertek']} {$f['B']['egyseg']} =</span>";
                        $html .= '<input type="number" class="answer-box" style="width:58px" data-correct="' . $f['sol'] . '">';
                        $html .= "<span>{$f['cel_egyseg']}</span>";
                    } elseif ($f['mode'] === 'hard_relacio') {
                        foreach ($f['bal'] as $idx => $elem) {
                            if ($idx > 0) {
                                $html .= " <span>{$elem['op']}</span> ";
                            }
                            $html .= "<span>{$elem['adat']['ertek']}{$elem['adat']['egyseg']}</span>";
                        }
                        $html .= '<input type="text" class="answer-box" style="width:42px" data-correct="' . $this->esc($f['sol']) . '">';
                        foreach ($f['jobb'] as $idx => $elem) {
                            if ($idx > 0) {
                                $html .= " <span>{$elem['op']}</span> ";
                            }
                            $html .= "<span>{$elem['adat']['ertek']}{$elem['adat']['egyseg']}</span>";
                        }
                    } elseif ($f['mode'] === 'hard_muvelet') {
                        foreach ($f['bal'] as $idx => $elem) {
                            if ($idx > 0) {
                                $html .= " <span>{$elem['op']}</span> ";
                            }
                            $html .= "<span>{$elem['adat']['ertek']}{$elem['adat']['egyseg']}</span>";
                        }
                        $html .= '<span>=</span>';
                        $html .= '<input type="number" class="answer-box" style="width:58px" data-correct="' . $f['sol'] . '">';
                        $html .= "<span>{$f['cel_egyseg']}</span>";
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

    /**
     * @param array<string, int> $egysegek
     * @return array{ertek: int, egyseg: string, alap: int}
     */
    private function generateUnitTerm(array $egysegek, int $maxErtek): array
    {
        $kulcsok = array_keys($egysegek);
        $egyseg = (string) $kulcsok[array_rand($kulcsok)];
        $valto = $egysegek[$egyseg];
        $ertek = random_int(1, max(1, $maxErtek));

        return [
            'ertek'  => $ertek,
            'egyseg' => $egyseg,
            'alap'   => $ertek * $valto,
        ];
    }

    /**
     * @param array<string, int> $osszesEgyseg
     * @return array<string, int>
     */
    private function filterCompatibleUnits(array $osszesEgyseg, string $bazisEgyseg): array
    {
        $kulcsok = array_keys($osszesEgyseg);
        $bazisIndex = (int) array_search($bazisEgyseg, $kulcsok, true);
        $szurt = [];

        foreach ($kulcsok as $idx => $kulcs) {
            if (abs($idx - $bazisIndex) <= 2) {
                $szurt[$kulcs] = $osszesEgyseg[$kulcs];
            }
        }

        return $szurt;
    }
};