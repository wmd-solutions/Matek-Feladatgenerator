<?php
/*
 * Fájl: partials/dashboard.php
 * Funkció: Videojáték-stílusú küldetésválasztó kezdőképernyő kategóriákba rendezve.
 * Utolsó módosítás: 2026. szeptember 17. 16:55:00
 */

// Miniatűr HTML előnézet generátor a kártyákhoz
function render_mini_preview($type) {
    $preview = '';
    switch($type) {
        case 'osszeadas': 
            $preview = '<div class="mini-preview"><span class="text-info">12</span> + <span class="text-info">34</span> + <div class="mini-box"></div> = <span class="text-success">68</span></div>'; 
            break;
        case 'osztas': 
            $preview = '<div class="mini-preview"><span class="text-info">45</span> : <span class="text-info">7</span> = <div class="mini-box"></div> m. <div class="mini-box"></div></div>'; 
            break;
        case 'szorzas': 
            $preview = '<div class="mini-preview"><span class="text-info">8</span> &middot; <div class="mini-box"></div> = <span class="text-success">56</span></div>'; 
            break;
        case 'kerekites': 
            $preview = '<div class="mini-preview"><div class="mini-box" style="width:45px"></div> &approx; <span class="text-warning">73</span> &approx; <div class="mini-box" style="width:45px"></div></div>'; 
            break;
        case 'szamszomszed': 
            $preview = '<div class="mini-preview"><div class="mini-box" style="width:40px"></div> &lt; <span class="text-warning">156</span> &lt; <div class="mini-box" style="width:40px"></div></div>'; 
            break;
        case 'mertekegyseg': 
            $preview = '<div class="mini-preview"><span class="text-info">4m</span> + <span class="text-info">30cm</span> = <div class="mini-box" style="width:45px"></div> <span class="text-success">cm</span></div>'; 
            break;
        case 'alapmuveletek': 
            $preview = '<div class="mini-preview"><span class="text-info">5</span> &middot; ( <div class="mini-box"></div> - <span class="text-info">2</span> ) = <span class="text-success">15</span></div>'; 
            break;
        case 'keresztrejtveny':
            $preview = '
            <div class="mini-preview cw-preview" style="font-size:1.2rem;">
                <div class="d-flex align-items-center justify-content-center gap-1 mb-1">
                    <div class="mini-box text-info d-flex align-items-center justify-content-center" style="width:25px;height:25px">8</div>
                    <div>&middot;</div>
                    <div class="mini-box text-info d-flex align-items-center justify-content-center" style="width:25px;height:25px">4</div>
                    <div>=</div>
                    <div class="mini-box text-success d-flex align-items-center justify-content-center" style="width:25px;height:25px">32</div>
                </div>
            </div>';
            break;
        case 'ora':
            $preview = '
            <div class="mini-preview" style="font-size:1rem;">
                <svg viewBox="0 0 80 80" width="70" height="70" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="40" cy="40" r="36" fill="var(--card-grad-1, #fff)" stroke="var(--card-border, #333)" stroke-width="1.5"/>
                    <line x1="40" y1="40" x2="54" y2="25" stroke="#333" stroke-width="3" stroke-linecap="round"/>
                    <line x1="40" y1="40" x2="52" y2="52" stroke="#333" stroke-width="1.5" stroke-linecap="round"/>
                    <circle cx="40" cy="40" r="2.5" fill="#333"/>
                </svg>
            </div>';
            break;
        case 'blokkprogram':
            $preview = '
            <div class="mini-preview" style="font-size:0.8rem;">
                <div style="display:grid;grid-template-columns:repeat(3,16px);gap:2px;width:52px;margin:0 auto;">
                    <div style="background:#198754;border-radius:2px;height:16px;"></div>
                    <div style="background:#e9ecef;border-radius:2px;height:16px;"></div>
                    <div style="background:#495057;border-radius:2px;height:16px;"></div>
                    <div style="background:#e9ecef;border-radius:2px;height:16px;display:flex;align-items:center;justify-content:center;font-size:6px;">🚀</div>
                    <div style="background:#ffc107;border-radius:2px;height:16px;"></div>
                </div>
            </div>';
            break;
        case 'pontosszekoto':
            $preview = '
            <div class="mini-preview">
                <svg viewBox="0 0 80 80" width="70" height="70" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="20" cy="20" r="4" fill="#0dcaf0"/><circle cx="40" cy="20" r="4" fill="#0dcaf0"/><circle cx="60" cy="20" r="4" fill="#0dcaf0"/>
                    <circle cx="20" cy="40" r="4" fill="#0dcaf0"/><circle cx="40" cy="40" r="4" fill="#0dcaf0"/><circle cx="60" cy="40" r="4" fill="#0dcaf0"/>
                    <circle cx="20" cy="60" r="4" fill="#0dcaf0"/><circle cx="40" cy="60" r="4" fill="#0dcaf0"/><circle cx="60" cy="60" r="4" fill="#0dcaf0"/>
                    <path d="M 20 20 L 40 40 L 60 20 L 60 60" fill="none" stroke="#ffc107" stroke-width="3" stroke-linecap="round"/>
                </svg>
            </div>';
            break;
        case 'vonalvezetes':
            $preview = '
            <div class="mini-preview">
                <svg viewBox="0 0 100 40" width="90" height="40" xmlns="http://www.w3.org/2000/svg">
                    <path d="M 10 20 Q 30 -5, 50 20 T 90 20" fill="none" stroke="#198754" stroke-width="3" stroke-dasharray="4,4" stroke-linecap="round"/>
                </svg>
            </div>';
            break;
        case 'szamolokez':
            $preview = '
            <div class="mini-preview d-flex align-items-center justify-content-center gap-2">
                <span style="font-size: 1.8rem;">🖐️</span>
                <span class="text-secondary fw-bold">|</span>
                <span class="text-warning fs-4">🍎</span>
                <span class="text-success fs-4">🍏</span>
                <span class="text-danger fs-4">🍎</span>
            </div>';
            break;
        case 'labirintus':
        case 'labirintus_b':
        case 'labirintus_c':
            $preview = '
            <div class="mini-maze mx-auto">
                <div class="start blink"></div><div class="path"></div><div class="wall"></div>
                <div class="wall"></div><div class="path"></div><div class="wall"></div>
                <div class="wall"></div><div class="path"></div><div class="target blink"></div>
            </div>';
            break;
    }
    return $preview;
}

