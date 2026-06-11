/**
 * Kotodama Cart — Lightweight, instant UI updates
 * No page reload on +/- clicks. AJAX sync in background.
 */

// Get CSRF token once on page load
const CSRF_TOKEN = (function() {
    const el = document.querySelector('input[name="csrf_token"]');
    return el ? el.value : '';
})();

// Format number with commas (Japanese style)
function formatPrice(num) {
    return num.toLocaleString('ja-JP');
}

// Recalculate and update all totals in the sidebar instantly
function recalcTotals() {
    const rows = document.querySelectorAll('.cart-item-row');
    let totalPrice = 0;
    let totalCount = 0;

    rows.forEach(row => {
        const input = row.querySelector('.qty-input');
        const qty = parseInt(input.value) || 0;
        const price = parseInt(row.dataset.price) || 0;
        const subtotal = price * qty;

        // Update subtotal cell
        const subtotalCell = row.querySelector('.subtotal-text');
        if (subtotalCell) subtotalCell.textContent = '￥' + formatPrice(subtotal);

        totalPrice += subtotal;
        totalCount += qty;
    });

    const shippingCost = (totalPrice >= 2000 || totalPrice === 0) ? 0 : 500;
    const finalTotal = totalPrice + shippingCost;

    // Update header count
    const cartHeading = document.querySelector('.cart-hero h1 span');
    if (cartHeading) cartHeading.textContent = '(' + totalCount + '点)';

    // Update sidebar summary
    const summaryRows = document.querySelectorAll('.summary-row');
    if (summaryRows[0]) {
        const subtotalSpan = summaryRows[0].querySelectorAll('span')[1];
        if (subtotalSpan) subtotalSpan.textContent = '￥' + formatPrice(totalPrice);
    }

    if (summaryRows[1]) {
        const shippingSpan = summaryRows[1].querySelectorAll('span')[1];
        if (shippingSpan) {
            if (shippingCost === 0) {
                shippingSpan.innerHTML = '<span class="free-shipping-badge"><i class="fas fa-check-circle"></i> 無料</span>';
            } else {
                shippingSpan.textContent = '￥' + formatPrice(shippingCost);
            }
        }
    }

    // Update total row
    const totalRow = document.querySelector('.total-row');
    if (totalRow) {
        const totalSpan = totalRow.querySelectorAll('span')[1];
        if (totalSpan) totalSpan.textContent = '￥' + formatPrice(finalTotal);
    }

    // Update cart badge in header
    const cartBadge = document.querySelector('.cart-count');
    if (cartBadge) cartBadge.textContent = totalCount;

    // If cart is empty after removal, reload to show empty state
    if (rows.length === 0) {
        location.reload();
    }
}

// Send quantity update to server (background, no reload)
function syncCart(bookId, qty) {
    const formData = new FormData();
    formData.append('qty[' + bookId + ']', qty);
    formData.append('action', 'update');
    formData.append('ajax', '1');
    formData.append('csrf_token', CSRF_TOKEN);

    return fetch('cart.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .catch(err => console.error('Cart sync error:', err));
}

// Remove item from server (background)
function syncRemove(bookId) {
    return fetch('cart.php?action=remove&id=' + encodeURIComponent(bookId) + '&token=' + encodeURIComponent(CSRF_TOKEN))
        .catch(err => console.error('Cart remove error:', err));
}

// Main quantity update handler — instant UI, async backend
function updateQty(btn, change) {
    const wrapper = btn.closest('.qty-control');
    const input = wrapper.querySelector('.qty-input');
    const minusBtn = wrapper.querySelector('.qty-minus');
    const row = btn.closest('.cart-item-row');
    let currentVal = parseInt(input.value) || 1;

    // DELETE: if qty is 1 and clicking minus, remove the item
    if (change === -1 && currentVal === 1) {
        const id = wrapper.dataset.id;
        // Animate row removal
        row.style.transition = 'opacity 0.3s, transform 0.3s';
        row.style.opacity = '0';
        row.style.transform = 'translateX(-20px)';
        setTimeout(() => {
            row.remove();
            recalcTotals();
        }, 300);
        syncRemove(id);
        return;
    }

    // Calculate new value
    let newVal = currentVal + change;
    if (newVal < 1) newVal = 1;
    input.value = newVal;

    // Update minus button icon (trash when qty=1)
    if (newVal === 1) {
        minusBtn.innerHTML = '<i class="fas fa-trash-alt"></i>';
        minusBtn.classList.add('trash-mode');
    } else {
        minusBtn.innerHTML = '<i class="fas fa-minus"></i>';
        minusBtn.classList.remove('trash-mode');
    }

    // Instant UI update
    recalcTotals();

    // Background sync to server
    const id = wrapper.dataset.id;
    syncCart(id, newVal);
}