/**
 * =============================================================================
 * Mentési útvonal: assets/js/modules/admin-and-history.js
 * Funkció:
 *   1. Mentett feladatlapok oldalsó fiók IntersectionObserver végtelen görgetéssel,
 *      visszatöltéssel és admin jelszavas törléssel (confirmDialog használatával).
 *   2. Adminisztrátori modál: Gemini API kulcs, modell-sorrend és Debug Log kezelése.
 * =============================================================================
 */

import { apiFetch, confirmDialog, resolveAppUrl, showToast } from 'modules/app-state.js';

const historyState = {
    offset: 0,
    hasMore: true,
    loading: false,
    observer: null,
};

/**
 * Inicializálja a Mentett feladatlapok fiókot és az Adminisztrátori modált.
 *
 * @param {(savedItem: Record<string, any>) => void} onRestoreSavedWorksheet
 */
export function initAdminAndHistory(onRestoreSavedWorksheet) {
    setupHistoryDrawer(onRestoreSavedWorksheet);
    setupAdminModal();
}

export function refreshHistoryFromStart() {
    const listEl = document.getElementById('history-items-container');
    if (listEl) listEl.innerHTML = '';
    historyState.offset = 0;
    historyState.hasMore = true;
    loadNextHistoryBatch();
}

function setupHistoryDrawer(onRestoreSavedWorksheet) {
    const backdrop = document.getElementById('history-drawer-backdrop');
    const openBtn = document.getElementById('btn-open-history');
    const closeBtn = document.getElementById('btn-close-history');
    const scrollRoot = document.getElementById('history-list-scroll');
    const sentinel = document.getElementById('history-scroll-sentinel');
    const listContainer = document.getElementById('history-items-container');

    if (!backdrop || !openBtn || !listContainer) return;

    const openDrawer = () => {
        backdrop.classList.remove('hidden');
        refreshHistoryFromStart();
    };

    const closeDrawer = () => {
        backdrop.classList.add('hidden');
    };

    openBtn.addEventListener('click', openDrawer);
    closeBtn?.addEventListener('click', closeDrawer);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeDrawer();
    });

    // IntersectionObserver a végtelen görgetéshez
    if (sentinel && scrollRoot && 'IntersectionObserver' in window) {
        historyState.observer = new IntersectionObserver(
            (entries) => {
                if (entries[0]?.isIntersecting && historyState.hasMore && !historyState.loading) {
                    loadNextHistoryBatch();
                }
            },
            { root: scrollRoot, rootMargin: '120px' }
        );
        historyState.observer.observe(sentinel);
    }

    // Eseménydelegálás a mentett elemek betöltéséhez és törléséhez
    listContainer.addEventListener('click', async (e) => {
        const loadBtn = e.target.closest('[data-load-saved]');
        if (loadBtn) {
            const id = loadBtn.dataset.loadSaved;
            try {
                const res = await apiFetch(`api/history/${encodeURIComponent(id)}`);
                closeDrawer();
                onRestoreSavedWorksheet(res.item);
            } catch (err) {
                showToast(err.message || 'Nem sikerült betölteni a mentett feladatlapot.', 'error');
            }
            return;
        }

        const delBtn = e.target.closest('[data-delete-saved]');
        if (delBtn) {
            const id = delBtn.dataset.deleteSaved;
            const { confirmed, password } = await confirmDialog({
                title: 'Mentett feladatlap törlése',
                message: 'A törlés végleges művelet, amelyhez adminisztrátori jelszó szükséges.',
                requirePassword: true,
                confirmLabel: 'Végleges törlés',
            });
            if (!confirmed) return;

            try {
                await apiFetch('api/admin/delete-worksheet', {
                    jsonBody: { id },
                    adminPassword: password,
                });
                delBtn.closest('.saved-ws-item')?.remove();
                showToast('A mentett feladatlap törölve lett.', 'success');
            } catch (err) {
                showToast(err.message || 'Sikertelen törlés.', 'error');
            }
        }
    });

    // Ha a főoldalról érkeztünk ?saved_id=... paraméterrel, azonnal betöltjük
    const urlParams = new URLSearchParams(window.location.search);
    const autoSavedId = urlParams.get('saved_id');
    if (autoSavedId) {
        apiFetch(`api/history/${encodeURIComponent(autoSavedId)}`)
            .then((res) => onRestoreSavedWorksheet(res.item))
            .catch(() => {});
    }
}

