/**
 * =============================================================================
 * Mentési útvonal: assets/js/modules/interactive-tasks.js
 * Funkció: Minden interaktív feladatlap kliensoldali vezérlése (SSR és AJAX
 *          dinamikus újragenerálás után egyaránt működik!), totózás elleni
 *          tételes zárolással és kizárt válaszlehetőség kezeléssel:
 *          - Labirintusok (.maze-cell)
 *          - Zrínyi & AI feleletválasztós kártyák (.mc-task-card) + Puskázás-figyelő
 *          - Óra gyakorlás DE/DU választó (.del-radio)
 *          - Mértékegység típus szűrőváltó
 *          - Óvodás Pontösszekötő SVG (.copy-interactive-svg)
 *          - Óvodás Vonalvezető HTML5 Canvas (.trace-canvas)
 *          - Óvodás Kézjel-színező és Konva.js szabadkézi halmazképző
 *          - Blokkprogramozás (Code.org stílusú Drag & Drop AST futtató + Csapda modál)
 * =============================================================================
 */

import { appState, ProjectStore, showToast } from 'modules/app-state.js';

let globalDelegationBound = false;
let activeCrayonColor = '#ef4444';
const dotState = { selected: {}, lines: {} };
const konvaRegistry = new Map();

/**
 * Szinkronizálja egyetlen Zrínyi / AI feleletválasztós kártya vizuális állapotát.
 * @param {HTMLElement} card
 */
export function syncMultipleChoiceCard(card) {
    const input = card.querySelector('.mc-answer-input, .zrinyi-answer-input, .ai-answer-input');
    if (!input) return;

    const correct = String(input.dataset.correct || '').trim();
    const userChoice = String(card.dataset.userChoice || '').trim();
    const isLockedCorrect = card.dataset.lockedCorrect === '1';
    const revealedNow = appState.solutionsRevealed
        || document.body.classList.contains('show-solutions')
        || input.classList.contains('megoldas');
    const hasError = input.classList.contains('hiba');
    const hasCheated = card.dataset.cheated === '1';

    if (appState.solutionsEverRevealed || appState.worksheetLocked || isLockedCorrect) {
        card.dataset.locked = '1';
    }

    card.classList.toggle('helyes-zarolt', isLockedCorrect && !revealedNow);

    const cheatBadge = card.querySelector('.mc-cheat-badge, .zrinyi-cheat-badge, .ai-cheat-badge');
    if (cheatBadge) cheatBadge.classList.toggle('hidden', !hasCheated);

    const cheatNote = card.querySelector('.mc-cheat-note, .zrinyi-cheat-note, .ai-cheat-note');
    if (cheatNote) cheatNote.classList.toggle('hidden', !hasCheated);

    const showUnanswered = !revealedNow && hasError && userChoice === '';
    card.classList.toggle('unanswered-error', showUnanswered);

    card.querySelectorAll('.mc-opt-btn, .zrinyi-opt-btn, .ai-opt-btn').forEach((btn) => {
        const letter = btn.dataset.letter;
        const isEliminated = btn.dataset.eliminated === '1';
        const wantSelected = !revealedNow && !isLockedCorrect && letter === userChoice;
        const wantCorrect = (revealedNow || isLockedCorrect) && letter === correct;
        const wantWrong = !isEliminated
            && userChoice !== ''
            && userChoice !== correct
            && letter === userChoice
            && (revealedNow || hasError);

        btn.classList.toggle('is-eliminated', isEliminated && !revealedNow);
        btn.classList.toggle('selected', wantSelected);
        btn.classList.toggle('is-correct', wantCorrect);
        btn.classList.toggle('is-wrong', wantWrong);

        if (appState.solutionsEverRevealed || appState.worksheetLocked || isLockedCorrect || isEliminated) {
            btn.disabled = true;
        } else {
            btn.disabled = false;
        }
    });

    const details = card.querySelector('.mc-explanation, .zrinyi-explanation, .ai-explanation');
    if (details && revealedNow && !details.open) {
        details.dataset.programmatic = '1';
        details.open = true;
        setTimeout(() => {
            delete details.dataset.programmatic;
        }, 20);
    }
}

export function syncAllMultipleChoiceCards(root = document) {
    root.querySelectorAll('.mc-task-card, .zrinyi-task-card, .ai-task-card').forEach(syncMultipleChoiceCard);
}

/**
 * Tételes állapot-lekérdezés a Pontösszekötő kártyákhoz (kitöltöttség, aláírás, helyesség).
 * @param {ParentNode} root
 */
