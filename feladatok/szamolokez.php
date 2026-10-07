<?php
/*
 * Fájl: feladatok/szamolokez.php
 * Funkció: Óvodás kézjel-számoló, mentális rotációs minta-kereső és dinamikus halmazképző feladatlap.
 * Támogatja: 
 *   - Valódi dinamikus A4 lapkitöltés (2, 3, 4, 5, 6, 7, 8, 10, 12 sor / lap)
 *   - Minta-kereső nehezített mód: Fejjel lefelé (180°), 90°, 270° forgatott és tükrözött figurák
 *   - Halmazképző mód: Magassághoz igazodó óriás Konva.js vászon, 18–45 garantáltan érintésmentes kör
 *   - Kézjel-színező: Tiszta absztrakció soronként azonos ikonokkal, dominó pöttyképpel
 *   - Hivatalos FontAwesome 7.2 Pro ikontár
 * Utolsó módosítás: 2026. október 07. 18:30:00
 */

// --- BEMENETEK ---
$feladat_mod = isset($_POST['feladat_mod']) ? $_POST['feladat_mod'] : 'szinezo';
if (!in_array($feladat_mod, ['szinezo', 'ikonkereso', 'halmaz', 'vegyes'])) {
    $feladat_mod = 'szinezo';
}

$ikon_tema = isset($_POST['ikon_tema']) ? $_POST['ikon_tema'] : 'allatok';
if (!in_array($ikon_tema, ['allatok', 'gyumolcs', 'jarmu', 'termeszet', 'vegyes'])) {
    $ikon_tema = 'allatok';
}

// Sorok száma: 2-től akár 12-ig tágítható
$sorok_szama = ($feladat_mod === 'halmaz') ? 3 : 5;
$valid_sorok = [2, 3, 4, 5, 6, 7, 8, 10, 12];
if (isset($_POST['sorok_szama']) && in_array((int)$_POST['sorok_szama'], $valid_sorok)) {
    $sorok_szama = (int)$_POST['sorok_szama'];
}

$egyedi_beallitasok_html = '
<div class="col-md-6 col-lg-3">
    <label for="feladat_mod" class="form-label fw-bold text-secondary">Feladat jellege</label>
    <select class="form-select border-secondary-subtle" id="feladat_mod" name="feladat_mod">
        <option value="szinezo"' . ($feladat_mod === 'szinezo' ? ' selected' : '') . '>Kézjel-színező (Mennyiség-absztrakció)</option>
        <option value="ikonkereso"' . ($feladat_mod === 'ikonkereso' ? ' selected' : '') . '>Minta-kereső (Forma & Térbeli forgatás)</option>
        <option value="halmaz"' . ($feladat_mod === 'halmaz' ? ' selected' : '') . '>Halmazképzés (Szabadkézi hurkolás)</option>
        <option value="vegyes"' . ($feladat_mod === 'vegyes' ? ' selected' : '') . '>Vegyes (Minden típus váltakozva)</option>
    </select>
    <small class="d-block text-muted mt-1">Nehezítettben a figurák elfordulnak / fejjel lefelé állnak</small>
</div>
<div class="col-md-6 col-lg-3">
    <label for="ikon_tema" class="form-label fw-bold text-secondary">Ikonok témaköre</label>
    <select class="form-select border-secondary-subtle" id="ikon_tema" name="ikon_tema">
        <option value="allatok"' . ($ikon_tema === 'allatok' ? ' selected' : '') . '>🐾 Kedves Állatok (Maci, Cica, Nyuszi...)</option>
        <option value="gyumolcs"' . ($ikon_tema === 'gyumolcs' ? ' selected' : '') . '>🍎 Gyümölcsök és Finomságok</option>
        <option value="jarmu"' . ($ikon_tema === 'jarmu' ? ' selected' : '') . '>🚗 Járművek és Utazás</option>
        <option value="termeszet"' . ($ikon_tema === 'termeszet' ? ' selected' : '') . '>🌸 Virágok és Természet</option>
        <option value="vegyes"' . ($ikon_tema === 'vegyes' ? ' selected' : '') . '>🎲 Minden téma vegyesen</option>
    </select>
</div>
<div class="col-md-6 col-lg-3">
    <label for="sorok_szama" class="form-label fw-bold text-secondary">Sorok száma / lap</label>
    <select class="form-select border-secondary-subtle" id="sorok_szama" name="sorok_szama">
        <option value="2"' . ($sorok_szama === 2 ? ' selected' : '') . '>2 sor (Óriási A4 felület, 35-45 kör)</option>
        <option value="3"' . ($sorok_szama === 3 ? ' selected' : '') . '>3 sor (Tágas halmazképző & nagy ikonok)</option>
        <option value="4"' . ($sorok_szama === 4 ? ' selected' : '') . '>4 sor (Kényelmes óvodás méret)</option>
        <option value="5"' . ($sorok_szama === 5 ? ' selected' : '') . '>5 sor (Kiegyensúlyozott standard)</option>
        <option value="6"' . ($sorok_szama === 6 ? ' selected' : '') . '>6 sor (Kompakt gyakorló)</option>
        <option value="7"' . ($sorok_szama === 7 ? ' selected' : '') . '>7 sor (Sűrű gyakorló)</option>
        <option value="8"' . ($sorok_szama === 8 ? ' selected' : '') . '>8 sor (Maximális alap kihasználtság)</option>
        <option value="10"' . ($sorok_szama === 10 ? ' selected' : '') . '>10 sor (Intenzív felmérő lap)</option>
        <option value="12"' . ($sorok_szama === 12 ? ' selected' : '') . '>12 sor (Mikro-ikonos szűrés)</option>
    </select>
    <small class="d-block text-muted mt-1">A méretek dinamikusan kitöltik az A4 oldalt!</small>
</div>
';

