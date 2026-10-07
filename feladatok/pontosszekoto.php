<?php
/*
 * Fájl: feladatok/pontosszekoto.php
 * Funkció: Óvodás pontösszekötő feladatok (minta másolás 1cm-es ponttávolsággal).
 * Utolsó módosítás: 2026. szeptember 17. 17:35:00
 */

// Bemenet: Pontrács mérete (3x3 - 8x8)
$pont_szam = 4;
if (isset($_POST['pont_szam']) && (int)$_POST['pont_szam'] >= 3 && (int)$_POST['pont_szam'] <= 8) {
    $pont_szam = (int)$_POST['pont_szam'];
}

// Bemenet: Sorok száma egy oldalon (3x3 esetén 6 vagy akár 7 sor is elfér A4-en)
$default_sorok = ($pont_szam === 3) ? 6 : (($pont_szam >= 5) ? 4 : 5);
$sorok_szama = $default_sorok;
if (isset($_POST['sorok_szama']) && in_array((int)$_POST['sorok_szama'], [4, 5, 6, 7])) {
    $sorok_szama = (int)$_POST['sorok_szama'];
}

// Bemenet: Oszlopok száma (1 feladat / sor vagy 2 feladat / sor)
$oszlopok_szama = ($pont_szam >= 5) ? 1 : 2;
if (isset($_POST['oszlopok_szama']) && in_array((int)$_POST['oszlopok_szama'], [1, 2])) {
    $oszlopok_szama = (int)$_POST['oszlopok_szama'];
}

// HTML beállítások űrlap elemei
$egyedi_beallitasok_html = '
<div class="col-md-6 col-lg-3">
    <label for="pont_szam" class="form-label fw-bold text-secondary">Rács mérete</label>
    <select class="form-select border-secondary-subtle" id="pont_szam" name="pont_szam">';
for ($i = 3; $i <= 8; $i++) {
    $selected = ($pont_szam == $i) ? 'selected' : '';
    $desc = ($i === 3 ? 'Kezdő' : ($i === 4 ? 'Könnyű' : ($i <= 6 ? 'Közepes' : 'Haladó')));
    $egyedi_beallitasok_html .= "<option value=\"$i\" $selected>$i × $i pontos rács ($desc)</option>";
}
$egyedi_beallitasok_html .= '
    </select>
    <small class="d-block text-muted mt-1">Ponttávolság: pontosan 1 cm</small>
</div>
<div class="col-md-6 col-lg-2">
    <label for="sorok_szama" class="form-label fw-bold text-secondary">Sorok száma</label>
    <select class="form-select border-secondary-subtle" id="sorok_szama" name="sorok_szama">
        <option value="4"' . ($sorok_szama == 4 ? ' selected' : '') . '>4 sor / oldal</option>
        <option value="5"' . ($sorok_szama == 5 ? ' selected' : '') . '>5 sor / oldal</option>
        <option value="6"' . ($sorok_szama == 6 ? ' selected' : '') . '>6 sor / oldal' . ($pont_szam === 3 ? ' (3×3 ajánlott)' : '') . '</option>
        <option value="7"' . ($sorok_szama == 7 ? ' selected' : '') . '>7 sor / oldal (3×3 kompakt)</option>
    </select>
    <small class="d-block text-muted mt-1">3×3-nál 6–7 sor is elfér!</small>
</div>
<div class="col-md-6 col-lg-3">
    <label for="oszlopok_szama" class="form-label fw-bold text-secondary">Elrendezés</label>
    <select class="form-select border-secondary-subtle" id="oszlopok_szama" name="oszlopok_szama">
        <option value="1"' . ($oszlopok_szama == 1 ? ' selected' : '') . '>1 feladat / sor (Tágas)</option>
        <option value="2"' . ($oszlopok_szama == 2 ? ' selected' : '') . '>2 feladat / sor (2 oszlop)</option>
    </select>
    <small class="d-block text-muted mt-1">5×5-től 1 oszlop javasolt</small>
</div>
';