export function inspectDotTasks(root = document) {
    return Array.from(root.querySelectorAll('.dot-task-wrap')).map((wrap) => {
        const taskId = wrap.dataset.taskId;
        let targetLines = [];
        try {
            targetLines = JSON.parse(wrap.dataset.targetLines || '[]');
        } catch {
            targetLines = [];
        }
        const drawn = dotState.lines[taskId] || [];
        const targetEdges = targetLines.map(
            (l) => `${Math.min(l.x1, l.x2)},${Math.min(l.y1, l.y2)}-${Math.max(l.x1, l.x2)},${Math.max(l.y1, l.y2)}`
        );
        const drawnEdges = drawn.map((l) => l.key).sort();

        let isOk = targetEdges.length > 0 && targetEdges.length === drawnEdges.length;
        if (isOk) {
            for (const te of targetEdges) {
                if (!drawnEdges.includes(te)) {
                    isOk = false;
                    break;
                }
            }
        }

        return {
            el: wrap,
            answered: drawnEdges.length > 0,
            isOk,
            sig: `dot:${taskId}=${drawnEdges.join(';')}`,
        };
    });
}

export function revealDotTasks(show) {
    document.querySelectorAll('.copy-sol-layer').forEach((layer) => {
        layer.style.display = show ? 'block' : 'none';
    });
}

/**
 * Tételes állapot-lekérdezés az Óvodás kézjel / halmazképző kártyákhoz.
 * @param {ParentNode} root
 */
export function inspectHandTasks(root = document) {
    return Array.from(root.querySelectorAll('.hand-task-card')).map((card) => {
        const submode = card.dataset.submode;
        const targetNum = parseInt(card.dataset.targetNum || '1', 10);
        const taskId = card.dataset.taskId || '';

        if (submode === 'ikonkereso') {
            let allTargetOk = true;
            const coloredIdx = [];
            card.querySelectorAll('.colorable-item').forEach((it, idx) => {
                const isTarget = it.dataset.isTarget === '1';
                const isColored = it.classList.contains('colored');
                if (isColored) coloredIdx.push(idx);
                if (isTarget && !isColored) allTargetOk = false;
                if (!isTarget && isColored) allTargetOk = false;
            });
            return {
                el: card,
                answered: coloredIdx.length > 0,
                isOk: allTargetOk && coloredIdx.length === targetNum,
                sig: `hand:${taskId}=${coloredIdx.join(',')}`,
            };
        }

        if (submode === 'szinezo') {
            const coloredIdx = [];
            card.querySelectorAll('.colorable-item').forEach((it, idx) => {
                if (it.classList.contains('colored')) coloredIdx.push(idx);
            });
            return {
                el: card,
                answered: coloredIdx.length > 0,
                isOk: coloredIdx.length === targetNum,
                sig: `hand:${taskId}=${coloredIdx.join(',')}`,
            };
        }

        const circledIdx = [];
        card.querySelectorAll('.empty-circle-item').forEach((c, idx) => {
            if (c.classList.contains('circled-active')) circledIdx.push(idx);
        });
        const stageEntry = konvaRegistry.get(`konva_${taskId}`);
        const lineCount = stageEntry ? stageEntry.layer.getChildren().length : 0;
        const answered = circledIdx.length > 0 || lineCount > 0;
        const isOk = (circledIdx.length > 0 && circledIdx.length % targetNum === 0) || lineCount > 0;

        return {
            el: card,
            answered,
            isOk,
            sig: `hand:${taskId}=${circledIdx.join(',')}|L${lineCount}`,
        };
    });
}

export function revealHandTasks(show) {
    document.querySelectorAll('.hand-task-card').forEach((card) => {
        const submode = card.dataset.submode;
        const targetNum = parseInt(card.dataset.targetNum || '1', 10);

        if (submode === 'ikonkereso') {
            card.querySelectorAll('.colorable-item').forEach((it) => {
                const shouldColor = show && it.dataset.isTarget === '1';
                it.style.backgroundColor = shouldColor ? '#10b981' : '';
                it.style.color = shouldColor ? '#ffffff' : '';
                it.classList.toggle('colored', shouldColor);
            });
        } else if (submode === 'szinezo') {
            card.querySelectorAll('.colorable-item').forEach((it, idx) => {
                const shouldColor = show && idx < targetNum;
                it.style.backgroundColor = shouldColor ? '#10b981' : '';
                it.style.color = shouldColor ? '#ffffff' : '';
                it.classList.toggle('colored', shouldColor);
            });
        } else {
            card.querySelectorAll('.empty-circle-item').forEach((c, idx) => {
                c.classList.toggle('circled-active', Boolean(show && idx < targetNum));
            });
        }
    });
}

/**
 * Óra gyakorlás DE/DU rádiógombjainak szinkronizálása Megoldások felfedésekor.
 * @param {boolean} show
 */