$icon_sets = [
    'allatok' => [
        ['name' => 'Maci',        'class' => 'fa-regular fa-teddy-bear'],
        ['name' => 'Cica',        'class' => 'fa-regular fa-cat'],
        ['name' => 'Kutyus',      'class' => 'fa-regular fa-dog'],
        ['name' => 'Nyuszi',      'class' => 'fa-regular fa-rabbit'],
        ['name' => 'Halacska',    'class' => 'fa-regular fa-fish'],
        ['name' => 'Béka',        'class' => 'fa-regular fa-frog'],
        ['name' => 'Lovacska',    'class' => 'fa-regular fa-horse'],
        ['name' => 'Boci',        'class' => 'fa-regular fa-cow'],
        ['name' => 'Bárány',      'class' => 'fa-regular fa-sheep'],
        ['name' => 'Kacsa',       'class' => 'fa-regular fa-duck'],
        ['name' => 'Madárka',     'class' => 'fa-regular fa-dove'],
        ['name' => 'Pillangó',    'class' => 'fa-regular fa-butterfly'],
        ['name' => 'Teknős',      'class' => 'fa-regular fa-turtle'],
        ['name' => 'Mókus',       'class' => 'fa-regular fa-squirrel'],
        ['name' => 'Víziló',      'class' => 'fa-regular fa-hippo'],
        ['name' => 'Mancs',       'class' => 'fa-regular fa-paw']
    ],
    'gyumolcs' => [
        ['name' => 'Alma',        'class' => 'fa-regular fa-apple-whole'],
        ['name' => 'Répa',        'class' => 'fa-regular fa-carrot'],
        ['name' => 'Citrom',      'class' => 'fa-regular fa-lemon'],
        ['name' => 'Eper',        'class' => 'fa-regular fa-strawberry'],
        ['name' => 'Cseresznye',  'class' => 'fa-regular fa-cherries'],
        ['name' => 'Banán',       'class' => 'fa-regular fa-banana'],
        ['name' => 'Görögdinnye', 'class' => 'fa-regular fa-watermelon'],
        ['name' => 'Szőlő',       'class' => 'fa-regular fa-grapes'],
        ['name' => 'Körte',       'class' => 'fa-regular fa-pear'],
        ['name' => 'Fagyi',       'class' => 'fa-regular fa-ice-cream'],
        ['name' => 'Süti',        'class' => 'fa-regular fa-cookie'],
        ['name' => 'Torta',       'class' => 'fa-regular fa-cake-candles'],
        ['name' => 'Pizza',       'class' => 'fa-regular fa-pizza-slice'],
        ['name' => 'Sajt',        'class' => 'fa-regular fa-cheese']
    ],
    'jarmu' => [
        ['name' => 'Autó',        'class' => 'fa-regular fa-car'],
        ['name' => 'Repülő',      'class' => 'fa-regular fa-plane'],
        ['name' => 'Rakéta',      'class' => 'fa-regular fa-rocket'],
        ['name' => 'Hajó',        'class' => 'fa-regular fa-ship'],
        ['name' => 'Bicikli',     'class' => 'fa-regular fa-bicycle'],
        ['name' => 'Busz',        'class' => 'fa-regular fa-bus'],
        ['name' => 'Vonat',       'class' => 'fa-regular fa-train'],
        ['name' => 'Helikopter',  'class' => 'fa-regular fa-helicopter'],
        ['name' => 'Teherautó',   'class' => 'fa-regular fa-truck'],
        ['name' => 'Traktor',     'class' => 'fa-regular fa-tractor'],
        ['name' => 'Motor',       'class' => 'fa-regular fa-motorcycle'],
        ['name' => 'Vitorlás',    'class' => 'fa-regular fa-sailboat']
    ],
    'termeszet' => [
        ['name' => 'Virág',       'class' => 'fa-regular fa-flower'],
        ['name' => 'Tulipán',     'class' => 'fa-regular fa-flower-tulip'],
        ['name' => 'Nárcisz',     'class' => 'fa-regular fa-flower-daffodil'],
        ['name' => 'Napocska',    'class' => 'fa-regular fa-sun'],
        ['name' => 'Holdacska',   'class' => 'fa-regular fa-moon'],
        ['name' => 'Csillag',     'class' => 'fa-regular fa-star'],
        ['name' => 'Szivárvány',  'class' => 'fa-regular fa-rainbow'],
        ['name' => 'Felhő',       'class' => 'fa-regular fa-cloud'],
        ['name' => 'Fa',          'class' => 'fa-regular fa-tree'],
        ['name' => 'Levél',       'class' => 'fa-regular fa-leaf'],
        ['name' => 'Lóhere',      'class' => 'fa-regular fa-clover'],
        ['name' => 'Hópehely',    'class' => 'fa-regular fa-snowflake'],
        ['name' => 'Kis növény',  'class' => 'fa-regular fa-seedling']
    ]
];

function render_hand_svg($fingers, $is_left = false, $size = 70) {
    $fingers = max(0, min(5, (int)$fingers));
    $transform = $is_left ? 'transform="scale(-1, 1) translate(-100, 0)"' : '';
    
    $f1_up = ($fingers === 5);
    $f2_up = ($fingers >= 1);
    $f3_up = ($fingers >= 2);
    $f4_up = ($fingers >= 3);
    $f5_up = ($fingers >= 4);

    $svg = '<svg viewBox="0 0 100 110" width="' . $size . '" height="' . $size . '" class="counting-hand-svg" xmlns="http://www.w3.org/2000/svg">';
    $svg .= '<g ' . $transform . '>';
    $svg .= '<path d="M 32 60 C 30 75, 34 95, 52 95 C 70 95, 76 75, 74 60 C 74 50, 72 45, 52 45 C 34 45, 32 50, 32 60 Z" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linejoin="round"/>';

    // Hüvelykujj (f1)
    if ($f1_up) {
        $svg .= '<path d="M 34 68 C 20 62, 10 50, 16 42 C 22 34, 30 46, 36 55" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linecap="round"/>';
        $svg .= '<circle cx="16" cy="42" r="3.5" fill="#ff7043" opacity="0.9"/>';
    } else {
        $svg .= '<path d="M 34 68 C 28 65, 26 58, 30 54 C 34 50, 38 58, 38 64" fill="#ffd199" stroke="#d7a15c" stroke-width="3"/>';
    }

    // Mutatóujj (f2)
    if ($f2_up) {
        $svg .= '<path d="M 36 47 L 36 12 C 36 6, 46 6, 46 12 L 46 45" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linecap="round"/>';
        $svg .= '<circle cx="41" cy="11" r="3.5" fill="#ff7043" opacity="0.9"/>';
    } else {
        $svg .= '<path d="M 36 48 C 36 38, 46 38, 46 48" fill="#ffd199" stroke="#d7a15c" stroke-width="3"/>';
    }

    // Középső ujj (f3)
    if ($f3_up) {
        $svg .= '<path d="M 46 45 L 46 8 C 46 2, 56 2, 56 8 L 56 45" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linecap="round"/>';
        $svg .= '<circle cx="51" cy="7" r="3.5" fill="#ff7043" opacity="0.9"/>';
    } else {
        $svg .= '<path d="M 46 48 C 46 38, 56 38, 56 48" fill="#ffd199" stroke="#d7a15c" stroke-width="3"/>';
    }

    // Gyűrűsujj (f4)
    if ($f4_up) {
        $svg .= '<path d="M 56 45 L 56 14 C 56 8, 66 8, 66 14 L 66 48" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linecap="round"/>';
        $svg .= '<circle cx="61" cy="13" r="3.5" fill="#ff7043" opacity="0.9"/>';
    } else {
        $svg .= '<path d="M 56 48 C 56 38, 66 38, 66 48" fill="#ffd199" stroke="#d7a15c" stroke-width="3"/>';
    }

    // Kisujj (f5)
    if ($f5_up) {
        $svg .= '<path d="M 66 48 L 66 24 C 66 18, 75 18, 75 24 L 75 56" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3" stroke-linecap="round"/>';
        $svg .= '<circle cx="70.5" cy="23" r="3.5" fill="#ff7043" opacity="0.9"/>';
    } else {
        $svg .= '<path d="M 66 52 C 66 44, 75 44, 75 52" fill="#ffd199" stroke="#d7a15c" stroke-width="3"/>';
    }

    $svg .= '<path d="M 40 94 L 40 106 L 64 106 L 64 94" fill="#ffe0b2" stroke="#d7a15c" stroke-width="3"/>';
    $svg .= '</g></svg>';
    return $svg;
}

