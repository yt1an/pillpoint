/**
 * PillPoint Management System - Vanilla ES6 Client Application
 */

// =============================================================================
// 1. Modal Management
// =============================================================================
function openModal(modalId) {
    const el = document.getElementById(modalId);
    if (el) {
        el.classList.add('active');
    }
}

function closeModal(modalId) {
    const el = document.getElementById(modalId);
    if (el) {
        el.classList.remove('active');
    }
}

// Close modal on click outside content
document.addEventListener('click', (e) => {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.classList.remove('active');
    }
});

// =============================================================================
// 2. Inventory Helpers
// =============================================================================
function openAdjustModal(batchId, batchName, currentQty) {
    document.getElementById('adjust-batch-id').value = batchId;
    document.getElementById('adjust-batch-name').textContent = batchName;
    document.getElementById('adjust-new-quantity').value = currentQty;
    openModal('modal-adjust-stock');
}

async function submitAdjustStock(event) {
    event.preventDefault();
    const form = event.target;
    const formData = new FormData(form);

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=inventory/adjust_stock`, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();

        if (res.success) {
            alert(res.message || 'Stock updated successfully.');
            closeModal('modal-adjust-stock');
            window.location.reload();
        } else {
            alert('Error: ' + (res.message || 'Failed to update stock.'));
        }
    } catch (err) {
        alert('Server error: ' + err.message);
    }
}

// =============================================================================
// 3. POS Terminal State & Operations
// =============================================================================
let cart = [];

function filterPosCatalog(query) {
    const q = query.toLowerCase().trim();
    const cards = document.querySelectorAll('.product-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const searchTerms = card.getAttribute('data-search') || '';
        if (q === '' || searchTerms.includes(q)) {
            card.classList.remove('is-hidden');
            visibleCount++;
        } else {
            card.classList.add('is-hidden');
        }
    });

    const noMatchBox = document.getElementById('pos-no-match-box');
    const noMatchQuery = document.getElementById('pos-no-match-query');
    if (noMatchBox) {
        if (visibleCount === 0 && q !== '') {
            if (noMatchQuery) noMatchQuery.textContent = query.trim();
            noMatchBox.classList.remove('is-hidden');
        } else {
            noMatchBox.classList.add('is-hidden');
        }
    }
}

function handlePosSearchKeydown(event) {
    if (event.key !== 'Enter') return;
    event.preventDefault();

    const searchInput = document.getElementById('pos-search');
    const visibleCards = Array.from(document.querySelectorAll('.product-card:not(.is-hidden)'));

    if (visibleCards.length === 1) {
        const card = visibleCards[0];
        const qty = parseInt(card.getAttribute('data-available-qty') || '0', 10);
        if (qty > 0) {
            card.click();
            if (searchInput) searchInput.select();
        } else {
            findAlternativeForProduct(
                parseInt(card.getAttribute('data-product-id') || '0', 10),
                card.getAttribute('data-product-name') || '',
                card.getAttribute('data-category') || '',
                card.getAttribute('data-generic-name') || ''
            );
        }
    } else if (visibleCards.length === 0 && searchInput && searchInput.value.trim() !== '') {
        findAlternativeForSearch();
    }
}

function showPosQtyNotice(message) {
    const noticeEl = document.getElementById('pos-qty-notice');
    if (!noticeEl) return;
    if (!message) {
        noticeEl.textContent = '';
        noticeEl.classList.remove('is-visible');
        return;
    }
    noticeEl.textContent = message;
    noticeEl.classList.add('is-visible');
}

function setCartItemQty(batchId, inputEl) {
    const item = cart.find(i => i.batch_id === batchId);
    if (!item || !inputEl) return;

    const raw = inputEl.value.trim();
    if (raw === '') {
        return;
    }

    let parsed = parseInt(raw, 10);
    if (isNaN(parsed) || parsed < 1) {
        parsed = 1;
        inputEl.value = '1';
        showPosQtyNotice('');
    } else if (parsed > item.available_qty) {
        parsed = item.available_qty;
        inputEl.value = String(item.available_qty);
        showPosQtyNotice(`Maximum available stock for ${item.product_name} (Batch ${item.batch_number}) is ${item.available_qty} units.`);
    } else {
        showPosQtyNotice('');
    }

    item.quantity = parsed;
    const row = inputEl.closest('.cart-item');
    const lineTotalEl = row ? row.querySelector('.cart-item-line-total') : null;
    if (lineTotalEl) {
        lineTotalEl.textContent = `₱${(item.unit_price * item.quantity).toFixed(2)}`;
    }
    calculateChange();
}

function normalizeCartItemQty(batchId, inputEl) {
    const item = cart.find(i => i.batch_id === batchId);
    if (!item || !inputEl) return;

    const raw = inputEl.value.trim();
    let parsed = parseInt(raw, 10);
    if (raw === '' || isNaN(parsed) || parsed < 1) {
        parsed = 1;
    } else if (parsed > item.available_qty) {
        parsed = item.available_qty;
        showPosQtyNotice(`Maximum available stock for ${item.product_name} (Batch ${item.batch_number}) is ${item.available_qty} units.`);
    }
    item.quantity = parsed;
    inputEl.value = String(parsed);

    const row = inputEl.closest('.cart-item');
    const lineTotalEl = row ? row.querySelector('.cart-item-line-total') : null;
    if (lineTotalEl) {
        lineTotalEl.textContent = `₱${(item.unit_price * item.quantity).toFixed(2)}`;
    }
    calculateChange();
}

function findAlternativeForSearch() {
    const searchInput = document.getElementById('pos-search');
    const query = searchInput ? searchInput.value.trim() : '';
    if (!query) return;
    requestPosAlternatives({ query: query, product_id: 0, category: '', generic_name: '' });
}

function findAlternativeForProduct(productId, productName, category, genericName) {
    requestPosAlternatives({
        query: productName,
        product_id: productId || 0,
        category: category || '',
        generic_name: genericName || ''
    });
}

async function requestPosAlternatives(payload) {
    const subtitleEl = document.getElementById('pos-alt-subtitle');
    const badgeEl = document.getElementById('pos-alt-source-badge');
    const bodyEl = document.getElementById('pos-alt-body');

    if (subtitleEl) subtitleEl.textContent = `Alternatives for: ${payload.query}`;
    if (badgeEl) {
        badgeEl.textContent = 'Checking';
        badgeEl.className = 'tag tag-neutral';
    }
    if (bodyEl) {
        bodyEl.innerHTML = '<div class="table-empty">Finding matching in-stock medicines...</div>';
    }
    openModal('modal-pos-alternatives');

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=pos/find_alternative`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        });
        const res = await response.json();

        if (!res.success) {
            if (bodyEl) bodyEl.innerHTML = `<div class="table-empty">${res.message || 'Could not find alternatives.'}</div>`;
            return;
        }

        if (badgeEl) {
            badgeEl.textContent = res.source || 'Catalog Match';
            badgeEl.className = res.source === 'Gemini AI' ? 'tag tag-success' : 'tag tag-info';
        }

        const alts = Array.isArray(res.alternatives) ? res.alternatives : [];
        if (!bodyEl) return;

        if (alts.length === 0) {
            bodyEl.innerHTML = '<div class="table-empty">No matching in-stock alternatives found in the catalog.</div>';
            return;
        }

        bodyEl.innerHTML = '';
        alts.forEach(alt => {
            const isGenericEq = alt.match_type === 'generic_equivalent';
            const card = document.createElement('div');
            card.className = 'alt-item-card';

            const info = document.createElement('div');
            info.className = 'alt-item-info';

            const badgeWrap = document.createElement('div');
            badgeWrap.className = 'alt-item-badge-row';
            const badge = document.createElement('span');
            badge.className = isGenericEq ? 'tag tag-success' : 'tag tag-warning';
            badge.textContent = alt.badge_label || (isGenericEq ? 'Generic Equivalent' : 'Therapeutic Alternative - MD Approval Required');
            badgeWrap.appendChild(badge);

            const title = document.createElement('div');
            title.className = 'text-bold';
            title.textContent = alt.product_name;

            const meta = document.createElement('div');
            meta.className = 'text-secondary text-small';
            const genericPart = alt.generic_name ? `${alt.generic_name} • ` : '';
            meta.textContent = `${genericPart}${alt.category} • Batch ${alt.batch_number} • Stock: ${alt.available_qty} • ₱${Number(alt.selling_price).toFixed(2)}`;

            const note = document.createElement('div');
            note.className = 'text-muted text-xs text-sm-margin';
            note.textContent = alt.clinical_note || '';

            info.appendChild(badgeWrap);
            info.appendChild(title);
            info.appendChild(meta);
            info.appendChild(note);

            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = isGenericEq ? 'btn btn-primary btn-sm' : 'btn btn-secondary btn-sm';
            addBtn.textContent = isGenericEq ? 'Add to Cart' : 'Select Alternative';
            addBtn.addEventListener('click', () => {
                if (!isGenericEq) {
                    const approved = confirm(
                        `Therapeutic Alternative Selected (${alt.product_name}):\n\n` +
                        'Please confirm that prescriber (MD) approval and patient allergy verification have been completed before adding to cart.'
                    );
                    if (!approved) {
                        return;
                    }
                }
                addToCart({
                    batch_id: Number(alt.batch_id),
                    product_id: Number(alt.product_id),
                    product_name: alt.product_name,
                    batch_number: alt.batch_number,
                    selling_price: Number(alt.selling_price),
                    available_qty: Number(alt.available_qty),
                    expiry_date: alt.expiry_date
                });
                closeModal('modal-pos-alternatives');
            });

            card.appendChild(info);
            card.appendChild(addBtn);
            bodyEl.appendChild(card);
        });
    } catch (err) {
        if (bodyEl) {
            bodyEl.innerHTML = `<div class="table-empty">Error finding alternatives: ${err.message}</div>`;
        }
    }
}

