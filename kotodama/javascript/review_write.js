document.addEventListener('DOMContentLoaded', function() {
    const textarea = document.getElementById('reviewContent');
    const counter = document.getElementById('charCounter');
    const submitBtn = document.getElementById('submitBtn');
    const isPublicCheckbox = document.getElementById('isPublic');
    const minCharsForPublic = 200;

    const modalHTML = `
        <div class="custom-modal-overlay" id="customModal">
            <div class="custom-modal">
                <div class="modal-icon">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <h3 class="modal-title" id="modalTitle">エラー</h3>
                <p class="modal-message" id="modalMessage">メッセージ</p>
                <button class="modal-btn" id="modalBtn">OK</button>
            </div>
        </div>
    `;
    document.body.insertAdjacentHTML('beforeend', modalHTML);

    const modalStyles = `
        <style>
            .custom-modal-overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.5);
                display: none;
                align-items: center;
                justify-content: center;
                z-index: 9999;
                backdrop-filter: blur(4px);
                animation: fadeIn 0.2s ease;
            }
            .custom-modal-overlay.show {
                display: flex;
            }
            .custom-modal {
                background: #fff;
                border-radius: 16px;
                padding: 30px 40px;
                max-width: 400px;
                width: 90%;
                text-align: center;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
                animation: slideUp 0.3s ease;
            }
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            @keyframes slideUp {
                from { transform: translateY(20px); opacity: 0; }
                to { transform: translateY(0); opacity: 1; }
            }
            .modal-icon {
                width: 60px;
                height: 60px;
                border-radius: 50%;
                background: linear-gradient(135deg, #fee2e2, #fecaca);
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px;
            }
            .modal-icon i {
                font-size: 28px;
                color: #dc3545;
            }
            .modal-icon.success {
                background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            }
            .modal-icon.success i {
                color: #16a34a;
            }
            .modal-icon.warning {
                background: linear-gradient(135deg, #fef3c7, #fde68a);
            }
            .modal-icon.warning i {
                color: #f59e0b;
            }
            .modal-title {
                font-size: 1.3rem;
                color: #333;
                margin: 0 0 10px 0;
            }
            .modal-message {
                color: #666;
                margin: 0 0 25px 0;
                line-height: 1.6;
            }
            .modal-btn {
                background: linear-gradient(135deg, #5B3256, #8B5A8B);
                color: #fff;
                border: none;
                padding: 12px 50px;
                border-radius: 25px;
                font-size: 1rem;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.3s;
            }
            .modal-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 15px rgba(91, 50, 86, 0.4);
            }
        </style>
    `;
    document.head.insertAdjacentHTML('beforeend', modalStyles);
    
    const modal = document.getElementById('customModal');
    const modalTitle = document.getElementById('modalTitle');
    const modalMessage = document.getElementById('modalMessage');
    const modalBtn = document.getElementById('modalBtn');
    const modalIcon = document.querySelector('.modal-icon');
    
    function showModal(title, message, type = 'error') {
        modalTitle.textContent = title;
        modalMessage.textContent = message;
        modalIcon.className = 'modal-icon ' + type;
        
        const iconClass = type === 'success' ? 'fa-check-circle' : 
                          type === 'warning' ? 'fa-exclamation-triangle' : 'fa-exclamation-circle';
        modalIcon.innerHTML = '<i class="fas ' + iconClass + '"></i>';
        
        modal.classList.add('show');
    }
    
    function hideModal() {
        modal.classList.remove('show');
    }
    
    modalBtn.addEventListener('click', hideModal);
    modal.addEventListener('click', function(e) {
        if (e.target === modal) hideModal();
    });
    
    function updateCounter() {
        const len = textarea.value.length;
        const isPublic = isPublicCheckbox && !isPublicCheckbox.disabled && isPublicCheckbox.checked;
        
        if (isPublic) {
            counter.textContent = len + ' / ' + minCharsForPublic + '文字';
            if (len < minCharsForPublic) {
                counter.className = 'char-counter warning';
                counter.textContent += ' （あと' + (minCharsForPublic - len) + '文字）';
            } else {
                counter.className = 'char-counter success';
                counter.textContent += ' ✓';
            }
        } else {
            counter.textContent = len + '文字';
            counter.className = 'char-counter';
        }
    }
    
    textarea.addEventListener('input', updateCounter);
    if (isPublicCheckbox) {
        isPublicCheckbox.addEventListener('change', updateCounter);
    }
    updateCounter(); 

    document.getElementById('reviewForm').addEventListener('submit', function(e) {
        const rating = document.querySelector('input[name="rating"]:checked');
        if (!rating) {
            e.preventDefault();
            showModal('評価が必要です', '星をクリックして評価を選択してください。', 'warning');
            return;
        }
        
        const isPublic = isPublicCheckbox && !isPublicCheckbox.disabled && isPublicCheckbox.checked;
        
        if (isPublic && textarea.value.length < minCharsForPublic) {
            e.preventDefault();
            showModal('文字数が足りません', '公開レビューは200文字以上で入力してください。あと' + (minCharsForPublic - textarea.value.length) + '文字必要です。', 'warning');
            return;
        }
        
        if (textarea.value.length === 0) {
            e.preventDefault();
            showModal('レビュー内容が必要です', 'レビュー内容を入力してください。', 'warning');
            return;
        }
    });
});