function render_domino_dots($num) {
    $dots = '';
    $pos_map = [
        1 => [[50, 50]],
        2 => [[30, 30], [70, 70]],
        3 => [[25, 25], [50, 50], [75, 75]],
        4 => [[28, 28], [72, 28], [28, 72], [72, 72]],
        5 => [[25, 25], [75, 25], [50, 50], [25, 75], [75, 75]],
        6 => [[28, 24], [72, 24], [28, 50], [72, 50], [28, 76], [72, 76]]
    ];
    $positions = isset($pos_map[$num]) ? $pos_map[$num] : [[50,50]];
    foreach ($positions as $p) {
        $dots .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="7" fill="#0284c7"/>';
    }
    return '<svg viewBox="0 0 100 100" width="28" height="28" class="domino-badge-svg" xmlns="http://www.w3.org/2000/svg"><rect width="96" height="96" x="2" y="2" rx="16" fill="#f0f9ff" stroke="#bae6fd" stroke-width="4"/>' . $dots . '</svg>';
}

function generate_scattered_positions($count, $min_dist_px = 44, $w = 720, $h = 240) {
    $positions = [];
    $margin_x = 32;
    $margin_y = 26;
    
    for ($i = 0; $i < $count; $i++) {
        $placed = false;
        $max_tries = 400;
        while ($max_tries-- > 0) {
            $x = random_int($margin_x, $w - $margin_x);
            $y = random_int($margin_y, $h - $margin_y);
            
            $valid = true;
            foreach ($positions as $p) {
                $dx = $x - $p['raw_x'];
                $dy = $y - $p['raw_y'];
                if (($dx * $dx + $dy * $dy) < ($min_dist_px * $min_dist_px)) {
                    $valid = false;
                    break;
                }
            }
            if ($valid) {
                $positions[] = [
                    'raw_x' => $x,
                    'raw_y' => $y,
                    'x' => round(($x / $w) * 100, 2),
                    'y' => round(($y / $h) * 100, 2)
                ];
                $placed = true;
                break;
            }
        }
        if (!$placed) break;
    }
    return $positions;
}

$oldalak_szama = isset($oldalak_szama) && (int)$oldalak_szama > 0 ? (int)$oldalak_szama : 1;
$nehezebb = isset($nehezebb) && $nehezebb;
$szuper_konnyu = isset($szuper_konnyu) && $szuper_konnyu;

// A4 portré hasznos magasság: ~268 mm. Ezt osztjuk el arányosan a sorok száma között!
$print_card_height_mm = max(18, round(260 / $sorok_szama - (2.5), 1));

// Képernyő magasság méretezése a sorok száma alapján
$screen_card_min_h = ($sorok_szama <= 2) ? 340 : (($sorok_szama === 3) ? 260 : (($sorok_szama === 4) ? 210 : (($sorok_szama <= 6) ? 160 : (($sorok_szama <= 8) ? 120 : 95))));
$canvas_h_screen   = ($sorok_szama <= 2) ? 310 : (($sorok_szama === 3) ? 230 : (($sorok_szama === 4) ? 180 : (($sorok_szama <= 6) ? 140 : 100)));
$canvas_h_print_mm = max(14, round($print_card_height_mm - 12, 1));

// Ikonméretek és avatárok skálázása a sorszámhoz
$avatar_size = ($sorok_szama <= 2) ? '96px' : (($sorok_szama === 3) ? '82px' : (($sorok_szama === 4) ? '70px' : (($sorok_szama <= 6) ? '56px' : '44px')));
$avatar_font = ($sorok_szama <= 2) ? '3.8rem' : (($sorok_szama === 3) ? '3.2rem' : (($sorok_szama === 4) ? '2.6rem' : (($sorok_szama <= 6) ? '2.1rem' : '1.6rem')));
$item_size   = ($sorok_szama <= 2) ? '84px' : (($sorok_szama === 3) ? '74px' : (($sorok_szama === 4) ? '62px' : (($sorok_szama <= 6) ? '52px' : '40px')));
$item_font   = ($sorok_szama <= 2) ? '3.4rem' : (($sorok_szama === 3) ? '2.9rem' : (($sorok_szama === 4) ? '2.3rem' : (($sorok_szama <= 6) ? '1.9rem' : '1.4rem')));
$circle_size = ($sorok_szama <= 2) ? '36px' : (($sorok_szama === 3) ? '32px' : (($sorok_szama === 4) ? '28px' : '24px'));

