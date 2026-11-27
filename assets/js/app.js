/**
 * =============================================================================
 * Mentési útvonal: assets/js/app.js
 * Funkció: Alkalmazás fő belépési pontja:
 *          - Sötét / Világos téma váltó
 *          - Dashboard autofill-védett, ékezet-független kereső és kategória-szűrő
 *          - Feladatlap dinamikus AJAX generálás (szinkron + Cloudflare-biztos aszinkron AI)
 *          - Küldetéspajzsos Ellenőrzés, Megoldások, Mentés és A4 Nyomtatás vezérlők
 * =============================================================================
 */

import {
    apiFetch,
    appState,
    normalizeSearchText,
    ProjectStore,
    setPrintOrientation,
    showToast,
} from 'modules/app-state.js';
import { initInteractiveTasks } from 'modules/interactive-tasks.js';
import { evaluateCurrentWorksheet, resetEvaluationState, toggleRevealSolutions } from 'modules/evaluator.js';
import { cancelActiveAiJob, startAsyncAiGeneration } from 'modules/ai-worker-client.js';
import { initAdminAndHistory, navigateOrRenderSavedWorksheet } from 'modules/admin-and-history.js';

document.addEventListener('DOMContentLoaded', () => {
    ProjectStore.init();
    initThemeToggle();
    initModeToggleFallbacks();
    initDashboardFiltering();
    initWorksheetToolbarAndForm();
    initInteractiveTasks(document);
    captureInitialServerRenderedPages();

    initAdminAndHistory((savedItem) => {
        navigateOrRenderSavedWorksheet(savedItem, renderWorksheetPagesIntoDom);
    });
});

/**
 * Sötét / Világos téma váltó vezérlése.
 */
function initThemeToggle() {
    const btn = document.getElementById('theme-toggle-btn');
    const root = document.documentElement;

    const updateIcon = () => {
        if (!btn) return;
        const isDark = root.classList.contains('dark');
        btn.innerHTML = isDark
            ? '<i class="fa-solid fa-sun text-amber-300"></i>'
            : '<i class="fa-solid fa-moon text-slate-700"></i>';
    };

    updateIcon();

    btn?.addEventListener('click', () => {
        const willBeDark = !root.classList.contains('dark');
        root.classList.toggle('dark', willBeDark);
        root.setAttribute('data-theme', willBeDark ? 'dark' : 'light');
        localStorage.setItem('matek_theme', willBeDark ? 'dark' : 'light');
        updateIcon();
    });
}

/**
 * Módválasztó gombok vizuális osztályszinkronja.
 */
function initModeToggleFallbacks() {
    document.querySelectorAll('.mode-toggle-checkbox').forEach((cb) => {
        const sync = () => {
            cb.closest('.mode-toggle-label')?.classList.toggle('is-checked', cb.checked);
        };
        cb.addEventListener('change', sync);
        sync();
    });
}

/**
 * Küldetésválasztó (Dashboard) ékezet-független azonnali keresés és kategória-szűrés
 * böngésző-jelszókezelő automatikus kitöltés (autofill) elleni védelemmel.
 */