function addToCart(product) {
    const existing = cart.find(item => item.batch_id === product.batch_id);

    if (existing) {
        if (existing.quantity + 1 > product.available_qty) {
            alert(`Cannot add more. Only ${product.available_qty} units available in Batch ${product.batch_number}.`);
            return;
        }
        existing.quantity += 1;
    } else {
        if (product.available_qty <= 0) {
            alert(`Batch ${product.batch_number} is out of stock.`);
            return;
        }
        cart.push({
            batch_id: product.batch_id,
            product_id: product.product_id,
            product_name: product.product_name,
            batch_number: product.batch_number,
            unit_price: product.selling_price,
            available_qty: product.available_qty,
            quantity: 1
        });
    }

    renderCart();
}

function updateCartItemQty(batchId, delta) {
    const item = cart.find(i => i.batch_id === batchId);
    if (!item) return;

    const newQty = item.quantity + delta;
    if (newQty <= 0) {
        removeFromCart(batchId);
        return;
    }

    if (newQty > item.available_qty) {
        alert(`Maximum available stock reached (${item.available_qty} units).`);
        return;
    }

    item.quantity = newQty;
    renderCart();
}

function removeFromCart(batchId) {
    cart = cart.filter(item => item.batch_id !== batchId);
    renderCart();
}

function clearCart() {
    if (cart.length === 0) return;
    if (confirm('Clear all items from the current cart?')) {
        cart = [];
        showPosQtyNotice('');
        renderCart();
    }
}

let hasSeniorPwdDiscount = false;

