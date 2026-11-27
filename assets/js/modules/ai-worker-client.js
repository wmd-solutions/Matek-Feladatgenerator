/**
 * =============================================================================
 * Mentési útvonal: assets/js/modules/ai-worker-client.js
 * Funkció: Cloudflare 500/524 időtúllépés ellen védett aszinkron AI kliens:
 *          1. Elindítja az AI feladatot (`POST /api/ai/jobs` -> `202 Accepted`).
 *          2. 1.5 másodpercenként lekérdezi az állapotot (`GET /api/ai/jobs/{id}`).
 *          3. Ha a tárhelyen a belső loopback socket le van tiltva (`needs_step: true`),
 *             automatikusan meghajtja a rövid (< 16 mp) mikro-lépést (`POST /api/ai/worker/step`).
 * =============================================================================
 */

import { apiFetch, showToast } from 'modules/app-state.js';

let activeJobId = null;
let pollTimer = null;
let stepInFlight = false;

/**
 * Elindít egy aszinkron AI feladatgenerálást és kezeli a folyamatjelző panelt.
 *
 * @param {Record<string, any>} formParams
 * @param {(pagesHtml: string[], params: Record<string, any>, jobId: string) => void} onCompleted
 */
export async function startAsyncAiGeneration(formParams, onCompleted) {
    stopActiveAiPolling();

    const panel = document.getElementById('ai-async-progress-panel');
    const msgEl = document.getElementById('ai-progress-message');
    const modelEl = document.getElementById('ai-progress-model');
    const barEl = document.getElementById('ai-progress-bar');
    const genBtn = document.getElementById('generate-button');

    const setUiRunning = (running) => {
        if (panel) panel.classList.toggle('hidden', !running);
        if (genBtn) {
            genBtn.disabled = running;
            genBtn.classList.toggle('opacity-50', running);
        }
    };

    setUiRunning(true);
    if (msgEl) msgEl.textContent = 'AI küldetés indítása...';
    if (barEl) barEl.style.width = '6%';

    try {
        const created = await apiFetch('api/ai/jobs', { jsonBody: formParams });
        activeJobId = created.job_id;

        const handleJobUpdate = (state) => {
            if (!activeJobId || state.job_id !== activeJobId) return;

            if (msgEl && state.status_message) {
                msgEl.textContent = state.status_message;
            }
            if (modelEl && state.current_model) {
                modelEl.textContent = state.current_model;
            }
            if (barEl && typeof state.progress === 'number') {
                barEl.style.width = `${Math.max(5, Math.min(100, state.progress))}%`;
            }

            if (state.status === 'completed') {
                const finishedJobId = state.job_id;
                stopActiveAiPolling();
                setUiRunning(false);
                showToast('Az AI feladatsor sikeresen elkészült és mentésre került!', 'success');
                onCompleted(state.pages_html || [], formParams, finishedJobId);
                return;
            }

            if (state.status === 'failed') {
                stopActiveAiPolling();
                setUiRunning(false);
                showToast(state.error_message || 'Az AI nem tudta elkészíteni a feladatsort.', 'error', 6500);
                return;
            }

            if (state.status === 'cancelled') {
                stopActiveAiPolling();
                setUiRunning(false);
                showToast('Az AI feladatgenerálás megszakítva.', 'info');
                return;
            }

            // Ha a háttér loopback socket nem tartja zárolva a feladatot, meghajtjuk a következő mikro-lépést
            if (state.needs_step && !stepInFlight) {
                driveMicroStep(activeJobId, handleJobUpdate, setUiRunning);
            }
        };

        // 1.5 másodperces könnyű állapot-lekérdező ciklus
        pollTimer = setInterval(async () => {
            if (!activeJobId || stepInFlight) return;
            try {
                const statusData = await apiFetch(`api/ai/jobs/${encodeURIComponent(activeJobId)}`);
                handleJobUpdate(statusData);
            } catch (err) {
                stopActiveAiPolling();
                setUiRunning(false);
                showToast(err.message || 'Megszakadt a kapcsolat az AI háttérmunkással.', 'error');
            }
        }, 1500);

        // Első azonnali ellenőrzés 450 ms után (időt hagyva a loopback indulásának)
        setTimeout(async () => {
            if (!activeJobId) return;
            try {
                const statusData = await apiFetch(`api/ai/jobs/${encodeURIComponent(activeJobId)}`);
                handleJobUpdate(statusData);
            } catch {
                // A következő poll ciklus kezeli
            }
        }, 450);
    } catch (err) {
        setUiRunning(false);
        showToast(err.message || 'Nem sikerült elindítani az AI generálást.', 'error', 6000);
    }
}

async function driveMicroStep(jobId, onState, setUiRunning) {
    if (stepInFlight || !jobId) return;
    stepInFlight = true;
    try {
        const stepRes = await apiFetch('api/ai/worker/step', {
            jsonBody: { job_id: jobId },
        });
        stepInFlight = false;
        onState(stepRes);
    } catch (err) {
        stepInFlight = false;
        stopActiveAiPolling();
        setUiRunning(false);
        showToast(err.message || 'Hiba az AI lépés végrehajtása közben.', 'error');
    }
}

export async function cancelActiveAiJob() {
    if (!activeJobId) return;
    const idToCancel = activeJobId;
    stopActiveAiPolling();

    try {
        await apiFetch(`api/ai/jobs/${encodeURIComponent(idToCancel)}/cancel`, { jsonBody: {} });
        showToast('AI generálás leállítva.', 'info');
    } catch (err) {
        showToast(err.message || 'Nem sikerült megszakítani a folyamatot.', 'error');
    }

    document.getElementById('ai-async-progress-panel')?.classList.add('hidden');
    const genBtn = document.getElementById('generate-button');
    if (genBtn) {
        genBtn.disabled = false;
        genBtn.classList.remove('opacity-50');
    }
}

function stopActiveAiPolling() {
    activeJobId = null;
    stepInFlight = false;
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}