document.addEventListener('DOMContentLoaded', function () {
    var buttons = document.querySelectorAll('.rank-load-more');
    if (buttons.length) {
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                var targetId = button.dataset.target;
                var section = document.getElementById(targetId);
                if (!section) {
                    return;
                }

                var step = parseInt(button.dataset.step || '5', 10);
                var hiddenCards = section.querySelectorAll('.rank-card.is-hidden');
                if (!hiddenCards.length) {
                    button.disabled = true;
                    button.textContent = 'すべて表示しています';
                    return;
                }

                Array.prototype.slice.call(hiddenCards, 0, step).forEach(function (card) {
                    card.classList.remove('is-hidden');
                });

                hiddenCards = section.querySelectorAll('.rank-card.is-hidden');
                if (!hiddenCards.length) {
                    button.disabled = true;
                    button.textContent = 'すべて表示しました';
                    button.classList.add('is-finished');
                }
            });
        });
    }

    var multiSelectChips = document.querySelectorAll('.multi-select-chip');
    multiSelectChips.forEach(function (chip) {
        var checkbox = chip.querySelector('input[type="checkbox"]');
        
        if (checkbox) {
            checkbox.addEventListener('change', function () {
                if (checkbox.checked) {
                    chip.classList.add('active');
                } else {
                    chip.classList.remove('active');
                }
            });

            if (checkbox.checked) {
                chip.classList.add('active');
            }
        }
    });
});