function roundMoney(value) {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

function calculateCartBreakdown() {
    const subtotal = roundMoney(cart.reduce((sum, item) => sum + (item.unit_price * item.quantity), 0));

    if (hasSeniorPwdDiscount) {
        const vatExemptPrice = roundMoney(subtotal / 1.12);
        const lessVat = roundMoney(subtotal - vatExemptPrice);
        const discountAmount = roundMoney(vatExemptPrice * 0.20);
        const total = roundMoney(vatExemptPrice - discountAmount);
        return { subtotal, hasDiscount: true, vatExemptPrice, lessVat, discountAmount, total };
    }

    return {
        subtotal,
        hasDiscount: false,
        vatExemptPrice: subtotal,
        lessVat: 0,
        discountAmount: 0,
        total: subtotal
    };
}

function calculateCartTotal() {
    return calculateCartBreakdown().total;
}

function updateDiscountButtonUI() {
    const btn = document.getElementById('btn-toggle-discount');
    if (!btn) return;

    if (hasSeniorPwdDiscount) {
        btn.classList.add('is-active');
        btn.setAttribute('aria-pressed', 'true');
        btn.textContent = 'Remove Senior / PWD Discount';
    } else {
        btn.classList.remove('is-active');
        btn.setAttribute('aria-pressed', 'false');
        btn.textContent = 'Apply Senior / PWD Discount';
    }
}

function updateCartSummaryDisplay(breakdown) {
    const subtotalEl = document.getElementById('cart-subtotal');
    const lessVatEl = document.getElementById('cart-less-vat');
    const lessDiscEl = document.getElementById('cart-less-discount');
    const totalEl = document.getElementById('cart-total');

    if (subtotalEl) subtotalEl.textContent = `₱${breakdown.subtotal.toFixed(2)}`;
    if (lessVatEl) lessVatEl.textContent = breakdown.lessVat > 0 ? `-₱${breakdown.lessVat.toFixed(2)}` : '₱0.00';
    if (lessDiscEl) lessDiscEl.textContent = breakdown.discountAmount > 0 ? `-₱${breakdown.discountAmount.toFixed(2)}` : '₱0.00';
    if (totalEl) totalEl.textContent = `₱${breakdown.total.toFixed(2)}`;
}

function toggleSeniorPwdDiscount() {
    hasSeniorPwdDiscount = !hasSeniorPwdDiscount;
    updateDiscountButtonUI();
    calculateChange();
}

function calculateChange() {
    const breakdown = calculateCartBreakdown();
    updateCartSummaryDisplay(breakdown);

    const total = breakdown.total;
    const tenderedInput = document.getElementById('pos-tendered');
    const changeDueEl = document.getElementById('pos-change-due');
    const validationEl = document.getElementById('pos-validation-msg');
    const checkoutBtn = document.getElementById('btn-checkout');
    if (!tenderedInput || !changeDueEl) return;

    const rawValue = tenderedInput.value.trim();
    const tendered = parseFloat(rawValue);

    if (cart.length === 0) {
        changeDueEl.textContent = '₱0.00';
        if (validationEl) {
            validationEl.textContent = '';
            validationEl.classList.remove('is-visible');
        }
        if (checkoutBtn) checkoutBtn.disabled = true;
        return;
    }

    if (rawValue === '' || isNaN(tendered) || tendered <= 0) {
        changeDueEl.textContent = '₱0.00';
        if (validationEl) {
            validationEl.textContent = 'Enter cash received';
            validationEl.classList.add('is-visible');
        }
        if (checkoutBtn) checkoutBtn.disabled = true;
        return;
    }

    if (tendered < total) {
        changeDueEl.textContent = '₱0.00';
        if (validationEl) {
            validationEl.textContent = 'Not enough cash';
            validationEl.classList.add('is-visible');
        }
        if (checkoutBtn) checkoutBtn.disabled = true;
        return;
    }

    const change = Math.max(0, tendered - total);
    changeDueEl.textContent = `₱${change.toFixed(2)}`;
    if (validationEl) {
        validationEl.textContent = '';
        validationEl.classList.remove('is-visible');
    }
    if (checkoutBtn) checkoutBtn.disabled = false;
}

function renderCart() {
    const container = document.getElementById('cart-items-container');
    if (!container) return;

    if (cart.length === 0) {
        container.innerHTML = `
            <div id="cart-empty-message" class="cart-empty">
                <div class="cart-empty-text">Cart is empty.</div>
                <div class="cart-empty-sub">Click on a medicine on the left to add it to the ticket.</div>
            </div>
        `;
        calculateChange();
        return;
    }

    container.innerHTML = '';

    cart.forEach(item => {
        const itemSubtotal = item.unit_price * item.quantity;

        const row = document.createElement('div');
        row.className = 'cart-item';
        row.innerHTML = `
            <div class="cart-item-info">
                <div class="cart-item-title">${item.product_name}</div>
                <div class="cart-item-sub">Batch: ${item.batch_number} &bull; ₱${item.unit_price.toFixed(2)}/ea</div>
            </div>

            <div class="cart-item-qty">
                <button type="button" class="btn btn-secondary btn-sm" onclick="updateCartItemQty(${item.batch_id}, -1)">-</button>
                <input
                    type="number"
                    min="1"
                    max="${item.available_qty}"
                    value="${item.quantity}"
                    class="input cart-item-qty-input"
                    aria-label="Quantity"
                    oninput="setCartItemQty(${item.batch_id}, this)"
                    onchange="normalizeCartItemQty(${item.batch_id}, this)"
                >
                <button type="button" class="btn btn-secondary btn-sm" onclick="updateCartItemQty(${item.batch_id}, 1)">+</button>
            </div>

            <div class="cart-item-price">
                <div class="cart-item-line-total">₱${itemSubtotal.toFixed(2)}</div>
                <button type="button" class="cart-item-remove" onclick="removeFromCart(${item.batch_id})">Remove</button>
            </div>
        `;
        container.appendChild(row);
    });

    calculateChange();
}

async function submitCheckout() {
    if (cart.length === 0) {
        alert('Please add items to cart before completing sale.');
        return;
    }

    const breakdown = calculateCartBreakdown();
    const total = breakdown.total;
    const tenderedInput = document.getElementById('pos-tendered');
    const validationEl = document.getElementById('pos-validation-msg');

    const rawValue = tenderedInput ? tenderedInput.value.trim() : '';
    const tendered = parseFloat(rawValue);

    if (rawValue === '' || isNaN(tendered) || tendered <= 0) {
        if (validationEl) {
            validationEl.textContent = 'Enter cash received';
            validationEl.classList.add('is-visible');
        }
        if (tenderedInput) tenderedInput.focus();
        return;
    }

    if (tendered < total) {
        if (validationEl) {
            validationEl.textContent = 'Not enough cash';
            validationEl.classList.add('is-visible');
        }
        if (tenderedInput) tenderedInput.focus();
        return;
    }

    const customerInput = document.getElementById('pos-customer');
    const customer = (customerInput && customerInput.value.trim()) ? customerInput.value.trim() : 'Walk-in Customer';

    const paymentSelect = document.getElementById('pos-payment-method');
    const paymentMethod = paymentSelect ? paymentSelect.value : 'cash';

    const payload = {
        items: cart.map(i => ({ batch_id: i.batch_id, quantity: i.quantity })),
        amount_paid: tendered,
        payment_method: paymentMethod,
        customer_name: customer,
        has_discount: breakdown.hasDiscount ? 1 : 0
    };

    const btn = document.getElementById('btn-checkout');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Processing...';
    }

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=pos/checkout`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        });

        const res = await response.json();

        if (res.success && res.receipt) {
            displayReceipt(res.receipt);
            cart = [];
            showPosQtyNotice('');
            hasSeniorPwdDiscount = false;
            updateDiscountButtonUI();
            if (tenderedInput) tenderedInput.value = '';
            if (customerInput) customerInput.value = '';
            renderCart();
        } else {
            alert('Checkout failed: ' + (res.message || 'Unknown error occurred.'));
        }
    } catch (err) {
        alert('Server communication error: ' + err.message);
    } finally {
        if (btn) {
            btn.textContent = 'Complete Sale';
            calculateChange();
        }
    }
}

function displayReceipt(receipt) {
    document.getElementById('receipt-invoice').textContent = `INVOICE: ${receipt.invoice_number}`;
    document.getElementById('receipt-date').textContent = receipt.date_time;
    document.getElementById('receipt-customer').textContent = receipt.customer_name;

    const discountInfoEl = document.getElementById('receipt-discount-info');
    const vatRowEl = document.getElementById('receipt-vat-row');
    const discRowEl = document.getElementById('receipt-disc-row');

    const hasDiscount = Boolean(receipt.has_discount) || receipt.discount_type === 'senior_pwd';
    if (discountInfoEl && vatRowEl && discRowEl) {
        if (hasDiscount) {
            discountInfoEl.classList.remove('receipt-discount-hidden');
            vatRowEl.classList.remove('receipt-discount-hidden');
            discRowEl.classList.remove('receipt-discount-hidden');
        } else {
            discountInfoEl.classList.add('receipt-discount-hidden');
            vatRowEl.classList.add('receipt-discount-hidden');
            discRowEl.classList.add('receipt-discount-hidden');
        }
    }

    const itemsContainer = document.getElementById('receipt-items-list');
    itemsContainer.innerHTML = '';

    receipt.items.forEach(item => {
        const div = document.createElement('div');
        div.className = 'receipt-row';
        div.innerHTML = `
            <span>${item.product_name} (${item.quantity}x @ ₱${item.unit_price.toFixed(2)})</span>
            <strong>₱${item.subtotal.toFixed(2)}</strong>
        `;
        itemsContainer.appendChild(div);
    });

    const subtotalVal = typeof receipt.subtotal === 'number' ? receipt.subtotal : receipt.total_amount;
    const lessVatVal = typeof receipt.less_vat === 'number' ? receipt.less_vat : 0;
    const discVal = typeof receipt.discount_amount === 'number' ? receipt.discount_amount : 0;

    const rSubtotal = document.getElementById('receipt-subtotal');
    const rVat = document.getElementById('receipt-less-vat');
    const rDisc = document.getElementById('receipt-less-discount');

    if (rSubtotal) rSubtotal.textContent = `₱${subtotalVal.toFixed(2)}`;
    if (rVat) rVat.textContent = `-₱${lessVatVal.toFixed(2)}`;
    if (rDisc) rDisc.textContent = `-₱${discVal.toFixed(2)}`;

    document.getElementById('receipt-total').textContent = `₱${receipt.total_amount.toFixed(2)}`;
    document.getElementById('receipt-paid').textContent = `₱${receipt.amount_paid.toFixed(2)} (${receipt.payment_method.toUpperCase()})`;
    document.getElementById('receipt-change').textContent = `₱${receipt.change_due.toFixed(2)}`;

    openModal('modal-receipt');
}

// =============================================================================
// 4. Expiry Check & Owner Email Alert Trigger
// =============================================================================
function renderStatusBanner(bannerId, titleId, textId, mailStatus, message) {
    const banner = document.getElementById(bannerId);
    const titleEl = document.getElementById(titleId);
    const textEl = document.getElementById(textId);
    if (!banner || !textEl) return;

    let boxClass = 'alert-box-info';
    let title = 'Expiry Check:';
    if (mailStatus === 'sent') {
        boxClass = 'alert-box-success';
        title = 'Email Sent:';
    } else if (mailStatus === 'error') {
        boxClass = 'alert-box-danger';
        title = 'Email Error:';
    } else if (mailStatus === 'disabled') {
        boxClass = 'alert-box-warning';
        title = 'Expiry Check:';
    }

    banner.className = `alert-box ${boxClass}`;
    if (titleEl) titleEl.textContent = title;
    textEl.textContent = message;
}

async function triggerInventoryExpiryCheck() {
    const btn = document.getElementById('btn-inv-check-notify');
    const textEl = document.getElementById('inv-check-text');
    const spinnerEl = document.getElementById('inv-check-spinner');

    if (btn) btn.disabled = true;
    if (textEl) textEl.classList.add('spinner-text-hidden');
    if (spinnerEl) spinnerEl.classList.remove('spinner-text-hidden');

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=inventory/analyze_risk_with_ai`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();

        if (res.success) {
            const msg = `${res.mail_message || 'Expiry check completed.'}`;
            renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', res.mail_status, msg);
        } else {
            renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', 'error', res.message || 'Could not run expiry check.');
        }
    } catch (err) {
        renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', 'error', 'Could not connect to expiry check: ' + err.message);
    } finally {
        if (btn) btn.disabled = false;
        if (textEl) textEl.classList.remove('spinner-text-hidden');
        if (spinnerEl) spinnerEl.classList.add('spinner-text-hidden');
    }
}

