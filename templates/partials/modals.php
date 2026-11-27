<?php

declare(strict_types=1);

/**
 * Fájl: templates/partials/modals.php
 * Funkció:
 *   1. Mentett feladatlapok oldalsó fiók (`IntersectionObserver` végtelen görgetéssel)
 *   2. Adminisztrátori & Gemini AI beállítások + Debug Log diagnosztikai modál
 *   3. Nem-blokkoló megerősítő párbeszédablak (`confirm()` szigorú tilalmának kiváltására)
 */

/** @var callable(mixed): string $e */
/** @var array{api_key: string, has_key: bool, masked_key: string, models: list<string>, timeout: int} $aiSettings */

$modelsText = implode("\n", $aiSettings['models'] ?? []);
?>

<!-- 1. MENTETT FELADATLAPOK OLDALSÓ FIÓK (SLIDE-OVER DRAWER) -->
<div id="history-drawer-backdrop" class="fixed inset-0 z-40 bg-slate-950/75 backdrop-blur-sm hidden no-print">
    <aside class="fixed inset-y-0 right-0 w-full max-w-md glass-panel border-l border-slate-700/80 shadow-2xl flex flex-col">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-folder-open text-cyan-400 text-lg"></i>
                <div>
                    <h3 class="font-extrabold text-base text-white">Mentett Feladatlapok</h3>
                    <p class="text-[11px] text-slate-400">Bármikor visszatölthető és újranyomtatható lapok</p>
                </div>
            </div>
            <button type="button" id="btn-close-history" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 flex items-center justify-center">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="history-list-scroll" class="flex-1 overflow-y-auto p-4 space-y-3">
            <div id="history-items-container" class="space-y-2.5"></div>
            <!-- IntersectionObserver végtelen görgetés figyelő elem -->
            <div id="history-scroll-sentinel" class="py-4 text-center text-xs text-slate-400">
                <i class="fa-solid fa-spinner fa-spin mr-1.5"></i>Betöltés...
            </div>
        </div>
    </aside>
</div>

<!-- 2. ADMIN ÉS AI KONFIGURÁCIÓS MODÁL -->
<div id="admin-modal-backdrop" class="fixed inset-0 z-40 bg-slate-950/80 backdrop-blur-sm hidden items-center justify-center p-4 no-print">
    <div class="glass-panel rounded-2xl max-w-2xl w-full max-h-[90dvh] flex flex-col shadow-2xl border border-slate-700/80 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-sliders text-cyan-400 text-lg"></i>
                <h3 class="font-extrabold text-base sm:text-lg text-white">Adminisztráció, Gemini AI & Rendszernapló</h3>
            </div>
            <button type="button" id="btn-close-admin" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 flex items-center justify-center">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-6 overflow-y-auto space-y-5">
            <!-- Kötelező Admin Jelszó mező -->
            <div class="p-4 rounded-xl bg-slate-900/80 border border-amber-500/30 space-y-2">
                <label for="admin-modal-password" class="block text-xs font-bold uppercase tracking-wider text-amber-300">
                    <i class="fa-solid fa-lock mr-1"></i>Adminisztrátori jelszó (minden mentéshez és naplólekéréshez kötelező)
                </label>
                <input type="password" id="admin-modal-password" placeholder="Írd be az admin jelszót..."
                       class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-sm text-white focus:border-cyan-400">
                <p class="text-[11px] text-slate-400">Brute-force védelem aktív: 5 hibás próbálkozás után 5 perces automatikus zárolás lép életbe.</p>
            </div>

            <!-- AI Kulcs és Modell-sorrend -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-robot text-cyan-400"></i> Gemini / Gemma API Konfiguráció
                    </h4>
                    <span id="admin-key-badge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= !empty($aiSettings['has_key']) ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' ?>">
                        Kulcs: <?= $e($aiSettings['masked_key'] ?? 'Nincs megadva') ?>
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Új Gemini API kulcs (hagyd üresen, ha nem változtatod)</label>
                        <input type="password" id="admin-gemini-key" placeholder="AIzaSy..."
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3 py-2 text-sm text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Modell timeout (mp)</label>
                        <input type="number" id="admin-gemini-timeout" value="<?= (int) ($aiSettings['timeout'] ?? 15) ?>" min="6" max="18"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3 py-2 text-sm text-white">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Modellek prioritási listája (soronként egy, automatikus fallback sorrendben)</label>
                    <textarea id="admin-gemini-models" rows="4"
                              class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3 py-2 text-xs text-slate-200 font-mono"><?= $e($modelsText) ?></textarea>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="button" id="btn-save-ai-settings" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold transition">
                        <i class="fa-solid fa-floppy-disk mr-1.5"></i>AI Beállítások Mentése
                    </button>
                    <button type="button" id="btn-load-debug-logs" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 text-xs font-bold transition">
                        <i class="fa-solid fa-terminal mr-1.5"></i>Debug Log Betöltése
                    </button>
                </div>
            </div>

            <!-- Debug Log nézegető szekció -->
            <div id="admin-log-section" class="hidden space-y-2 pt-2 border-t border-slate-800">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-300"><i class="fa-solid fa-bug text-amber-400 mr-1"></i>storage/logs/debug.log (utolsó 150 sor)</span>
                    <div class="flex gap-2">
                        <button type="button" id="btn-copy-debug-logs" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs text-cyan-300 font-semibold">
                            <i class="fa-solid fa-copy mr-1"></i>Másolás
                        </button>
                        <button type="button" id="btn-clear-debug-logs" class="px-2.5 py-1 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 text-xs text-rose-300 font-semibold">
                            <i class="fa-solid fa-trash-can mr-1"></i>Napló ürítése
                        </button>
                    </div>
                </div>
                <pre id="admin-debug-log-pre" class="p-3 rounded-xl bg-slate-950 border border-slate-800 text-[11px] text-slate-300 font-mono max-h-60 overflow-y-auto whitespace-pre-wrap break-words"></pre>
            </div>
        </div>
    </div>
</div>

<!-- 3. NEM-BLOKKOLÓ MEGERŐSÍTŐ MODÁL (confirm() kiváltására!) -->
<div id="custom-confirm-backdrop" class="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm hidden items-center justify-center p-4 no-print">
    <div class="glass-panel rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-700 space-y-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 border border-amber-500/40 flex items-center justify-center text-amber-300 shrink-0">
                <i class="fa-solid fa-circle-question text-lg"></i>
            </div>
            <div>
                <h4 id="custom-confirm-title" class="font-extrabold text-base text-white">Művelet megerősítése</h4>
                <p id="custom-confirm-message" class="text-sm text-slate-300 mt-1"></p>
            </div>
        </div>
        <div id="custom-confirm-password-wrap" class="hidden">
            <label class="block text-xs font-semibold text-amber-300 mb-1">Adminisztrátori jelszó</label>
            <input type="password" id="custom-confirm-password" placeholder="Add meg az admin jelszót..."
                   class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3 py-2 text-sm text-white">
        </div>
        <div class="flex justify-end gap-2.5 pt-2">
            <button type="button" id="custom-confirm-cancel" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition">
                Mégse
            </button>
            <button type="button" id="custom-confirm-ok" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition">
                Jóváhagyás
            </button>
        </div>
    </div>
</div>