function initDashboardFiltering() {
    const searchInput = document.getElementById('mission-search-input');
    const pillsWrap = document.getElementById('category-filter-pills');
    const emptyState = document.getElementById('mission-empty-state');

    if (!searchInput && !pillsWrap) return;

    let selectedCategory = 'all';
    let userActivatedSearch = false;

    const applyFilter = () => {
        const query = normalizeSearchText(searchInput?.value || '');
        let visibleTotal = 0;

        document.querySelectorAll('.mission-category-section').forEach((section) => {
            let sectionVisible = 0;

            section.querySelectorAll('[data-mission-card]').forEach((card) => {
                const catOk = selectedCategory === 'all' || card.dataset.category === selectedCategory;
                const haystack = normalizeSearchText(card.dataset.search || '');
                const searchOk = query === '' || haystack.includes(query);
                const show = catOk && searchOk;

                card.classList.toggle('hidden', !show);
                if (show) {
                    sectionVisible++;
                    visibleTotal++;
                }
            });

            section.classList.toggle('hidden', sectionVisible === 0);
        });

        emptyState?.classList.toggle('hidden', visibleTotal > 0);
    };

    if (searchInput) {
        // Betöltéskor töröljük az esetleges kéretlen böngésző-kitöltést, és csak valódi interakciókor oldjuk fel a readonly zárat
        searchInput.value = '';

        const unlockSearchInput = () => {
            userActivatedSearch = true;
            if (searchInput.readOnly) {
                searchInput.readOnly = false;
            }
        };

        searchInput.addEventListener('pointerdown', unlockSearchInput);
        searchInput.addEventListener('touchstart', unlockSearchInput, { passive: true });
        searchInput.addEventListener('keydown', unlockSearchInput);
        searchInput.addEventListener('focus', unlockSearchInput);

        searchInput.addEventListener('input', () => {
            if (!userActivatedSearch) {
                searchInput.value = '';
                return;
            }
            applyFilter();
        });

        window.addEventListener('pageshow', (e) => {
            if (e.persisted) {
                userActivatedSearch = false;
                searchInput.readOnly = true;
                searchInput.value = '';
                applyFilter();
            }
        });
    }

    pillsWrap?.addEventListener('click', (e) => {
        const pill = e.target.closest('.cat-pill');
        if (!pill) return;
        selectedCategory = pill.dataset.category || 'all';

        pillsWrap.querySelectorAll('.cat-pill').forEach((p) => {
            const active = p === pill;
            p.classList.toggle('bg-cyan-500', active);
            p.classList.toggle('text-slate-950', active);
            p.classList.toggle('bg-slate-800/80', !active);
            p.classList.toggle('text-slate-300', !active);
        });

        applyFilter();
    });
}

/**
 * Sorosítja a beállító űrlap mezőit (tömbös `name="muveletek[]"` támogatással).
 * @param {HTMLFormElement} form
 * @returns {Record<string, any>}
 */
function serializeWorksheetForm(form) {
    const fd = new FormData(form);
    const out = {};

    for (const [rawKey, val] of fd.entries()) {
        if (rawKey.endsWith('[]')) {
            const cleanKey = rawKey.slice(0, -2);
            if (!Array.isArray(out[cleanKey])) out[cleanKey] = [];
            out[cleanKey].push(val);
        } else {
            out[rawKey] = val;
        }
    }
    return out;
}

function captureInitialServerRenderedPages() {
    const container = document.getElementById('worksheet-pages-container');
    const form = document.getElementById('worksheet-settings-form');
    if (!container || !form) return;

    resetEvaluationState(container.dataset.instanceId || '');

    const articles = Array.from(container.querySelectorAll('article.worksheet'));
    appState.currentPagesHtml = articles.map((art) => {
        const clone = art.cloneNode(true);
        clone.querySelector('.worksheet-main-title')?.remove();
        return clone.innerHTML.trim();
    });
    appState.currentParams = serializeWorksheetForm(form);
}

/**
 * Betölti a legenerált (vagy visszatöltött) oldalakat a DOM-ba és aktiválja az interaktív eseményeket.
 */
