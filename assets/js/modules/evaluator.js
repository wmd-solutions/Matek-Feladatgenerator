/**
 * =============================================================================
 * Mentési útvonal: assets/js/modules/evaluator.js
 * Funkció: Totózás (vak tippelgetés) és megoldás-kilesés ellen védett
 *          univerzális kiértékelő motor ("Küldetéspajzs"):
 *          1. Kitöltöttségi szűrő: üres feladatoknál nem árul el részmegoldást (és nem von le pajzsot).
 *          2. Változtatás-kényszer: változatlan lappal nem pazarolható el pajzs.
 *          3. 3 Pajzs + Csökkenő pontskála:
 *             - 1. próba (+10p): RADAR MÓD (csak az összes hibaszámot mutatja, nem ad ingyen kulcsot!) + 8 mp gondolkodási idő.
 *             - 2. próba (+6p): IRÁNYTŰ MÓD (a jó válaszokat zölddel lezárja, a hibás A–E tippeket kizárja) + 10 mp gondolkodási idő.
 *             - 3. próba (+3p): UTOLSÓ ESÉLY (hiba esetén a munkalap végleg lezárul 0 ponttal).
 *          4. Megoldások felfedése előtti figyelmeztetés: felfedés után a munkalap 0 pontosra zárul.
 * =============================================================================
 */

import { appState, confirmDialog, ProjectStore, showToast } from 'modules/app-state.js';
import {
    inspectDotTasks,
    inspectHandTasks,
    revealDotTasks,
    revealHandTasks,
    syncAllMultipleChoiceCards,
    syncClockRadioSolutions,
} from 'modules/interactive-tasks.js';

const ATTEMPT_REWARDS = { 1: 10, 2: 6, 3: 3 };
let savedUserAnswers = new Map();
let cooldownTimer = null;

export function resetEvaluationState(newInstanceId = '') {
    stopCheckCooldown();

    const container = document.getElementById('worksheet-pages-container');
    appState.instanceId = newInstanceId || container?.dataset.instanceId || '';
    appState.shieldsLeft = appState.maxShields;
    appState.attemptsUsed = 0;
    appState.worksheetLocked = false;
    appState.lastCheckedSignature = '';
    appState.cooldownUntil = 0;
    appState.solutionsRevealed = false;
    appState.isEvaluated = false;
    appState.solutionsEverRevealed = false;

    savedUserAnswers = new Map();
    document.body.classList.remove('show-solutions');

    const revealBtn = document.getElementById('reveal-button');
    if (revealBtn) {
        revealBtn.innerHTML = '<i class="fa-solid fa-eye"></i> Megoldások';
    }

    hideFeedbackBanners();
    updateShieldUi();
}

export function hideFeedbackBanners() {
    ['incomplete-alert', 'radar-alert', 'success-alert', 'error-alert', 'exhausted-alert', 'cheat-alert']
        .forEach((id) => document.getElementById(id)?.classList.add('hidden'));
}

function stopCheckCooldown() {
    if (cooldownTimer) {
        clearInterval(cooldownTimer);
        cooldownTimer = null;
    }
    appState.cooldownUntil = 0;
}

function startCheckCooldown(seconds) {
    stopCheckCooldown();
    appState.cooldownUntil = Date.now() + seconds * 1000;
    updateShieldUi();

    cooldownTimer = setInterval(() => {
        if (Date.now() >= appState.cooldownUntil) {
            stopCheckCooldown();
        }
        updateShieldUi();
    }, 250);
}

/**
 * Frissíti az Ellenőrzés gombot és a mellette lévő 3-pajzsos kijelzőt.
 */
