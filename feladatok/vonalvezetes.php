<?php
/*
 * Fájl: feladatok/vonalvezeto.php
 * Funkció: Óvodás kézügyesség fejlesztő grafomotoros vonalvezető feladatlap.
 * Hullámvonalak, csúcsos ferde vonalak, függőleges és sík bástyafokok,
 * valamint differenciált nehézségi kombinációk (kiscsoporttól iskola-előkészítőig).
 * Utolsó módosítás: 2026. szeptember 17. 17:20:00
 */

// --- BEMENETEK ---
$vonal_tipus = isset($_POST['vonal_tipus']) ? $_POST['vonal_tipus'] : 'vegyes';
if (!in_array($vonal_tipus, ['hullam', 'csucsos', 'bastya', 'vegyes'])) {
    $vonal_tipus = 'vegyes';
}

$egyedi_beallitasok_html = '
<div class="col-md-6 col-lg-3">
    <label for="vonal_tipus" class="form-label fw-bold text-secondary">Vonalvezetés típusa</label>
    <select class="form-select border-secondary-subtle" id="vonal_tipus" name="vonal_tipus">
        <option value="hullam"' . ($vonal_tipus === 'hullam' ? ' selected' : '') . '>Hullámvonalak (Lágy ívek)</option>
        <option value="csucsos"' . ($vonal_tipus === 'csucsos' ? ' selected' : '') . '>Csúcsos vonalak (Ferde cikk-cakk)</option>
        <option value="bastya"' . ($vonal_tipus === 'bastya' ? ' selected' : '') . '>Bástyavonalak (Függőleges és vízszintes)</option>
        <option value="vegyes"' . ($vonal_tipus === 'vegyes' ? ' selected' : '') . '>Vegyes (Minden forma kombinálva)</option>
    </select>
    <small class="d-block text-muted mt-1">
        <strong>Szintek:</strong> 
        Szuper könnyű = elnyújtott (kiscsoport) | 
        Szuper könnyű + Nehezített = elnyújtott vegyes | 
        Nehezített = 2× sűrűbb + derékszögű bástyák & ferdék (nagycsoport)
    </small>
</div>
';

// Egy A4-es lapon kényelmesen 6 sornyi rajzolt vonalpálya fér el
$sorok_szama = 6;

// Változatos, logikus start és cél emoji párok óvodásoknak
$icon_pairs = [
    ['🐰', '🥕'], ['🚗', '🏠'], ['🚀', '🪐'], ['🐝', '🌸'],
    ['🐸', '🪷'], ['🐱', '🥛'], ['🦋', '🌺'], ['🐿️', '🌰'],
    ['🐶', '🦴'], ['⛵', '🏝️'], ['🐵', '🍌'], ['🐻', '🍯'],
    ['🐥', '🌾'], ['🚂', '🚉'], ['🦁', '🥩'], ['🛸', '⭐']
];

/**
 * Generálja az SVG nyomvonal (d attribútum) útvonalát véletlenszerűsített,
 * változatos formákkal és ritmusokkal minden újrageneráláskor.
 */