export function syncClockRadioSolutions(show) {
    document.querySelectorAll('.del-selector').forEach((sel) => {
        const hiddenInp = sel.querySelector('.del-input');
        if (!hiddenInp) return;
        const targetVal = show ? hiddenInp.dataset.correct : (sel.dataset.savedRadio || '');
        if (show) {
            const currentChecked = sel.querySelector('.del-radio:checked');
            sel.dataset.savedRadio = currentChecked ? currentChecked.value : '';
            hiddenInp.classList.remove('hiba');
        }
        sel.querySelectorAll('.del-radio').forEach((r) => {
            r.checked = r.value === targetVal;
        });
    });
}

/**
 * Inicializálja a konténerben található összes interaktív feladat-komponenst.
 * Hívható oldalbetöltéskor ÉS AJAX újragenerálás után is!
 *
 * @param {ParentNode} root
 */
export function initInteractiveTasks(root = document) {
    bindGlobalDelegatedEventsOnce();
    initUnitFilterSwitcher();
    initExplanationCheatTrackers(root);
    initDotConnectTasks(root);
    initTraceCanvases(root);
    initKonvaHalmazStages(root);
    initBlockProgrammingInstances(root);
}

function bindGlobalDelegatedEventsOnce() {
    if (globalDelegationBound) return;
    globalDelegationBound = true;

    // Kitöltetlen sárga figyelmeztetés azonnali levétele gépeléskor
    document.addEventListener('input', (e) => {
        const inp = e.target.closest('input.answer-box');
        if (inp) {
            inp.classList.remove('kitoltetlen', 'hiba');
        }
    });

    document.addEventListener('click', (e) => {
        // 1. Labirintus cella kattintás
        const mazeCell = e.target.closest('.maze-cell');
        if (mazeCell && !appState.solutionsRevealed && !appState.worksheetLocked) {
            const mazeGrid = mazeCell.closest('.maze-grid');
            if (mazeGrid?.dataset.lockedCorrect === '1') return;
            mazeGrid?.classList.remove('unanswered-warn');

            const entry = mazeCell.querySelector('.maze-entry');
            const math = mazeCell.querySelector('.maze-math');
            if ((entry && entry.textContent.trim() === 'START') || (math && math.textContent.trim() === 'START')) {
                mazeCell.classList.add('user-selected');
                return;
            }
            mazeCell.classList.toggle('user-selected');
            mazeCell.classList.remove('hiba');
            return;
        }

        // 2. Zrínyi & AI feleletválasztós gomb kattintás
        const mcBtn = e.target.closest('.mc-opt-btn, .zrinyi-opt-btn, .ai-opt-btn');
        if (mcBtn) {
            if (appState.solutionsEverRevealed || appState.solutionsRevealed || appState.worksheetLocked) return;
            if (mcBtn.dataset.eliminated === '1') return;

            const card = mcBtn.closest('.mc-task-card, .zrinyi-task-card, .ai-task-card');
            if (!card || card.dataset.locked === '1' || card.dataset.lockedCorrect === '1') return;

            const input = card.querySelector('.mc-answer-input, .zrinyi-answer-input, .ai-answer-input');
            if (!input) return;
            card.classList.remove('unanswered-warn');
            card.dataset.userChoice = mcBtn.dataset.letter;
            input.value = mcBtn.dataset.letter;
            input.classList.remove('hiba');
            syncMultipleChoiceCard(card);
            return;
        }

        // 3. Óvodás zsírkréta színválasztó
        const crayon = e.target.closest('#global-crayons .crayon-dot');
        if (crayon) {
            document.querySelectorAll('#global-crayons .crayon-dot').forEach((d) => d.classList.remove('active'));
            crayon.classList.add('active');
            activeCrayonColor = crayon.dataset.color || '#ef4444';
            return;
        }

        // 4. Óvodás színezhető ikonok
        const colorItem = e.target.closest('.colorable-item');
        if (colorItem && !appState.solutionsRevealed && !appState.worksheetLocked) {
            const parentCard = colorItem.closest('.hand-task-card');
            if (parentCard?.dataset.lockedCorrect === '1') return;
            parentCard?.classList.remove('unanswered-warn');

            if (activeCrayonColor === '#ffffff') {
                colorItem.style.backgroundColor = '';
                colorItem.style.color = '';
                colorItem.classList.remove('colored');
            } else {
                colorItem.style.backgroundColor = activeCrayonColor;
                colorItem.style.color = '#ffffff';
                colorItem.classList.add('colored');
            }
            return;
        }

        // 5. Színező sor visszaállítása
        const resetColorBtn = e.target.closest('.reset-row-color');
        if (resetColorBtn && !appState.worksheetLocked) {
            const targetId = resetColorBtn.dataset.target;
            const card = document.getElementById(`card_${targetId}`);
            if (card?.dataset.lockedCorrect === '1') return;

            const grid = document.getElementById(`grid_${targetId}`);
            if (grid) {
                grid.querySelectorAll('.colorable-item').forEach((it) => {
                    it.style.backgroundColor = '';
                    it.style.color = '';
                    it.classList.remove('colored');
                });
            }
            card?.classList.remove('ring-2', 'ring-emerald-500', 'ring-rose-500', 'unanswered-warn');
            return;
        }

        // 6. Konva halmazképző törlése
        const clearKonvaBtn = e.target.closest('.clear-konva-btn');
        if (clearKonvaBtn && !appState.worksheetLocked) {
            const targetId = clearKonvaBtn.dataset.target;
            const card = document.getElementById(`card_${targetId}`);
            if (card?.dataset.lockedCorrect === '1') return;

            const entry = konvaRegistry.get(`konva_${targetId}`);
            if (entry) {
                entry.layer.destroyChildren();
                entry.layer.batchDraw();
            }
            document.getElementById(`wrap_${targetId}`)?.querySelectorAll('.empty-circle-item').forEach((c) => {
                c.classList.remove('circled-active');
            });
            card?.classList.remove('ring-2', 'ring-emerald-500', 'ring-rose-500', 'unanswered-warn');
        }
    });

    // Óra gyakorlás DE / DU rádiógomb változás
    document.addEventListener('change', (e) => {
        const delRadio = e.target.closest('.del-radio');
        if (delRadio && !appState.worksheetLocked) {
            const sel = delRadio.closest('.del-selector');
            if (sel?.dataset.lockedCorrect === '1') return;
            sel?.classList.remove('unanswered-warn');
            const hiddenInp = sel?.querySelector('.del-input');
            if (hiddenInp) {
                hiddenInp.value = delRadio.value;
                hiddenInp.classList.remove('hiba');
            }
        }
    });
}