export function updateShieldUi() {
    const checkBtn = document.getElementById('check-button');
    const shieldIcons = document.getElementById('shield-icons');
    const pointsLabel = document.getElementById('shield-points-label');

    if (shieldIcons) {
        const html = [0, 1, 2]
            .map((idx) => {
                const active = idx < appState.shieldsLeft && !appState.worksheetLocked;
                const colorCls = !active
                    ? 'text-slate-600 opacity-40'
                    : (appState.shieldsLeft === 1 ? 'text-amber-400 animate-pulse' : 'text-cyan-400');
                return `<i class="fa-solid fa-shield-halved ${colorCls}"></i>`;
            })
            .join('');
        shieldIcons.innerHTML = html;
    }

    if (pointsLabel) {
        if (appState.worksheetLocked) {
            pointsLabel.textContent = appState.solutionsEverRevealed && appState.attemptsUsed === 0
                ? '0p (Felfedve)'
                : 'Lezárva';
            pointsLabel.className = 'text-slate-400 font-bold';
        } else {
            const nextAttempt = appState.attemptsUsed + 1;
            const nextPts = ATTEMPT_REWARDS[nextAttempt] ?? 0;
            pointsLabel.textContent = `Max +${nextPts}p`;
            pointsLabel.className = nextAttempt === 1
                ? 'text-amber-300 font-extrabold'
                : (nextAttempt === 2 ? 'text-cyan-300 font-extrabold' : 'text-rose-300 font-extrabold');
        }
    }

    if (!checkBtn) return;

    if (appState.worksheetLocked) {
        checkBtn.disabled = true;
        checkBtn.innerHTML = '<i class="fa-solid fa-lock"></i> <span>Kiértékelve</span>';
        return;
    }

    const remainingCooldownSec = Math.ceil((appState.cooldownUntil - Date.now()) / 1000);
    if (remainingCooldownSec > 0) {
        checkBtn.disabled = true;
        checkBtn.innerHTML = `<i class="fa-solid fa-hourglass-half fa-spin"></i> <span>Gondold át! (${remainingCooldownSec} mp)</span>`;
        return;
    }

    checkBtn.disabled = false;
    checkBtn.innerHTML = '<i class="fa-solid fa-check-double"></i> <span>Ellenőrzés</span>';
}

function updateCheatBanner() {
    const cheatedCards = Array.from(
        document.querySelectorAll('.mc-task-card[data-cheated="1"], .zrinyi-task-card[data-cheated="1"], .ai-task-card[data-cheated="1"]')
    );
    const cheatAlert = document.getElementById('cheat-alert');
    const cheatDetail = document.getElementById('cheat-alert-detail');

    if (!cheatAlert || !cheatDetail) return false;

    if (cheatedCards.length === 0) {
        cheatAlert.classList.add('hidden');
        return false;
    }

    const nums = cheatedCards.map((c) => `${c.dataset.taskNum}.`);
    cheatDetail.textContent = `A magyarázatot még a kiértékelés előtt lenyitottad ennél a feladatnál: ${nums.join(', ')} feladat (így pont nem jár rá).`;
    cheatAlert.classList.remove('hidden');
    return true;
}

/**
 * Összegyűjti a munkalap összes feladatának kitöltöttségét, helyességét és ujjlenyomatát.
 * @param {ParentNode} container
 */
