document.addEventListener('DOMContentLoaded', function () {
    const favoriteCards = Array.from(document.querySelectorAll('.favorite-card'));
    const favoriteGrid = document.querySelector('.favorite-grid');
    const categoryChips = document.querySelectorAll('.chips .chip');
    const sortSelect = document.getElementById('favorite-sort');
    const bulkAddBtn = document.getElementById('favorite-add-all');
    let activeCategory = 'all';

    function applyCategoryFilter() {
        let visibleCount = 0;
        favoriteCards.forEach(function (card) {
            const cardCategory = card.dataset.category || 'default';
            const shouldShow = activeCategory === 'all' || cardCategory === activeCategory;
            card.style.display = shouldShow ? '' : 'none';
            if (shouldShow) {
                visibleCount += 1;
            }
        });
        if (favoriteGrid && favoriteGrid.dataset.emptyText) {
            let emptyBanner = favoriteGrid.querySelector('.favorite-empty-inline');
            if (visibleCount === 0) {
                if (!emptyBanner) {
                    emptyBanner = document.createElement('p');
                    emptyBanner.className = 'favorite-empty-inline';
                    emptyBanner.textContent = favoriteGrid.dataset.emptyText;
                    favoriteGrid.appendChild(emptyBanner);
                }
            } else if (emptyBanner) {
                emptyBanner.remove();
            }
        }
    }

    function sortCards(order) {
        if (!favoriteGrid) {
            return;
        }
        const sortedCards = favoriteCards.slice();
        sortedCards.sort(function (a, b) {
            const priceA = Number(a.dataset.price || 0);
            const priceB = Number(b.dataset.price || 0);
            const indexA = Number(a.dataset.index || 0);
            const indexB = Number(b.dataset.index || 0);
            if (order === 'price_asc') {
                return priceA - priceB;
            }
            if (order === 'price_desc') {
                return priceB - priceA;
            }
            return indexA - indexB;
        });
        sortedCards.forEach(function (card) {
            favoriteGrid.appendChild(card);
        });
    }

    if (categoryChips.length) {
        categoryChips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                categoryChips.forEach(function (c) {
                    c.classList.remove('active');
                });
                chip.classList.add('active');
                activeCategory = chip.dataset.category || 'all';
                applyCategoryFilter();
            });
        });
    }

    if (sortSelect) {
        sortSelect.addEventListener('change', function () {
            sortCards(sortSelect.value);
            applyCategoryFilter();
        });
    }

    sortCards(sortSelect ? sortSelect.value : 'default');
    applyCategoryFilter();

    if (bulkAddBtn) {
        bulkAddBtn.addEventListener('click', async function () {
            const bookIds = favoriteCards
                .map(function (card) {
                    return card.dataset.bookId;
                })
                .filter(function (id) {
                    return Boolean(id);
                });
            const uniqueIds = Array.from(new Set(bookIds));
            if (uniqueIds.length === 0) {
                alert('お気に入りに本がありません。');
                return;
            }
            const originalText = bulkAddBtn.textContent;
            bulkAddBtn.disabled = true;
            bulkAddBtn.textContent = 'カートに追加中...';
            try {
                for (const id of uniqueIds) {
                    const payload = new URLSearchParams();
                    payload.append('book_id', id);
                    payload.append('quantity', '1');
                    await fetch('cart-insert.php?action=add', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: payload.toString()
                    });
                }
                window.location.href = 'cart.php';
            } catch (error) {
                console.error(error);
                alert('カートへの追加に失敗しました。時間をおいて再度お試しください。');
                bulkAddBtn.disabled = false;
                bulkAddBtn.textContent = originalText;
            }
        });
    }

    document.querySelectorAll('.favorite-remove-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const formData = new URLSearchParams(new FormData(form));
            fetch('favorite.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData.toString()
            }).then(function () {
                window.location.href = 'favorite.php';
            }).catch(function () {
                window.location.href = 'favorite.php';
            });
        });
    });
});