function generate_trace_path($width, $height, $type, $is_hard, $is_super_easy) {
    $y_mid = $height / 2;
    $x_start = 35;
    $x_end_total = $width - 35;
    $usable_w = $x_end_total - $x_start;

    // Periódusok száma és amplitúdó véletlenszerű szórással
    if ($is_super_easy && !$is_hard) {
        // Szuperkönnyű: 3 vagy 4 nagy, kényelmes ív (kiscsoport)
        $periods = random_int(3, 4);
        $base_amp = random_int(16, 20);
    } elseif ($is_super_easy && $is_hard) {
        // Szuperkönnyű + Nehezített: 4 vagy 5 periódus, vegyes lágy hullám és ferde (középső csoport)
        $periods = random_int(4, 5);
        $base_amp = random_int(18, 22);
    } elseif (!$is_super_easy && $is_hard) {
        // Haladó nehezített: sűrű finommotorika, 10-12 periódus (nagycsoport / iskola-előkészítő)
        $periods = random_int(10, 12);
        $base_amp = random_int(24, 28);
    } else {
        // Normál: 5-7 periódus
        $periods = random_int(5, 7);
        $base_amp = random_int(20, 24);
    }

    $step = $usable_w / $periods;
    $d = "M $x_start $y_mid ";

    // Kezdő irány véletlenszerűsítése (felfelé vagy lefelé induljon az első szakasz)
    $cur_dir = (random_int(0, 1) === 0) ? -1 : 1;

    // Engedélyezett szakaszformák gyűjteménye a típus és nehézség szerint
    $available_types = [];
    if ($is_hard && !$is_super_easy) {
        // Nehezített: mind a 4 forma (hullám, bástya, csúcsos, lépcsős) előfordulhat
        $available_types = ['hullam', 'bastya', 'csucsos', 'lepcsos'];
    } elseif ($is_super_easy && $is_hard) {
        $available_types = ['hullam', 'csucsos'];
    } elseif ($type === 'vegyes') {
        $available_types = ['hullam', 'csucsos', 'bastya'];
    } else {
        $available_types = [$type];
    }

    $prev_type = '';

    for ($i = 0; $i < $periods; $i++) {
        $x_s = $x_start + $i * $step;
        $x_e = $x_start + ($i + 1) * $step;

        // Formaválasztás véletlenszerűen úgy, hogy változatos legyen a vonalvezetés
        if (count($available_types) > 1) {
            $candidates = array_values(array_filter($available_types, function($t) use ($prev_type) {
                return $t !== $prev_type;
            }));
            $seg_type = !empty($candidates) ? $candidates[array_rand($candidates)] : $available_types[array_rand($available_types)];
        } else {
            $seg_type = $available_types[0];
        }
        $prev_type = $seg_type;

        // Enyhe organikus amplitúdó variáció (±15%) szakaszról szakaszra a természetes kézmozgáshoz
        $amp_factor = random_int(85, 115) / 100.0;
        $amp = $base_amp * $amp_factor;

        // Váltakozó irány (+1 vagy -1)
        $dir = $cur_dir;
        $cur_dir = -$cur_dir;

        if ($seg_type === 'hullam') {
            // Lágy Bezier hullám organikus kontrollpontokkal
            $c1_ratio = random_int(24, 32) / 100.0;
            $c2_ratio = random_int(68, 76) / 100.0;
            $x1 = round($x_s + ($step * $c1_ratio), 1);
            $x2 = round($x_s + ($step * $c2_ratio), 1);
            $y_ctrl = round($y_mid + ($dir * $amp * 1.35), 1);
            $d .= "C $x1 $y_ctrl, $x2 $y_ctrl, " . round($x_e, 1) . " $y_mid ";
        } elseif ($seg_type === 'csucsos') {
            // Ferde vonal (hegy/völgy) enyhe aszimmetriával
            $peak_ratio = random_int(46, 54) / 100.0;
            $x_peak = round($x_s + ($step * $peak_ratio), 1);
            $y_peak = round($y_mid + ($dir * $amp), 1);
            $d .= "L $x_peak $y_peak L " . round($x_e, 1) . " $y_mid ";
        } elseif ($seg_type === 'bastya') {
            // Függőleges és sík vízszintes bástyafok
            $w1_ratio = random_int(18, 25) / 100.0;
            $w2_ratio = random_int(75, 82) / 100.0;
            $x_w1 = round($x_s + ($step * $w1_ratio), 1);
            $x_w2 = round($x_s + ($step * $w2_ratio), 1);
            $y_wall = round($y_mid + ($dir * $amp), 1);
            $d .= "L $x_w1 $y_mid L $x_w1 $y_wall L $x_w2 $y_wall L $x_w2 $y_mid L " . round($x_e, 1) . " $y_mid ";
        } elseif ($seg_type === 'lepcsos') {
            // Kétlépcsős ortogonális szintemelkedés
            $x_m1 = round($x_s + ($step * 0.33), 1);
            $x_m2 = round($x_s + ($step * 0.66), 1);
            $y_s1 = round($y_mid + ($dir * $amp * 0.55), 1);
            $y_s2 = round($y_mid + ($dir * $amp), 1);
            $d .= "L $x_m1 $y_mid L $x_m1 $y_s1 L $x_m2 $y_s1 L $x_m2 $y_s2 L " . round($x_e, 1) . " $y_mid ";
        }
    }

    return [$d, $periods];
}