function initUnitFilterSwitcher() {
    const typeSelect = document.getElementById('f_mertek_tipus');
    if (!typeSelect || typeSelect.dataset.bound === '1') return;
    typeSelect.dataset.bound = '1';

    const syncVisibility = () => {
        const current = typeSelect.value;
        document.querySelectorAll('[data-unit-group]').forEach((el) => {
            const match = el.dataset.unitGroup === current;
            el.classList.toggle('hidden', !match);
            el.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
                cb.disabled = !match;
            });
        });
    };

    typeSelect.addEventListener('change', syncVisibility);
    syncVisibility();
}

function initExplanationCheatTrackers(root) {
    root.querySelectorAll('.mc-explanation, .zrinyi-explanation, .ai-explanation').forEach((details) => {
        if (details.dataset.bound === '1') return;
        details.dataset.bound = '1';

        details.addEventListener('toggle', () => {
            if (
                details.open
                && !appState.isEvaluated
                && !appState.solutionsEverRevealed
                && details.dataset.programmatic !== '1'
            ) {
                const card = details.closest('.mc-task-card, .zrinyi-task-card, .ai-task-card');
                if (card) {
                    card.dataset.cheated = '1';
                    syncMultipleChoiceCard(card);
                }
            }
        });
    });
}

function initDotConnectTasks(root) {
    root.querySelectorAll('.copy-interactive-svg').forEach((svg) => {
        if (svg.dataset.bound === '1') return;
        svg.dataset.bound = '1';

        const taskId = svg.dataset.taskId;
        dotState.lines[taskId] = [];
        dotState.selected[taskId] = null;

        svg.querySelectorAll('.copy-dot-node').forEach((dot) => {
            dot.addEventListener('click', (e) => {
                e.stopPropagation();
                const wrap = document.getElementById(`wrap_${taskId}`);
                if (appState.solutionsRevealed || appState.worksheetLocked || wrap?.dataset.lockedCorrect === '1') return;
                wrap?.classList.remove('unanswered-warn');

                const x = parseInt(dot.dataset.x, 10);
                const y = parseInt(dot.dataset.y, 10);
                const cx = parseFloat(dot.dataset.cx);
                const cy = parseFloat(dot.dataset.cy);
                const prev = dotState.selected[taskId];

                if (!prev) {
                    dotState.selected[taskId] = { x, y, cx, cy, el: dot };
                    dot.classList.add('selected-dot');
                    return;
                }

                if (prev.x === x && prev.y === y) {
                    prev.el.classList.remove('selected-dot');
                    dotState.selected[taskId] = null;
                    return;
                }

                const edgeKey = `${Math.min(prev.x, x)},${Math.min(prev.y, y)}-${Math.max(prev.x, x)},${Math.max(prev.y, y)}`;
                const exists = dotState.lines[taskId].some((l) => l.key === edgeKey);

                if (!exists) {
                    dotState.lines[taskId].push({ x1: prev.x, y1: prev.y, x2: x, y2: y, key: edgeKey });
                    const lineEl = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                    lineEl.setAttribute('x1', String(prev.cx));
                    lineEl.setAttribute('y1', String(prev.cy));
                    lineEl.setAttribute('x2', String(cx));
                    lineEl.setAttribute('y2', String(cy));
                    lineEl.setAttribute('class', 'user-drawn-line');
                    lineEl.dataset.key = edgeKey;

                    lineEl.addEventListener('click', (le) => {
                        le.stopPropagation();
                        if (appState.worksheetLocked || wrap?.dataset.lockedCorrect === '1') return;
                        dotState.lines[taskId] = dotState.lines[taskId].filter((ul) => ul.key !== edgeKey);
                        lineEl.remove();
                    });

                    document.getElementById(`user_${taskId}`)?.appendChild(lineEl);
                }

                prev.el.classList.remove('selected-dot');
                dot.classList.add('selected-dot');
                dotState.selected[taskId] = { x, y, cx, cy, el: dot };
            });
        });
    });

    root.querySelectorAll('.dot-clear-btn').forEach((btn) => {
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', () => {
            if (appState.worksheetLocked) return;
            const taskId = btn.dataset.target;
            const wrap = document.getElementById(`wrap_${taskId}`);
            if (wrap?.dataset.lockedCorrect === '1') return;

            dotState.lines[taskId] = [];
            const layer = document.getElementById(`user_${taskId}`);
            if (layer) layer.innerHTML = '';
            if (dotState.selected[taskId]?.el) {
                dotState.selected[taskId].el.classList.remove('selected-dot');
            }
            dotState.selected[taskId] = null;
            wrap?.classList.remove('ring-2', 'ring-emerald-500', 'ring-rose-500', 'unanswered-warn');
        });
    });
}

