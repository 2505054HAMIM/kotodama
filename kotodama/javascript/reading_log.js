document.addEventListener('DOMContentLoaded', function() {
    initFilterTabs();
    animateChart();
    initStarRating();
    initStatusButtons();
    initMemoButtons();
});

function initFilterTabs() {
    const tabs = document.querySelectorAll('.filter-tab');
    const bookCards = document.querySelectorAll('.reading-card');
    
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
    const bookCards = document.querySelectorAll('.reading-card');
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
    const modal = document.getElementById('statusConfirmModal');
    
    // Exit if modal doesn't exist
    if (!modal) {
        console.error('Status confirm modal not found');
        return;
    }
    
    const confirmCancel = document.getElementById('confirmCancel');
    const confirmSubmit = document.getElementById('confirmSubmit');
    
    let pendingCard = null;
    let pendingStatus = null;
    let pendingButton = null;
    
    // Status info for modal display
    const statusInfo = {
        'Want to Read': { icon: '🔖', label: '読みたい' },
        'Reading': { icon: '📖', label: '読書中' },
        'Finished': { icon: '✅', label: '読了' }
    };
    
    statusButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            if (this.disabled) return;
            
            const bookCard = this.closest('.reading-card');
            const status = this.dataset.status;
            
            // Store pending info
            pendingCard = bookCard;
            pendingStatus = status;
            pendingButton = this;
            
            // Update modal content
            const info = statusInfo[status];
            document.getElementById('confirmIcon').textContent = info.icon;
            document.getElementById('confirmTitle').textContent = '「' + info.label + '」に変更';
            document.getElementById('confirmMessage').textContent = 'この本のステータスを「' + info.label + '」に変更しますか？';
            
            // Show modal
            modal.classList.add('show');
            document.body.style.overflow = 'hidden';
        });
    });
    
    // Cancel button
    if (confirmCancel) {
        confirmCancel.addEventListener('click', function() {
            modal.classList.remove('show');
            document.body.style.overflow = '';
            pendingCard = null;
            pendingStatus = null;
            pendingButton = null;
        });
    }
    
    // Click on overlay to close
    modal.addEventListener('click', function(e) {
        if (e.target === modal || e.target.classList.contains('status-confirm-overlay')) {
            modal.classList.remove('show');
            document.body.style.overflow = '';
            pendingCard = null;
            pendingStatus = null;
            pendingButton = null;
        }
    });
    
    // Confirm button
    if (confirmSubmit) {
        confirmSubmit.addEventListener('click', function() {
            if (!pendingCard || !pendingStatus || !pendingButton) return;
            
            const orderItemId = pendingCard.dataset.orderItemId;
            const newStatus = pendingStatus;
            const btn = pendingButton;
            const card = pendingCard;
            
            // Close modal
            modal.classList.remove('show');
            document.body.style.overflow = '';
            
            // Reset pending BEFORE fetch so modal can be reopened
            pendingCard = null;
            pendingStatus = null;
            pendingButton = null;
            
            // Disable button
            btn.disabled = true;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<span class="spinner"></span>';
            
            // Send AJAX request
            fetch('reading_log.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=update_status&order_item_id=' + orderItemId + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    card.dataset.status = newStatus;

                    const statusBadge = card.querySelector('.status-badge');
                    if (statusBadge) {
                        statusBadge.className = 'status-badge';
                        if (newStatus === 'Want to Read') {
                            statusBadge.classList.add('status-want');
                            statusBadge.innerHTML = '<i class="fas fa-bookmark"></i> 読みたい';
                        } else if (newStatus === 'Reading') {
                            statusBadge.classList.add('status-reading');
                            statusBadge.innerHTML = '<i class="fas fa-book-open"></i> 読書中';
                        } else if (newStatus === 'Finished') {
                            statusBadge.classList.add('status-finished');
                            statusBadge.innerHTML = '<i class="fas fa-check-circle"></i> 読了';
                        }
                    }

                    const allButtons = card.querySelectorAll('.status-btn');
                    allButtons.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');

                    updateButtonStates(card, newStatus);

                    if (newStatus === 'Finished') {
                        const reviewSection = card.querySelector('.review-section');
                        if (reviewSection) {
                            const bookId = card.querySelector('a[href*="detail.php"]');
                            if (bookId) {
                                const bookIdMatch = bookId.href.match(/id=(\d+)/);
                                if (bookIdMatch) {
                                    reviewSection.innerHTML = '<a href="review_write.php?order_item_id=' + orderItemId + '&book_id=' + bookIdMatch[1] + '" class="write-review-btn"><i class="fas fa-pen"></i> レビューを書く</a>';
                                }
                            }
                        }
                    }

                    btn.disabled = false;
                    btn.innerHTML = originalHTML;
                    console.log('Status updated successfully');
                } else {
                    console.error('Error:', data.message);
                    btn.disabled = false;
                    btn.innerHTML = originalHTML;
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            });
        });
    }
}