async function loadNextHistoryBatch() {
    if (historyState.loading || !historyState.hasMore) return;
    historyState.loading = true;

    const sentinel = document.getElementById('history-scroll-sentinel');
    const listContainer = document.getElementById('history-items-container');
    if (sentinel) {
        sentinel.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1.5"></i>Betöltés...';
    }

    try {
        const res = await apiFetch(`api/history?offset=${historyState.offset}&limit=10`);
        const items = res.items || [];
        historyState.hasMore = Boolean(res.has_more);
        historyState.offset = Number(res.next_offset || 0);

        if (items.length === 0 && historyState.offset === 0) {
            if (sentinel) sentinel.textContent = 'Még nincs elmentett feladatlapod.';
            historyState.loading = false;
            return;
        }

        items.forEach((item) => {
            const card = document.createElement('div');
            card.className = 'saved-ws-item p-3.5 rounded-xl bg-slate-900/70 border border-slate-800 hover:border-cyan-500/40 transition flex items-center justify-between gap-3';

            const dateStr = item.created_at ? new Date(item.created_at).toLocaleString('hu-HU') : '';
            const infoDiv = document.createElement('div');
            infoDiv.className = 'min-w-0 flex-1';

            const titleEl = document.createElement('div');
            titleEl.className = 'font-bold text-sm text-white truncate';
            titleEl.textContent = item.worksheet_title;

            const metaEl = document.createElement('div');
            metaEl.className = 'text-[11px] text-slate-400 mt-0.5';
            metaEl.textContent = `${item.category} · ${item.page_count} oldal · ${dateStr}`;

            infoDiv.append(titleEl, metaEl);

            const actionsDiv = document.createElement('div');
            actionsDiv.className = 'flex items-center gap-1.5 shrink-0';

            const openBtn = document.createElement('button');
            openBtn.type = 'button';
            openBtn.dataset.loadSaved = item.id;
            openBtn.className = 'px-3 py-1.5 rounded-lg bg-cyan-500/20 hover:bg-cyan-500/30 text-cyan-300 text-xs font-bold transition';
            openBtn.innerHTML = '<i class="fa-solid fa-eye mr-1"></i>Megnyitás';

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.dataset.deleteSaved = item.id;
            delBtn.title = 'Törlés (Admin jelszóval)';
            delBtn.className = 'w-8 h-8 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 text-xs flex items-center justify-center transition';
            delBtn.innerHTML = '<i class="fa-solid fa-trash-can"></i>';

            actionsDiv.append(openBtn, delBtn);
            card.append(infoDiv, actionsDiv);
            listContainer?.appendChild(card);
        });

        if (sentinel) {
            sentinel.textContent = historyState.hasMore ? 'Görgetés a továbbiakért...' : 'Minden mentett feladatlap betöltve.';
        }
    } catch (err) {
        if (sentinel) sentinel.textContent = 'Nem sikerült betölteni a listát.';
        showToast(err.message || 'Hiba az előzmények lekérdezésekor.', 'error');
    } finally {
        historyState.loading = false;
    }
}