function generate_dot_pattern_lines($N) {
    $lines = [];
    $num_steps = max(3, min($N * 2, (int)floor($N * 1.5) + 1));
    
    $cx = random_int(0, $N - 1);
    $cy = random_int(0, $N - 1);
    
    $visited_edges = [];
    $visited_nodes = ["$cx,$cy" => true];
    
    for ($step = 0; $step < $num_steps; $step++) {
        $dirs = [
            [1, 0], [-1, 0], [0, 1], [0, -1],
            [1, 1], [1, -1], [-1, 1], [-1, -1]
        ];
        shuffle($dirs);
        
        $found = false;
        foreach ($dirs as $d) {
            $nx = $cx + $d[0];
            $ny = $cy + $d[1];
            if ($nx >= 0 && $nx < $N && $ny >= 0 && $ny < $N) {
                $edge = min("$cx,$cy-$nx,$ny", "$nx,$ny-$cx,$cy");
                if (!isset($visited_edges[$edge])) {
                    $visited_edges[$edge] = true;
                    $lines[] = ['x1' => $cx, 'y1' => $cy, 'x2' => $nx, 'y2' => $ny];
                    $cx = $nx;
                    $cy = $ny;
                    $visited_nodes["$cx,$cy"] = true;
                    $found = true;
                    break;
                }
            }
        }
        
        if (!$found) {
            $nodes = array_keys($visited_nodes);
            shuffle($nodes);
            foreach ($nodes as $n_str) {
                list($tx, $ty) = explode(',', $n_str);
                $tx = (int)$tx; $ty = (int)$ty;
                foreach ($dirs as $d) {
                    $nx = $tx + $d[0];
                    $ny = $ty + $d[1];
                    if ($nx >= 0 && $nx < $N && $ny >= 0 && $ny < $N) {
                        $edge = min("$tx,$ty-$nx,$ny", "$nx,$ny-$tx,$ty");
                        if (!isset($visited_edges[$edge])) {
                            $visited_edges[$edge] = true;
                            $lines[] = ['x1' => $tx, 'y1' => $ty, 'x2' => $nx, 'y2' => $ny];
                            $cx = $nx;
                            $cy = $ny;
                            $visited_nodes["$cx,$cy"] = true;
                            $found = true;
                            break 2;
                        }
                    }
                }
            }
        }
    }
    
    // Biztonsági minimum minta ha ritka esetben elakadna
    if (count($lines) < 2) {
        $lines = [
            ['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 1],
            ['x1' => 1, 'y1' => 1, 'x2' => 0, 'y2' => 1]
        ];
    }
    
    return $lines;
}

// Feladatok száma az oldalon a választott sor- és oszlopszám szorzata
$feladatok_per_oldal = $sorok_szama * $oszlopok_szama;
$col_class = ($oszlopok_szama === 2) ? 'col-12 col-md-6' : 'col-12 col-lg-9';

// 1 cm távolság CSS/SVG pixelben (96 DPI-nél 1 inch = 2.54 cm = 96 px => 1 cm = 37.8 ≈ 38 px)
// A belső margót (padding) 18px-ről 12px-re optimalizáljuk a függőleges magasság csökkentésére
$spacing = 38;
$padding = 12;
$svg_dimension = ($pont_szam - 1) * $spacing + (2 * $padding);

for ($p = 0; $p < $oldalak_szama; $p++) {
    $html = '';

    if ($p === 0) {
        $html .= '<style>
        .ovoda-row {
            display: flex;
            align-items: center;
            justify-content: space-around;
            page-break-inside: avoid;
            background: #fff;
            border-radius: 12px;
        }
        .ovoda-svg-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            flex: 1;
        }
        .dot-task-svg {
            display: block;
            margin: 0 auto;
            touch-action: none;
        }
        .dot-grid circle {
            fill: #495057;
            transition: transform 0.2s, fill 0.2s;
        }
        .copy-dot-node {
            cursor: pointer;
        }
        .copy-dot-node:hover {
            fill: #0d6efd;
            transform-origin: center;
        }
        .copy-dot-node.selected-dot {
            fill: #ffc107 !important;
            stroke: #ff9800;
            stroke-width: 3;
        }
        .user-drawn-line {
            stroke: #0d6efd;
            stroke-width: 3.5;
            stroke-linecap: round;
            stroke-linejoin: round;
            cursor: pointer;
        }
        .user-drawn-line:hover {
            stroke: #dc3545;
        }
        .user-sol-line {
            stroke: #198754;
            stroke-width: 3.5;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-dasharray: 4,4;
        }
        [data-bs-theme="dark"] .ovoda-row {
            background: #161625;
            border-color: #2d2d4a !important;
        }
        [data-bs-theme="dark"] .dot-grid circle {
            fill: #adb5bd;
        }

        /* --- NYOMTATÁSI NÉZET: 4, 5, 6 VAGY 7 SOR BIZTOSÍTÁSA EGY A4 OLDALON --- */
        @media print {
            @page {
                size: A4 portrait;
                margin: ' . ($sorok_szama >= 6 ? '0.6cm 0.8cm' : '0.8cm 1cm') . ' !important;
            }
            .worksheet {
                min-height: auto !important;
                height: auto !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .worksheet > h3 {
                font-size: ' . ($sorok_szama >= 6 ? '1rem' : '1.15rem') . ' !important;
                margin: ' . ($sorok_szama >= 6 ? '0 0 3px 0' : '0 0 6px 0') . ' !important;
                padding: 0 !important;
            }
            .dot-task-grid {
                display: grid !important;
                row-gap: ' . ($sorok_szama >= 7 ? '3px' : ($sorok_szama === 6 ? '4px' : ($sorok_szama === 5 ? '5px' : '9px'))) . ' !important;
                column-gap: 12px !important;
                width: 100% !important;
                margin: 0 auto !important;
                padding: 0 !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .dot-task-grid.grid-cols-1 {
                grid-template-columns: 1fr !important;
                max-width: 650px !important;
            }
            .dot-task-grid.grid-cols-2 {
                grid-template-columns: 1fr 1fr !important;
                max-width: 100% !important;
            }
            .dot-task-col {
                width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .ovoda-row.dot-task-wrap {
                border: 1.5px solid #000 !important;
                border-radius: 8px !important;
                box-shadow: none !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                margin: 0 !important;
                padding: ' . ($sorok_szama >= 7 ? '1px 6px' : ($sorok_szama === 6 ? '2px 8px' : ($sorok_szama === 5 ? '2px 8px' : '4px 10px'))) . ' !important;
                background: transparent !important;
            }
            .ovoda-svg-container {
                padding: 0 4px !important;
            }
            .dot-task-label {
                font-size: ' . ($sorok_szama >= 6 ? '0.68rem' : '0.72rem') . ' !important;
                margin-bottom: ' . ($sorok_szama >= 6 ? '1px' : '2px') . ' !important;
                color: #000 !important;
            }
            .dot-task-label i {
                display: none !important;
            }
            .dot-task-svg {
                width: ' . $svg_dimension . 'px !important;
                height: ' . $svg_dimension . 'px !important;
            }
            .dot-grid circle {
                fill: #000 !important;
            }
            .pattern-line-seg {
                stroke: #000 !important;
                stroke-width: 3.5px !important;
            }
            .no-print {
                display: none !important;
            }
        }
        </style>';
    }

    $html .= '<div class="row g-2 g-md-3 dot-task-grid grid-cols-' . $oszlopok_szama . ' justify-content-center">';
    
    $oldal_feladatai = [];
    while (count($oldal_feladatai) < $feladatok_per_oldal) {
        $lines = generate_dot_pattern_lines($pont_szam);
        $oldal_feladatai[] = [
            'N' => $pont_szam,
            'lines' => $lines
        ];
    }

    foreach ($oldal_feladatai as $t_idx => $f) {
        $N = $f['N'];
        $lines = $f['lines'];
        $task_id = 'dot_' . $p . '_' . $t_idx;
        
        // Minta SVG (Bal oldali)
        $svg_pattern = '<svg class="dot-task-svg" width="'.$svg_dimension.'" height="'.$svg_dimension.'" viewBox="0 0 '.$svg_dimension.' '.$svg_dimension.'" xmlns="http://www.w3.org/2000/svg">';
        
        // Pontok
        $svg_pattern .= '<g class="dot-grid">';
        for ($y = 0; $y < $N; $y++) {
            for ($x = 0; $x < $N; $x++) {
                $cx = $padding + $x * $spacing;
                $cy = $padding + $y * $spacing;
                $svg_pattern .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="4.5"/>';
            }
        }
        $svg_pattern .= '</g>';

        // Összekötött vonalak kirajzolása
        $svg_pattern .= '<g class="pattern-lines">';
        foreach ($lines as $line) {
            $x1 = $padding + $line['x1'] * $spacing;
            $y1 = $padding + $line['y1'] * $spacing;
            $x2 = $padding + $line['x2'] * $spacing;
            $y2 = $padding + $line['y2'] * $spacing;
            $svg_pattern .= '<line x1="'.$x1.'" y1="'.$y1.'" x2="'.$x2.'" y2="'.$y2.'" stroke="#0d6efd" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" class="pattern-line-seg"/>';
        }
        $svg_pattern .= '</g></svg>';

        // Másolat SVG (Jobb oldali - interaktív pontokkal)
        $svg_empty = '<svg class="dot-task-svg copy-interactive-svg" id="svg_'.$task_id.'" width="'.$svg_dimension.'" height="'.$svg_dimension.'" viewBox="0 0 '.$svg_dimension.' '.$svg_dimension.'" xmlns="http://www.w3.org/2000/svg" data-task-id="'.$task_id.'">';
        
        // Megoldás réteg
        $svg_empty .= '<g class="copy-sol-layer" id="sol_'.$task_id.'" style="display:none;">';
        foreach ($lines as $line) {
            $x1 = $padding + $line['x1'] * $spacing;
            $y1 = $padding + $line['y1'] * $spacing;
            $x2 = $padding + $line['x2'] * $spacing;
            $y2 = $padding + $line['y2'] * $spacing;
            $svg_empty .= '<line x1="'.$x1.'" y1="'.$y1.'" x2="'.$x2.'" y2="'.$y2.'" class="user-sol-line"/>';
        }
        $svg_empty .= '</g>';

        // Felhasználó által húzott vonalak rétege
        $svg_empty .= '<g class="copy-user-layer" id="user_'.$task_id.'"></g>';

        // Pontok
        $svg_empty .= '<g class="dot-grid copy-dots">';
        for ($y = 0; $y < $N; $y++) {
            for ($x = 0; $x < $N; $x++) {
                $cx = $padding + $x * $spacing;
                $cy = $padding + $y * $spacing;
                $svg_empty .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="5" class="copy-dot-node" data-x="'.$x.'" data-y="'.$y.'" data-cx="'.$cx.'" data-cy="'.$cy.'"/>';
            }
        }
        $svg_empty .= '</g></svg>';

        $lines_json = htmlspecialchars(json_encode($lines), ENT_QUOTES, 'UTF-8');

        // Kártya HTML
        $html .= '
        <div class="' . $col_class . ' dot-task-col">
            <div class="border border-2 rounded-3 shadow-sm ovoda-row dot-task-wrap" id="wrap_' . $task_id . '" data-target-lines=\'' . $lines_json . '\' data-task-id="' . $task_id . '">
                <div class="ovoda-svg-container border-end border-2 pe-2 pe-md-3">
                    <span class="d-block text-center text-muted small fw-bold mb-1 dot-task-label"><i class="fas fa-eye me-1 text-primary"></i> Minta</span>
                    ' . $svg_pattern . '
                </div>
                <div class="ovoda-svg-container ps-2 ps-md-3">
                    <span class="d-block text-center text-muted small fw-bold mb-1 dot-task-label"><i class="fas fa-pencil-alt me-1 text-success"></i> Másolatod</span>
                    ' . $svg_empty . '
                    <div class="no-print mt-1 text-center">
                        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none py-0 dot-clear-btn" data-target="' . $task_id . '">
                            <i class="fas fa-eraser me-1"></i>Újrarajzol
                        </button>
                    </div>
                </div>
            </div>
        </div>';
    }

    $html .= '</div>';
    $feladat_oldalak[] = $html;
}

$html_js = <<<'JS'
<script>
(function(){
    var selectedDots = {};
    var userLines = {};

    document.querySelectorAll('.copy-interactive-svg').forEach(function(svg) {
        var taskId = svg.dataset.taskId;
        userLines[taskId] = [];

        var dots = svg.querySelectorAll('.copy-dot-node');
        dots.forEach(function(dot) {
            dot.addEventListener('click', function(e) {
                e.stopPropagation();
                var currentTask = taskId;
                var x = parseInt(this.dataset.x);
                var y = parseInt(this.dataset.y);
                var cx = parseFloat(this.dataset.cx);
                var cy = parseFloat(this.dataset.cy);

                if (!selectedDots[currentTask]) {
                    // Első pont kijelölése
                    selectedDots[currentTask] = { x: x, y: y, cx: cx, cy: cy, el: this };
                    this.classList.add('selected-dot');
                } else {
                    var prev = selectedDots[currentTask];
                    if (prev.x === x && prev.y === y) {
                        // Ugyanarra a pontra kattintott -> kijelölés megszüntetése
                        prev.el.classList.remove('selected-dot');
                        selectedDots[currentTask] = null;
                        return;
                    }

                    // Vonal létrehozása a két pont között
                    var edgeKey = Math.min(prev.x, x) + ',' + Math.min(prev.y, y) + '-' + Math.max(prev.x, x) + ',' + Math.max(prev.y, y);
                    
                    // Ellenőrizzük, hogy létezik-e már ez a vonal
                    var exists = userLines[currentTask].some(function(l){ return l.key === edgeKey; });
                    if (!exists) {
                        userLines[currentTask].push({
                            x1: prev.x, y1: prev.y, x2: x, y2: y, key: edgeKey
                        });

                        var lineEl = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                        lineEl.setAttribute('x1', prev.cx);
                        lineEl.setAttribute('y1', prev.cy);
                        lineEl.setAttribute('x2', cx);
                        lineEl.setAttribute('y2', cy);
                        lineEl.setAttribute('class', 'user-drawn-line');
                        lineEl.dataset.key = edgeKey;
                        
                        // Kattintásra vonal törlése
                        lineEl.addEventListener('click', function(le){
                            le.stopPropagation();
                            var k = this.dataset.key;
                            userLines[currentTask] = userLines[currentTask].filter(function(ul){ return ul.key !== k; });
                            this.remove();
                        });

                        document.getElementById('user_' + currentTask).appendChild(lineEl);
                    }

                    // A második pont marad kijelölve a folyamatos formavonal rajzoláshoz
                    prev.el.classList.remove('selected-dot');
                    this.classList.add('selected-dot');
                    selectedDots[currentTask] = { x: x, y: y, cx: cx, cy: cy, el: this };
                }
            });
        });
    });

    // Újrarajzol gombok kezelése
    document.querySelectorAll('.dot-clear-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var taskId = this.dataset.target;
            userLines[taskId] = [];
            var userLayer = document.getElementById('user_' + taskId);
            if (userLayer) userLayer.innerHTML = '';
            if (selectedDots[taskId] && selectedDots[taskId].el) {
                selectedDots[taskId].el.classList.remove('selected-dot');
            }
            selectedDots[taskId] = null;
            var wrap = document.getElementById('wrap_' + taskId);
            if (wrap) wrap.classList.remove('border-danger', 'border-success');
        });
    });

    // Univerzális Megoldások gomb integráció
    window.revealDotTasks = function(show) {
        document.querySelectorAll('.copy-sol-layer').forEach(function(layer){
            layer.style.display = show ? 'block' : 'none';
        });
    };

    // Univerzális Ellenőrzés gomb integráció
    window.checkDotTasks = function() {
        var errors = 0;
        document.querySelectorAll('.dot-task-wrap').forEach(function(wrap){
            wrap.classList.remove('border-danger', 'border-success');
            var taskId = wrap.dataset.taskId;
            var targetLines = JSON.parse(wrap.dataset.targetLines);
            var drawn = userLines[taskId] || [];

            var targetEdges = targetLines.map(function(l){
                return Math.min(l.x1, l.x2) + ',' + Math.min(l.y1, l.y2) + '-' + Math.max(l.x1, l.x2) + ',' + Math.max(l.y1, l.y2);
            });

            var drawnEdges = drawn.map(function(l){ return l.key; });

            var isOk = (targetEdges.length === drawnEdges.length);
            if (isOk) {
                targetEdges.forEach(function(te){
                    if (drawnEdges.indexOf(te) === -1) isOk = false;
                });
            }

            if (isOk && targetEdges.length > 0) {
                wrap.classList.add('border-success');
            } else {
                wrap.classList.add('border-danger');
                errors++;
            }
        });
        return errors;
    };
})();
</script>
JS;

$feladat_oldalak[count($feladat_oldalak) - 1] .= $html_js;