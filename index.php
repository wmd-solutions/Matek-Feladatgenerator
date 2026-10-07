<?php
/*
 * Fájl: index.php
 * Funkció: Főoldal (átjáró), keretrendszer, amely betölti a logikát, a CDN-eket és a részfájlokat.
 * Utolsó módosítás: 2026. október 07. 13:45:00
 */
require_once 'partials/init.php';
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($oldal_cim); ?> - Generátor</title>
    
    <!-- Téma betöltése villanás (FOUC) nélkül -->
    <script>
        const savedTheme = localStorage.getItem('app-theme') || 'light';
        document.documentElement.setAttribute('data-bs-theme', savedTheme);
    </script>

    <!-- Bootstrap 5.3.3 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- FontAwesome 7.2 Pro helyi könyvtár integráció (ellenőrzött all.css útvonallal, CDN tartalékkal) -->
    <link rel="stylesheet" href="assets/fontawesome-7.2/css/all.css" onerror="this.onerror=null;this.href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';">
    
    <!-- Konva.js 10.7.1 interaktív rajzvászon motor óvodás feladatokhoz -->
    <script src="https://cdn.jsdelivr.net/npm/konva@10.7.1/konva.min.js"></script>
    
    <!-- CSS Stílusok (Moduláris) -->
    <?php include 'partials/styles.php'; ?>
</head>
<body class="<?php echo ($aktualis_feladat === 'dashboard') ? 'dashboard-mode' : ''; ?>">

<div class="container mt-4">
    
    <!-- ÁLTALÁNOS FEJLÉC ÉS BEÁLLÍTÁSOK -->
    <div class="card shadow mb-4 no-print border-0 <?php echo ($aktualis_feladat === 'dashboard') ? 'bg-transparent shadow-none' : ''; ?>">
        <?php include 'partials/navbar.php'; ?>
        <?php if ($aktualis_feladat !== 'dashboard'): ?>
            <?php include 'partials/beallitasok_form.php'; ?>
        <?php endif; ?>
    </div>

    <!-- TARTALOM (Dashboard vagy Feladatlapok) -->
    <?php if ($aktualis_feladat === 'dashboard'): ?>
        <?php include 'partials/dashboard.php'; ?>
    <?php else: ?>
        <!-- EREDMÉNYJELZŐK -->
        <?php include 'partials/eredmenyek.php'; ?>

        <!-- FELADATLAPOK MEGJELENÍTÉSE -->
        <?php include 'partials/feladatlapok.php'; ?>
    <?php endif; ?>

</div>

<!-- Bootstrap Bundle JS CDN -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Kliens oldali szkriptek (Ellenőrzés, Nyomtatás, Téma váltó, Konva és ProjectStore) -->
<?php include 'partials/scripts.php'; ?>
</body>
</html>