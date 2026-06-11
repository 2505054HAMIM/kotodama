document.addEventListener('DOMContentLoaded', function() {
    initFilterTabs();
    initStatusButtons();
    animateChart();
    initStarRating();
});

function initFilterTabs() {
    const tabs = document.querySelectorAll('.filter-tab');
    const bookCards = document.querySelectorAll('.book-card');
    
    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            
            const filter = this.dataset.filter;

            bookCards.forEach(card => {
                const status = card.dataset.status;
                
                if (filter === 'all' || status === filter) {
                    card.style.display = '';
                    card.style.animation = 'fadeIn 0.3s ease';
                } else {
                    card.style.animation = 'fadeOut 0.2s ease';
                    setTimeout(() => {
                        card.style.display = 'none';
                    }, 200);
                }
            });

            updateVisibleCount(filter);
        });
    });
}

function updateVisibleCount(filter) {
    const bookCards = document.querySelectorAll('.book-card');
    let visibleCount = 0;
    
    bookCards.forEach(card => {
        const status = card.dataset.status;
        if (filter === 'all' || status === filter) {
            visibleCount++;
        }
    });

    const countDisplay = document.querySelector('.visible-count');
    if (countDisplay) {
        countDisplay.textContent = `${visibleCount}冊表示中`;
    }
}

function initStatusButtons() {
    const statusButtons = document.querySelectorAll('.status-btn');
    
    statusButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            const bookCard = this.closest('.book-card');
            const bookMasterId = bookCard.dataset.bookMasterId;
            const orderItemId = bookCard.dataset.orderItemId;
            const readingLogId = bookCard.dataset.readingLogId;
            const newStatus = this.dataset.status;

            this.classList.add('loading');
            this.innerHTML = '<span class="spinner"></span>';
            
            updateStatus(bookMasterId, orderItemId, readingLogId, newStatus, this, bookCard);
        });
    });
}

function updateStatus(bookMasterId, orderItemId, readingLogId, newStatus, button, bookCard) {
    const formData = new FormData();
    formData.append('action', 'update_status');
    formData.append('book_master_id', bookMasterId);
    formData.append('order_item_id', orderItemId);
    formData.append('reading_log_id', readingLogId);
    formData.append('status', newStatus);
    
    fetch('reading_meter.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            bookCard.dataset.status = newStatus;

            const statusBadge = bookCard.querySelector('.status-badge');
            statusBadge.className = 'status-badge status-' + newStatus;
            statusBadge.textContent = getStatusLabel(newStatus);

            const allButtons = bookCard.querySelectorAll('.status-btn');
            allButtons.forEach(btn => {
                btn.classList.remove('active', 'loading');
                btn.innerHTML = getButtonIcon(btn.dataset.status);
                if (btn.dataset.status === newStatus) {
                    btn.classList.add('active');
                }
            });

            updateStats();

            showToast('ステータスを更新しました！', 'success');
        } else {
            showToast('更新に失敗しました', 'error');
            button.classList.remove('loading');
            button.innerHTML = getButtonIcon(button.dataset.status);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('エラーが発生しました', 'error');
        button.classList.remove('loading');
        button.innerHTML = getButtonIcon(button.dataset.status);
    });
}

function getStatusLabel(status) {
    const labels = {
        'finished': '読了',
        'reading': '読書中',
        'want_to_read': '読みたい'
    };
    return labels[status] || status;
}

function getButtonIcon(status) {
    const icons = {
        'finished': '✓ 読了',
        'reading': '📖 読書中',
        'want_to_read': '♡ 読みたい'
    };
    return icons[status] || status;
}

function updateStats() {
    const bookCards = document.querySelectorAll('.book-card');
    let finished = 0, reading = 0, wantToRead = 0;
    
    bookCards.forEach(card => {
        const status = card.dataset.status;
        if (status === 'finished') finished++;
        else if (status === 'reading') reading++;
        else if (status === 'want_to_read') wantToRead++;
    });

    const finishedStat = document.querySelector('.stat-card.finished .stat-number');
    const readingStat = document.querySelector('.stat-card.reading .stat-number');
    const wantToReadStat = document.querySelector('.stat-card.want-to-read .stat-number');
    
    if (finishedStat) animateNumber(finishedStat, finished);
    if (readingStat) animateNumber(readingStat, reading);
    if (wantToReadStat) animateNumber(wantToReadStat, wantToRead);
}