for ($p = 0; $p < $oldalak_szama; $p++) {
    $html = '';

    if ($p === 0) {
        $html .= '<style>
        .hand-task-container {
            max-width: 980px;
            margin: 0 auto;
        }
        .hand-task-card {
            background: #ffffff;
            border: 2.5px solid #e2e8f0;
            border-radius: 18px;
            min-height: ' . $screen_card_min_h . 'px;
            padding: ' . ($sorok_szama <= 3 ? '18px 24px' : ($sorok_szama <= 5 ? '12px 18px' : '8px 14px')) . ';
            margin-bottom: ' . ($sorok_szama <= 3 ? '22px' : ($sorok_szama <= 5 ? '14px' : '8px')) . ';
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            display: flex;
            align-items: center;
            gap: 16px;
            page-break-inside: avoid;
            break-inside: avoid;
            position: relative;
            transition: all 0.2s ease;
        }
        .hand-side-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-width: ' . ($sorok_szama <= 3 ? '160px' : ($sorok_szama <= 5 ? '135px' : '100px')) . ';
            padding-right: 14px;
            border-right: 3px dashed #cbd5e1;
            user-select: none;
            text-align: center;
            flex-shrink: 0;
        }
        .hand-row-display {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .hand-badge-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-top: 8px;
        }
        .hand-number-badge {
            font-size: ' . ($sorok_szama <= 3 ? '1.15rem' : '0.98rem') . ';
            font-weight: 900;
            background: #e0f2fe;
            color: #0369a1;
            border-radius: 8px;
            padding: 4px 10px;
            white-space: nowrap;
        }
        .target-icon-avatar {
            width: ' . $avatar_size . ';
            height: ' . $avatar_size . ';
            border-radius: 20px;
            background: #e0f2fe;
            border: 3px solid #0284c7;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: ' . $avatar_font . ';
            color: #0369a1;
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.15);
            transition: transform 0.2s ease;
        }
        .hand-content-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 8px;
            min-width: 0;
            height: 100%;
        }
        .colorable-items-grid {
            display: flex;
            align-items: center;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 12px;
            width: 100%;
        }
        .colorable-item {
            width: ' . $item_size . ';
            height: ' . $item_size . ';
            border-radius: 16px;
            border: 2.8px solid #64748b;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: ' . $item_font . ';
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            user-select: none;
            color: #334155;
            box-shadow: 0 3px 8px rgba(0,0,0,0.04);
            position: relative;
        }
        .colorable-item:hover {
            transform: scale(1.1);
            border-color: #0284c7;
        }
        .colorable-item.colored {
            border-color: #0284c7 !important;
            box-shadow: 0 0 14px rgba(2, 132, 199, 0.45);
            transform: scale(1.05);
        }

        /* Fejjel lefelé és elforgatott stílusosztályok mentális rotációhoz */
        .rot-0   { transform: rotate(0deg); }
        .rot-90  { transform: rotate(90deg); }
        .rot-180 { transform: rotate(180deg); } /* Fejjel lefelé */
        .rot-270 { transform: rotate(270deg); }
        .rot-flip{ transform: scaleX(-1); }

        .colorable-item.colored.rot-0   { transform: rotate(0deg) scale(1.05); }
        .colorable-item.colored.rot-90  { transform: rotate(90deg) scale(1.05); }
        .colorable-item.colored.rot-180 { transform: rotate(180deg) scale(1.05); }
        .colorable-item.colored.rot-270 { transform: rotate(270deg) scale(1.05); }
        .colorable-item.colored.rot-flip{ transform: scaleX(-1) scale(1.05); }
        
        /* Halmazképző tágas rajzterület szétszórt körökkel */
        .halmaz-circles-container {
            position: relative;
            width: 100%;
            height: ' . $canvas_h_screen . 'px;
            min-height: ' . $canvas_h_screen . 'px;
            background: #f8fafc;
            border-radius: 16px;
            border: 2.5px dashed #94a3b8;
            overflow: hidden;
            user-select: none;
            touch-action: none;
            box-shadow: inset 0 2px 8px rgba(0,0,0,0.03);
        }

        .empty-circle-item {
            position: absolute;
            width: ' . $circle_size . ';
            height: ' . $circle_size . ';
            border-radius: 50%;
            border: 3px solid #334155;
            background: #ffffff;
            transform: translate(-50%, -50%);
            cursor: pointer;
            transition: transform 0.2s ease, background 0.2s ease, border-color 0.2s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
            z-index: 1;
        }
        .empty-circle-item:hover {
            transform: translate(-50%, -50%) scale(1.25);
            border-color: #0284c7;
            background: #e0f2fe;
        }
        .empty-circle-item.circled-active {
            background: #38bdf8 !important;
            border-color: #0284c7 !important;
            box-shadow: 0 0 14px rgba(2, 132, 199, 0.7);
            transform: translate(-50%, -50%) scale(1.15);
        }

        .konva-halmaz-stage {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 2;
            cursor: crosshair;
        }

        /* --- NYOMTATÁSI NÉZET: ARÁNYOS A4 LAPKITÖLTÉS --- */
        @media print {
            @page {
                size: A4 portrait;
                margin: ' . ($sorok_szama >= 8 ? '0.4cm 0.7cm' : ($sorok_szama >= 5 ? '0.6cm 0.8cm' : '0.8cm 1cm')) . ' !important;
            }
            .no-print {
                display: none !important;
            }
            .hand-task-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: space-between !important;
                height: 100% !important;
            }
            .hand-task-card {
                border: 1.8px solid #000000 !important;
                border-radius: 10px !important;
                box-shadow: none !important;
                height: ' . $print_card_height_mm . 'mm !important;
                min-height: ' . $print_card_height_mm . 'mm !important;
                max-height: ' . $print_card_height_mm . 'mm !important;
                margin-bottom: ' . ($sorok_szama <= 3 ? '4mm' : '2.5mm') . ' !important;
                padding: ' . ($sorok_szama <= 3 ? '4mm 6mm' : '2mm 4mm') . ' !important;
                background: transparent !important;
                display: flex !important;
                align-items: center !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .hand-side-box {
                border-right: 2px solid #000000 !important;
                padding-right: 4mm !important;
                min-width: ' . ($sorok_szama <= 3 ? '38mm' : ($sorok_szama <= 5 ? '30mm' : '22mm')) . ' !important;
            }
            .hand-number-badge {
                border: 1.2px solid #000000 !important;
                background: transparent !important;
                color: #000000 !important;
                font-size: ' . ($sorok_szama <= 3 ? '0.95rem' : ($sorok_szama <= 5 ? '0.85rem' : '0.72rem')) . ' !important;
                padding: 1px 6px !important;
            }
            .domino-badge-svg {
                display: none !important;
            }
            .target-icon-avatar {
                border: 1.8px solid #000000 !important;
                background: transparent !important;
                color: #000000 !important;
                width: ' . ($sorok_szama <= 3 ? '24mm' : ($sorok_szama <= 5 ? '18mm' : '13mm')) . ' !important;
                height: ' . ($sorok_szama <= 3 ? '24mm' : ($sorok_szama <= 5 ? '18mm' : '13mm')) . ' !important;
                font-size: ' . ($sorok_szama <= 3 ? '18mm' : ($sorok_szama <= 5 ? '13mm' : '9mm')) . ' !important;
                box-shadow: none !important;
            }
            .counting-hand-svg {
                width: ' . ($sorok_szama <= 3 ? '25mm' : ($sorok_szama <= 5 ? '18mm' : '13mm')) . ' !important;
                height: ' . ($sorok_szama <= 3 ? '25mm' : ($sorok_szama <= 5 ? '18mm' : '13mm')) . ' !important;
            }
            .colorable-item {
                border: 1.8px solid #000000 !important;
                background: #ffffff !important;
                color: #000000 !important;
                box-shadow: none !important;
                width: ' . ($sorok_szama <= 2 ? '26mm' : ($sorok_szama <= 3 ? '22mm' : ($sorok_szama <= 4 ? '17mm' : ($sorok_szama <= 6 ? '13mm' : '10mm')))) . ' !important;
                height: ' . ($sorok_szama <= 2 ? '26mm' : ($sorok_szama <= 3 ? '22mm' : ($sorok_szama <= 4 ? '17mm' : ($sorok_szama <= 6 ? '13mm' : '10mm')))) . ' !important;
                font-size: ' . ($sorok_szama <= 2 ? '19mm' : ($sorok_szama <= 3 ? '16mm' : ($sorok_szama <= 4 ? '12mm' : ($sorok_szama <= 6 ? '9mm' : '7mm')))) . ' !important;
            }
            .halmaz-circles-container {
                background: transparent !important;
                border: 1.5px solid #000000 !important;
                height: ' . $canvas_h_print_mm . 'mm !important;
                min-height: ' . $canvas_h_print_mm . 'mm !important;
                max-height: ' . $canvas_h_print_mm . 'mm !important;
            }
            .empty-circle-item {
                border: 2px solid #000000 !important;
                background: #ffffff !important;
                width: ' . ($sorok_szama <= 3 ? '9mm' : '6.5mm') . ' !important;
                height: ' . ($sorok_szama <= 3 ? '9mm' : '6.5mm') . ' !important;
            }
            .konva-halmaz-stage {
                display: none !important;
            }
        }
        </style>';
    }

    $html .= '<div class="hand-task-container">';
    
    // Ceruzatartó színpaletta
    $html .= '
    <div class="d-flex align-items-center justify-content-between mb-3 no-print bg-white p-2 rounded-3 border shadow-sm">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold text-secondary small"><i class="fa-solid fa-palette text-primary me-1"></i>Ceruzád színe:</span>
            <div class="crayon-bar" id="global-crayons">
                <span class="crayon-dot active" style="background:#ef4444;" data-color="#ef4444" title="Piros"></span>
                <span class="crayon-dot" style="background:#3b82f6;" data-color="#3b82f6" title="Kék"></span>
                <span class="crayon-dot" style="background:#22c55e;" data-color="#22c55e" title="Zöld"></span>
                <span class="crayon-dot" style="background:#eab308;" data-color="#eab308" title="Sárga"></span>
                <span class="crayon-dot" style="background:#f97316;" data-color="#f97316" title="Narancs"></span>
                <span class="crayon-dot" style="background:#a855f7;" data-color="#a855f7" title="Lila"></span>
                <span class="crayon-dot" style="background:#ec4899;" data-color="#ec4899" title="Rózsaszín"></span>
                <span class="crayon-dot" style="background:#ffffff; border:1px solid #94a3b8;" data-color="#ffffff" title="Radír (Fehér)"></span>
            </div>
        </div>
        <small class="text-muted d-none d-md-block">Színezd ki a figurákat vagy karikázd be a szétszórt köröket!</small>
    </div>';

    for ($s = 0; $s < $sorok_szama; $s++) {
        $task_id = 'htask_' . $p . '_' . $s;
        
        $current_submode = $feladat_mod;
        if ($feladat_mod === 'vegyes') {
            $submodes = ['szinezo', 'ikonkereso', 'halmaz'];
            $current_submode = $submodes[$s % count($submodes)];
        } elseif ($szuper_konnyu && $feladat_mod === 'szinezo') {
            $current_submode = 'ikonkereso';
        }

        // Téma kiválasztása
        $theme_key = ($ikon_tema === 'vegyes') ? array_rand($icon_sets) : $ikon_tema;
        $current_icons = $icon_sets[$theme_key];
        shuffle($current_icons);

        $left_side_html = '';
        $target_number = 1;
        $icon_count = 5;
        $row_icons_data = [];

        if ($current_submode === 'ikonkereso') {
            // MINTA-KERESŐ (TÉRBELI FORGATÁS & ALAK-HÁTTÉR)
            $target_number = $nehezebb ? random_int(2, 4) : random_int(1, 3);
            $target_icon = $current_icons[0];
            
            // Nehezített módban több elterelő ikon a sorban (8-10 db)
            $icon_count = $nehezebb ? (($sorok_szama <= 4) ? 8 : 7) : 5;

            $left_side_html .= '<div class="target-icon-avatar" title="' . htmlspecialchars($target_icon['name']) . '">';
            $left_side_html .= '<i class="' . $target_icon['class'] . '"></i>';
            $left_side_html .= '</div>';
            $left_side_html .= '<div class="hand-badge-row">';
            $left_side_html .= '<span class="hand-number-badge">' . $target_number . ' db ' . htmlspecialchars($target_icon['name']) . '</span>';
            $left_side_html .= '</div>';

            // Sor elemei: pontosan $target_number cél-ikon, a többi zavaró tényező
            $target_items = [];
            for ($t = 0; $t < $target_number; $t++) {
                // Nehezített módban a cél-ikonok is lehetnek elforgatva vagy fejjel lefelé!
                $rot_class = 'rot-0';
                if ($nehezebb) {
                    $rot_options = ['rot-0', 'rot-90', 'rot-180', 'rot-270', 'rot-flip'];
                    $rot_class = $rot_options[array_rand($rot_options)];
                }
                $target_items[] = array_merge($target_icon, ['is_target' => 1, 'rot' => $rot_class]);
            }

            $other_icons = array_slice($current_icons, 1);
            shuffle($other_icons);
            $distractor_count = max(1, $icon_count - $target_number);
            $distractor_items = [];
            for ($d = 0; $d < $distractor_count; $d++) {
                $rot_class = 'rot-0';
                if ($nehezebb) {
                    $rot_options = ['rot-0', 'rot-90', 'rot-180', 'rot-270', 'rot-flip'];
                    $rot_class = $rot_options[array_rand($rot_options)];
                }
                $distractor_items[] = array_merge($other_icons[$d % count($other_icons)], ['is_target' => 0, 'rot' => $rot_class]);
            }
            $row_icons_data = array_merge($target_items, $distractor_items);
            shuffle($row_icons_data);

        } elseif ($nehezebb && !$szuper_konnyu) {
            // 2 KÉZ (6-10 szám)
            $target_number = random_int(6, 10);
            $hand1 = 5;
            $hand2 = $target_number - 5;
            $hand_svg_html = '<div class="hand-row-display">' . render_hand_svg($hand1, true, 55) . render_hand_svg($hand2, false, 55) . '</div>';
            $badge_text = $target_number . ' ujj';
            $icon_count = 10;

            $left_side_html .= $hand_svg_html;
            $left_side_html .= '<div class="hand-badge-row">';
            $left_side_html .= '<span class="hand-number-badge">' . $badge_text . '</span>';
            $left_side_html .= '</div>';

            $row_icon = $current_icons[0];
            for ($i = 0; $i < $icon_count; $i++) {
                $row_icons_data[] = array_merge($row_icon, ['is_target' => ($i < $target_number ? 1 : 0), 'rot' => 'rot-0']);
            }

        } elseif ($szuper_konnyu) {
            // KÖNNYŰ KÉZJEL (1-3 szám)
            $target_number = random_int(1, 3);
            $hand_svg_html = render_hand_svg($target_number, false, 65);
            $badge_text = $target_number . ' ujj';
            $icon_count = 5;

            $left_side_html .= $hand_svg_html;
            $left_side_html .= '<div class="hand-badge-row">';
            $left_side_html .= '<span class="hand-number-badge">' . $badge_text . '</span>';
            $left_side_html .= render_domino_dots($target_number);
            $left_side_html .= '</div>';

            $row_icon = $current_icons[0];
            for ($i = 0; $i < $icon_count; $i++) {
                $row_icons_data[] = array_merge($row_icon, ['is_target' => ($i < $target_number ? 1 : 0), 'rot' => 'rot-0']);
            }

        } else {
            // NORMÁL KÉZJEL (1-5 szám)
            $target_number = random_int(1, 5);
            $hand_svg_html = render_hand_svg($target_number, false, 65);
            $badge_text = $target_number . ' ujj';
            $icon_count = 5;

            $left_side_html .= $hand_svg_html;
            $left_side_html .= '<div class="hand-badge-row">';
            $left_side_html .= '<span class="hand-number-badge">' . $badge_text . '</span>';
            $left_side_html .= render_domino_dots($target_number);
            $left_side_html .= '</div>';

            $row_icon = $current_icons[0];
            for ($i = 0; $i < $icon_count; $i++) {
                $row_icons_data[] = array_merge($row_icon, ['is_target' => ($i < $target_number ? 1 : 0), 'rot' => 'rot-0']);
            }
        }

        $html .= '<div class="hand-task-card" id="card_' . $task_id . '" data-target-num="' . $target_number . '" data-task-id="' . $task_id . '" data-submode="' . $current_submode . '">';

        // BAL OLDAL
        $html .= '<div class="hand-side-box">';
        $html .= $left_side_html;
        $html .= '</div>';

        // JOBB OLDAL
        $html .= '<div class="hand-content-area">';

        if ($current_submode === 'ikonkereso') {
            $instruction_note = $nehezebb 
                ? 'Keresd meg és színezd ki mind a <strong>' . $target_number . ' db ' . htmlspecialchars($target_icon['name']) . '</strong> figurát!'
                : 'Keresd meg és színezd ki mind a <strong>' . $target_number . ' db ' . htmlspecialchars($target_icon['name']) . '</strong> ikont!';

            $html .= '<div class="d-flex align-items-center justify-content-between mb-1">';
            $html .= '<span class="small fw-bold text-secondary"><i class="fa-solid fa-magnifying-glass me-1 text-primary"></i> ' . $instruction_note . '</span>';
            $html .= '<button type="button" class="btn btn-sm btn-link text-muted py-0 no-print text-decoration-none reset-row-color" data-target="' . $task_id . '"><i class="fa-solid fa-rotate-left me-1"></i>Törlés</button>';
            $html .= '</div>';

            $html .= '<div class="colorable-items-grid" id="grid_' . $task_id . '">';
            foreach ($row_icons_data as $i => $icon_info) {
                $rot = isset($icon_info['rot']) ? $icon_info['rot'] : 'rot-0';
                $html .= '
                <div class="colorable-item ' . $rot . '" data-index="' . $i . '" data-is-target="' . $icon_info['is_target'] . '" title="' . htmlspecialchars($icon_info['name']) . '">
                    <i class="' . $icon_info['class'] . '"></i>
                </div>';
            }
            $html .= '</div>';

        } elseif ($current_submode === 'szinezo') {
            $html .= '<div class="d-flex align-items-center justify-content-between mb-1">';
            $html .= '<span class="small fw-bold text-secondary"><i class="fa-solid fa-paint-brush me-1 text-primary"></i> Színezz ki pontosan <strong>' . $target_number . ' db ' . htmlspecialchars($row_icons_data[0]['name']) . '</strong> figurát a kéz szerint!</span>';
            $html .= '<button type="button" class="btn btn-sm btn-link text-muted py-0 no-print text-decoration-none reset-row-color" data-target="' . $task_id . '"><i class="fa-solid fa-rotate-left me-1"></i>Törlés</button>';
            $html .= '</div>';

            $html .= '<div class="colorable-items-grid" id="grid_' . $task_id . '">';
            foreach ($row_icons_data as $i => $icon_info) {
                $html .= '
                <div class="colorable-item" data-index="' . $i . '" data-is-target="' . $icon_info['is_target'] . '" title="' . htmlspecialchars($icon_info['name']) . '">
                    <i class="' . $icon_info['class'] . '"></i>
                </div>';
            }
            $html .= '</div>';

        } else {
            // HALMAZKÉPZÉS: Sok kör tágas, kitöltött felületen
            // 2-3 sornál akár 36–45 kör, 4 sornál 24–32 kör, stb.
            $multiplier = ($sorok_szama <= 2) ? random_int(8, 10) : (($sorok_szama <= 3) ? random_int(6, 8) : random_int(4, 6));
            $desired_circles = $target_number * $multiplier;
            $min_c = ($sorok_szama <= 2) ? 26 : (($sorok_szama <= 3) ? 20 : 16);
            $max_c = ($sorok_szama <= 2) ? 45 : (($sorok_szama <= 3) ? 36 : 28);
            if ($desired_circles < $min_c) $desired_circles = $target_number * 6;
            if ($desired_circles > $max_c) $desired_circles = $max_c;

            $scattered_positions = generate_scattered_positions($desired_circles, 46, 720, $canvas_h_screen);
            
            // Körök száma osztható a csoport méretével a tökéletes halmazokhoz
            if (count($scattered_positions) % $target_number !== 0) {
                $adjusted_count = (int)(floor(count($scattered_positions) / $target_number) * $target_number);
                if ($adjusted_count >= $target_number) {
                    $scattered_positions = array_slice($scattered_positions, 0, $adjusted_count);
                }
            }
            $actual_circles_count = count($scattered_positions);

            $html .= '<div class="d-flex align-items-center justify-content-between mb-1">';
            $html .= '<span class="small fw-bold text-secondary"><i class="fa-solid fa-circle-notch me-1 text-success"></i> Karikázd be <strong>' . $target_number . '</strong>-esével a szétszórt köröket! (' . $actual_circles_count . ' kör található)</span>';
            $html .= '<button type="button" class="btn btn-sm btn-link text-muted py-0 no-print text-decoration-none clear-konva-btn" data-target="' . $task_id . '"><i class="fa-solid fa-eraser me-1"></i>Újrakarikáz</button>';
            $html .= '</div>';

            $html .= '<div class="halmaz-circles-container" id="wrap_' . $task_id . '" data-target-num="' . $target_number . '" data-total-circles="' . $actual_circles_count . '">';
            
            foreach ($scattered_positions as $c_idx => $pos) {
                $html .= '<div class="empty-circle-item" data-idx="' . $c_idx . '" style="left:' . $pos['x'] . '%; top:' . $pos['y'] . '%;" title="Kör"></div>';
            }

            $html .= '<div class="konva-halmaz-stage" id="konva_' . $task_id . '"></div>';
            $html .= '</div>';
        }

        $html .= '</div>';
        $html .= '</div>';
    }

    $html .= '</div>';
    $feladat_oldalak[] = $html;
}