function setupAdminModal() {
    const backdrop = document.getElementById('admin-modal-backdrop');
    const openBtn = document.getElementById('btn-open-admin');
    const closeBtn = document.getElementById('btn-close-admin');
    const passInput = document.getElementById('admin-modal-password');
    const saveAiBtn = document.getElementById('btn-save-ai-settings');
    const loadLogsBtn = document.getElementById('btn-load-debug-logs');
    const copyLogsBtn = document.getElementById('btn-copy-debug-logs');
    const clearLogsBtn = document.getElementById('btn-clear-debug-logs');
    const logSection = document.getElementById('admin-log-section');
    const logPre = document.getElementById('admin-debug-log-pre');

    if (!backdrop || !openBtn) return;

    const closeModal = () => {
        backdrop.classList.add('hidden');
        backdrop.classList.remove('flex');
    };

    openBtn.addEventListener('click', () => {
        backdrop.classList.remove('hidden');
        backdrop.classList.add('flex');
    });
    closeBtn?.addEventListener('click', closeModal);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeModal();
    });

    const requireModalPassword = () => {
        const pwd = passInput?.value || '';
        if (!pwd.trim()) {
            showToast('Írd be az adminisztrátori jelszót a művelethez!', 'warning');
            passInput?.focus();
            return null;
        }
        return pwd;
    };

    saveAiBtn?.addEventListener('click', async () => {
        const pwd = requireModalPassword();
        if (!pwd) return;

        const keyVal = document.getElementById('admin-gemini-key')?.value || '';
        const modelsVal = document.getElementById('admin-gemini-models')?.value || '';
        const timeoutVal = document.getElementById('admin-gemini-timeout')?.value || '15';

        try {
            const res = await apiFetch('api/admin/settings', {
                adminPassword: pwd,
                jsonBody: {
                    action: 'save',
                    gemini_api_key: keyVal,
                    gemini_models: modelsVal,
                    gemini_timeout: Number(timeoutVal),
                },
            });
            const badge = document.getElementById('admin-key-badge');
            if (badge) {
                badge.textContent = `Kulcs: ${res.masked_key}`;
                badge.className = `px-2.5 py-0.5 rounded-full text-xs font-semibold ${res.has_key ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'}`;
            }
            const keyInput = document.getElementById('admin-gemini-key');
            if (keyInput) keyInput.value = '';
            showToast(res.message || 'Beállítások elmentve!', 'success');
        } catch (err) {
            showToast(err.message || 'Mentési hiba.', 'error');
        }
    });

    loadLogsBtn?.addEventListener('click', async () => {
        const pwd = requireModalPassword();
        if (!pwd) return;

        try {
            const res = await apiFetch('api/admin/logs', {
                adminPassword: pwd,
                jsonBody: { action: 'tail' },
            });
            logSection?.classList.remove('hidden');
            if (logPre) {
                logPre.textContent = (res.lines || []).join('\n') || '(A naplófájl jelenleg üres.)';
                logPre.scrollTop = logPre.scrollHeight;
            }
        } catch (err) {
            showToast(err.message || 'Nem sikerült betölteni a naplót.', 'error');
        }
    });

    copyLogsBtn?.addEventListener('click', async () => {
        if (!logPre) return;
        try {
            await navigator.clipboard.writeText(logPre.textContent);
            showToast('Debug napló a vágólapra másolva!', 'success');
        } catch {
            showToast('A másolás nem sikerült.', 'error');
        }
    });

    clearLogsBtn?.addEventListener('click', async () => {
        const pwd = requireModalPassword();
        if (!pwd) return;

        try {
            await apiFetch('api/admin/logs', {
                adminPassword: pwd,
                jsonBody: { action: 'clear' },
            });
            if (logPre) logPre.textContent = '(A napló kiürítve.)';
            showToast('A debug napló kiürítve!', 'success');
        } catch (err) {
            showToast(err.message || 'Hiba a napló törlésekor.', 'error');
        }
    });
}

/**
 * Ha a felhasználó a Dashboardon nyit meg egy mentett feladatlapot, átirányítjuk a megfelelő feladattípusra.
 * @param {Record<string, any>} item
 * @param {Function} renderPagesFn
 */
export function navigateOrRenderSavedWorksheet(item, renderPagesFn) {
    const form = document.getElementById('worksheet-settings-form');
    if (!form || form.dataset.worksheetId !== item.worksheet_id) {
        window.location.href = resolveAppUrl(`?tipus=${encodeURIComponent(item.worksheet_id)}&saved_id=${encodeURIComponent(item.id)}`);
        return;
    }
    renderPagesFn({
        instanceId: `saved_${item.id}`,
        title: item.worksheet_title,
        subtitle: 'Mentett feladatlap',
        pagesHtml: item.pages_html || [],
        params: item.params || {},
        printOrientation: item.print_orientation || 'portrait',
    });
    showToast('Mentett feladatlap betöltve!', 'success');
}