function analyzeWorksheet(container) {
    const signatureParts = [];
    const unansweredTargets = [];
    const correctTargets = [];
    const wrongTargets = [];

    // 1. Input[data-correct] mezők (számok, relációk, keresztrejtvény, óra DE/DU, Zrínyi/AI kártyák)
    const inputs = Array.from(container.querySelectorAll('input[data-correct]'));
    inputs.forEach((input, idx) => {
        const mcCard = input.closest('.mc-task-card, .zrinyi-task-card, .ai-task-card');
        const delSel = input.closest('.del-selector');
        const visualTarget = mcCard || delSel || input;

        visualTarget.classList.remove('unanswered-warn', 'kitoltetlen');
        input.classList.remove('hiba');

        const userVal = String(input.value || '').trim();
        const correctVal = String(input.dataset.correct || '').trim();
        signatureParts.push(`i${idx}:${userVal}`);

        if (userVal === '') {
            unansweredTargets.push({ type: mcCard ? 'mc' : (delSel ? 'del' : 'input'), input, visualTarget });
            return;
        }

        let isMatch = false;
        if (!Number.isNaN(Number(userVal)) && !Number.isNaN(Number(correctVal))) {
            isMatch = Number(userVal) === Number(correctVal);
        } else {
            isMatch = userVal === correctVal;
        }

        if (isMatch) {
            correctTargets.push({ type: mcCard ? 'mc' : (delSel ? 'del' : 'input'), input, visualTarget, userVal });
        } else {
            wrongTargets.push({ type: mcCard ? 'mc' : (delSel ? 'del' : 'input'), input, visualTarget, userVal });
        }
    });

    // 2. Labirintusok (.maze-grid)
    const mazes = Array.from(container.querySelectorAll('.maze-grid'));
    mazes.forEach((maze, mIdx) => {
        maze.classList.remove('unanswered-warn');
        let mazeHasError = false;
        let pathCellsTotal = 0;
        let selectedPathCells = 0;
        const selectedCoords = [];

        maze.querySelectorAll('.maze-cell').forEach((cell, cIdx) => {
            cell.classList.remove('hiba');
            const isPath = cell.dataset.isPath === '1';
            const isSelected = cell.classList.contains('user-selected');
            if (isPath) pathCellsTotal++;
            if (isSelected) {
                selectedCoords.push(cIdx);
                if (!isPath) {
                    mazeHasError = true;
                } else {
                    selectedPathCells++;
                }
            }
        });

        signatureParts.push(`m${mIdx}:${selectedCoords.join(',')}`);

        // Csak a START mező van kijelölve -> még nem lépett a labirintusban
        if (selectedCoords.length <= 1) {
            unansweredTargets.push({ type: 'maze', visualTarget: maze });
        } else if (!mazeHasError && selectedPathCells === pathCellsTotal) {
            correctTargets.push({ type: 'maze', visualTarget: maze });
        } else {
            wrongTargets.push({ type: 'maze', visualTarget: maze });
        }
    });

    // 3. Óvodás Pontösszekötő (.dot-task-wrap)
    inspectDotTasks(container).forEach((item) => {
        item.el.classList.remove('unanswered-warn', 'ring-2', 'ring-emerald-500', 'ring-rose-500');
        signatureParts.push(item.sig);
        if (!item.answered) {
            unansweredTargets.push({ type: 'dot', visualTarget: item.el });
        } else if (item.isOk) {
            correctTargets.push({ type: 'dot', visualTarget: item.el });
        } else {
            wrongTargets.push({ type: 'dot', visualTarget: item.el });
        }
    });

    // 4. Óvodás Kézjel / Halmazképző (.hand-task-card)
    inspectHandTasks(container).forEach((item) => {
        item.el.classList.remove('unanswered-warn', 'ring-2', 'ring-emerald-500', 'ring-rose-500');
        signatureParts.push(item.sig);
        if (!item.answered) {
            unansweredTargets.push({ type: 'hand', visualTarget: item.el });
        } else if (item.isOk) {
            correctTargets.push({ type: 'hand', visualTarget: item.el });
        } else {
            wrongTargets.push({ type: 'hand', visualTarget: item.el });
        }
    });

    return {
        totalCount: unansweredTargets.length + correctTargets.length + wrongTargets.length,
        signature: signatureParts.join('|'),
        unansweredTargets,
        correctTargets,
        wrongTargets,
    };
}

/**
 * Zárolja a helyesen megoldott elemeket (2. ellenőrzéstől vagy teljesítéskor).
 */
