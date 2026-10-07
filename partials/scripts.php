<?php
/*
 * Fájl: partials/scripts.php
 * Funkció: Kliens oldali JavaScript (ellenőrzés, megoldások, nyomtatás, óvodás feladatok interaktivitása).
 * Utolsó módosítás: 2026. május 22. 10:15:00
 */
?>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        
        window.ProjectStore = {
            STORAGE_KEY: 'matek_app_project_store_v1',
            getData: function() {
                try {
                    const raw = localStorage.getItem(this.STORAGE_KEY);
                    return raw ? JSON.parse(raw) : { points: 0, completedTasks: {}, streaks: 0 };
                } catch(e) {
                    return { points: 0, completedTasks: {}, streaks: 0 };
                }
            },
            saveData: function(data) {
                try {
                    localStorage.setItem(this.STORAGE_KEY, JSON.stringify(data));
                } catch(e) {}
                this.updateUI();
            },
            getPoints: function() {
                return this.getData().points || 0;
            },
            addPoints: function(amount, reason) {
                const data = this.getData();
                data.points = Math.max(0, (data.points || 0) + amount);
                this.saveData(data);
                this.animateReward(amount);
                return data.points;
            },
            recordCompletion: function(taskId, pointsAwarded) {
                const data = this.getData();
                if (!data.completedTasks[taskId]) {
                    data.completedTasks[taskId] = { timestamp: Date.now() };
                    data.points = (data.points || 0) + (pointsAwarded || 10);
                    this.saveData(data);
                    this.animateReward(pointsAwarded || 10);
                }
            },
            updateUI: function() {
                const points = this.getPoints();
                const el = document.getElementById('store-user-points');
                if (el) el.textContent = points;
            },
            animateReward: function(amount) {
                const badge = document.getElementById('project-store-badge');
                if (!badge) return;
                badge.classList.add('bg-success', 'text-white');
                badge.classList.remove('bg-warning', 'text-dark');
                setTimeout(() => {
                    badge.classList.remove('bg-success', 'text-white');
                    badge.classList.add('bg-warning', 'text-dark');
                }, 1200);
            }
        };

        // Kezdőérték betöltése
        window.ProjectStore.updateUI();

        // --- TÉMA VÁLTÓ LOGIKA ---
        const themeBtn = document.getElementById('theme-toggle-btn');
        const rootElement = document.documentElement;

        function updateThemeIcon(theme) {
            if (!themeBtn) return;
            if (theme === 'dark') {
                themeBtn.innerHTML = '<i class="fas fa-sun"></i>';
            } else {
                themeBtn.innerHTML = '<i class="fas fa-moon"></i>';
            }
        }

        const currentTheme = rootElement.getAttribute('data-bs-theme');
        updateThemeIcon(currentTheme);

        if (themeBtn) {
            themeBtn.addEventListener('click', function() {
                const current = rootElement.getAttribute('data-bs-theme');
                const newTheme = current === 'dark' ? 'light' : 'dark';
                
                rootElement.setAttribute('data-bs-theme', newTheme);
                localStorage.setItem('app-theme', newTheme);
                updateThemeIcon(newTheme);
            });
        }

        // --- ALAPVETŐ VÁLTOZÓK ---
        const checkButton = document.getElementById('check-button');
        const revealButton = document.getElementById('reveal-button');
        const successAlert = document.getElementById('success-alert');
        const errorAlert = document.getElementById('error-alert');
        const errorCountSpan = document.getElementById('error-count');
        
        let solutionsRevealed = false;
        let savedUserAnswers = {}; 

        // --- LABIRINTUS INTERAKCIÓ ---
        document.addEventListener('click', function(e) {
            const cell = e.target.closest('.maze-cell');
            if (cell && !solutionsRevealed) {
                const entry = cell.querySelector('.maze-entry');
                if (entry && entry.textContent.trim() === 'START') {
                    cell.classList.add('user-selected');
                    return;
                }
                cell.classList.toggle('user-selected');
            }
        });

        // --- UNIVERZÁLIS ELLENŐRZŐ ---
        if (checkButton) {
            checkButton.addEventListener('click', function() {
                if (solutionsRevealed) return;

                successAlert.style.display = 'none';
                errorAlert.style.display = 'none';
                
                let hibasCount = 0;

                // 1. INPUT MEZŐK ELLENŐRZÉSE
                const inputsToCheck = document.querySelectorAll('input[data-correct]');
                inputsToCheck.forEach(input => {
                    input.classList.remove('hiba');
                    
                    const userVal = input.value.trim();
                    const correctVal = input.dataset.correct.toString().trim();

                    if (userVal === '') {
                         input.classList.add('hiba');
                         hibasCount++;
                    } else if (!isNaN(userVal) && !isNaN(correctVal)) {
                        if (Number(userVal) !== Number(correctVal)) {
                            input.classList.add('hiba');
                            hibasCount++;
                        }
                    } else {
                        if (userVal !== correctVal) {
                            input.classList.add('hiba');
                            hibasCount++;
                        }
                    }
                });

                // 2. LABIRINTUSOK ELLENŐRZÉSE
                const mazes = document.querySelectorAll('.maze-grid');
                mazes.forEach(maze => {
                    let mazeHasError = false;
                    let pathCellsTotal = 0;
                    let selectedPathCells = 0;

                    const cells = maze.querySelectorAll('.maze-cell');
                    cells.forEach(cell => {
                        cell.classList.remove('hiba');
                        const isPath = cell.dataset.isPath === "1";
                        const isSelected = cell.classList.contains('user-selected');
                        
                        if (isPath) pathCellsTotal++;

                        if (isSelected) {
                            if (!isPath) {
                                cell.classList.add('hiba');
                                mazeHasError = true;
                            } else {
                                selectedPathCells++;
                            }
                        }
                    });

                    if (mazeHasError || selectedPathCells < pathCellsTotal) {
                        hibasCount++;
                    }
                });

                // 3. PONT ÖSSZEKÖTŐ ELLENŐRZÉSE
                if (window.checkDotTasks) {
                    hibasCount += window.checkDotTasks();
                }

                // 4. KÉZJELEK ÉS SZÁMOLÁS ELLENŐRZÉSE
                if (window.checkHandTasks) {
                    hibasCount += window.checkHandTasks();
                }

                if (inputsToCheck.length > 0 || mazes.length > 0 || document.querySelectorAll('.dot-task-wrap').length > 0 || document.querySelectorAll('.hand-task-card').length > 0) {
                    if (hibasCount === 0) {
                        successAlert.style.display = 'block';
                        // Pontok jóváírása a ProjectStore-ba
                        if (window.ProjectStore) {
                            window.ProjectStore.addPoints(10, 'Sikeres feladatmegoldás!');
                        }
                    } else {
                        errorCountSpan.textContent = hibasCount;
                        errorAlert.style.display = 'block';
                    }
                    window.scrollTo(0, 0);
                }
            });
        }

        // --- MEGOLDÁSOK MUTATÁSA / ELREJTÉSE ---
        if (revealButton) {
            revealButton.addEventListener('click', function() {
                const inputs = document.querySelectorAll('input[data-correct]');
                solutionsRevealed = !solutionsRevealed;

                successAlert.style.display = 'none';
                errorAlert.style.display = 'none';

                if (solutionsRevealed) {
                    this.innerHTML = '<i class="fas fa-eye-slash me-2"></i>Elrejtés';
                    this.classList.replace('btn-outline-secondary', 'btn-secondary');
                    document.body.classList.add('show-solutions');
                    
                    inputs.forEach((input, index) => {
                        savedUserAnswers[index] = input.value;
                        input.value = input.dataset.correct;
                        input.classList.remove('hiba');
                        input.classList.add('megoldas');
                        input.setAttribute('readonly', 'readonly');
                    });

                    if (window.revealDotTasks) window.revealDotTasks(true);
                    if (window.revealHandTasks) window.revealHandTasks(true);
                } else {
                    this.innerHTML = '<i class="fas fa-eye me-2"></i>Megoldások';
                    this.classList.replace('btn-secondary', 'btn-outline-secondary');
                    document.body.classList.remove('show-solutions');
                    
                    inputs.forEach((input, index) => {
                        input.value = savedUserAnswers[index] !== undefined ? savedUserAnswers[index] : '';
                        input.classList.remove('megoldas');
                        input.removeAttribute('readonly');
                    });

                    if (window.revealDotTasks) window.revealDotTasks(false);
                    if (window.revealHandTasks) window.revealHandTasks(false);
                }
            });
        }

        // --- MEGOLDÁSOK MUTATÁSA / ELREJTÉSE ---
        if (revealButton) {
            revealButton.addEventListener('click', function() {
                const inputs = document.querySelectorAll('input[data-correct]');
                solutionsRevealed = !solutionsRevealed;

                successAlert.style.display = 'none';
                errorAlert.style.display = 'none';

                if (solutionsRevealed) {
                    this.innerHTML = '<i class="fas fa-eye-slash me-2"></i>Elrejtés';
                    this.classList.replace('btn-outline-secondary', 'btn-secondary');
                    document.body.classList.add('show-solutions');
                    
                    inputs.forEach((input, index) => {
                        savedUserAnswers[index] = input.value;
                        input.value = input.dataset.correct;
                        input.classList.remove('hiba');
                        input.classList.add('megoldas');
                        input.setAttribute('readonly', 'readonly');
                    });

                    if (window.revealDotTasks) window.revealDotTasks(true);
                } else {
                    this.innerHTML = '<i class="fas fa-eye me-2"></i>Megoldások';
                    this.classList.replace('btn-secondary', 'btn-outline-secondary');
                    document.body.classList.remove('show-solutions');
                    
                    inputs.forEach((input, index) => {
                        input.value = savedUserAnswers[index] !== undefined ? savedUserAnswers[index] : '';
                        input.classList.remove('megoldas');
                        input.removeAttribute('readonly');
                    });

                    if (window.revealDotTasks) window.revealDotTasks(false);
                }
            });
        }

        // --- NYOMTATÁS ---
        const printButton = document.getElementById('print-button');
        if (printButton) {
            printButton.addEventListener('click', function() {
                const printStyle = document.getElementById('print-style').value;
                document.body.classList.remove('print-kiemelt');
                if (printStyle === 'kiemelt') document.body.classList.add('print-kiemelt');
                window.print();
            });
            window.addEventListener('afterprint', function() {
                document.body.classList.remove('print-kiemelt');
            });
        }
    });
</script>