async function triggerInventoryLowStockCheck() {
    const btn = document.getElementById('btn-inv-check-low-stock');
    const textEl = document.getElementById('inv-low-stock-text');
    const spinnerEl = document.getElementById('inv-low-stock-spinner');

    if (btn) btn.disabled = true;
    if (textEl) textEl.classList.add('spinner-text-hidden');
    if (spinnerEl) spinnerEl.classList.remove('spinner-text-hidden');

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=inventory/check_low_stock`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();

        if (res.success) {
            const msg = res.mail_message || 'Low-stock check completed.';
            renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', res.mail_status, msg);
        } else {
            renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', 'error', res.message || 'Could not run low-stock check.');
        }
    } catch (err) {
        renderStatusBanner('inventory-status-banner', 'inventory-status-title', 'inventory-status-text', 'error', 'Could not connect to low-stock check: ' + err.message);
    } finally {
        if (btn) btn.disabled = false;
        if (textEl) textEl.classList.remove('spinner-text-hidden');
        if (spinnerEl) spinnerEl.classList.add('spinner-text-hidden');
    }
}

async function triggerAiRiskAnalysis() {
    const btn = document.getElementById('btn-run-ai');
    const textEl = document.getElementById('ai-btn-text');
    const spinnerEl = document.getElementById('ai-spinner');
    const executiveEl = document.getElementById('ai-executive-text');
    const badgeEl = document.getElementById('ai-source-badge');

    if (btn) btn.disabled = true;
    if (textEl) textEl.classList.add('spinner-text-hidden');
    if (spinnerEl) spinnerEl.classList.remove('spinner-text-hidden');

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=inventory/analyze_risk_with_ai`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        const res = await response.json();

        if (res.success) {
            if (badgeEl) {
                badgeEl.textContent = res.source;
                badgeEl.className = 'tag tag-success';
            }

            if (executiveEl) {
                executiveEl.innerHTML = `<strong>Summary:</strong> ${res.executive_summary}`;
            }

            if (res.mail_message) {
                renderStatusBanner('risk-mail-status-banner', 'risk-mail-status-title', 'risk-mail-status-text', res.mail_status, res.mail_message);
            }

            // Update individual table rows with live risk level, notified timestamp, and recommendations
            if (Array.isArray(res.data)) {
                res.data.forEach(item => {
                    const row = document.getElementById(`batch-row-${item.batch_id}`);
                    if (row) {
                        const tier = item.risk_tier || item.ai_urgency || 'Low';
                        const badgeCell = row.querySelector('.ai-risk-badge-cell');
                        if (badgeCell) {
                            let tagClass = 'tag-success';
                            if (tier === 'High') tagClass = 'tag-danger';
                            else if (tier === 'Medium') tagClass = 'tag-warning';
                            const label = item.risk_level === 'EXPIRED' ? 'Expired' : `${tier} Risk`;
                            badgeCell.innerHTML = `<span class="tag ${tagClass}">${label}</span>`;
                        }

                        if (tier === 'High') {
                            row.classList.add('table-row-alert');
                        } else {
                            row.classList.remove('table-row-alert');
                        }

                        const notifyEl = document.getElementById(`batch-notify-${item.batch_id}`);
                        if (notifyEl && item.last_notified_at) {
                            notifyEl.textContent = `Notified: ${item.last_notified_at}`;
                        }

                        const actionCell = row.querySelector('.ai-action-text');
                        if (actionCell) {
                            actionCell.textContent = item.ai_recommendation || item.recommendation;
                        }
                    }
                });
            }
        } else {
            renderStatusBanner('risk-mail-status-banner', 'risk-mail-status-title', 'risk-mail-status-text', 'error', res.message || 'Could not complete check.');
        }
    } catch (err) {
        renderStatusBanner('risk-mail-status-banner', 'risk-mail-status-title', 'risk-mail-status-text', 'error', 'Could not connect to expiry check: ' + err.message);
    } finally {
        if (btn) btn.disabled = false;
        if (textEl) textEl.classList.remove('spinner-text-hidden');
        if (spinnerEl) spinnerEl.classList.add('spinner-text-hidden');
    }
}

