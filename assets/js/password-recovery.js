(() => {
    'use strict';

    const game = document.getElementById('memoryGame');
    if (game) {
        let pattern = [];
        try {
            pattern = JSON.parse(game.dataset.pattern || '[]');
        } catch (error) {
            pattern = [];
        }

        const startButton = document.getElementById('startMemoryGame');
        const status = document.getElementById('gameStatus');
        const cells = Array.from(game.querySelectorAll('[data-cell]'));
        const answerForm = document.getElementById('memoryAnswerForm');
        const answerInput = document.getElementById('memorySequence');
        const submitButton = document.getElementById('memorySubmit');
        let selected = [];
        let playingSequence = false;
        let acceptingInput = false;
        let submitted = false;

        const delay = (milliseconds) => new Promise((resolve) => window.setTimeout(resolve, milliseconds));
        const resetCells = () => cells.forEach((cell) => {
            cell.classList.remove('is-lit', 'is-selected', 'is-wrong');
            cell.disabled = true;
        });

        if (startButton && status && answerForm && answerInput && submitButton && pattern.length === 5) {
            resetCells();

            startButton.addEventListener('click', async () => {
                if (playingSequence || acceptingInput || submitted) return;
                playingSequence = true;
                selected = [];
                resetCells();
                startButton.disabled = true;
                startButton.querySelector('span').textContent = 'Perhatikan polanya...';
                status.textContent = 'Ingat lima kotak yang menyala secara berurutan.';

                for (const index of pattern) {
                    const cell = cells[index];
                    if (!cell) continue;
                    cell.classList.add('is-lit');
                    await delay(650);
                    cell.classList.remove('is-lit');
                    await delay(250);
                }

                playingSequence = false;
                acceptingInput = true;
                status.textContent = 'Sekarang ulangi urutannya dengan memilih kotak.';
                startButton.querySelector('span').textContent = 'Pola sedang dikerjakan';
                cells.forEach((cell) => { cell.disabled = false; });
            });

            cells.forEach((cell) => {
                cell.addEventListener('click', () => {
                    if (!acceptingInput || submitted) return;
                    const index = Number(cell.dataset.cell);
                    selected.push(index);
                    cell.classList.add('is-selected');
                    cell.disabled = true;

                    const step = selected.length - 1;
                    if (pattern[step] !== index) {
                        submitted = true;
                        acceptingInput = false;
                        cell.classList.add('is-wrong');
                        status.textContent = 'Urutan belum tepat. Memeriksa kesempatan...';
                        answerInput.value = selected.join(',');
                        submitButton.click();
                        return;
                    }

                    if (selected.length === pattern.length) {
                        submitted = true;
                        acceptingInput = false;
                        status.textContent = 'Pola benar. Membuka halaman password baru...';
                        answerInput.value = selected.join(',');
                        submitButton.click();
                    } else {
                        status.textContent = `Benar. Lanjutkan (${selected.length}/${pattern.length}).`;
                    }
                });
            });
        } else if (game) {
            if (status) status.textContent = 'Papan permainan tidak dapat dimuat. Muat ulang halaman.';
            if (startButton) startButton.disabled = true;
        }
    }

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle);
            if (!input) return;
            const shouldShow = input.type === 'password';
            input.type = shouldShow ? 'text' : 'password';
            button.textContent = shouldShow ? 'Sembunyikan' : 'Lihat';
            button.setAttribute('aria-label', shouldShow ? 'Sembunyikan password' : 'Tampilkan password');
        });
    });
})();