function lockVerifiedItems(items) {
    items.forEach(({ type, input, visualTarget }) => {
        if (type === 'input' && input) {
            input.setAttribute('readonly', 'readonly');
            input.classList.add('helyes-zarolt');
        } else if (type === 'mc' && visualTarget) {
            visualTarget.dataset.lockedCorrect = '1';
            visualTarget.dataset.locked = '1';
        } else if (type === 'del' && visualTarget) {
            visualTarget.dataset.lockedCorrect = '1';
            visualTarget.classList.add('helyes-zarolt-wrap', 'rounded-md');
            visualTarget.querySelectorAll('.del-radio').forEach((r) => {
                r.disabled = true;
            });
        } else if (visualTarget) {
            visualTarget.dataset.lockedCorrect = '1';
            visualTarget.classList.add('helyes-zarolt-wrap', 'ring-2', 'ring-emerald-500');
        }
    });
}

/**
 * Megjelöli a hibás elemeket, és 2. próbálkozásnál kizárja a már kipróbált hibás A–E opciót.
 */
function markWrongItems(items, eliminateMcChoice = false) {
    items.forEach(({ type, input, visualTarget, userVal }) => {
        if (type === 'mc' && visualTarget && input) {
            if (eliminateMcChoice && userVal) {
                const wrongBtn = visualTarget.querySelector(`.mc-opt-btn[data-letter="${userVal}"], .zrinyi-opt-btn[data-letter="${userVal}"], .ai-opt-btn[data-letter="${userVal}"]`);
                if (wrongBtn) {
                    wrongBtn.dataset.eliminated = '1';
                }
                visualTarget.dataset.userChoice = '';
                input.value = '';
                input.classList.add('hiba');
            } else {
                input.classList.add('hiba');
            }
        } else if ((type === 'input' || type === 'del') && input) {
            input.classList.add('hiba');
            if (type === 'del' && visualTarget) {
                visualTarget.classList.add('ring-2', 'ring-rose-500', 'rounded-md');
            }
        } else if (type === 'maze' && visualTarget) {
            visualTarget.querySelectorAll('.maze-cell.user-selected').forEach((cell) => {
                if (cell.dataset.isPath !== '1') {
                    cell.classList.add('hiba');
                }
            });
        } else if (visualTarget) {
            visualTarget.classList.add('ring-2', 'ring-rose-500');
        }
    });
}

function lockAllInputsForFinalState(container) {
    appState.worksheetLocked = true;
    stopCheckCooldown();
    container.querySelectorAll('input.answer-box').forEach((inp) => inp.setAttribute('readonly', 'readonly'));
    container.querySelectorAll('.del-radio').forEach((r) => {
        r.disabled = true;
    });
    syncAllMultipleChoiceCards(container);
    updateShieldUi();
}