// =============================================================================
// 5. Sales History Receipt Modal
// =============================================================================
async function viewSaleReceipt(saleId) {
    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=sales/receipt&id=${encodeURIComponent(saleId)}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();

        if (res.success && res.receipt) {
            displaySaleHistoryReceipt(res.receipt);
        } else {
            alert(res.message || 'Could not load receipt details.');
        }
    } catch (err) {
        alert('Error loading receipt: ' + err.message);
    }
}

let activeReceiptSaleId = 0;

function displaySaleHistoryReceipt(receipt) {
    activeReceiptSaleId = Number(receipt.sale_id || 0);
    const invoiceEl = document.getElementById('sale-receipt-invoice');
    const dateEl = document.getElementById('sale-receipt-date');
    const cashierEl = document.getElementById('sale-receipt-cashier');
    const customerEl = document.getElementById('sale-receipt-customer');
    const discountStatusEl = document.getElementById('sale-receipt-discount-status');

    if (invoiceEl) invoiceEl.textContent = `RECEIPT: ${receipt.invoice_number}`;
    if (dateEl) dateEl.textContent = receipt.date_time;
    if (cashierEl) cashierEl.textContent = receipt.cashier_name || 'System';
    if (customerEl) customerEl.textContent = receipt.customer_name || 'Walk-in Customer';

    const hasDiscount = Boolean(receipt.has_discount) || receipt.discount_type === 'senior_pwd';
    if (discountStatusEl) {
        discountStatusEl.textContent = hasDiscount ? 'Senior / PWD (20% + VAT Exempt)' : 'Regular';
    }

    const vatRowEl = document.getElementById('sale-receipt-vat-row');
    const discRowEl = document.getElementById('sale-receipt-disc-row');
    if (vatRowEl && discRowEl) {
        if (hasDiscount) {
            vatRowEl.classList.remove('receipt-discount-hidden');
            discRowEl.classList.remove('receipt-discount-hidden');
        } else {
            vatRowEl.classList.add('receipt-discount-hidden');
            discRowEl.classList.add('receipt-discount-hidden');
        }
    }

    const itemsBody = document.getElementById('sale-receipt-items-body');
    if (itemsBody) {
        itemsBody.innerHTML = '';
        (receipt.items || []).forEach(item => {
            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            tdName.textContent = item.product_name;

            const tdBatch = document.createElement('td');
            tdBatch.textContent = item.batch_number;

            const tdQty = document.createElement('td');
            tdQty.className = 'text-right';
            tdQty.textContent = String(item.quantity);

            const tdPrice = document.createElement('td');
            tdPrice.className = 'text-right';
            tdPrice.textContent = `₱${Number(item.unit_price).toFixed(2)}`;

            const tdTotal = document.createElement('td');
            tdTotal.className = 'text-right';
            tdTotal.textContent = `₱${Number(item.subtotal).toFixed(2)}`;

            tr.appendChild(tdName);
            tr.appendChild(tdBatch);
            tr.appendChild(tdQty);
            tr.appendChild(tdPrice);
            tr.appendChild(tdTotal);
            itemsBody.appendChild(tr);
        });
    }

    const subtotalVal = Number(receipt.subtotal || receipt.total_amount || 0);
    const lessVatVal = Number(receipt.less_vat || 0);
    const discVal = Number(receipt.discount_amount || 0);
    const totalVal = Number(receipt.total_amount || 0);
    const paidVal = Number(receipt.amount_paid || 0);
    const changeVal = Number(receipt.change_due || 0);
    const methodLabel = String(receipt.payment_method || 'cash').toUpperCase();

    const rSub = document.getElementById('sale-receipt-subtotal');
    const rVat = document.getElementById('sale-receipt-less-vat');
    const rDisc = document.getElementById('sale-receipt-less-discount');
    const rTot = document.getElementById('sale-receipt-total');
    const rPaid = document.getElementById('sale-receipt-paid');
    const rChange = document.getElementById('sale-receipt-change');

    if (rSub) rSub.textContent = `₱${subtotalVal.toFixed(2)}`;
    if (rVat) rVat.textContent = `-₱${lessVatVal.toFixed(2)}`;
    if (rDisc) rDisc.textContent = `-₱${discVal.toFixed(2)}`;
    if (rTot) rTot.textContent = `₱${totalVal.toFixed(2)}`;
    if (rPaid) rPaid.textContent = `₱${paidVal.toFixed(2)} (${methodLabel})`;
    if (rChange) rChange.textContent = `₱${changeVal.toFixed(2)}`;

    openModal('modal-sale-receipt');
}

