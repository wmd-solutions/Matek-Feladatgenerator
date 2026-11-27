<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/zrinyi.php
 * Funkció: Drop-in feladatlap modul — 24-féle algoritmikusan paraméterezett
 *          Zrínyi Ilona Matematikaverseny stílusú feleletválasztós (A–E) szöveges,
 *          kombinatorikai, logikai és geometriai feladatgenerátor inline SVG
 *          számkártyákkal, rovásírással, kockákkal, négyzetráccsal és puskázásjelzővel.
 * =============================================================================
 */

use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    private const array TOPICS = [
        'vegyes'   => 'Vegyes feladatsor',
        'szamolas' => 'Számolás és szöveges',
        'logika'   => 'Logika, kombinatorika és geometria',
    ];

    public function id(): string
    {
        return 'zrinyi';
    }

    public function title(): string
    {
        return 'Zrínyi Matek & Logika';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 10;
    }

    public function icon(): string
    {
        return 'fa-solid fa-trophy';
    }

    public function description(): string
    {
        return 'Feleletválasztós (A–E) szöveges, kombinatorikai, logikai és geometriai versenyfeladatok';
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
        return <<<HTML
<div class="mini-preview flex items-center justify-center gap-1.5 text-sm">
    <span class="px-2.5 py-1 rounded-full bg-slate-700 text-slate-300">A</span>
    <span class="px-2.5 py-1 rounded-full bg-emerald-500 text-slate-950 font-black shadow">B ✓</span>
    <span class="px-2.5 py-1 rounded-full bg-slate-700 text-slate-300">C</span>
    <span class="px-2.5 py-1 rounded-full bg-slate-700 text-slate-300">D</span>
    <span class="px-2.5 py-1 rounded-full bg-slate-700 text-slate-300">E</span>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $db = $ctx->intParam('zrinyi_db', 8, 1, 25);
        $temakor = $ctx->stringParam('zrinyi_temakor', 'vegyes', array_keys(self::TOPICS));

        return $this->renderNumberField('zrinyi_db', 'Feladat / oldal', $db, 1, 25)
            . $this->renderSelectField('zrinyi_temakor', 'Témakör', $temakor, self::TOPICS, 'col-span-12 sm:col-span-6 lg:col-span-3');
    }

    public function generate(WorksheetContext $ctx): array
    {
        $zrinyiDb = $ctx->intParam('zrinyi_db', 8, 1, 25);
        $temakor = $ctx->stringParam('zrinyi_temakor', 'vegyes', array_keys(self::TOPICS));

        $szamolasTipusok = [0, 1, 3, 4, 6, 8, 9, 10, 11, 12, 13, 14, 15, 17, 18, 20, 23];
        $logikaTipusok   = [2, 5, 7, 12, 16, 18, 19, 21, 22, 23];
        $osszesTipus     = range(0, 23);

        $aktivTipusLista = match ($temakor) {
            'szamolas' => $szamolasTipusok,
            'logika'   => $logikaTipusok,
            default    => $osszesTipus,
        };

        $svgPrintCss = <<<HTML
<style>
@media print {
    .mc-question .zrinyi-inline-svg { max-height: 52px !important; width: auto !important; margin-top: 2px !important; margin-bottom: 2px !important; }
    .mc-question .zrinyi-block-svg { float: right !important; margin: 0 0 2px 10px !important; max-height: 46px !important; width: auto !important; }
    .mc-question::after { content: ""; display: table; clear: both; }
    .mc-opt-btn .zrinyi-inline-svg { max-width: 100% !important; max-height: 22px !important; width: auto !important; }
}
</style>
HTML;

        $pages = [];

        for ($p = 0; $p < $ctx->oldalak; $p++) {
            $typePool = [];
            while (count($typePool) < $zrinyiDb) {
                $batch = $aktivTipusLista;
                shuffle($batch);
                $typePool = array_merge($typePool, $batch);
            }

            $html = $p === 0 ? $svgPrintCss : '';
            $html .= '<div class="mc-worksheet zrinyi-worksheet space-y-4" data-interactive="mc-cards">';

            for ($i = 0; $i < $zrinyiDb; $i++) {
                $task = $this->generateTaskByType($typePool[$i], $ctx->szamkor, $ctx->nehezebb, $ctx->szuperKonnyu);
                $taskNum = $i + 1;
                $correctLetter = $this->esc($task['correct_letter']);

                $html .= '<div class="mc-task-card zrinyi-task-card" data-task-num="' . $taskNum . '">';
                $html .= '  <div class="mc-task-header">';
                $html .= '      <span class="mc-task-badge">' . $taskNum . '. feladat</span>';
                $html .= '      <div class="flex items-center gap-2 no-print">';
                $html .= '          <span class="hidden px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-400 text-slate-900 mc-cheat-badge"><i class="fa-solid fa-face-grin-wink mr-1"></i>Puskázott :)</span>';
                $html .= '          <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-800 text-slate-300 border border-slate-700">1 pont</span>';
                $html .= '      </div>';
                $html .= '  </div>';
                $html .= '  <div class="mc-question">' . $task['question'] . '</div>';
                $html .= '  <input type="hidden" class="mc-answer-input" data-correct="' . $correctLetter . '" value="">';
                $html .= '  <div class="mc-options">';

                foreach ($task['options'] as $letter => $optHtml) {
                    $eLetter = $this->esc($letter);
                    $html .= '<button type="button" class="mc-opt-btn" data-letter="' . $eLetter . '">';
                    $html .= '  <span class="mc-opt-letter">' . $eLetter . '</span>';
                    $html .= '  <span>' . $optHtml . '</span>';
                    $html .= '</button>';
                }

                $html .= '  </div>';
                $html .= '  <details class="mc-explanation no-print">';
                $html .= '      <summary><i class="fa-solid fa-lightbulb mr-1.5 text-amber-400"></i> Magyarázat / levezetés</summary>';
                $html .= '      <div class="mc-explanation-body">';
                $html .= '          <div class="hidden mb-2 px-3 py-1.5 rounded-lg bg-amber-500/20 border border-amber-400/40 text-amber-200 text-xs font-bold mc-cheat-note"><i class="fa-solid fa-face-grin-wink mr-1"></i>Puskázott :) A levezetést még a kiértékelés előtt nyitottad le!</div>';
                $html .=            $task['explanation'];
                $html .= '      </div>';
                $html .= '  </details>';
                $html .= '</div>';
            }

            $html .= '</div>';
            $pages[] = $html;
        }

        return ['pages' => $pages];
    }

    /**
     * @return array{question: string, explanation: string, options: array<string, string>, correct_letter: string}
     */
    private function generateTaskByType(int $typeId, int $szamkor, bool $nehezebb, bool $szuperKonnyu): array
    {
        $limit = max(25, $szamkor);
        if ($szuperKonnyu) {
            $limit = min($limit, 50);
        } elseif ($nehezebb) {
            $limit = max($limit, 250);
        }

        switch ($typeId) {
            // 0: Gondoltam egy számra
            case 0:
                if ($nehezebb) {
                    $x = random_int(5, max(25, (int) ($limit * 0.15)));
                    $mult = random_int(2, 6);
                    $add = random_int(12, max(40, (int) ($limit * 0.3)));
                    $res = $x * $mult + $add;
                    $built = $this->buildOptions($x, [$x - 1, $x + 1, intdiv($res + $add, $mult), $res - $add]);
                    return [
                        'question'    => "Gondoltam egy számra. Megszoroztam {$mult}-tel, majd hozzáadtam {$add}-t, és így {$res}-t kaptam. Melyik számra gondoltam?",
                        'explanation' => "Visszafelé számolva: a szorzat {$res} − {$add} = " . ($res - $add) . ", így a gondolt szám " . ($res - $add) . " : {$mult} = <strong>{$x}</strong>.",
                        ...$built,
                    ];
                }
                $x = random_int(6, max(15, (int) ($limit * 0.45)));
                $add = random_int(10, max(20, $limit - $x));
                $res = $x + $add;
                $built = $this->buildOptions($x, [$x - 1, $x + 1, $x + 10, max(1, $x - 2)]);
                return [
                    'question'    => "Gondoltam egy számra. Hozzáadtam {$add}-t, és így {$res}-t kaptam. Melyik számra gondoltam?",
                    'explanation' => "Mivel a gondolt számhoz {$add}-t adva {$res}-t kapunk, ezért a gondolt szám: {$res} − {$add} = <strong>{$x}</strong>.",
                    ...$built,
                ];

            // 1: Óra és perc kiegészítés
            case 1:
                $hour = random_int(2, 11);
                $min = random_int(4, 56);
                if ($nehezebb) {
                    $ans = 120 - $min;
                    $built = $this->buildOptions($ans, [60 - $min, $min, $ans + 10, $ans - 10]);
                    return [
                        'question'    => "Hány perc múlva lesz {$hour} óra, ha most " . ($hour - 2) . " óra {$min} perc van?",
                        'explanation' => "Először " . ($hour - 1) . " óráig 60 − {$min} = " . (60 - $min) . " perc telik el, majd még 60 perc {$hour} óráig: " . (60 - $min) . " + 60 = <strong>{$ans}</strong> perc.",
                        ...$built,
                    ];
                }
                $ans = 60 - $min;
                $built = $this->buildOptions($ans, [$min, 100 - $min, $ans + 10, max(1, $ans - 10)]);
                return [
                    'question'    => "Hány perc múlva lesz {$hour} óra, ha most " . ($hour - 1) . " óra {$min} perc van?",
                    'explanation' => "Mivel 1 óra 60 percből áll, ezért 60 − {$min} = <strong>{$ans}</strong> perc múlva lesz {$hour} óra.",
                    ...$built,
                ];

            // 2: Számkártyákból képezhető négyjegyű számok SVG-vel
            case 2:
                $digits = range(1, 9);
                shuffle($digits);
                [$d1, $d2, $d3, $d4] = [$digits[0], $digits[1], $digits[2], $digits[3]];

                if ($szuperKonnyu) {
                    if (random_int(0, 1) === 0) {
                        $cards = [$d1, 0, $d1, 0];
                        $ans = 3;
                        $ex = "Az ezresek helyére csak {$d1}-es kerülhet (0 nem). A maradék három helyre a másik {$d1}-es 3 helyre kerülhet ({$d1}{$d1}00, {$d1}0{$d1}0, {$d1}00{$d1}), tehát <strong>3</strong> négyjegyű szám képezhető.";
                    } else {
                        $cards = [$d1, $d1, $d1, $d2];
                        $ans = 4;
                        $ex = "Attól függően, hogy a {$d2}-es számkártya a négy helyiérték közül melyikre kerül, pontosan <strong>4</strong> különböző négyjegyű szám képezhető.";
                    }
                } elseif (!$nehezebb) {
                    $variant = random_int(0, 2);
                    if ($variant === 0) {
                        $cards = [$d1, 0, $d2, 0];
                        $ans = 6;
                        $ex = "Az ezresek helyére {$d1} vagy {$d2} kerülhet (2 lehetőség). Mindkét esetben a másik nem nulla jegy 3 különböző helyre kerülhet, így 2 · 3 = <strong>6</strong> négyjegyű szám képezhető.";
                    } elseif ($variant === 1) {
                        $cards = [$d1, $d1, $d2, $d2];
                        $ans = 6;
                        $ex = "A négy helyiérték közül kiválasztjuk, melyik két helyre kerül a {$d1}-es (a többire {$d2}-es kerül): 3 + 2 + 1 = <strong>6</strong> négyjegyű szám képezhető.";
                    } else {
                        $cards = [$d1, $d1, $d2, 0];
                        $ans = 9;
                        $ex = "Ha az ezres {$d1} (6 lehetőség a maradék {$d1}, {$d2}, 0 jegyekből), ha az ezres {$d2} (3 lehetőség a maradék {$d1}, {$d1}, 0 jegyekből): 6 + 3 = <strong>9</strong> négyjegyű szám képezhető.";
                    }
                } else {
                    if (random_int(0, 1) === 0) {
                        $cards = [$d1, 0, $d2, $d3];
                        $ans = 18;
                        $ex = "Az ezresek helyére 3-féle számjegy kerülhet (a 0 nem), a százasokra a maradék 3-ból bármelyik, a tízesekre 2-féle, az egyesekre 1-féle: 3 · 3 · 2 · 1 = <strong>18</strong> négyjegyű szám képezhető.";
                    } else {
                        $cards = [$d1, $d2, $d3, $d4];
                        $ans = 24;
                        $ex = "Négy különböző, nullától különböző számkártyából az ezresekre 4-féle, a százasokra 3-féle, a tízesekre 2-féle, az egyesekre 1-féle kártya kerülhet: 4 · 3 · 2 · 1 = <strong>24</strong> négyjegyű szám képezhető.";
                    }
                }
                shuffle($cards);
                $svgCards = $this->svgCards($cards);
                $built = $this->buildOptions($ans, [3, 4, 6, 9, 12, 18, 24]);
                return [
                    'question'    => "Hány négyjegyű szám képezhető a következő számkártyákból? {$svgCards}",
                    'explanation' => $ex,
                    ...$built,
                ];

            // 3: Kakukktojás műveletsor
            case 3:
                $base = random_int(11, 29) * 10;
                $target = $base * 10;
                $half = intdiv($target, 2);
                $k = random_int(3, 9);
                $rem = $target - $k * 100;
                $a = random_int(2, 6) * 10;
                $b = (int) ceil($target / $a);
                $diff = $a * $b - $target;

                $goodExprs = [
                    "{$half} + {$half}",
                    "{$half} · 2",
                    "{$a} · {$b} – {$diff}",
                    "{$rem} + {$k} · 100",
                ];
                $wrongExpr = ($target * 2) . ' : 20';
                $built = $this->buildOptions($wrongExpr, $goodExprs, false);
                return [
                    'question'    => "Melyik műveletsor eredménye <strong>nem</strong> {$target} ?",
                    'explanation' => "Mivel {$half} + {$half} = {$half} · 2 = {$a} · {$b} – {$diff} = {$rem} + {$k} · 100 = {$target}, ezek eredménye {$target}. Mivel <strong>{$wrongExpr} = " . intdiv($target * 2, 20) . "</strong>, ennek az eredménye nem {$target}.",
                    ...$built,
                ];

            // 4: Nagypapa és unoka életkora
            case 4:
                $k = random_int(4, 9);
                $kid = random_int(6, 13);
                $grandpa = $k * $kid;
                $ans = $grandpa - $kid;
                $kidName = $this->pick(['Bence', 'Máté', 'Dorka', 'Lili', 'Marci', 'Zsófi']);
                $built = $this->buildOptions($ans, [$kid, $grandpa + $kid, $ans - $k, $grandpa - $k]);
                return [
                    'question'    => "Nagypapa most {$grandpa} éves, {$k}-szer annyi idős, mint unokája, {$kidName}. Hány évvel idősebb nagypapa {$kidName}nél?",
                    'explanation' => "Mivel nagypapa {$k}-szer annyi idős, mint {$kidName}, ezért {$kidName} most {$grandpa} : {$k} = {$kid} éves. Így nagypapa {$grandpa} − {$kid} = <strong>{$ans}</strong> évvel idősebb.",
                    ...$built,
                ];

            // 5: Kétjegyű számok számjegyeinek összege
            case 5:
                $s = $szuperKonnyu ? random_int(2, 8) : ($nehezebb ? random_int(10, 17) : random_int(2, 16));
                $nums = [];
                for ($tens = 9; $tens >= 1; $tens--) {
                    $ones = $s - $tens;
                    if ($ones >= 0 && $ones <= 9) {
                        $nums[] = $tens . $ones;
                    }
                }
                $ans = count($nums);
                $built = $this->buildOptions($ans, [$s, $ans - 1, $ans + 1, $ans + 2, max(1, $ans - 2)]);
                return [
                    'question'    => "Hány olyan kétjegyű szám van, amelyben a számjegyek összege {$s} ?",
                    'explanation' => 'A megfelelő kétjegyű számok: ' . implode('; ', $nums) . ". Tehát <strong>{$ans}</strong> ilyen szám van.",
                    ...$built,
                ];

            // 6: Helyiértékes összeadás
            case 6:
                $sz = random_int(11, 29);
                $t = random_int(11, 35);
                $e = random_int(10, 29);
                $ans = $sz * 100 + $t * 10 + $e;
                $built = $this->buildOptions($ans, [
                    $sz * 100 + $t + $e,
                    ($sz + $t) * 100 + $e,
                    $ans - 10,
                    $ans + 90,
                ]);
                return [
                    'question'    => "Mennyivel egyenlő {$sz} százas + {$t} tízes + {$e} egyes?",
                    'explanation' => "Mivel {$sz} százas = " . ($sz * 100) . ", {$t} tízes = " . ($t * 10) . " és {$e} egyes = {$e}, összegük: <strong>{$ans}</strong>.",
                    ...$built,
                ];

            // 7: Számjegyek szorzatával való oszthatóság
            case 7:
                $tens = random_int(1, 8);
                $low = $tens * 10;
                $high = $low + 10;
                $valid = [];
                for ($n = $low + 1; $n < $high; $n++) {
                    $prod = intdiv($n, 10) * ($n % 10);
                    if ($prod > 0 && $n % $prod === 0) {
                        $valid[] = $n;
                    }
                }
                $ans = count($valid);
                $built = $this->buildOptions($ans, [0, 1, 2, 3, 4, 5]);
                return [
                    'question'    => "Hány olyan {$low}-nél nagyobb, de {$high}-nél kisebb szám van, amely osztható számjegyei szorzatával?",
                    'explanation' => "A {$low}-nél nagyobb, de {$high}-nél kisebb számok közül a feltételnek megfelelőek: " . implode('; ', $valid) . ". Tehát <strong>{$ans}</strong> ilyen szám van.",
                    ...$built,
                ];

            // 8: Háromszínű készletből maradék
            case 8:
                $total = random_int(45, max(60, min(180, $limit)));
                $red = random_int(11, (int) ($total * 0.4));
                $white = random_int(6, (int) ($total * 0.35));
                $ans = $total - ($red + $white);
                /** @var array{name: string, obj: string, plural: string, unit: string} $item */
                $item = $this->pick([
                    ['name' => 'Iminek', 'obj' => 'kisautója', 'plural' => 'kisautók', 'unit' => 'kisautója'],
                    ['name' => 'Péternek', 'obj' => 'üveggolyója', 'plural' => 'üveggolyók', 'unit' => 'üveggolyója'],
                    ['name' => 'Annának', 'obj' => 'színes ceruzája', 'plural' => 'ceruzák', 'unit' => 'ceruzája'],
                ]);
                $built = $this->buildOptions($ans, [$red + $white, $total - $red, $total - $white, $ans + 10]);
                return [
                    'question'    => "{$item['name']} {$total} {$item['obj']} van. A {$item['plural']} közül {$red} piros, {$white} fehér, a többi zöld. Hány zöld {$item['unit']} van {$item['name']}?",
                    'explanation' => "{$item['name']} {$total} – ({$red} + {$white}) = <strong>{$ans}</strong> zöld {$item['unit']} van.",
                    ...$built,
                ];

            // 9: Házszámok
            case 9:
                $maxHouse = random_int(25, 99);
                $askEven = (bool) random_int(0, 1);
                $ans = $askEven
                    ? ($maxHouse % 2 === 0 ? $maxHouse : $maxHouse - 1)
                    : ($maxHouse % 2 === 1 ? $maxHouse : $maxHouse - 1);
                $typeWord = $askEven ? 'páros' : 'páratlan';
                $street = $this->pick(['Futrinka', 'Napsugár', 'Kossuth', 'Petőfi', 'Akácfa']);
                $built = $this->buildOptions($ans, [$maxHouse, $maxHouse + 1, $ans - 2, $ans - 4]);
                return [
                    'question'    => "A {$street} utcában 1-től {$maxHouse}-ig egyesével számozták meg a házakat. Hányas számú házban lakik Morzsi, ha abban a házban lakik, amelyiknek a házszáma a lehető legnagyobb {$typeWord} szám?",
                    'explanation' => "A {$street} utcában a legnagyobb házszám a {$maxHouse}, ezért a házszámok között a legnagyobb {$typeWord} szám a <strong>{$ans}</strong>.",
                    ...$built,
                ];

            // 10: Osztozkodás után maradt mennyiség
            case 10:
                $friends = random_int(3, 6);
                $perFriend = random_int(2, 4);
                $ans = random_int(2, 8);
                $total = $friends * $perFriend + $ans;
                $built = $this->buildOptions($ans, [$perFriend, $friends, $friends * $perFriend, $total - $perFriend]);
                return [
                    'question'    => "Badarka a löttyfőző versenyen {$total} dl löttyöt főzött, amelyből megkínálta {$friends} barátját. Mind a {$friends} barátja {$perFriend} dl löttyöt ivott, a maradékot Badarka fogyasztotta el. Hány deciliter löttyöt fogyasztott el Badarka?",
                    'explanation' => "Badarka barátai összesen {$friends} · {$perFriend} dl = " . ($friends * $perFriend) . " dl löttyöt ittak. Badarka tehát {$total} dl – " . ($friends * $perFriend) . " dl = <strong>{$ans}</strong> dl löttyöt fogyasztott el.",
                    ...$built,
                ];

            // 11: Sárkányfejek és tört almák
            case 11:
                /** @var array{denom: int, name: string} $f */
                $f = $this->pick([
                    ['denom' => 2, 'name' => 'fél'],
                    ['denom' => 3, 'name' => 'harmad'],
                    ['denom' => 4, 'name' => 'negyed'],
                    ['denom' => 5, 'name' => 'ötöd'],
                    ['denom' => 6, 'name' => 'hatod'],
                ]);
                $ans = random_int(3, 9);
                $heads = $ans * $f['denom'];
                $built = $this->buildOptions($ans, [$ans + 1, $ans * 2, $heads, $heads * $f['denom']]);
                return [
                    'question'    => "Legkevesebb hány egész almát kell feldarabolnia a {$heads} fejű sárkánynak uzsonnára, hogy minden fejével pontosan 1 {$f['name']} almát tudjon megenni?",
                    'explanation' => "Összesen {$heads} db {$f['name']} almára van szükség. Mivel 1 egész almát {$f['denom']} {$f['name']} részre lehet vágni, ezért {$heads} : {$f['denom']} = <strong>{$ans}</strong> egész almát kell feldarabolnia.",
                    ...$built,
                ];

            // 12: Frédi, Béni, Vilma dinótojásai
            case 12:
                $fredi = random_int(6, 16);
                $beni = random_int(2, $fredi - 2);
                $give = $fredi - $beni;
                $vilma = $fredi + $give;
                $built = $this->buildOptions($vilma, [$give, $fredi, $fredi + $beni, $vilma + 2]);
                return [
                    'question'    => "Frédinek, Béninek és Vilmának dinótojásai vannak, Frédinek {$fredi}, Béninek {$beni}. Ha Vilma a dinótojásai közül néhányat Béninek ajándékozna, akkor mindhármuknak ugyanannyi dinótojása lenne. Hány dinótojása van Vilmának?",
                    'explanation' => "Az ajándékozás során Frédi dinótojásainak száma nem változna, ezért utána mindhármuknak {$fredi} dinótojása lenne. Ehhez Vilma {$fredi} – {$beni} = {$give} tojást adna Béninek, így Vilmának {$fredi} + {$give} = <strong>{$vilma}</strong> dinótojása van.",
                    ...$built,
                ];

            // 13: Szülők állandó korkülönbsége
            case 13:
                $diff = random_int(3, 12);
                $age = random_int(5, 15);
                $child = $this->pick(['Tomi', 'Peti', 'Eszti', 'Gergő', 'Noémi']);
                $built = $this->buildOptions($diff, [0, abs($age - $diff), $age, $age + $diff]);
                return [
                    'question'    => "{$child} születésekor édesanyja {$diff} évvel volt fiatalabb, mint édesapja. {$child} most {$age} éves. Hány év korkülönbség van most a szülei között?",
                    'explanation' => "A szülők közötti korkülönbség az évek során nem változik, azaz most is <strong>{$diff}</strong> év.",
                    ...$built,
                ];

            // 14: Szóló és páros táncosok
            case 14:
                $pairs = random_int(8, 25);
                $solo = random_int(7, 25);
                $total = $pairs * 2 + $solo;
                $built = $this->buildOptions($pairs, [$pairs * 2, $solo, $pairs - 2, $pairs + 3]);
                return [
                    'question'    => "A farsangon {$total}-en táncolnak egyszerre a színpadon, közülük {$solo}-en egyedül, a többiek párokat alkotva. Hány pár táncol a színpadon?",
                    'explanation' => "A színpadon táncoló {$total} fő közül {$solo}-en táncolnak egyedül. A {$total} – {$solo} = " . ($pairs * 2) . " fő pedig " . ($pairs * 2) . " : 2 = <strong>{$pairs}</strong> párt alkot.",
                    ...$built,
                ];

            // 15: Törtrészek különbsége
            case 15:
                /** @var array{small: string, large: string, mult: int, unit: string} $pat */
                $pat = $this->pick([
                    ['small' => 'egyharmada', 'large' => 'fele',       'mult' => 6, 'unit' => 'egyhatoda'],
                    ['small' => 'egynegyede', 'large' => 'fele',       'mult' => 4, 'unit' => 'egynegyede'],
                    ['small' => 'egyhatoda',  'large' => 'egyharmada', 'mult' => 6, 'unit' => 'egyhatoda'],
                    ['small' => 'egynyolcada','large' => 'egynegyede', 'mult' => 8, 'unit' => 'egynyolcada'],
                ]);
                $diff = random_int(2, 7);
                $ans = $diff * $pat['mult'];
                $obj = $this->pick(['banánt', 'almát', 'diót', 'pogácsát']);
                $built = $this->buildOptions($ans, [$diff * 2, $diff * 3, $diff * 4, $diff * 5, $diff * 8]);
                return [
                    'question'    => "– Hány {$obj} hoztál? – kérdi Dzsudi a mamájától. A mama így válaszol: – A {$obj} {$pat['small']} {$diff}-mal kevesebb, mint a {$pat['large']}. Hány {$obj} vitt Dzsudinak a mamája?",
                    'explanation' => "Mivel a {$pat['small']} a {$pat['large']}-nél {$pat['unit']}-dal kevesebb, ezért a mennyiség {$pat['unit']} pontosan {$diff} darab. Így {$pat['mult']} · {$diff} = <strong>{$ans}</strong> {$obj} vitt a mamája.",
                    ...$built,
                ];

            // 16: Logikai párosítás (születésnapi vendégek)
            case 16:
                $firstNames = ['Vali', 'Orsi', 'Ági', 'Kata'];
                $lastNames  = ['Tóth', 'Kovács', 'Szabó', 'Varga'];
                $gifts      = ['virágot', 'egy könyvet', 'társasjátékot', 'egy CD-t'];
                shuffle($firstNames);
                shuffle($lastNames);
                shuffle($gifts);

                $targetFirst = $firstNames[2];
                $targetLast  = $lastNames[2];
                $targetGift  = $gifts[2];

                $correctStr = "{$targetFirst}, {$targetGift}";
                $distractors = [
                    "{$firstNames[0]}, {$gifts[0]}",
                    "{$firstNames[1]}, {$gifts[0]}",
                    "{$firstNames[3]}, {$gifts[3]}",
                    "{$firstNames[1]}, {$targetGift}",
                ];
                $built = $this->buildOptions($correctStr, $distractors, false);
                return [
                    'question'    => "Pirit négy barátnője látogatta meg a születésnapján: {$firstNames[0]}, {$firstNames[1]}, {$firstNames[2]} és {$firstNames[3]}. A négy lány családi neve valamilyen sorrendben: {$lastNames[0]}, {$lastNames[1]}, {$lastNames[2]} és {$lastNames[3]}. Elsőnek {$lastNames[0]} érkezett, másodiknak {$firstNames[1]}, aztán {$targetLast}, végül {$firstNames[3]}. Mindenki hozott ajándékot: {$lastNames[0]} {$gifts[0]}, {$targetFirst} {$targetGift}, {$firstNames[3]} {$gifts[3]}, {$lastNames[1]} pedig {$gifts[1]}. Mi a {$targetLast} lány keresztneve, és mit vitt ajándékba?",
                    'explanation' => "Az érkezési sorrend alapján {$targetLast} nem lehet {$firstNames[1]} és {$firstNames[3]}. Az ajándékok alapján {$targetLast} nem {$lastNames[0]} ({$gifts[0]}), nem {$firstNames[3]} ({$gifts[3]}), és nem is {$lastNames[1]} ({$gifts[1]}). Így {$targetLast} keresztneve csak <strong>{$targetFirst}</strong> lehet, aki <strong>{$targetGift}</strong> vitt ajándékba.",
                    ...$built,
                ];

            // 17: Három egymást követő pozitív egész szám
            case 17:
                $mid = random_int(4, 15);
                $prod = ($mid - 1) * ($mid + 1);
                $built = $this->buildOptions($mid, [$mid - 1, $mid + 1, intdiv($prod, 2), $prod - 2]);
                return [
                    'question'    => "Három egymást követő pozitív egész szám közül a legkisebb és a legnagyobb szorzata {$prod}. Melyik a középső szám?",
                    'explanation' => "Három egymást követő szám közül a legnagyobb kettővel nagyobb, mint a legkisebb. Mivel {$prod} = " . ($mid - 1) . ' · ' . ($mid + 1) . ", ezért a középső szám a <strong>{$mid}</strong>.",
                    ...$built,
                ];

            // 18: Tricikli és bicikli kerekek
            case 18:
                /** @var array{wheels: int, tri: int, bi: int} $pick */
                $pick = $this->pick([
                    ['wheels' => 7,  'tri' => 1, 'bi' => 2],
                    ['wheels' => 8,  'tri' => 2, 'bi' => 1],
                    ['wheels' => 9,  'tri' => 1, 'bi' => 3],
                    ['wheels' => 10, 'tri' => 2, 'bi' => 2],
                    ['wheels' => 11, 'tri' => 3, 'bi' => 1],
                ]);
                $askTri = (bool) random_int(0, 1);
                $ans = $askTri ? $pick['tri'] : $pick['bi'];
                $targetWord = $askTri ? 'triciklit loptak el' : 'biciklin üldözik őket a rendőrök';
                $built = $this->buildOptions($ans, [1, 2, 3, 4, 5]);
                return [
                    'question'    => "A triciklin menekülő triciklitolvajokat a rendőrök biciklin üldözik (mindkét járműből van legalább egy). Összesen {$pick['wheels']} keréken gurulnak. Hány {$targetWord}? (A tricikli háromkerekű jármű.)",
                    'explanation' => "A {$pick['tri']} triciklinek " . ($pick['tri'] * 3) . ' kereke van, a fennmaradó ' . ($pick['bi'] * 2) . " kerék pedig {$pick['bi']} biciklihez tartozik. A helyes válasz tehát: <strong>{$ans}</strong>.",
                    ...$built,
                ];

            // 19: Rovásírásos dekódolás dinamikus SVG-vel (jobbról balra!)
            case 19:
                /** @var array{w1: string, w2: string, shared: string, w1Pos: int, w2Pos: int} $p */
                $p = $this->pick([
                    ['w1' => 'ORSI', 'w2' => 'ÁGNES', 'shared' => 'S', 'w1Pos' => 2, 'w2Pos' => 4],
                    ['w1' => 'EDIT', 'w2' => 'PÉTER', 'shared' => 'E', 'w1Pos' => 0, 'w2Pos' => 3],
                    ['w1' => 'MARA', 'w2' => 'DÓRI',  'shared' => 'R', 'w1Pos' => 2, 'w2Pos' => 2],
                    ['w1' => 'KATA', 'w2' => 'ZSOLT', 'shared' => 'T', 'w1Pos' => 2, 'w2Pos' => 4],
                    ['w1' => 'IMRE', 'w2' => 'BÉLA',  'shared' => 'E', 'w1Pos' => 3, 'w2Pos' => 1],
                    ['w1' => 'NÓRA', 'w2' => 'DÁVID', 'shared' => 'Á', 'w1Pos' => 3, 'w2Pos' => 1],
                    ['w1' => 'ZITA', 'w2' => 'PÉTER', 'shared' => 'T', 'w1Pos' => 2, 'w2Pos' => 2],
                    ['w1' => 'DÓRA', 'w2' => 'GÁBOR', 'shared' => 'Ó', 'w1Pos' => 1, 'w2Pos' => 3],
                ]);
                $w1Chars = mb_str_split($p['w1']);
                $w2Chars = mb_str_split($p['w2']);

                $glyphPool = range(0, 9);
                shuffle($glyphPool);

                $charToGlyph = [];
                $poolIdx = 0;
                $w1Glyphs = [];
                foreach ($w1Chars as $ch) {
                    if (!isset($charToGlyph[$ch])) {
                        $charToGlyph[$ch] = $glyphPool[$poolIdx++];
                    }
                    $w1Glyphs[] = $charToGlyph[$ch];
                }
                $sharedGlyph = $charToGlyph[$p['shared']];

                $w2Glyphs = [];
                foreach ($w2Chars as $ch) {
                    if ($ch === $p['shared']) {
                        $w2Glyphs[] = $sharedGlyph;
                    } else {
                        if (!isset($charToGlyph[$ch])) {
                            $charToGlyph[$ch] = $glyphPool[$poolIdx++];
                        }
                        $w2Glyphs[] = $charToGlyph[$ch];
                    }
                }

                $w1Rovas = array_reverse($w1Glyphs);
                $correctRovas = array_reverse($w2Glyphs);

                $nonSharedFromW1 = array_values(array_diff($w1Glyphs, [$sharedGlyph]));
                $badG1 = $nonSharedFromW1[0] ?? (($sharedGlyph + 1) % 10);
                $badG2 = $nonSharedFromW1[1] ?? (($sharedGlyph + 2) % 10);

                $wrong1 = $w2Glyphs;
                $wrong2 = array_reverse(array_replace($w2Glyphs, [$p['w2Pos'] => $badG1]));
                $wrong3 = array_reverse(array_replace($w2Glyphs, [0 => $badG1]));
                $wrong4 = array_reverse(array_replace($w2Glyphs, [count($w2Glyphs) - 1 => $badG2]));

                $correctSvg = $this->svgGlyphs($correctRovas);
                $distractorSvgs = [
                    $this->svgGlyphs($wrong1),
                    $this->svgGlyphs($wrong2),
                    $this->svgGlyphs($wrong3),
                    $this->svgGlyphs($wrong4),
                ];
                $w1Svg = $this->svgGlyphs($w1Rovas);
                $sharedSvg = $this->svgGlyphs([$sharedGlyph]);

                $built = $this->buildOptions($correctSvg, $distractorSvgs, false, true);
                return [
                    'question'    => "Rovásírással leírva <strong>{$p['w1']}</strong> nevét a {$w1Svg} jelsorozatot kapjuk. Melyik jelsorozat jelentheti <strong>{$p['w2']}</strong> nevét? <small class='block opacity-75 text-xs mt-1'>(A rovásírást jobbról balra kell olvasni, és egy betűnek pontosan egy jel felel meg.)</small>",
                    'explanation' => "A két névben pontosan egy közös betű van (az <strong>{$p['shared']}</strong>), amelynek a {$sharedSvg} jel felel meg. Jobbról balra olvasva a többi betű csak olyan új jel lehet, amely {$p['w1']} nevében nem szerepelt, így csak a <strong>{$built['correct_letter']}</strong> jelű jelsorozat a helyes.",
                    ...$built,
                ];

            // 20: Horgász feleződő fogása
            case 20:
                $lastDay = random_int(4, 15);
                $total = $lastDay * 15;
                $firstDay = $lastDay * 8;
                $ans = $firstDay - $lastDay;
                $built = $this->buildOptions($ans, [$lastDay, $firstDay, intdiv($total, 2), $total - $lastDay]);
                return [
                    'question'    => "Egy horgász négy egymást követő napon horgászott, és összesen {$total} halat fogott. Az első nap fogta a legtöbb halat, majd ezt követően minden nap feleannyit fogott, mint az előző napon. Mennyivel több halat fogott az első napon, mint az utolsón?",
                    'explanation' => "Az utolsó napot 1 résznek véve a 4 nap 8 + 4 + 2 + 1 = 15 egyforma résznek felel meg, így az utolsó napon {$total} : 15 = {$lastDay} halat fogott. Az első napon 8 · {$lastDay} = {$firstDay} halat fogott, tehát {$firstDay} – {$lastDay} = <strong>{$ans}</strong> hallal fogott többet.",
                    ...$built,
                ];

            // 21: Négyzetrács törpékkel SVG-vel
            case 21:
                $configs = [
                    [
                        'r' => 3, 'c' => 3, 'diag' => true, 'ans' => 6, 'dist' => [5, 6, 7, 8, 9],
                        'ex' => 'A 4 sarki négyzeten álló törpe csúcsban szomszédos lépéssel csak a középső négyzetre léphet, így ott 4 törpe fog állni. A középső törpe az egyik sarokba lép, a 4 oldalközépi pedig egymás helyére, így legfeljebb 9 – 3 = <strong>6</strong> négyzet lehet foglalt.',
                    ],
                    [
                        'r' => 3, 'c' => 3, 'diag' => false, 'ans' => 8, 'dist' => [5, 6, 7, 8, 9],
                        'ex' => 'Sakktáblaszerű színezéssel (5 világos, 4 sötét mező) oldalban szomszédos lépésnél mindenki színt vált: az 5 világos mezőn álló törpe legfeljebb a 4 sötét mezőre léphet, a 4 sötét mezőn álló pedig legfeljebb 4 világosra. Így legtöbb 4 + 4 = <strong>8</strong> négyzetet foglalhatnak el.',
                    ],
                    [
                        'r' => 3, 'c' => 4, 'diag' => true, 'ans' => 10, 'dist' => [8, 9, 10, 11, 12],
                        'ex' => 'A bal szélső két sarokról csak egy közös belső mezőre, a jobb szélső két sarokról szintén csak egy közös belső mezőre lehet csúcsban lépni, így legalább 2 négyzet üresen marad: 12 – 2 = <strong>10</strong> négyzet lehet foglalt.',
                    ],
                    [
                        'r' => 3, 'c' => 4, 'diag' => false, 'ans' => 12, 'dist' => [8, 9, 10, 11, 12],
                        'ex' => 'A 3 × 4-es rács 6 világos és 6 sötét mezőből áll, ezért párosával helyet cserélve mind a <strong>12</strong> négyzetre juthat törpe.',
                    ],
                ];
                $filtered = array_values(array_filter(
                    $configs,
                    static fn(array $cfg): bool => $nehezebb ? ($cfg['r'] * $cfg['c'] === 12 || !$cfg['diag']) : ($cfg['r'] * $cfg['c'] === 9)
                ));
                /** @var array{r: int, c: int, diag: bool, ans: int, dist: list<int>, ex: string} $cfg */
                $cfg = $this->pick($filtered);
                $totalCells = $cfg['r'] * $cfg['c'];
                $adjWord = $cfg['diag'] ? 'csúcsban' : 'oldalban';
                $gridSvg = $this->svgGrid($cfg['r'], $cfg['c']);
                $built = $this->buildOptions($cfg['ans'], $cfg['dist']);
                return [
                    'question'    => "Az ábrán látható {$cfg['r']} × {$cfg['c']}-es négyzetrács mind a {$totalCells} négyzetén egy-egy törpe áll. Sípszóra mindegyik törpe átsétál arról a négyzetről, amelyen áll, egy ezzel <strong>{$adjWord}</strong> szomszédos négyzetre. Mennyi a legtöbb olyan négyzet a négyzetrácson, amelyen a sípszó után törpe állhat? {$gridSvg}",
                    'explanation' => $cfg['ex'],
                    ...$built,
                ];

            // 22: Kocka éleinek / csúcsainak színezése izometrikus SVG-vel
            case 22:
                $cubeVariants = [
                    [
                        'q'    => 'Egy kocka éleinek mindegyikét vagy pirosra, vagy kékre festettük. A kocka mindegyik lapján van legalább egy piros él. Legkevesebb hány élét festettük pirosra?',
                        'ans'  => 3,
                        'mode' => 'edges3',
                        'ex'   => 'A kocka mindegyik éle két laphoz tartozik. Mivel a kockának 6 lapja van, legalább 6 : 2 = <strong>3</strong> élét pirosra kell festenünk (ahogy az ábrán is látható):',
                    ],
                    [
                        'q'    => 'Egy kocka csúcsainak mindegyikét vagy pirosra, vagy kékre festettük. A kocka mindegyik lapján van legalább egy piros csúcs. Legkevesebb hány csúcsát festettük pirosra?',
                        'ans'  => 2,
                        'mode' => 'vertices2',
                        'ex'   => 'A kocka mindegyik csúcsa 3 laphoz tartozik. Két szemközti (testátlós) csúcs pirosra festésével mind a 6 lapra jut egy-egy piros csúcs, tehát legkevesebb <strong>2</strong> csúcsot kell pirosra festeni:',
                    ],
                    [
                        'q'    => 'Egy kocka éleinek mindegyikét vagy kékre, vagy sárgára festettük. A kocka mindegyik lapján van legalább két kék él. Legkevesebb hány élét festettük kékre?',
                        'ans'  => 6,
                        'mode' => 'edges6',
                        'ex'   => 'A 6 lap mindegyikén legalább 2 kék élnek kell lennie (6 · 2 = 12 illeszkedés), és minden él 2 laphoz tartozik, ezért legkevesebb 12 : 2 = <strong>6</strong> élt kell kékre festeni:',
                    ],
                ];
                /** @var array{q: string, ans: int, mode: string, ex: string} $cv */
                $cv = $nehezebb ? $cubeVariants[2] : $this->pick([$cubeVariants[0], $cubeVariants[1]]);
                $cubeSvg = $this->svgCube('none');
                $cubeSolSvg = $this->svgCube($cv['mode']);
                $built = $this->buildOptions($cv['ans'], [1, 2, 3, 4, 6]);
                return [
                    'question'    => $cv['q'] . ' ' . $cubeSvg,
                    'explanation' => $cv['ex'] . ' ' . $cubeSolSvg,
                    ...$built,
                ];

            // 23: Tavirózsa duplázódása
            default:
                $mins = random_int(14, 45) * 2;
                if ($nehezebb) {
                    $ans = $mins - 2;
                    $built = $this->buildOptions($ans, [intdiv($mins, 4), intdiv($mins, 2), $mins - 1, $mins - 4]);
                    return [
                        'question'    => "Tündérország tavát olyan tavirózsával telepítjük be, amely minden percben a kétszeresére nő. Így {$mins} perc alatt növi be az egész tavat. Hány perc alatt növi be a tó negyedét?",
                        'explanation' => "Mivel minden percben megduplázódik, {$mins} − 1 = " . ($mins - 1) . " perc alatt a tó felét, és {$mins} − 2 = <strong>{$ans}</strong> perc alatt a tó negyedét növi be.",
                        ...$built,
                    ];
                }
                $ans = $mins - 1;
                $built = $this->buildOptions($ans, [intdiv($mins, 2), intdiv($mins, 2) + 1, $mins * 2 - 1, $mins * 2]);
                return [
                    'question'    => "Tündérország tavát olyan tavirózsával telepítjük be, amely minden percben a kétszeresére nő. Így {$mins} perc alatt növi be az egész tavat. Hány perc alatt növi be a tó felét?",
                    'explanation' => "Mivel {$mins} perc alatt növi be az egész tavat, és 1 perc alatt a tavirózsa a kétszeresére nő, ezért <strong>{$ans}</strong> perc alatt növi be a tó felét.",
                    ...$built,
                ];
        }
    }

    /**
     * @param list<int|string> $distractors
     * @return array{options: array<string, string>, correct_letter: string}
     */
    private function buildOptions(int|string $correct, array $distractors, bool $numericSort = true, bool $allowHtml = false): array
    {
        $correctStr = (string) $correct;
        $pool = [$correctStr];

        foreach ($distractors as $d) {
            $dStr = (string) $d;
            if ($dStr !== '' && !in_array($dStr, $pool, true)) {
                $pool[] = $dStr;
            }
            if (count($pool) === 5) {
                break;
            }
        }

        if (is_numeric($correctStr)) {
            $base = (int) $correctStr;
            $step = 1;
            while (count($pool) < 5) {
                $cand = (string) max(0, $base + $step);
                if (!in_array($cand, $pool, true)) {
                    $pool[] = $cand;
                }
                $step = ($step > 0) ? -$step : (-$step + 1);
            }
        } else {
            foreach (['Egyik sem', 'Nem dönthető el', '0', '1', '2'] as $fb) {
                if (count($pool) >= 5) {
                    break;
                }
                if (!in_array($fb, $pool, true)) {
                    $pool[] = $fb;
                }
            }
        }

        if ($numericSort && count(array_filter($pool, 'is_numeric')) === 5) {
            usort($pool, static fn(string $a, string $b): int => (int) $a <=> (int) $b);
        } else {
            shuffle($pool);
        }

        $letters = ['A', 'B', 'C', 'D', 'E'];
        $options = [];
        $correctLetter = 'A';

        foreach ($letters as $idx => $letter) {
            $val = $pool[$idx];
            $options[$letter] = $allowHtml ? $val : $this->esc($val);
            if ($val === $correctStr) {
                $correctLetter = $letter;
            }
        }

        return [
            'options'        => $options,
            'correct_letter' => $correctLetter,
        ];
    }

    /**
     * @template T
     * @param non-empty-list<T> $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[array_rand($items)];
    }

    /**
     * @param list<int> $digits
     */
    private function svgCards(array $digits): string
    {
        $w = count($digits) * 34 + 6;
        $svg = '<svg width="' . $w . '" height="42" viewBox="0 0 ' . $w . ' 42" class="zrinyi-inline-svg inline-block align-middle ml-2" xmlns="http://www.w3.org/2000/svg">';
        foreach ($digits as $i => $d) {
            $x = 3 + $i * 34;
            $svg .= '<rect x="' . $x . '" y="3" width="28" height="36" rx="5" fill="rgba(148,163,184,0.14)" stroke="currentColor" stroke-width="2"/>';
            $svg .= '<text x="' . ($x + 14) . '" y="27" text-anchor="middle" font-size="18" font-weight="bold" fill="currentColor">' . (int) $d . '</text>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * @param list<int> $glyphIds
     */
    private function svgGlyphs(array $glyphIds): string
    {
        $w = count($glyphIds) * 26 + 4;
        $svg = '<svg width="' . $w . '" height="30" viewBox="0 0 ' . $w . ' 30" class="zrinyi-inline-svg inline-block align-middle mx-1" xmlns="http://www.w3.org/2000/svg">';
        foreach ($glyphIds as $i => $gid) {
            $ox = 4 + $i * 26;
            $svg .= '<g transform="translate(' . $ox . ', 3)" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none">';
            $svg .= match ($gid % 10) {
                0       => '<line x1="9" y1="2" x2="9" y2="22"/><line x1="3" y1="7" x2="9" y2="12"/><line x1="9" y1="12" x2="15" y2="17"/>',
                1       => '<polyline points="3,22 9,2 15,22"/><line x1="5" y1="15" x2="13" y2="15"/>',
                2       => '<line x1="3" y1="2" x2="3" y2="22"/><line x1="15" y1="2" x2="15" y2="22"/><line x1="3" y1="16" x2="15" y2="8"/>',
                3       => '<line x1="4" y1="2" x2="4" y2="22"/><path d="M 4 4 C 16 4, 16 20, 4 20"/>',
                4       => '<line x1="3" y1="4" x2="15" y2="20"/><line x1="15" y1="4" x2="3" y2="20"/>',
                5       => '<polyline points="3,3 9,12 15,3"/><line x1="9" y1="12" x2="9" y2="22"/>',
                6       => '<polygon points="9,2 16,12 9,22 2,12"/>',
                7       => '<polyline points="3,4 15,4 3,20 15,20"/>',
                8       => '<line x1="9" y1="2" x2="9" y2="22"/><polyline points="3,9 9,2 15,9"/>',
                default => '<line x1="9" y1="2" x2="9" y2="22"/><line x1="3" y1="8" x2="15" y2="8"/><line x1="3" y1="16" x2="15" y2="16"/>',
            };
            $svg .= '</g>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    private function svgCube(string $highlightMode = 'none'): string
    {
        $highlight = match ($highlightMode) {
            'edges3' => '<line x1="55" y1="20" x2="95" y2="40" stroke="#ef4444" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="15" y1="85" x2="55" y2="105" stroke="#ef4444" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="95" y1="40" x2="95" y2="85" stroke="#ef4444" stroke-width="4" stroke-linecap="round"/>',
            'vertices2' => '<circle cx="55" cy="20" r="5.5" fill="#ef4444"/><circle cx="55" cy="105" r="5.5" fill="#ef4444"/>',
            'edges6' => '<line x1="15" y1="40" x2="55" y2="20" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="55" y1="60" x2="95" y2="40" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="15" y1="85" x2="55" y2="105" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="55" y1="65" x2="95" y2="85" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="15" y1="40" x2="15" y2="85" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>'
                . '<line x1="95" y1="40" x2="95" y2="85" stroke="#0ea5e9" stroke-width="4" stroke-linecap="round"/>',
            default => '',
        };

        return <<<SVG
<svg width="110" height="115" viewBox="0 0 110 115" class="zrinyi-inline-svg zrinyi-block-svg block my-2" xmlns="http://www.w3.org/2000/svg">
    <g stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round">
        <polygon points="55,20 95,40 95,85 55,105 15,85 15,40"/>
        <polyline points="15,40 55,60 95,40"/>
        <line x1="55" y1="60" x2="55" y2="105"/>
        <line x1="55" y1="20" x2="55" y2="65" stroke-dasharray="3,3" opacity="0.45"/>
        <line x1="15" y1="85" x2="55" y2="65" stroke-dasharray="3,3" opacity="0.45"/>
        <line x1="95" y1="85" x2="55" y2="65" stroke-dasharray="3,3" opacity="0.45"/>
    </g>
    {$highlight}
</svg>
SVG;
    }

    private function svgGrid(int $rows, int $cols): string
    {
        $cell = 26;
        $w = $cols * $cell + 6;
        $h = $rows * $cell + 6;
        $svg = '<svg width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" class="zrinyi-inline-svg zrinyi-block-svg block my-2" xmlns="http://www.w3.org/2000/svg">';
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $x = 3 + $c * $cell;
                $y = 3 + $r * $cell;
                $fill = (($r + $c) % 2 === 0) ? 'rgba(34,211,238,0.14)' : 'transparent';
                $svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . $cell . '" height="' . $cell . '" fill="' . $fill . '" stroke="currentColor" stroke-width="1.8"/>';
                $svg .= '<circle cx="' . ($x + $cell / 2) . '" cy="' . ($y + $cell / 2) . '" r="3.5" fill="currentColor"/>';
            }
        }
        $svg .= '</svg>';
        return $svg;
    }
};