function updateButtonStates(bookCard, newStatus) {
    const wantBtn = bookCard.querySelector('.status-btn[data-status="Want to Read"]');
    const readingBtn = bookCard.querySelector('.status-btn[data-status="Reading"]');
    const finishedBtn = bookCard.querySelector('.status-btn[data-status="Finished"]');

    if (newStatus === 'Want to Read') {
        if (wantBtn) wantBtn.disabled = true;
        if (readingBtn) readingBtn.disabled = false;
        if (finishedBtn) finishedBtn.disabled = true;
    } else if (newStatus === 'Reading') {
        if (wantBtn) wantBtn.disabled = true;
        if (readingBtn) readingBtn.disabled = true;
        if (finishedBtn) finishedBtn.disabled = false;
    } else if (newStatus === 'Finished') {
        if (wantBtn) wantBtn.disabled = true;
        if (readingBtn) readingBtn.disabled = true;
        if (finishedBtn) finishedBtn.disabled = true;
    }
}

function getStatusLabel(status) {
    const labels = {
        'Finished': '読了',
        'Reading': '読書中',
        'Want to Read': '読みたい'
    };
    return labels[status] || status;
}

function getButtonIcon(status) {
    const icons = {
        'Finished': '<i class="fas fa-check-circle"></i>',
        'Reading': '<i class="fas fa-book-open"></i>',
        'Want to Read': '<i class="fas fa-bookmark"></i>'
    };
    return icons[status] || status;
}

function updateStats() {
    const bookCards = document.querySelectorAll('.reading-card');
    let finished = 0, reading = 0, wantToRead = 0;
    
    bookCards.forEach(card => {
        const status = card.dataset.status;
        if (status === 'Finished') finished++;
        else if (status === 'Reading') reading++;
        else if (status === 'Want to Read') wantToRead++;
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

function initMemoButtons() {
    const addMemoButtons = document.querySelectorAll('.add-memo-link');
    const editMemoButtons = document.querySelectorAll('.edit-memo-link');

    addMemoButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            openMemoEdit(this);
        });
    });

    editMemoButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            openMemoEdit(this);
        });
    });
}

function openMemoEdit(element) {
    const memoSection = element.closest('.memo-section');
    const editArea = memoSection.querySelector('.memo-edit-area');
    const displayArea = memoSection.querySelector('.memo-display');

    if (displayArea) {
        displayArea.style.display = 'none';
    }
    if (editArea) {
        editArea.style.display = 'block';
        const textarea = editArea.querySelector('textarea');
        if (textarea) {
            textarea.focus();
        }
    }
}

function closeMemoEdit(element) {
    const editArea = element.closest('.memo-edit-area');
    const memoSection = editArea.closest('.memo-section');
    const displayArea = memoSection.querySelector('.memo-display');

    if (displayArea) {
        displayArea.style.display = 'block';
    }
    editArea.style.display = 'none';
}

function saveMemo(element) {
    const editArea = element.closest('.memo-edit-area');
    const textarea = editArea.querySelector('textarea');
    const orderItemId = textarea.dataset.orderItemId;
    const memoText = textarea.value.trim();

    fetch('reading_log.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=update_memo&order_item_id=' + orderItemId + '&memo=' + encodeURIComponent(memoText)
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'ok') {
            const memoSection = editArea.closest('.memo-section');
            const displayArea = memoSection.querySelector('.memo-display');

            if (memoText === '') {
                memoSection.innerHTML = '<button type="button" class="add-memo-link" onclick="openMemoEdit(this)"><i class="fas fa-plus"></i> メモを追加</button><div class="memo-edit-area" style="display:none;"><textarea data-order-item-id="' + orderItemId + '" placeholder="この本についてのメモ..."></textarea><div class="memo-edit-buttons"><button type="button" class="memo-cancel" onclick="closeMemoEdit(this)">キャンセル</button><button type="button" class="memo-save" onclick="saveMemo(this)">保存</button></div></div>';
                initMemoButtons();
            } else {
                if (displayArea) {
                    displayArea.innerHTML = '<div class="memo-label-header"><i class="fas fa-sticky-note"></i> メモ</div><p class="memo-text">' + escapeHtml(memoText) + '</p><button type="button" class="edit-memo-link" onclick="openMemoEdit(this)"><i class="fas fa-edit"></i> 編集</button>';
                    displayArea.style.display = 'block';
                }
                editArea.style.display = 'none';
            }
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('メモの保存に失敗しました');
    });
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}