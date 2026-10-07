<?php
/*
 * Fájl: partials/beallitasok_form.php
 * Funkció: A beállításokat kezelő űrlap, gombok és nyomtatás vezérlő (Csak feladatoknál jelenik meg).
 * Utolsó módosítás: 2026. szeptember 17. 16:55:00
 */
$is_ovoda = in_array($aktualis_feladat, ['pontosszekoto', 'vonalvezetes', 'szamolokez']);
?>
<div class="card-body bg-light p-4">
    <form action="?tipus=<?php echo htmlspecialchars($aktualis_feladat); ?>" method="POST">
        <div class="row g-4 align-items-end">
            
            <?php if (!$is_ovoda): ?>
            <!-- 1. Közös: Számkör (Csak ha nem óvodás) -->
            <div class="col-md-6 col-lg-2">
                <label for="szamkor" class="form-label fw-bold text-secondary">Számkör</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="fas fa-hashtag text-muted"></i></span>
                    <input type="number" class="form-control" id="szamkor" name="szamkor" 
                           value="<?php echo htmlspecialchars($szamkor_hatar); ?>" min="10">
                </div>
            </div>
            <?php endif; ?>

            <!-- 2. Közös: Oldalak száma -->
            <div class="col-md-6 col-lg-2">
                <label for="oldalak" class="form-label fw-bold text-secondary">Oldalak</label>
                <input type="number" class="form-control" id="oldalak" name="oldalak" 
                       value="<?php echo htmlspecialchars($oldalak_szama); ?>" min="1" max="20">
            </div>

            <!-- 3. EGYEDI BEÁLLÍTÁSOK (A feladat fájlból jön) -->
            <?php if (isset($egyedi_beallitasok_html)) echo $egyedi_beallitasok_html; ?>

            <!-- 4. Közös: Mód választók (Kondicionális megjelenítés) -->
            <?php if ($tamogatja_nehezebb || $tamogatja_szuper_konnyu): ?>
            <div class="col-md-12 col-lg-4">
                <div class="row g-2">
                    <!-- Nehézség kapcsoló -->
                    <div class="col-6">
                        <label class="form-label fw-bold text-secondary">Nehézségi szint</label>
                        <input type="checkbox" class="btn-check" id="nehezebb" name="nehezebb" autocomplete="off" 
                               <?php echo $nehezebb ? 'checked' : ''; ?>
                               <?php echo $tamogatja_nehezebb ? '' : 'disabled'; ?>>
                        <label class="btn btn-outline-warning w-100 fw-bold <?php echo $tamogatja_nehezebb ? '' : 'disabled border-secondary text-secondary opacity-25'; ?>" for="nehezebb">
                            <i class="fas fa-question-circle me-1"></i> <?php echo $aktualis_feladat === 'vonalvezetes' ? 'Vegyes vonalak' : 'Nehezített'; ?>
                        </label>
                    </div>
                    <!-- Szuper könnyű kapcsoló -->
                    <div class="col-6">
                        <label class="form-label fw-bold text-secondary">Könnyítés</label>
                        <input type="checkbox" class="btn-check" id="szuper_konnyu" name="szuper_konnyu" autocomplete="off" 
                               <?php echo $szuper_konnyu ? 'checked' : ''; ?>
                               <?php echo $tamogatja_szuper_konnyu ? '' : 'disabled'; ?>>
                        <label class="btn btn-outline-success w-100 fw-bold <?php echo $tamogatja_szuper_konnyu ? '' : 'disabled border-secondary text-secondary opacity-25'; ?>" for="szuper_konnyu">
                            <i class="fas fa-feather me-1"></i> Szuper könnyű
                        </label>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- 5. Generálás gomb -->
            <div class="col-md-12 col-lg-2 text-end ms-auto">
                <button type="submit" class="btn btn-primary btn-lg w-100 shadow-sm">
                    <i class="fas fa-sync-alt me-2"></i>Generálás
                </button>
            </div>
        </div>

        <hr class="my-4 text-muted">
        
        <!-- Alsó sáv: Ellenőrzés és Nyomtatás -->
        <div class="row justify-content-between align-items-center">
            <div class="col-auto d-flex flex-wrap gap-2">
                <?php if ($aktualis_feladat !== 'vonalvezetes'): ?>
                <button type="button" id="check-button" class="btn btn-outline-info fw-bold">
                    <i class="fas fa-check-double me-2"></i>Ellenőrzés
                </button>
                <button type="button" id="reveal-button" class="btn btn-outline-secondary fw-bold">
                    <i class="fas fa-eye me-2"></i>Megoldások
                </button>
                <?php endif; ?>
            </div>
            <div class="col-auto mt-2 mt-md-0">
                <div class="d-flex align-items-center bg-white p-2 rounded border shadow-sm">
                    <select class="form-select form-select-sm me-2 border-0 bg-light" id="print-style" style="width: auto;">
                        <option value="tiszta" selected>Tiszta</option>
                        <option value="kiemelt">Kiemelt</option>
                    </select>
                    <button type="button" id="print-button" class="btn btn-success btn-sm px-3">
                        <i class="fas fa-print me-1"></i> Nyomtatás
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>