function initTraceCanvases(root) {
    const canvasMap = new Map();

    root.querySelectorAll('.trace-canvas').forEach((canvas) => {
        if (canvas.dataset.bound === '1') return;
        canvas.dataset.bound = '1';

        const ctx = canvas.getContext('2d');
        let drawing = false;

        const resize = () => {
            const rect = canvas.getBoundingClientRect();
            if (rect.width === 0 || rect.height === 0) return;
            const tmp = document.createElement('canvas');
            tmp.width = canvas.width;
            tmp.height = canvas.height;
            if (canvas.width > 0 && canvas.height > 0) {
                tmp.getContext('2d').drawImage(canvas, 0, 0);
            }
            canvas.width = rect.width;
            canvas.height = rect.height;
            if (tmp.width > 0 && tmp.height > 0) {
                ctx.drawImage(tmp, 0, 0, canvas.width, canvas.height);
            }
            ctx.lineWidth = 4;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#22d3ee';
        };

        window.addEventListener('resize', resize);
        setTimeout(resize, 60);

        const getPos = (e) => {
            const rect = canvas.getBoundingClientRect();
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return { x: clientX - rect.left, y: clientY - rect.top };
        };

        const start = (e) => {
            drawing = true;
            ctx.lineWidth = 4;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0ea5e9';
            ctx.beginPath();
            const pos = getPos(e);
            ctx.moveTo(pos.x, pos.y);
        };

        const move = (e) => {
            if (!drawing) return;
            const pos = getPos(e);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
        };

        const stop = () => {
            drawing = false;
        };

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        window.addEventListener('mouseup', stop);
        canvas.addEventListener('touchstart', (e) => { e.preventDefault(); start(e); }, { passive: false });
        canvas.addEventListener('touchmove', (e) => { e.preventDefault(); move(e); }, { passive: false });
        window.addEventListener('touchend', stop);

        canvasMap.set(canvas.id, () => ctx.clearRect(0, 0, canvas.width, canvas.height));
    });

    root.querySelectorAll('.trace-clear-btn').forEach((btn) => {
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', () => {
            const clearFn = canvasMap.get(btn.dataset.target);
            if (clearFn) clearFn();
        });
    });
}