// Kategóriák definiálása
$kategoriak = [
    'Óvodás Feladatok' => [
        'szamolokez',
        'pontosszekoto',
        'vonalvezetes'
    ],
    'Kaland és Játék' => [
        'labirintus',
        'labirintus_b',
        'labirintus_c',
        'keresztrejtveny',
        'blokkprogram'
    ],
    'Matek Gyakorlás' => [
        'osszeadas',
        'osztas',
        'szorzas',
        'kerekites',
        'szamszomszed',
        'mertekegyseg',
        'alapmuveletek',
        'ora'
    ]
];
?>

<div class="dashboard-container">
    <h2 class="text-center text-white mb-5 fw-bold text-uppercase" style="letter-spacing: 2px; text-shadow: 0 0 15px rgba(13,202,240,0.8);">
        <i class="fas fa-rocket text-info me-2"></i> Válassz Küldetést!
    </h2>
    
    <?php foreach ($kategoriak as $kat_nev => $kat_feladatok): ?>
        <div class="mb-5">
            <h4 class="text-white border-bottom border-secondary pb-2 mb-4">
                <?php echo $kat_nev; ?>
            </h4>
            <div class="row g-4 dashboard-grid">
                <?php foreach ($kat_feladatok as $kulcs): ?>
                    <?php if(isset($engedelyezett_feladatok[$kulcs])): ?>
                        <div class="col-md-6 col-lg-4">
                            <a href="?tipus=<?php echo urlencode($kulcs); ?>" class="text-decoration-none">
                                <div class="game-card h-100">
                                    <div class="game-card-header">
                                        <h5 class="fw-bold mb-0"><i class="fas fa-gamepad me-2 text-info"></i><?php echo htmlspecialchars($engedelyezett_feladatok[$kulcs]); ?></h5>
                                    </div>
                                    <div class="game-card-body">
                                        <?php echo render_mini_preview($kulcs); ?>
                                    </div>
                                    <div class="game-card-footer d-flex justify-content-between align-items-center">
                                        <span class="badge bg-dark border border-secondary text-secondary">
                                            <?php 
                                            if (strpos($kat_nev, 'Óvodás') !== false) echo 'Óvoda';
                                            elseif (strpos($kat_nev, 'Kaland') !== false) echo 'Kaland';
                                            else echo 'Matek'; 
                                            ?>
                                        </span>
                                        <span class="play-btn">START <i class="fas fa-play ms-1"></i></span>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>