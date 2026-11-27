/**
 * =============================================================================
 * Mentési útvonal: assets/js/modules/app-state.js
 * Funkció: Központi kliens állapotkezelő ES modul:
 *          - resolveAppUrl(): alkönyvtár-kompatibilis URL feloldás
 *          - normalizeSearchText(): ékezet-független keresőszöveg normalizálás
 *          - setPrintOrientation(): dinamikus A4 álló/fekvő nyomtatási tájolás
 *          - apiFetch(): automatikus X-CSRF-Token csatolás és JSON hibakezelés
 *          - showToast(): nem-blokkoló értesítési rendszer (alert() tilalma!)
 *          - confirmDialog(): üveghatású megerősítő modál (confirm() tilalma!)
 *          - ProjectStore: pontszám-kezelés (Küldetéspajzs próbálkozásszám és instanceId szinkronnal)
 * =============================================================================
 */

const rawConfig = window.__APP_CONFIG__ || {};
const STORAGE_KEY = 'matek_app_project_store_v2';

export const appState = {
    basePath: (rawConfig.basePath || '/').replace(/\/+$/, ''),
    csrfToken: rawConfig.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '',
    isDashboard: Boolean(rawConfig.isDashboard),
    printOrientation: rawConfig.printOrientation || 'portrait',
    worksheets: Array.isArray(rawConfig.worksheets) ? rawConfig.worksheets : [],
    currentPagesHtml: [],
    currentParams: {},
    instanceId: '',
    maxShields: 3,
    shieldsLeft: 3,
    attemptsUsed: 0,
    worksheetLocked: false,
    lastCheckedSignature: '',
    cooldownUntil: 0,
    solutionsRevealed: false,
    isEvaluated: false,
    solutionsEverRevealed: false,
};

/**
 * Alkönyvtár-kompatibilis alkalmazás URL előállítása.
 * @param {string} relativePath
 * @returns {string}
 */
export function resolveAppUrl(relativePath = '') {
    const clean = String(relativePath || '').replace(/^\/+/, '');
    const prefix = appState.basePath === '' ? '' : appState.basePath;

    if (clean === '') {
        return `${prefix}/`;
    }
    if (clean.startsWith('?')) {
        return `${prefix}/${clean}`;
    }
    return `${prefix}/${clean}`;
}

/**
 * Ékezet- és kis/nagybetű-független normalizáló kereséshez.
 * @param {string} str
 * @returns {string}
 */
export function normalizeSearchText(str = '') {
    return String(str)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

/**
 * Beállítja a dinamikus A4 nyomtatási tájolást ('portrait' vagy 'landscape').
 * @param {string} orientation
 */
export function setPrintOrientation(orientation = 'portrait') {
    const safe = orientation === 'landscape' ? 'landscape' : 'portrait';
    appState.printOrientation = safe;
    const styleEl = document.getElementById('dynamic-page-print');
    if (styleEl) {
        styleEl.textContent = `@media print { @page { size: A4 ${safe}; margin: 1cm; } }`;
    }
}

/**
 * Egységes REST API hívó burkoló, amely minden módosító kéréshez automatikusan
 * csatolja az `X-CSRF-Token` fejlécet (és opcionálisan az `X-Admin-Password` fejlécet).
 *
 * @param {string} endpoint
 * @param {object} options
 * @returns {Promise<any>}
 */
export async function apiFetch(endpoint, options = {}) {
    const {
        method: explicitMethod,
        jsonBody,
        adminPassword,
        headers: customHeaders = {},
        ...rest
    } = options;

    const method = (explicitMethod || (jsonBody !== undefined ? 'POST' : 'GET')).toUpperCase();
    const headers = {
        Accept: 'application/json',
        ...customHeaders,
    };

    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
        headers['X-CSRF-Token'] = appState.csrfToken;
    }

    if (adminPassword !== undefined && adminPassword !== null && adminPassword !== '') {
        headers['X-Admin-Password'] = String(adminPassword);
    }

    let body = rest.body;
    if (jsonBody !== undefined) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(jsonBody);
    }

    const url = endpoint.startsWith('http') ? endpoint : resolveAppUrl(endpoint);
    const response = await fetch(url, {
        ...rest,
        method,
        headers,
        body,
        credentials: 'same-origin',
    });

    let data = null;
    try {
        data = await response.json();
    } catch {
        throw new Error(`A szerver nem érvényes JSON választ küldött (HTTP ${response.status}).`);
    }

    if (!response.ok || (data && data.ok === false)) {
        const err = new Error(data?.error || data?.message || `HTTP ${response.status} hiba történt.`);
        err.status = response.status;
        err.payload = data;
        throw err;
    }

    return data;
}