function initKonvaHalmazStages(root) {
    const stages = root.querySelectorAll('.konva-halmaz-stage');
    if (stages.length === 0) return;

    const mount = () => {
        if (typeof window.Konva === 'undefined') {
            setTimeout(mount, 150);
            return;
        }

        stages.forEach((stageContainer) => {
            if (stageContainer.dataset.bound === '1') return;
            stageContainer.dataset.bound = '1';

            const parentWrap = stageContainer.closest('.halmaz-circles-container');
            if (!parentWrap) return;

            const stage = new window.Konva.Stage({
                container: stageContainer,
                width: parentWrap.offsetWidth || 680,
                height: parentWrap.offsetHeight || 200,
            });
            const layer = new window.Konva.Layer();
            stage.add(layer);

            let isDrawing = false;
            let currentLine = null;

            stage.on('mousedown touchstart', () => {
                const parentCard = parentWrap.closest('.hand-task-card');
                if (appState.worksheetLocked || parentCard?.dataset.lockedCorrect === '1') return;
                parentCard?.classList.remove('unanswered-warn');

                isDrawing = true;
                const pos = stage.getPointerPosition();
                currentLine = new window.Konva.Line({
                    stroke: activeCrayonColor === '#ffffff' ? '#0ea5e9' : activeCrayonColor,
                    strokeWidth: 4,
                    lineCap: 'round',
                    lineJoin: 'round',
                    tension: 0.45,
                    points: [pos.x, pos.y],
                });
                layer.add(currentLine);
            });

            stage.on('mousemove touchmove', () => {
                if (!isDrawing || !currentLine) return;
                const pos = stage.getPointerPosition();
                currentLine.points(currentLine.points().concat([pos.x, pos.y]));
                layer.batchDraw();
            });

            stage.on('mouseup touchend', (e) => {
                if (!isDrawing) return;
                isDrawing = false;
                if (currentLine && currentLine.points().length <= 4) {
                    const evt = e.evt;
                    const cx = evt.clientX || (evt.changedTouches && evt.changedTouches[0]?.clientX);
                    const cy = evt.clientY || (evt.changedTouches && evt.changedTouches[0]?.clientY);
                    if (cx && cy) {
                        const under = document.elementsFromPoint(cx, cy);
                        const circle = under.find((el) => el.classList.contains('empty-circle-item'));
                        if (circle) circle.classList.toggle('circled-active');
                    }
                    currentLine.destroy();
                    layer.batchDraw();
                }
            });

            konvaRegistry.set(stageContainer.id, { stage, layer });
        });
    };

    setTimeout(mount, 80);
}