function renderWorksheetPagesIntoDom({
    instanceId = '',
    title,
    subtitle = '',
    pagesHtml = [],
    params = {},
    printOrientation = 'portrait',
}) {
    const container = document.getElementById('worksheet-pages-container');
    if (!container) return;

    const effectiveInstanceId = instanceId || `ws_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
    container.dataset.instanceId = effectiveInstanceId;

    resetEvaluationState(effectiveInstanceId);
    setPrintOrientation(printOrientation);

    appState.currentPagesHtml = pagesHtml;
    appState.currentParams = params;
    container.dataset.worksheetTitle = title;
    container.dataset.worksheetSubtitle = subtitle;

    if (pagesHtml.length === 0) {
        container.innerHTML = '';
        return;
    }

    const total = pagesHtml.length;
    container.innerHTML = pagesHtml
        .map((pageInnerHtml, idx) => {
            const subHtml = subtitle ? ` <small class="text-sm font-normal opacity-75 ml-1">(${escapeHtml(subtitle)})</small>` : '';
            const pageNumHtml = total > 1 ? `<span class="block text-xs font-semibold opacity-60 mt-1">(${idx + 1}. oldal)</span>` : '';
            return `
                <article class="worksheet glass-worksheet-card page-break rounded-2xl p-5 sm:p-8 shadow-xl">
                    <h2 class="worksheet-main-title text-center text-xl sm:text-2xl font-extrabold mb-6">
                        ${escapeHtml(title)}${subHtml}${pageNumHtml}
                    </h2>
                    ${pageInnerHtml}
                </article>`;
        })
        .join('');

    initInteractiveTasks(container);
}

function initWorksheetToolbarAndForm() {
    const form = document.getElementById('worksheet-settings-form');
    const checkBtn = document.getElementById('check-button');
    const revealBtn = document.getElementById('reveal-button');
    const saveBtn = document.getElementById('save-worksheet-button');
    const printBtn = document.getElementById('print-button');
    const cancelAiBtn = document.getElementById('ai-cancel-job-btn');

    checkBtn?.addEventListener('click', evaluateCurrentWorksheet);
    revealBtn?.addEventListener('click', toggleRevealSolutions);
    cancelAiBtn?.addEventListener('click', cancelActiveAiJob);

    // Aktuális feladatlap elmentése az előzményekbe
    saveBtn?.addEventListener('click', async () => {
        if (!form || appState.currentPagesHtml.length === 0) {
            showToast('Először generálj le egy feladatlapot a mentéshez!', 'warning');
            return;
        }
        saveBtn.disabled = true;
        try {
            const res = await apiFetch('api/history/save', {
                jsonBody: {
                    worksheet_id: form.dataset.worksheetId,
                    params: appState.currentParams,
                    pages_html: appState.currentPagesHtml,
                },
            });
            showToast(res.message || 'Feladatlap elmentve!', 'success');
        } catch (err) {
            showToast(err.message || 'Nem sikerült elmenteni a feladatlapot.', 'error');
        } finally {
            saveBtn.disabled = false;
        }
    });

    // Nyomtatás vezérlő
    printBtn?.addEventListener('click', () => {
        const styleVal = document.getElementById('print-style')?.value || 'tiszta';
        document.body.classList.toggle('print-kiemelt', styleVal === 'kiemelt');
        window.print();
    });
    window.addEventListener('afterprint', () => {
        document.body.classList.remove('print-kiemelt');
    });

    // Űrlap beküldése (AJAX szinkron generálás VAGY Cloudflare-biztos aszinkron AI háttérmunkás)
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const params = serializeWorksheetForm(form);
        const isAsyncAi = form.dataset.asyncAi === '1';

        if (isAsyncAi) {
            await startAsyncAiGeneration(params, (pagesHtml, usedParams, jobId) => {
                renderWorksheetPagesIntoDom({
                    instanceId: jobId ? `ai_${jobId}` : '',
                    title: 'AI Asszisztens (Zrínyi)',
                    subtitle: '',
                    pagesHtml,
                    params: usedParams,
                    printOrientation: 'portrait',
                });
            });
            return;
        }

        const genBtn = document.getElementById('generate-button');
        if (genBtn) genBtn.disabled = true;

        try {
            const res = await apiFetch('api/worksheets/generate', { jsonBody: params });
            renderWorksheetPagesIntoDom({
                instanceId: res.instance_id || '',
                title: res.title,
                subtitle: res.subtitle || '',
                pagesHtml: res.pages_html || [],
                params: res.params || params,
                printOrientation: res.print_orientation || 'portrait',
            });
            showToast('Új feladatlap elkészült — 3 pajzs aktív!', 'success', 2200);
        } catch (err) {
            showToast(err.message || 'Hiba a feladatlap generálása közben.', 'error');
        } finally {
            if (genBtn) genBtn.disabled = false;
        }
    });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = String(str || '');
    return div.innerHTML;
}