/**
 * Nem-blokkoló, üveghatású Toast értesítés megjelenítése (`alert()` helyett!).
 *
 * @param {string} message
 * @param {'info'|'success'|'warning'|'error'} type
 * @param {number} durationMs
 */
export function showToast(message, type = 'info', durationMs = 4200) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const palette = {
        success: {
            box: 'bg-emerald-950/90 border-emerald-500/50 text-emerald-100',
            icon: 'fa-circle-check text-emerald-400',
        },
        error: {
            box: 'bg-rose-950/90 border-rose-500/50 text-rose-100',
            icon: 'fa-triangle-exclamation text-rose-400',
        },
        warning: {
            box: 'bg-amber-950/90 border-amber-500/50 text-amber-100',
            icon: 'fa-circle-exclamation text-amber-400',
        },
        info: {
            box: 'bg-slate-900/95 border-cyan-500/50 text-slate-100',
            icon: 'fa-circle-info text-cyan-400',
        },
    };

    const cfg = palette[type] || palette.info;
    const toast = document.createElement('div');
    toast.className = `pointer-events-auto glass-panel rounded-xl border px-4 py-3 shadow-2xl flex items-start gap-3 text-xs sm:text-sm font-semibold transition-all duration-300 translate-x-4 opacity-0 ${cfg.box}`;

    const iconEl = document.createElement('i');
    iconEl.className = `fa-solid ${cfg.icon} text-base mt-0.5 shrink-0`;

    const textEl = document.createElement('div');
    textEl.className = 'flex-1 leading-snug';
    textEl.textContent = String(message);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'opacity-60 hover:opacity-100 transition text-xs ml-1';
    closeBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';

    const dismiss = () => {
        toast.classList.add('opacity-0', 'translate-x-4');
        setTimeout(() => toast.remove(), 220);
    };

    closeBtn.addEventListener('click', dismiss);
    toast.append(iconEl, textEl, closeBtn);
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.remove('translate-x-4', 'opacity-0');
    });

    if (durationMs > 0) {
        setTimeout(dismiss, durationMs);
    }
}

/**
 * Nem-blokkoló megerősítő modál (`confirm()` és `prompt()` kiváltására!).
 *
 * @param {object} opts
 * @param {string} opts.title
 * @param {string} opts.message
 * @param {boolean} [opts.requirePassword=false]
 * @param {string} [opts.confirmLabel='Jóváhagyás']
 * @returns {Promise<{confirmed: boolean, password: string}>}
 */