function initBlockProgrammingInstances(root) {
    root.querySelectorAll('.bp-instance').forEach((instance) => {
        if (instance.dataset.bound === '1') return;
        instance.dataset.bound = '1';

        const mazeData = JSON.parse(instance.dataset.bpMaze || '{}');
        const initialTraps = JSON.parse(instance.dataset.bpTraps || '[]');
        const isHard = instance.dataset.bpHard === '1';

        const grid = mazeData.grid || [[0]];
        const w = mazeData.w || 5;
        const h = mazeData.h || 5;
        const goalX = w - 1;
        const goalY = h - 1;

        let curX = 0;
        let curY = 0;
        let facing = 1; // 0=Fel, 1=Jobb, 2=Le, 3=Bal
        const dirs = [[0, -1], [1, 0], [0, 1], [-1, 0]];
        const dirClasses = ['facing-up', 'facing-right', 'facing-down', 'facing-left'];
        let running = false;
        let hp = 3;
        let rewardClaimed = false;
        let traps = JSON.parse(JSON.stringify(initialTraps));

        const robot = instance.querySelector('.bp-robot');
        const ws = instance.querySelector('.bp-workspace');
        const runBtn = instance.querySelector('.bp-run-btn');
        const resetBtn = instance.querySelector('.bp-reset-btn');
        const statusEl = instance.querySelector('.bp-status');
        const hpEl = instance.querySelector('.bp-hp');

        const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

        const updateRobot = () => {
            const x = 4 + curX * 57 + 5;
            const y = 4 + curY * 57 + 5;
            robot.style.left = `${x}px`;
            robot.style.top = `${y}px`;
            robot.classList.remove('facing-up', 'facing-right', 'facing-down', 'facing-left', 'shake-anim');
            robot.classList.add(dirClasses[facing]);
        };

        const updateHP = () => {
            if (!hpEl || !isHard) return;
            hpEl.innerHTML = [0, 1, 2]
                .map((i) => `<span class="${i >= hp ? 'opacity-25 grayscale' : ''} text-2xl">❤️</span>`)
                .join('');
        };

        const resetRobot = () => {
            curX = 0;
            curY = 0;
            facing = 1;
            running = false;
            hp = 3;
            traps = JSON.parse(JSON.stringify(initialTraps));
            robot.style.background = '';
            updateRobot();
            updateHP();
            statusEl.textContent = 'Készen áll a kódolásra!';
            instance.querySelectorAll('.bp-ws-block').forEach((b) => b.classList.remove('active-block'));
            instance.querySelectorAll('.bp-cell[data-was-trap="1"]').forEach((cell) => {
                cell.classList.add('trap');
                cell.textContent = '⚡';
            });
        };

        let draggedEl = null;
        let sourceType = '';

        const createWorkspaceBlock = (type, templateEl) => {
            const wb = document.createElement('div');
            wb.className = 'bp-ws-block';
            wb.draggable = true;
            wb.dataset.type = type;

            const clone = templateEl.cloneNode(true);
            const isContainer = type.startsWith('repeat') || type === 'forward';
            clone.querySelector('input')?.addEventListener('mousedown', (ev) => ev.stopPropagation());

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'bp-del';
            delBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
            delBtn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                wb.remove();
            });

            if (isContainer) {
                clone.querySelector('.loop-header')?.appendChild(delBtn);
                const body = document.createElement('div');
                body.className = 'loop-body';
                clone.appendChild(body);
            } else {
                clone.appendChild(delBtn);
            }

            wb.appendChild(clone);
            return wb;
        };

        instance.addEventListener('dragstart', (e) => {
            const wsBlock = e.target.closest('.bp-ws-block');
            const paletteBlock = e.target.closest('.bp-toolbox .bp-block-item');
            if (wsBlock) {
                draggedEl = wsBlock;
                sourceType = 'workspace';
            } else if (paletteBlock) {
                draggedEl = paletteBlock;
                sourceType = 'toolbox';
            } else {
                return;
            }
            e.dataTransfer.effectAllowed = 'copyMove';
            e.dataTransfer.setData('text/plain', 'bp-block');
        });

        instance.addEventListener('dragend', () => {
            ws.querySelectorAll('.drag-over').forEach((el) => el.classList.remove('drag-over'));
            ws.classList.remove('drag-over');
            draggedEl = null;
        });

        ws.addEventListener('dragover', (e) => {
            e.preventDefault();
            ws.querySelectorAll('.drag-over').forEach((el) => el.classList.remove('drag-over'));
            ws.classList.remove('drag-over');
            const targetContainer = e.target.closest('.loop-body') || ws;
            targetContainer.classList.add('drag-over');
        });

        ws.addEventListener('drop', (e) => {
            e.preventDefault();
            ws.querySelectorAll('.drag-over').forEach((el) => el.classList.remove('drag-over'));
            ws.classList.remove('drag-over');
            if (!draggedEl) return;

            const targetContainer = e.target.closest('.loop-body') || ws;
            if (sourceType === 'workspace' && draggedEl.contains(targetContainer)) return;

            const newBlock = sourceType === 'toolbox'
                ? createWorkspaceBlock(draggedEl.dataset.type, draggedEl)
                : draggedEl;

            const sibling = e.target.closest('.bp-ws-block');
            if (sibling && sibling.parentNode === targetContainer && sibling !== newBlock) {
                const rect = sibling.getBoundingClientRect();
                if (e.clientY < rect.top + rect.height / 2) {
                    targetContainer.insertBefore(newBlock, sibling);
                } else {
                    targetContainer.insertBefore(newBlock, sibling.nextSibling);
                }
            } else {
                targetContainer.appendChild(newBlock);
            }
        });

        const showTrapModal = (trap) => new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'bp-trap-overlay';
            const optsBtns = (trap.options || [])
                .map((opt) => `<button type="button" class="trap-opt px-5 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xl shadow transition" data-val="${opt}">${opt}</button>`)
                .join('');

            overlay.innerHTML = `
                <div class="bp-trap-modal space-y-4">
                    <div class="text-xs font-extrabold uppercase tracking-wider text-amber-400">⚡ Csapda hatástalanítása</div>
                    <div class="text-4xl font-black text-cyan-400" id="bpTrapTimer">${trap.time}</div>
                    <div class="text-2xl font-extrabold app-heading-text">${trap.question}</div>
                    <div class="flex flex-wrap justify-center gap-3 pt-2">${optsBtns}</div>
                </div>`;
            document.body.appendChild(overlay);

            let left = trap.time;
            const timerEl = overlay.querySelector('#bpTrapTimer');
            const interval = setInterval(() => {
                left--;
                if (timerEl) timerEl.textContent = String(left);
                if (left <= 0) {
                    clearInterval(interval);
                    overlay.remove();
                    resolve(false);
                }
            }, 1000);

            overlay.querySelectorAll('.trap-opt').forEach((b) => {
                b.addEventListener('click', () => {
                    clearInterval(interval);
                    const chosen = parseInt(b.dataset.val, 10);
                    overlay.remove();
                    resolve(chosen === Number(trap.answer));
                });
            });
        });

        const executeStep = async () => {
            const nx = curX + dirs[facing][0];
            const ny = curY + dirs[facing][1];

            if (nx < 0 || nx >= w || ny < 0 || ny >= h || grid[ny][nx] === 1) {
                statusEl.textContent = '💥 Falba ütköztél!';
                robot.style.background = '#ef4444';
                robot.classList.add('shake-anim');
                await sleep(700);
                return false;
            }

            if (isHard) {
                const tIdx = traps.findIndex((t) => t.x === nx && t.y === ny);
                if (tIdx >= 0) {
                    hp--;
                    updateHP();
                    statusEl.textContent = '💥 Aktív csapdára léptél! (-1 ❤️)';
                    robot.style.background = '#ef4444';
                    robot.classList.add('shake-anim');
                    await sleep(1100);
                    if (hp > 0) resetRobot();
                    return false;
                }
            }

            curX = nx;
            curY = ny;
            updateRobot();
            return true;
        };

        const solveTrapAhead = async () => {
            const tx = curX + dirs[facing][0];
            const ty = curY + dirs[facing][1];
            const tIdx = traps.findIndex((t) => t.x === tx && t.y === ty);
            if (tIdx < 0) {
                statusEl.textContent = '❓ Nincs csapda előtted!';
                await sleep(500);
                return true;
            }

            statusEl.textContent = '⚡ Csapda hatástalanítása...';
            const ok = await showTrapModal(traps[tIdx]);
            if (ok) {
                traps.splice(tIdx, 1);
                const cell = instance.querySelector(`.bp-cell[data-x="${tx}"][data-y="${ty}"]`);
                if (cell) {
                    cell.classList.remove('trap');
                    cell.textContent = '';
                }
                statusEl.textContent = '✅ Csapda hatástalanítva!';
                return true;
            }

            hp--;
            updateHP();
            statusEl.textContent = '💔 Hibás válasz! (-1 ❤️)';
            await sleep(900);
            if (hp > 0) resetRobot();
            return false;
        };

        const runCommands = async (container) => {
            const blocks = Array.from(container.children).filter((el) => el.classList.contains('bp-ws-block'));
            for (const block of blocks) {
                if (!running) return false;
                instance.querySelectorAll('.bp-ws-block').forEach((b) => b.classList.remove('active-block'));
                block.classList.add('active-block');
                await sleep(360);

                const type = block.dataset.type;
                if (type === 'forward') {
                    const inner = block.querySelector(':scope > .bp-block-item > .loop-body');
                    if (inner && inner.children.length > 0) {
                        if (!(await runCommands(inner))) return false;
                    }
                    if (!(await executeStep())) return false;
                } else if (type === 'solve_trap') {
                    if (!(await solveTrapAhead())) return false;
                } else if (type === 'turn_left') {
                    facing = (facing + 3) % 4;
                    updateRobot();
                    await sleep(250);
                } else if (type === 'turn_right') {
                    facing = (facing + 1) % 4;
                    updateRobot();
                    await sleep(250);
                } else if (type === 'repeat_n') {
                    const inp = block.querySelector('.repeat-num');
                    const times = Math.max(1, Math.min(15, parseInt(inp?.value || '3', 10) || 3));
                    const body = block.querySelector(':scope > .bp-block-item > .loop-body');
                    for (let k = 0; k < times; k++) {
                        if (!running || !(await runCommands(body))) return false;
                    }
                } else if (type === 'repeat_until') {
                    const body = block.querySelector(':scope > .bp-block-item > .loop-body');
                    let safety = 80;
                    while (!(curX === goalX && curY === goalY) && safety-- > 0) {
                        if (!running || !(await runCommands(body))) return false;
                    }
                }
            }
            return true;
        };

        runBtn?.addEventListener('click', async () => {
            if (running) return;
            resetRobot();
            if (ws.querySelectorAll('.bp-ws-block').length === 0) {
                showToast('Húzz be parancsblokkokat a Munkaterületre!', 'warning');
                return;
            }
            running = true;
            runBtn.disabled = true;
            statusEl.textContent = '▶ Kód futtatása...';

            const ok = await runCommands(ws);
            instance.querySelectorAll('.bp-ws-block').forEach((b) => b.classList.remove('active-block'));

            if (ok && curX === goalX && curY === goalY) {
                statusEl.textContent = '🎉 GRATULÁLOK! Elérted a CÉL-t!';
                if (!rewardClaimed) {
                    rewardClaimed = true;
                    const wsContainer = document.getElementById('worksheet-pages-container');
                    const instId = wsContainer?.dataset.instanceId || '';
                    const awarded = await ProjectStore.awardEvaluation({
                        worksheetId: 'blokkprogram',
                        worksheetTitle: 'Blokkprogramozás',
                        instanceId: instId,
                        attemptNumber: 1,
                        pointsAwarded: 10,
                        errorCount: 0,
                        cheated: false,
                    });
                    showToast(
                        awarded > 0 ? `Küldetés teljesítve! +${awarded} pont jóváírva!` : 'Küldetés teljesítve!',
                        'success'
                    );
                } else {
                    showToast('Sikeres futtatás! (Ezen a pályán a pontot már megszerezted.)', 'info');
                }
            } else if (ok) {
                statusEl.textContent = '⏹ A kód lefutott, de még nem értél a célba.';
            }

            running = false;
            runBtn.disabled = false;
        });

        resetBtn?.addEventListener('click', () => {
            running = false;
            setTimeout(() => {
                resetRobot();
                if (runBtn) runBtn.disabled = false;
            }, 80);
        });

        updateRobot();
        updateHP();
    });
}