for ($p = 0; $p < $oldalak_szama; $p++) {

    $html = '';

    if ($p === 0) {
        $html .= '<style>
        .trace-container {
            max-width: 900px;
            margin: 0 auto;
        }
        .trace-card {
            background: #fff;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 8px 16px;
            margin-bottom: 14px;
            position: relative;
            box-shadow: 0 3px 8px rgba(0,0,0,0.03);
            transition: border-color 0.2s;
        }
        .trace-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.95rem;
            color: #6c757d;
            margin-bottom: 4px;
        }
        .trace-badge {
            font-size: 0.75rem;
            padding: 2px 8px;
            border-radius: 6px;
            background: #e9ecef;
            color: #495057;
            font-weight: bold;
        }
        .trace-svg-wrap {
            position: relative;
            width: 100%;
            height: 90px;
        }
        .trace-svg {
            width: 100%;
            height: 100%;
            background: #fafbfc;
            border-radius: 8px;
            border: 1px dashed #dee2e6;
            display: block;
        }
        .trace-path-bg {
            fill: none;
            stroke: #adb5bd;
            stroke-width: 3.5;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-dasharray: 6, 7;
        }
        .trace-canvas {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            cursor: crosshair;
            touch-action: none;
            border-radius: 8px;
        }
        .trace-icon {
            font-size: 26px;
            user-select: none;
            line-height: 1;
        }

        [data-bs-theme="dark"] .trace-card { background: #161625; border-color: #2d2d4a; }
        [data-bs-theme="dark"] .trace-svg { background: #1d1d30; border-color: #495057; }
        [data-bs-theme="dark"] .trace-path-bg { stroke: #6c757d; }
        [data-bs-theme="dark"] .trace-badge { background: #2d2d4a; color: #adb5bd; }

        @media print {
            @page { size: A4 portrait; margin: 1.2cm; }
            .no-print { display: none !important; }
            .trace-container { max-width: 100% !important; }
            .trace-card {
                border: 1px solid #000 !important;
                box-shadow: none !important;
                page-break-inside: avoid;
                break-inside: avoid;
                margin-bottom: 12px !important;
                padding: 6px 12px !important;
            }
            .trace-svg-wrap {
                height: 80px !important;
            }
            .trace-svg {
                background: transparent !important;
                border: none !important;
            }
            .trace-path-bg {
                stroke: #000 !important;
                stroke-width: 3 !important;
                stroke-dasharray: 5, 6 !important;
            }
            .trace-canvas { display: none !important; }
        }
        </style>';
    }

    $html .= '<div class="trace-container">';

    // Start-cél párok véletlenszerű keverése minden oldalon
    $shuffled_pairs = $icon_pairs;
    shuffle($shuffled_pairs);

    for ($s = 0; $s < $sorok_szama; $s++) {
        $pair    = $shuffled_pairs[$s % count($shuffled_pairs)];
        $start_i = $pair[0];
        $goal_i  = $pair[1];
        $svg_id  = 'trace_' . $p . '_' . $s;

        list($path_d, $period_count) = generate_trace_path(700, 85, $vonal_tipus, $nehezebb, $szuper_konnyu);

        // Címke a sor típusáról a generált periódusokkal
        $sor_info = '';
        if ($nehezebb && !$szuper_konnyu) {
            $sor_info = 'Bástyák, ferdék & hullámok (' . $period_count . ' váltás)';
        } elseif ($szuper_konnyu && $nehezebb) {
            $sor_info = 'Elnyújtott vegyes vonal (' . $period_count . ' ív)';
        } elseif ($szuper_konnyu) {
            $sor_info = 'Tágas hullám (' . $period_count . ' ív)';
        } else {
            $sor_info = ($vonal_tipus === 'bastya') ? 'Bástyavonal' : (($vonal_tipus === 'csucsos') ? 'Csúcsos cikk-cakk' : (($vonal_tipus === 'hullam') ? 'Hullámvonal' : 'Vegyes mintázat (' . $period_count . ' ív)'));
        }

        $html .= '<div class="trace-card">';
        $html .= '<div class="trace-header">';
        $html .= '<span class="fw-bold text-primary"><span class="trace-icon me-2">' . $start_i . '</span> Vezesd el a célba!</span>';
        $html .= '<span class="trace-badge no-print me-auto ms-3">' . $sor_info . '</span>';
        $html .= '<span class="trace-icon">' . $goal_i . '</span>';
        $html .= '</div>';

        $html .= '<div class="trace-svg-wrap">';
        $html .= '<svg class="trace-svg" viewBox="0 0 700 85" preserveAspectRatio="none">';
        $html .= '<path d="' . $path_d . '" class="trace-path-bg"/>';
        $html .= '</svg>';
        
        // Képernyőn húzáshoz interaktív canvas réteg
        $html .= '<canvas class="trace-canvas" id="cv_' . $svg_id . '"></canvas>';
        $html .= '</div>';

        // Törlés / Újrarajzolás gomb
        $html .= '<div class="text-end mt-1 no-print">';
        $html .= '<button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none py-0 trace-clear-btn" data-target="cv_' . $svg_id . '">';
        $html .= '<i class="fas fa-eraser me-1"></i>Újrarajzol';
        $html .= '</button>';
        $html .= '</div>';

        $html .= '</div>'; // trace-card vége
    }

    $html .= '</div>'; // trace-container vége
    $feladat_oldalak[] = $html;
}

// Kliens oldali Canvas rajzoló motor
$html_js = <<<'JS'
<script>
(function(){
    function setupCanvas(canvas) {
        var ctx = canvas.getContext('2d');
        var drawing = false;

        function resize() {
            var rect = canvas.getBoundingClientRect();
            if (rect.width === 0 || rect.height === 0) return;
            // Mentjük az eddig rajzolt tartalmat átméretezés előtt
            var tempCanvas = document.createElement('canvas');
            tempCanvas.width = canvas.width;
            tempCanvas.height = canvas.height;
            var tempCtx = tempCanvas.getContext('2d');
            if (canvas.width > 0 && canvas.height > 0) {
                tempCtx.drawImage(canvas, 0, 0);
            }

            canvas.width = rect.width;
            canvas.height = rect.height;

            if (tempCanvas.width > 0 && tempCanvas.height > 0) {
                ctx.drawImage(tempCanvas, 0, 0, canvas.width, canvas.height);
            }

            ctx.lineWidth = 4;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0d6efd';
        }

        window.addEventListener('resize', resize);
        setTimeout(resize, 60);

        function start(e) {
            drawing = true;
            ctx.lineWidth = 4;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0d6efd';
            ctx.beginPath();
            var pos = getPos(e);
            ctx.moveTo(pos.x, pos.y);
        }

        function move(e) {
            if (!drawing) return;
            var pos = getPos(e);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
        }

        function stop() {
            drawing = false;
        }

        function getPos(e) {
            var rect = canvas.getBoundingClientRect();
            var clientX = e.touches ? e.touches[0].clientX : e.clientX;
            var clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return {
                x: clientX - rect.left,
                y: clientY - rect.top
            };
        }

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        window.addEventListener('mouseup', stop);

        canvas.addEventListener('touchstart', function(e){ e.preventDefault(); start(e); }, {passive:false});
        canvas.addEventListener('touchmove', function(e){ e.preventDefault(); move(e); }, {passive:false});
        window.addEventListener('touchend', stop);

        return {
            clear: function() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
            }
        };
    }

    var canvases = {};
    document.querySelectorAll('.trace-canvas').forEach(function(cv){
        canvases[cv.id] = setupCanvas(cv);
    });

    document.querySelectorAll('.trace-clear-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var targetId = this.dataset.target;
            if (canvases[targetId]) {
                canvases[targetId].clear();
            }
        });
    });
})();
</script>
JS;

$feladat_oldalak[count($feladat_oldalak) - 1] .= $html_js;