function animateNumber(element, target) {
    const current = parseInt(element.textContent);
    const diff = target - current;
    const step = diff > 0 ? 1 : -1;
    
    if (diff !== 0) {
        let count = current;
        const interval = setInterval(() => {
            count += step;
            element.textContent = count;
            if (count === target) {
                clearInterval(interval);
            }
        }, 50);
    }
}

function animateChart() {
    const chartBars = document.querySelectorAll('.chart-bar-fill');
    
    chartBars.forEach((bar, index) => {
        const targetHeight = bar.style.height;
        bar.style.height = '0';
        
        setTimeout(() => {
            bar.style.transition = 'height 0.6s ease-out';
            bar.style.height = targetHeight;
        }, index * 50);
    });
}

function initStarRating() {
    const starContainers = document.querySelectorAll('.star-rating-input');
    
    starContainers.forEach(container => {
        const stars = container.querySelectorAll('.star');
        
        stars.forEach((star, index) => {
            star.addEventListener('mouseenter', () => {
                stars.forEach((s, i) => {
                    if (i <= index) {
                        s.classList.add('hover');
                    } else {
                        s.classList.remove('hover');
                    }
                });
            });
            
            star.addEventListener('mouseleave', () => {
                stars.forEach(s => s.classList.remove('hover'));
            });
            
            star.addEventListener('click', () => {
                const rating = index + 1;
                const input = container.querySelector('input[name="rating"]');
                if (input) input.value = rating;
                
                stars.forEach((s, i) => {
                    if (i < rating) {
                        s.classList.add('active');
                        s.textContent = '★';
                    } else {
                        s.classList.remove('active');
                        s.textContent = '☆';
                    }
                });
            });
        });
    });
}

function showToast(message, type = 'info') {
    const existingToast = document.querySelector('.toast');
    if (existingToast) {
        existingToast.remove();
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `
        <span class="toast-icon">${type === 'success' ? '✓' : type === 'error' ? '✕' : 'ℹ'}</span>
        <span class="toast-message">${message}</span>
    `;
    
    document.body.appendChild(toast);

    setTimeout(() => toast.classList.add('show'), 10);

    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

const style = document.createElement('style');
style.textContent = `
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    
    @keyframes fadeOut {
        from { opacity: 1; transform: translateY(0); }
        to { opacity: 0; transform: translateY(10px); }
    }
    
    .spinner {
        display: inline-block;
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-radius: 50%;
        border-top-color: transparent;
        animation: spin 0.8s linear infinite;
    }
    
    @keyframes spin {
        to { transform: rotate(360deg); }
    }
    
    .status-btn.loading {
        pointer-events: none;
        opacity: 0.7;
    }
    
    .toast {
        position: fixed;
        bottom: 30px;
        right: 30px;
        padding: 12px 20px;
        border-radius: 8px;
        background: #333;
        color: #fff;
        display: flex;
        align-items: center;
        gap: 10px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        transform: translateY(100px);
        opacity: 0;
        transition: all 0.3s ease;
        z-index: 9999;
    }
    
    .toast.show {
        transform: translateY(0);
        opacity: 1;
    }
    
    .toast-success {
        background: linear-gradient(135deg, #28a745, #20c997);
    }
    
    .toast-error {
        background: linear-gradient(135deg, #dc3545, #e83e8c);
    }
    
    .toast-icon {
        font-weight: bold;
        font-size: 16px;
    }
    
    .star.hover {
        color: #ffc107;
        transform: scale(1.2);
    }
    
    .star {
        transition: all 0.2s ease;
        cursor: pointer;
    }
`;
document.head.appendChild(style);