// =============================================================================
// 6. Sales Reports Chart Initialization (Chart.js)
// =============================================================================
function initSalesReportChart() {
    const canvas = document.getElementById('sales-report-chart');
    const dataEl = document.getElementById('sales-report-chart-data');
    if (!canvas || !dataEl || typeof Chart === 'undefined') {
        return;
    }

    let chartData;
    try {
        chartData = JSON.parse(dataEl.textContent || '{}');
    } catch (err) {
        return;
    }

    const labels = Array.isArray(chartData.labels) ? chartData.labels : [];
    const revenues = Array.isArray(chartData.revenues) ? chartData.revenues : [];
    const transactions = Array.isArray(chartData.transactions) ? chartData.transactions : [];
    const seriesLabel = chartData.seriesLabel || 'Revenue (₱)';

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: seriesLabel,
                data: revenues,
                backgroundColor: '#1f2937',
                borderColor: '#1f2937',
                borderWidth: 1,
                borderRadius: 3,
                maxBarThickness: 36
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            const val = Number(ctx.parsed.y || 0).toFixed(2);
                            const txCount = transactions[ctx.dataIndex] ?? 0;
                            return `Revenue: ₱${val} (${txCount} txn)`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        color: '#5c6370',
                        font: { size: 11 }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: '#e9ecef'
                    },
                    ticks: {
                        color: '#5c6370',
                        font: { size: 11 },
                        callback: function (value) {
                            return '₱' + Number(value).toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', initSalesReportChart);

// =============================================================================
// 7. Account Settings Profile Picture Preview
// =============================================================================
function previewSettingsAvatar(input) {
    const imgEl = document.getElementById('settings-avatar-img');
    const initialEl = document.getElementById('settings-avatar-initial');
    const removeCheckbox = document.getElementById('settings-remove-avatar');
    if (!input || !input.files || !input.files[0] || !imgEl) {
        return;
    }

    const file = input.files[0];
    const reader = new FileReader();
    reader.onload = function (e) {
        imgEl.src = e.target.result;
        imgEl.classList.remove('is-hidden');
        if (initialEl) {
            initialEl.classList.add('is-hidden');
        }
        if (removeCheckbox) {
            removeCheckbox.checked = false;
        }
    };
    reader.readAsDataURL(file);
}

// =============================================================================
// 8. Sales History Return & Exchange Workflow
// =============================================================================
let exchangeState = {
    saleId: 0,
    saleItems: [],
    catalog: [],
    replacements: []
};

function openExchangeFromReceipt() {
    if (!activeReceiptSaleId) return;
    closeModal('modal-sale-receipt');
    openExchangeModal(activeReceiptSaleId);
}

async function openExchangeModal(saleId) {
    exchangeState = { saleId: saleId, saleItems: [], catalog: [], replacements: [] };

    const invoiceLabel = document.getElementById('exchange-invoice-label');
    const returnBody = document.getElementById('exchange-return-items-body');
    const catalogList = document.getElementById('exchange-catalog-list');
    const searchInput = document.getElementById('exchange-catalog-search');
    const amountInput = document.getElementById('exchange-amount-paid');
    const notesInput = document.getElementById('exchange-notes');

    if (invoiceLabel) invoiceLabel.textContent = 'Loading transaction...';
    if (returnBody) returnBody.innerHTML = '<tr><td colspan="5" class="table-empty">Loading items...</td></tr>';
    if (catalogList) catalogList.innerHTML = '';
    if (searchInput) searchInput.value = '';
    if (amountInput) amountInput.value = '';
    if (notesInput) notesInput.value = '';
    showExchangeValidation('');

    openModal('modal-sale-exchange');

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=sales/exchange_data&id=${encodeURIComponent(saleId)}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();
        if (!res.success || !res.sale) {
            showExchangeValidation(res.message || 'Could not load sale details.');
            return;
        }

        exchangeState.saleItems = Array.isArray(res.sale.items) ? res.sale.items : [];
        exchangeState.catalog = Array.isArray(res.catalog) ? res.catalog : [];

        if (invoiceLabel) {
            invoiceLabel.textContent = `Receipt: ${res.sale.invoice_number} (${res.sale.customer_name || 'Walk-in Customer'})`;
        }

        renderExchangeReturnItems();
        renderExchangeCatalog('');
        renderExchangeReplacements();
        recalculateExchangeTotals();
    } catch (err) {
        showExchangeValidation('Error loading exchange data: ' + err.message);
    }
}

function renderExchangeReturnItems() {
    const tbody = document.getElementById('exchange-return-items-body');
    if (!tbody) return;
    tbody.innerHTML = '';

    if (exchangeState.saleItems.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="table-empty">No items found on this receipt.</td></tr>';
        return;
    }

    exchangeState.saleItems.forEach((item, idx) => {
        const tr = document.createElement('tr');
        const maxQty = Number(item.returnable_qty || 0);

        const tdMed = document.createElement('td');
        tdMed.innerHTML = `<div class="text-bold"></div><div class="text-muted text-xs"></div>`;
        tdMed.querySelector('.text-bold').textContent = item.product_name;
        tdMed.querySelector('.text-xs').textContent = `Batch: ${item.batch_number}`;

        const tdAvail = document.createElement('td');
        tdAvail.textContent = `${maxQty} / ${item.quantity}`;

        const tdPrice = document.createElement('td');
        tdPrice.textContent = `₱${Number(item.unit_price).toFixed(2)}`;

        const tdQty = document.createElement('td');
        const qtyInput = document.createElement('input');
        qtyInput.type = 'number';
        qtyInput.min = '0';
        qtyInput.max = String(maxQty);
        qtyInput.value = '0';
        qtyInput.disabled = maxQty <= 0;
        qtyInput.className = 'input cart-item-qty-input';
        qtyInput.setAttribute('data-return-idx', String(idx));
        qtyInput.addEventListener('input', () => {
            let v = parseInt(qtyInput.value || '0', 10);
            if (isNaN(v) || v < 0) v = 0;
            if (v > maxQty) v = maxQty;
            qtyInput.value = String(v);
            recalculateExchangeTotals();
        });
        tdQty.appendChild(qtyInput);

        const tdCond = document.createElement('td');
        const condSelect = document.createElement('select');
        condSelect.className = 'select';
        condSelect.disabled = maxQty <= 0;
        condSelect.setAttribute('data-return-cond-idx', String(idx));
        condSelect.innerHTML = `
            <option value="restockable">Sealed / Restockable</option>
            <option value="damaged">Opened / Damaged</option>
        `;
        tdCond.appendChild(condSelect);

        tr.appendChild(tdMed);
        tr.appendChild(tdAvail);
        tr.appendChild(tdPrice);
        tr.appendChild(tdQty);
        tr.appendChild(tdCond);
        tbody.appendChild(tr);
    });
}

function filterExchangeCatalog(query) {
    renderExchangeCatalog(query || '');
}

function renderExchangeCatalog(query) {
    const listEl = document.getElementById('exchange-catalog-list');
    if (!listEl) return;

    const q = query.toLowerCase().trim();
    const matches = exchangeState.catalog.filter(item => {
        if (q === '') return true;
        const blob = `${item.product_name} ${item.generic_name || ''} ${item.category || ''} ${item.batch_number}`.toLowerCase();
        return blob.includes(q);
    }).slice(0, 20);

    listEl.innerHTML = '';
    if (matches.length === 0) {
        listEl.innerHTML = '<div class="text-muted text-small">No matching in-stock batches found.</div>';
        return;
    }

    matches.forEach(item => {
        const row = document.createElement('div');
        row.className = 'exchange-catalog-row';

        const info = document.createElement('div');
        const nameEl = document.createElement('div');
        nameEl.className = 'text-bold text-small';
        nameEl.textContent = item.product_name;

        const subEl = document.createElement('div');
        subEl.className = 'text-muted text-xs';
        subEl.textContent = `Batch: ${item.batch_number} • Stock: ${item.available_qty} • ₱${Number(item.selling_price).toFixed(2)}`;

        info.appendChild(nameEl);
        info.appendChild(subEl);

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-secondary btn-sm';
        btn.textContent = 'Add';
        btn.addEventListener('click', () => addExchangeReplacement(item));

        row.appendChild(info);
        row.appendChild(btn);
        listEl.appendChild(row);
    });
}

function addExchangeReplacement(item) {
    const batchId = Number(item.batch_id);
    const existing = exchangeState.replacements.find(r => r.batch_id === batchId);
    if (existing) {
        if (existing.quantity + 1 > Number(item.available_qty)) {
            showExchangeValidation(`Maximum available stock for ${item.product_name} (Batch ${item.batch_number}) is ${item.available_qty}.`);
            return;
        }
        existing.quantity += 1;
    } else {
        exchangeState.replacements.push({
            batch_id: batchId,
            product_name: item.product_name,
            batch_number: item.batch_number,
            unit_price: Number(item.selling_price),
            available_qty: Number(item.available_qty),
            quantity: 1
        });
    }
    showExchangeValidation('');
    renderExchangeReplacements();
    recalculateExchangeTotals();
}

function renderExchangeReplacements() {
    const container = document.getElementById('exchange-selected-list');
    if (!container) return;

    if (exchangeState.replacements.length === 0) {
        container.innerHTML = '<div class="text-muted text-small">No replacement items selected (return only).</div>';
        return;
    }

    container.innerHTML = '';
    exchangeState.replacements.forEach((rep, idx) => {
        const row = document.createElement('div');
        row.className = 'cart-item';

        const info = document.createElement('div');
        info.className = 'cart-item-info';
        info.innerHTML = `<div class="cart-item-title"></div><div class="cart-item-sub"></div>`;
        info.querySelector('.cart-item-title').textContent = rep.product_name;
        info.querySelector('.cart-item-sub').textContent = `Batch: ${rep.batch_number} • ₱${rep.unit_price.toFixed(2)}/ea`;

        const qtyWrap = document.createElement('div');
        qtyWrap.className = 'cart-item-qty';
        const qtyInput = document.createElement('input');
        qtyInput.type = 'number';
        qtyInput.min = '1';
        qtyInput.max = String(rep.available_qty);
        qtyInput.value = String(rep.quantity);
        qtyInput.className = 'input cart-item-qty-input';
        qtyInput.addEventListener('input', () => {
            let v = parseInt(qtyInput.value || '1', 10);
            if (isNaN(v) || v < 1) v = 1;
            if (v > rep.available_qty) {
                v = rep.available_qty;
                showExchangeValidation(`Maximum available stock for ${rep.product_name} is ${rep.available_qty}.`);
            } else {
                showExchangeValidation('');
            }
            rep.quantity = v;
            qtyInput.value = String(v);
            priceEl.textContent = `₱${(rep.unit_price * rep.quantity).toFixed(2)}`;
            recalculateExchangeTotals();
        });
        qtyWrap.appendChild(qtyInput);

        const priceWrap = document.createElement('div');
        priceWrap.className = 'cart-item-price';
        const priceEl = document.createElement('div');
        priceEl.textContent = `₱${(rep.unit_price * rep.quantity).toFixed(2)}`;
        const remBtn = document.createElement('button');
        remBtn.type = 'button';
        remBtn.className = 'cart-item-remove';
        remBtn.textContent = 'Remove';
        remBtn.addEventListener('click', () => {
            exchangeState.replacements.splice(idx, 1);
            renderExchangeReplacements();
            recalculateExchangeTotals();
        });
        priceWrap.appendChild(priceEl);
        priceWrap.appendChild(remBtn);

        row.appendChild(info);
        row.appendChild(qtyWrap);
        row.appendChild(priceWrap);
        container.appendChild(row);
    });
}

function getSelectedReturnPayload() {
    const returns = [];
    exchangeState.saleItems.forEach((item, idx) => {
        const qtyEl = document.querySelector(`[data-return-idx="${idx}"]`);
        const condEl = document.querySelector(`[data-return-cond-idx="${idx}"]`);
        const qty = qtyEl ? parseInt(qtyEl.value || '0', 10) : 0;
        if (qty > 0) {
            returns.push({
                sale_item_id: Number(item.sale_item_id),
                quantity: qty,
                condition: condEl ? condEl.value : 'restockable',
                unit_price: Number(item.unit_price)
            });
        }
    });
    return returns;
}

function recalculateExchangeTotals() {
    const returns = getSelectedReturnPayload();
    const returnedTotal = roundMoney(returns.reduce((sum, r) => sum + (r.unit_price * r.quantity), 0));
    const replacementTotal = roundMoney(exchangeState.replacements.reduce((sum, r) => sum + (r.unit_price * r.quantity), 0));
    const diff = roundMoney(replacementTotal - returnedTotal);

    const retEl = document.getElementById('exchange-returned-total');
    const repEl = document.getElementById('exchange-replacement-total');
    const diffLabelEl = document.getElementById('exchange-diff-label');
    const diffAmtEl = document.getElementById('exchange-diff-amount');
    const payBox = document.getElementById('exchange-payment-box');
    const changeBox = document.getElementById('exchange-change-box');
    const changeEl = document.getElementById('exchange-change-due');
    const paidInput = document.getElementById('exchange-amount-paid');

    if (retEl) retEl.textContent = `₱${returnedTotal.toFixed(2)}`;
    if (repEl) repEl.textContent = `₱${replacementTotal.toFixed(2)}`;

    if (diff > 0) {
        if (diffLabelEl) diffLabelEl.textContent = 'Additional Payment Due';
        if (diffAmtEl) diffAmtEl.textContent = `₱${diff.toFixed(2)}`;
        if (payBox) payBox.classList.remove('is-hidden');
        if (changeBox) changeBox.classList.remove('is-hidden');
        const paid = paidInput ? parseFloat(paidInput.value || '0') : 0;
        const change = (!isNaN(paid) && paid >= diff) ? roundMoney(paid - diff) : 0;
        if (changeEl) changeEl.textContent = `₱${change.toFixed(2)}`;
    } else if (diff < 0) {
        if (diffLabelEl) diffLabelEl.textContent = 'Balance / Refund Difference';
        if (diffAmtEl) diffAmtEl.textContent = `₱${Math.abs(diff).toFixed(2)}`;
        if (payBox) payBox.classList.add('is-hidden');
        if (changeBox) changeBox.classList.add('is-hidden');
    } else {
        if (diffLabelEl) diffLabelEl.textContent = 'Even Exchange';
        if (diffAmtEl) diffAmtEl.textContent = '₱0.00';
        if (payBox) payBox.classList.add('is-hidden');
        if (changeBox) changeBox.classList.add('is-hidden');
    }
}

function showExchangeValidation(message) {
    const el = document.getElementById('exchange-validation-msg');
    if (!el) return;
    if (!message) {
        el.textContent = '';
        el.classList.remove('is-visible');
        return;
    }
    el.textContent = message;
    el.classList.add('is-visible');
}

async function submitSaleExchange() {
    const returned = getSelectedReturnPayload();
    if (returned.length === 0) {
        showExchangeValidation('Select at least one returned item and quantity.');
        return;
    }

    const returnedTotal = roundMoney(returned.reduce((sum, r) => sum + (r.unit_price * r.quantity), 0));
    const replacementTotal = roundMoney(exchangeState.replacements.reduce((sum, r) => sum + (r.unit_price * r.quantity), 0));
    const diff = roundMoney(replacementTotal - returnedTotal);

    const paidInput = document.getElementById('exchange-amount-paid');
    const methodSelect = document.getElementById('exchange-payment-method');
    const notesInput = document.getElementById('exchange-notes');
    const amountPaid = paidInput ? parseFloat(paidInput.value || '0') : 0;

    if (diff > 0 && (isNaN(amountPaid) || amountPaid < diff)) {
        showExchangeValidation(`Additional payment due is ₱${diff.toFixed(2)}. Enter sufficient cash received.`);
        if (paidInput) paidInput.focus();
        return;
    }

    showExchangeValidation('');
    const btn = document.getElementById('btn-submit-exchange');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Processing...';
    }

    try {
        const response = await fetch(`${APP_BASE_URL}/index.php?r=sales/process_exchange`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                sale_id: exchangeState.saleId,
                returned_items: returned.map(r => ({
                    sale_item_id: r.sale_item_id,
                    quantity: r.quantity,
                    condition: r.condition
                })),
                replacement_items: exchangeState.replacements.map(r => ({
                    batch_id: r.batch_id,
                    quantity: r.quantity
                })),
                amount_paid: diff > 0 ? amountPaid : 0,
                payment_method: methodSelect ? methodSelect.value : 'cash',
                notes: notesInput ? notesInput.value.trim() : ''
            })
        });
        const res = await response.json();

        if (res.success) {
            alert(res.message || 'Return / exchange completed successfully.');
            closeModal('modal-sale-exchange');
            window.location.reload();
        } else {
            showExchangeValidation(res.message || 'Could not complete return / exchange.');
        }
    } catch (err) {
        showExchangeValidation('Server error: ' + err.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Complete Return / Exchange';
        }
    }
}