export function confirmDialog({
    title = 'Művelet megerősítése',
    message = 'Biztosan folytatni szeretnéd?',
    requirePassword = false,
    confirmLabel = 'Jóváhagyás',
} = {}) {
    return new Promise((resolve) => {
        const backdrop = document.getElementById('custom-confirm-backdrop');
        const titleEl = document.getElementById('custom-confirm-title');
        const msgEl = document.getElementById('custom-confirm-message');
        const pwdWrap = document.getElementById('custom-confirm-password-wrap');
        const pwdInput = document.getElementById('custom-confirm-password');
        const btnOk = document.getElementById('custom-confirm-ok');
        const btnCancel = document.getElementById('custom-confirm-cancel');

        if (!backdrop || !btnOk || !btnCancel) {
            resolve({ confirmed: false, password: '' });
            return;
        }

        titleEl.textContent = title;
        msgEl.textContent = message;
        btnOk.textContent = confirmLabel;

        if (requirePassword) {
            pwdWrap.classList.remove('hidden');
            pwdInput.value = '';
        } else {
            pwdWrap.classList.add('hidden');
            pwdInput.value = '';
        }

        backdrop.classList.remove('hidden');
        backdrop.classList.add('flex');

        if (requirePassword) {
            setTimeout(() => pwdInput.focus(), 50);
        }

        const cleanup = () => {
            backdrop.classList.add('hidden');
            backdrop.classList.remove('flex');
            btnOk.removeEventListener('click', onOk);
            btnCancel.removeEventListener('click', onCancel);
        };

        const onOk = () => {
            const pwd = pwdInput.value;
            if (requirePassword && pwd.trim() === '') {
                showToast('Kérjük, írd be az adminisztrátori jelszót!', 'warning');
                pwdInput.focus();
                return;
            }
            cleanup();
            resolve({ confirmed: true, password: pwd });
        };

        const onCancel = () => {
            cleanup();
            resolve({ confirmed: false, password: '' });
        };

        btnOk.addEventListener('click', onOk);
        btnCancel.addEventListener('click', onCancel);
    });
}

/**
 * Hibrid (Szerver + LocalStorage) ProjectStore pontgyűjtő objektum.
 */
export const ProjectStore = {
    getLocalPoints() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            const parsed = raw ? JSON.parse(raw) : null;
            return Number(parsed?.points || 0);
        } catch {
            return 0;
        }
    },

    setPoints(points) {
        const safe = Math.max(0, Number(points) || 0);
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({ points: safe, updatedAt: Date.now() }));
        } catch {
            // Privát böngészési módban a localStorage írhatatlansága nem okozhat hibát
        }
        const badgeEl = document.getElementById('store-user-points');
        if (badgeEl) {
            badgeEl.textContent = String(safe);
        }
    },

    animateBadge() {
        const badge = document.getElementById('project-store-badge');
        if (!badge) return;
        badge.classList.add('scale-110', 'bg-emerald-500/30', 'border-emerald-400', 'text-emerald-200');
        setTimeout(() => {
            badge.classList.remove('scale-110', 'bg-emerald-500/30', 'border-emerald-400', 'text-emerald-200');
        }, 1100);
    },

    async awardEvaluation({
        worksheetId,
        worksheetTitle,
        instanceId = '',
        attemptNumber = 1,
        pointsAwarded = 10,
        errorCount = 0,
        cheated = false,
    }) {
        try {
            const res = await apiFetch('api/progress/sync', {
                jsonBody: {
                    worksheet_id: worksheetId,
                    worksheet_title: worksheetTitle,
                    instance_id: instanceId,
                    attempt_number: attemptNumber,
                    points_awarded: pointsAwarded,
                    error_count: errorCount,
                    cheated,
                },
            });
            if (res.profile) {
                this.setPoints(res.profile.points);
                if ((res.awarded_points ?? 0) > 0) {
                    this.animateBadge();
                }
            }
            return Number(res.awarded_points ?? 0);
        } catch {
            if (pointsAwarded > 0 && errorCount === 0 && !cheated) {
                this.setPoints(this.getLocalPoints() + pointsAwarded);
                this.animateBadge();
                return pointsAwarded;
            }
            return 0;
        }
    },

    init() {
        const serverPts = Number(rawConfig.profile?.points || 0);
        const localPts = this.getLocalPoints();
        this.setPoints(Math.max(serverPts, localPts));
    },
};

window.ProjectStore = ProjectStore;