export async function evaluateCurrentWorksheet() {
    if (appState.solutionsRevealed) {
        showToast('A megoldások jelenleg láthatóak!', 'info');
        return;
    }

    if (appState.worksheetLocked) {
        showToast('Ez a feladatlap már lezárult. Kattints a Generálás gombra egy új küldetésért!', 'info');
        return;
    }

    const remainingCooldown = Math.ceil((appState.cooldownUntil - Date.now()) / 1000);
    if (remainingCooldown > 0) {
        showToast(`Gondold át a hibákat! Még ${remainingCooldown} másodperc a következő ellenőrzésig.`, 'warning');
        return;
    }

    const container = document.getElementById('worksheet-pages-container') || document;
    const analysis = analyzeWorksheet(container);

    if (analysis.totalCount === 0) {
        showToast('Nincs ellenőrizhető feladat a munkalapon. Először kattints a Generálás gombra!', 'warning');
        return;
    }

    hideFeedbackBanners();

    // 1. VÉDELEM: Kitöltöttségi ellenőrzés (részleges szondázás / egyesével totózás tiltása)
    if (analysis.unansweredTargets.length > 0) {
        analysis.unansweredTargets.forEach(({ type, input, visualTarget }) => {
            if (type === 'input' && input) {
                input.classList.add('kitoltetlen');
            } else if (visualTarget) {
                visualTarget.classList.add('unanswered-warn');
            }
        });

        const countSpan = document.getElementById('incomplete-count');
        if (countSpan) countSpan.textContent = String(analysis.unansweredTargets.length);
        document.getElementById('incomplete-alert')?.classList.remove('hidden');

        showToast(
            `Még ${analysis.unansweredTargets.length} feladat üres! Töltsd ki mindet az ellenőrzéshez (pajzs nem veszett el).`,
            'warning'
        );
        analysis.unansweredTargets[0]?.visualTarget?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }

    // 2. VÉDELEM: Változtatás-kényszer (ne veszítsen pajzsot véletlen dupla kattintással)
    if (appState.lastCheckedSignature !== '' && analysis.signature === appState.lastCheckedSignature) {
        showToast('Még nem módosítottál egyetlen választ sem az előző ellenőrzés óta!', 'warning');
        return;
    }

    appState.lastCheckedSignature = analysis.signature;
    appState.isEvaluated = true;
    appState.attemptsUsed++;
    appState.shieldsLeft = Math.max(0, appState.maxShields - appState.attemptsUsed);

    const attemptNum = appState.attemptsUsed;
    const errorCount = analysis.wrongTargets.length;
    const hasCheated = updateCheatBanner();

    const form = document.getElementById('worksheet-settings-form');
    const wsId = form?.dataset.worksheetId || 'worksheet';
    const wsTitle = container.dataset.worksheetTitle || 'Feladatlap';
    const instanceId = appState.instanceId || container.dataset.instanceId || '';

    // ESET A: HIBÁTLAN MEGOLDÁS!
    if (errorCount === 0) {
        lockVerifiedItems(analysis.correctTargets);
        lockAllInputsForFinalState(container);

        const baseReward = ATTEMPT_REWARDS[attemptNum] ?? 0;
        const awarded = await ProjectStore.awardEvaluation({
            worksheetId: wsId,
            worksheetTitle: wsTitle,
            instanceId,
            attemptNumber: attemptNum,
            pointsAwarded: baseReward,
            errorCount: 0,
            cheated: hasCheated,
        });

        const titleEl = document.getElementById('success-alert-title');
        const detailEl = document.getElementById('success-alert-detail');
        if (titleEl) {
            titleEl.textContent = attemptNum === 1
                ? 'Elsőre hibátlan megoldás! Arany fokozat!'
                : (attemptNum === 2 ? 'Szép javítás! Második próbálkozásra hibátlan!' : 'Kitartó munka! Utolsó pajzzsal sikerült kijavítani!');
        }
        if (detailEl) {
            detailEl.textContent = hasCheated
                ? 'Minden válasz helyes, de a levezetés előzetes megnyitása miatt 0 pont járt.'
                : `Minden feladat helyes — +${awarded} küldetéspont jóváírva!`;
        }

        document.getElementById('success-alert')?.classList.remove('hidden');
        showToast(hasCheated ? 'Hibátlan (puskázással 0 pont).' : `Hibátlan megoldás! +${awarded} pont!`, 'success');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    // ESET B: 1. PRÓBÁLKOZÁS HIBÁVAL -> RADAR MÓD (nem árulja el egyenként a hibákat totózáshoz!)
    if (attemptNum === 1) {
        if (analysis.totalCount === 1) {
            markWrongItems(analysis.wrongTargets, true);
            appState.lastCheckedSignature = '';
        }
        syncAllMultipleChoiceCards(container);

        const radarCnt = document.getElementById('radar-error-count');
        if (radarCnt) radarCnt.textContent = String(errorCount);
        document.getElementById('radar-alert')?.classList.remove('hidden');

        startCheckCooldown(8);
        showToast(`Radar: ${errorCount} hibás válasz van a lapon! Nézd át (még 2 pajzsod maradt).`, 'warning', 5000);
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    // ESET C: 2. PRÓBÁLKOZÁS HIBÁVAL -> IRÁNYTŰ MÓD (helyesek zárolása + hibás A-E opció kizárása)
    if (attemptNum === 2) {
        lockVerifiedItems(analysis.correctTargets);
        markWrongItems(analysis.wrongTargets, true);
        appState.lastCheckedSignature = analyzeWorksheet(container).signature;
        markWrongItems(analysis.wrongTargets, false);
        syncAllMultipleChoiceCards(container);

        const errSpan = document.getElementById('error-count');
        if (errSpan) errSpan.textContent = String(errorCount);
        document.getElementById('error-alert')?.classList.remove('hidden');

        startCheckCooldown(10);
        showToast(`${errorCount} hiba maradt! A jókat lezártuk — már csak 1 utolsó pajzsod maradt!`, 'error', 5500);
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    // ESET D: 3. (UTOLSÓ) PRÓBÁLKOZÁS IS HIBÁS -> PAJZSOK ELFOGYTAK, MUNKALAP LEZÁRÁSA!
    lockVerifiedItems(analysis.correctTargets);
    markWrongItems(analysis.wrongTargets, false);
    lockAllInputsForFinalState(container);

    await ProjectStore.awardEvaluation({
        worksheetId: wsId,
        worksheetTitle: wsTitle,
        instanceId,
        attemptNumber: attemptNum,
        pointsAwarded: 0,
        errorCount,
        cheated: hasCheated,
    });

    const exhSpan = document.getElementById('exhausted-error-count');
    if (exhSpan) exhSpan.textContent = String(errorCount);
    document.getElementById('exhausted-alert')?.classList.remove('hidden');
    showToast('Elfogyott mind a 3 ellenőrzési pajzs — a munkalap lezárult (0p).', 'error', 6000);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

export async function toggleRevealSolutions() {
    // Ha még aktív (pontszerzésre alkalmas) a munkalap, megerősítést kérünk, mert a felfedés 0 pontra zárja!
    if (!appState.worksheetLocked && !appState.solutionsEverRevealed) {
        const { confirmed } = await confirmDialog({
            title: 'Megoldások felfedése (0 pont)',
            message: 'Ha most megnézed a megoldásokat, ezen a feladatlapon az ellenőrzés lezárul és már nem szerezhetsz rá pontot. Biztosan felfeded a megoldásokat?',
            requirePassword: false,
            confirmLabel: 'Igen, mutasd a megoldásokat',
        });
        if (!confirmed) return;
    }

    const container = document.getElementById('worksheet-pages-container') || document;
    const inputs = container.querySelectorAll('input[data-correct]');
    const revealBtn = document.getElementById('reveal-button');

    appState.solutionsRevealed = !appState.solutionsRevealed;
    appState.isEvaluated = true;
    appState.solutionsEverRevealed = true;
    appState.worksheetLocked = true;
    appState.shieldsLeft = 0;
    stopCheckCooldown();
    hideFeedbackBanners();
    updateShieldUi();

    if (appState.solutionsRevealed) {
        if (revealBtn) {
            revealBtn.innerHTML = '<i class="fa-solid fa-eye-slash"></i> Elrejtés';
        }
        document.body.classList.add('show-solutions');

        inputs.forEach((input, idx) => {
            if (!savedUserAnswers.has(idx)) {
                savedUserAnswers.set(idx, input.value);
            }
            input.value = input.dataset.correct;
            input.classList.remove('hiba', 'kitoltetlen');
            input.classList.add('megoldas');
            input.setAttribute('readonly', 'readonly');
        });

        syncClockRadioSolutions(true);
        revealDotTasks(true);
        revealHandTasks(true);
    } else {
        if (revealBtn) {
            revealBtn.innerHTML = '<i class="fa-solid fa-eye"></i> Megoldások';
        }
        document.body.classList.remove('show-solutions');

        inputs.forEach((input, idx) => {
            input.value = savedUserAnswers.has(idx) ? savedUserAnswers.get(idx) : '';
            input.classList.remove('megoldas');
            input.setAttribute('readonly', 'readonly');
        });

        syncClockRadioSolutions(false);
        revealDotTasks(false);
        revealHandTasks(false);
    }

    syncAllMultipleChoiceCards(container);
}