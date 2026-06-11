document.addEventListener('DOMContentLoaded', () => {
    const chips = document.querySelectorAll('.chip');
    const ratingPills = document.querySelectorAll('.rating-pill');

    function getAllReviewCards() {
        return document.querySelectorAll('.review-card');
    }

    function filterCards() {
        const activeChip = document.querySelector('.chip.active');
        const activeRating = document.querySelector('.rating-pill.active');
        const category = activeChip ? activeChip.dataset.filter : 'すべて';
        const minRating = activeRating ? Number(activeRating.dataset.rating) : 0;

        const allCards = getAllReviewCards();

        allCards.forEach(card => {
            const cardCategory = card.dataset.category || '';
            const cardRating = Number(card.dataset.rating || 0);
            const matchesCategory = category === 'すべて' || cardCategory === category;
            const matchesRating = cardRating >= minRating;
            card.style.display = matchesCategory && matchesRating ? 'grid' : 'none';
        });
    }

    chips.forEach(chip => {
        chip.addEventListener('click', () => {
            chips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            filterCards();
        });
    });

    ratingPills.forEach(pill => {
        pill.addEventListener('click', () => {
            if (pill.classList.contains('active')) {
                pill.classList.remove('active');
            } else {
                ratingPills.forEach(r => r.classList.remove('active'));
                pill.classList.add('active');
            }
            filterCards();
        });
    });

    document.querySelectorAll('.review-toggle-btn').forEach(button => {
        button.addEventListener('click', () => {
            const reviewCard = button.closest('.review-body');
            const shortText = reviewCard.querySelector('.review-short');
            const fullText = reviewCard.querySelector('.review-full');

            if (fullText.style.display === 'none') {
                shortText.style.display = 'none';
                fullText.style.display = 'block';
                button.innerHTML = '<i class="fas fa-times"></i> 閉じる';
            } else {
                shortText.style.display = 'block';
                fullText.style.display = 'none';
                button.innerHTML = '<i class="fas fa-book-open"></i> 詳細を見る';
            }
        });
    });

    const filterTabs = document.querySelectorAll('.review-filter-tab');
    
    filterTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            filterTabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            
            const filterType = tab.dataset.filter;

            const othersContainer = document.getElementById('others-reviews-container');
            const myContainer = document.getElementById('my-reviews-container');
            
            if (filterType === 'all') {
                if (othersContainer) othersContainer.style.display = 'block';
                if (myContainer) myContainer.style.display = 'none';
            } else if (filterType === 'my') {
                if (othersContainer) othersContainer.style.display = 'none';
                if (myContainer) myContainer.style.display = 'block';
            }
        });
    });

    // Check URL for ?show=my parameter and auto-switch to My Reviews tab
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('show') === 'my') {
        const myTab = document.querySelector('.review-filter-tab[data-filter="my"]');
        if (myTab) {
            myTab.click();
        }
    }

    document.querySelectorAll('.make-public-btn').forEach(button => {
        button.addEventListener('click', async () => {
            const reviewId = button.dataset.reviewId;
            if (!reviewId) return;
            
            if (!confirm('このレビューを公開しますか？\n公開すると+4ポイントがもらえます！')) {
                return;
            }
            
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> 処理中...';
            
            try {
                const response = await fetch(`review.php?action=make_public&review_id=${reviewId}`, {
                    method: 'POST'
                });
                const data = await response.json();
                
                if (data.success) {
                    alert(data.message);
                    const card = button.closest('.review-card');
                    const visibilityBadge = card.querySelector('.visibility-badge');
                    if (visibilityBadge) {
                        visibilityBadge.classList.remove('private');
                        visibilityBadge.classList.add('public');
                        visibilityBadge.innerHTML = '<i class="fas fa-globe"></i> 公開中';
                    }
                    button.remove();
                } else {
                    alert(data.message || 'エラーが発生しました');
                    button.disabled = false;
                    button.innerHTML = '<i class="fas fa-globe"></i> 公開する (+4pt)';
                }
            } catch (error) {
                alert('エラーが発生しました');
                button.disabled = false;
                button.innerHTML = '<i class="fas fa-globe"></i> 公開する (+4pt)';
            }
        });
    });

    const loadMoreBtn = document.querySelector('.rank-load-more');
    const othersContainer = document.getElementById('others-reviews-container');
    let currentOffset = 10;

    if (loadMoreBtn && othersContainer) {
        loadMoreBtn.addEventListener('click', async () => {
            loadMoreBtn.disabled = true;
            loadMoreBtn.textContent = '読み込み中...';

            try {
                const response = await fetch(`review.php?action=load_more&offset=${currentOffset}`);
                const data = await response.json();

                if (data.success && data.reviews.length > 0) {
                    data.reviews.forEach(review => {
                        const card = createReviewCard(review);
                        othersContainer.insertBefore(card, loadMoreBtn);
                    });

                    currentOffset += data.reviews.length;

                    if (!data.hasMore) {
                        loadMoreBtn.style.display = 'none';
                    }
                } else if (!data.hasMore) {
                    loadMoreBtn.style.display = 'none';
                }
            } catch (error) {
                console.error('Error loading more reviews:', error);
            } finally {
                loadMoreBtn.disabled = false;
                loadMoreBtn.textContent = 'さらに表示';
            }
        });
    }

    function createReviewCard(review) {
        const card = document.createElement('article');
        card.className = 'review-card';
        card.dataset.category = review.category;
        card.dataset.rating = review.rating;
        card.dataset.userId = review.user_id;

        let coverPath = review.cover || 'images/placeholder.png';

        card.innerHTML = `
            <div class="review-cover">
                <img src="${escapeHtml(coverPath)}" alt="${escapeHtml(review.book)}">
                <span class="category-pill">${escapeHtml(review.category)}</span>
            </div>
            <div class="review-body">
                <div class="review-meta">
                    <strong>${escapeHtml(review.book)}</strong>
                    <div class="stars" aria-label="${review.rating} out of 5 stars">${renderStars(review.rating)}</div>
                </div>
                <h3>${escapeHtml(review.title)}</h3>
                <p class="review-short">${escapeHtml(review.content)}</p>
                <p class="review-full" style="display: none;">${escapeHtml(review.full_comment)}</p>
                <div class="review-footer">
                    <div class="reviewer">
                        <span class="avatar-circle">${escapeHtml(review.user.charAt(0).toUpperCase())}</span>
                        <div>
                            <strong>${escapeHtml(review.user)}</strong>
                            <time>${escapeHtml(review.date)}</time>
                        </div>
                    </div>
                    <div class="card-actions">
                        <button class="icon-btn review-toggle-btn" type="button">
                            <i class="fas fa-book-open"></i> 詳細を見る
                        </button>
                    </div>
                </div>
            </div>
        `;

        const toggleBtn = card.querySelector('.review-toggle-btn');
        toggleBtn.addEventListener('click', () => {
            const reviewBody = toggleBtn.closest('.review-body');
            const shortText = reviewBody.querySelector('.review-short');
            const fullText = reviewBody.querySelector('.review-full');

            if (fullText.style.display === 'none') {
                shortText.style.display = 'none';
                fullText.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-times"></i> 閉じる';
            } else {
                shortText.style.display = 'block';
                fullText.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-book-open"></i> 詳細を見る';
            }
        });

        return card;
    }

    function renderStars(rating) {
        let stars = '';
        for (let i = 1; i <= 5; i++) {
            stars += `<i class="fas ${i <= rating ? 'fa-star' : 'fa-star-half-alt muted'}"></i>`;
        }
        return stars;
    }

    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }
});