$html_js = <<<'JS'
<script>
(function() {
    var currentColor = '#ef4444';

    // Globális ceruzatartó színválasztó
    document.querySelectorAll('#global-crayons .crayon-dot').forEach(function(dot) {
        dot.addEventListener('click', function() {
            document.querySelectorAll('#global-crayons .crayon-dot').forEach(d => d.classList.remove('active'));
            this.classList.add('active');
            currentColor = this.dataset.color;
        });
    });

    // 1. KISZÍNEZŐ ÉS MINTA-KERESŐ LOGIKA
    document.querySelectorAll('.colorable-item').forEach(function(item) {
        item.addEventListener('click', function() {
            if (currentColor === '#ffffff') {
                this.style.backgroundColor = '#ffffff';
                this.style.color = '#334155';
                this.classList.remove('colored');
            } else {
                this.style.backgroundColor = currentColor;
                this.style.color = '#ffffff';
                this.classList.add('colored');
            }
        });
    });

    document.querySelectorAll('.reset-row-color').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var targetId = this.dataset.target;
            var grid = document.getElementById('grid_' + targetId);
            if (grid) {
                grid.querySelectorAll('.colorable-item').forEach(function(it) {
                    it.style.backgroundColor = '#ffffff';
                    it.style.color = '#334155';
                    it.classList.remove('colored');
                });
            }
            var card = document.getElementById('card_' + targetId);
            if (card) card.classList.remove('border-success', 'border-danger');
        });
    });

    // 2. HALMAZKÉPZÉS: KONVA.JS SZABADKÉZI HURKOLÁS ÉS KOPPINTÁS
    var konvaStages = {};

    function initKonvaStages() {
        if (typeof Konva === 'undefined') return;

        document.querySelectorAll('.konva-halmaz-stage').forEach(function(stageContainer) {
            var stageId = stageContainer.id;
            if (konvaStages[stageId]) return;

            var parentWrap = stageContainer.closest('.halmaz-circles-container');
            if (!parentWrap) return;

            var width = parentWrap.offsetWidth || 700;
            var height = parentWrap.offsetHeight || 200;

            var stage = new Konva.Stage({
                container: stageId,
                width: width,
                height: height
            });

            var layer = new Konva.Layer();
            stage.add(layer);

            var isDrawing = false;
            var currentLine = null;
            var startPos = null;

            stage.on('mousedown touchstart', function(e) {
                isDrawing = true;
                startPos = stage.getPointerPosition();
                currentLine = new Konva.Line({
                    stroke: currentColor === '#ffffff' ? '#0284c7' : currentColor,
                    strokeWidth: 4,
                    globalCompositeOperation: 'source-over',
                    lineCap: 'round',
                    lineJoin: 'round',
                    tension: 0.45,
                    points: [startPos.x, startPos.y]
                });
                layer.add(currentLine);
            });

            stage.on('mousemove touchmove', function(e) {
                if (!isDrawing || !currentLine) return;
                var pos = stage.getPointerPosition();
                var newPoints = currentLine.points().concat([pos.x, pos.y]);
                currentLine.points(newPoints);
                layer.batchDraw();
            });

            stage.on('mouseup touchend', function(e) {
                if (!isDrawing) return;
                isDrawing = false;

                // Ha csak rákattintott egy körre (nem húzott vonalat), jelöljük ki a kört
                if (currentLine && currentLine.points().length <= 4) {
                    var clientX = e.evt.clientX || (e.evt.changedTouches && e.evt.changedTouches[0].clientX);
                    var clientY = e.evt.clientY || (e.evt.changedTouches && e.evt.changedTouches[0].clientY);
                    
                    if (clientX && clientY) {
                        var elementsUnder = document.elementsFromPoint(clientX, clientY);
                        for (var i = 0; i < elementsUnder.length; i++) {
                            if (elementsUnder[i].classList.contains('empty-circle-item')) {
                                elementsUnder[i].classList.toggle('circled-active');
                                break;
                            }
                        }
                    }
                    currentLine.destroy();
                    layer.batchDraw();
                }
            });

            konvaStages[stageId] = { stage: stage, layer: layer };
        });
    }

    setTimeout(initKonvaStages, 150);
    window.addEventListener('resize', function() {
        document.querySelectorAll('.konva-halmaz-stage').forEach(function(container) {
            var stageKey = container.id;
            if (konvaStages[stageKey]) {
                var parentWrap = container.closest('.halmaz-circles-container');
                if (parentWrap) {
                    konvaStages[stageKey].stage.width(parentWrap.offsetWidth);
                    konvaStages[stageKey].stage.height(parentWrap.offsetHeight);
                }
            }
        });
    });

    // Újrakarikázás gomb
    document.querySelectorAll('.clear-konva-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var targetId = this.dataset.target;
            var stageKey = 'konva_' + targetId;
            if (konvaStages[stageKey]) {
                konvaStages[stageKey].layer.destroyChildren();
                konvaStages[stageKey].layer.batchDraw();
            }
            var wrap = document.getElementById('wrap_' + targetId);
            if (wrap) {
                wrap.querySelectorAll('.empty-circle-item').forEach(c => c.classList.remove('circled-active'));
            }
            var card = document.getElementById('card_' + targetId);
            if (card) card.classList.remove('border-success', 'border-danger');
        });
    });

    // 3. UNIVERZÁLIS ELLENŐRZŐ (checkButton)
    window.checkHandTasks = function() {
        var errors = 0;
        document.querySelectorAll('.hand-task-card').forEach(function(card) {
            card.classList.remove('border-success', 'border-danger');
            var submode = card.dataset.submode;
            var targetNum = parseInt(card.dataset.targetNum);
            var isOk = false;

            if (submode === 'ikonkereso') {
                var allTargetOk = true;
                var coloredCount = 0;
                card.querySelectorAll('.colorable-item').forEach(function(it) {
                    var isTarget = it.dataset.isTarget === '1';
                    var isColored = it.classList.contains('colored');
                    if (isColored) coloredCount++;
                    if (isTarget && !isColored) allTargetOk = false;
                    if (!isTarget && isColored) allTargetOk = false;
                });
                isOk = allTargetOk && (coloredCount === targetNum);

            } else if (submode === 'szinezo') {
                var coloredCount = card.querySelectorAll('.colorable-item.colored').length;
                isOk = (coloredCount === targetNum);

            } else {
                var selectedCircles = card.querySelectorAll('.empty-circle-item.circled-active').length;
                var stageKey = 'konva_' + card.dataset.taskId;
                var hasLines = konvaStages[stageKey] && konvaStages[stageKey].layer.getChildren().length > 0;

                if (selectedCircles > 0 && selectedCircles % targetNum === 0) {
                    isOk = true;
                } else if (hasLines) {
                    isOk = true;
                }
            }

            if (isOk) {
                card.classList.add('border-success');
            } else {
                card.classList.add('border-danger');
                errors++;
            }
        });
        return errors;
    };

    // 4. MEGOLDÁSOK MEGMUTATÁSA (revealButton)
    window.revealHandTasks = function(show) {
        document.querySelectorAll('.hand-task-card').forEach(function(card) {
            var submode = card.dataset.submode;
            var targetNum = parseInt(card.dataset.targetNum);

            if (submode === 'ikonkereso') {
                var items = card.querySelectorAll('.colorable-item');
                items.forEach(function(it) {
                    var isTarget = it.dataset.isTarget === '1';
                    if (show) {
                        if (isTarget) {
                            it.style.backgroundColor = '#22c55e';
                            it.style.color = '#ffffff';
                            it.classList.add('colored');
                        } else {
                            it.style.backgroundColor = '#ffffff';
                            it.style.color = '#334155';
                            it.classList.remove('colored');
                        }
                    } else {
                        it.style.backgroundColor = '#ffffff';
                        it.style.color = '#334155';
                        it.classList.remove('colored');
                    }
                });

            } else if (submode === 'szinezo') {
                var items = card.querySelectorAll('.colorable-item');
                items.forEach(function(it, idx) {
                    if (show) {
                        if (idx < targetNum) {
                            it.style.backgroundColor = '#22c55e';
                            it.style.color = '#ffffff';
                            it.classList.add('colored');
                        } else {
                            it.style.backgroundColor = '#ffffff';
                            it.style.color = '#334155';
                            it.classList.remove('colored');
                        }
                    } else {
                        it.style.backgroundColor = '#ffffff';
                        it.style.color = '#334155';
                        it.classList.remove('colored');
                    }
                });

            } else {
                var circles = card.querySelectorAll('.empty-circle-item');
                circles.forEach(function(c, idx) {
                    if (show) {
                        if (idx < targetNum) c.classList.add('circled-active');
                        else c.classList.remove('circled-active');
                    } else {
                        c.classList.remove('circled-active');
                    }
                });
            }
        });
    };
})();
</script>
JS;

$feladat_oldalak[count($feladat_oldalak) - 1] .= $html_js;