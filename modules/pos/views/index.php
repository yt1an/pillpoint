<div class="page-header">
    <div>
        <h1 class="page-title">Point of Sale</h1>
        <p class="page-subtitle">Select medicines to sell. Earliest expiry batches are shown first.</p>
    </div>
    <div class="header-actions">
        <span class="tag tag-success">Ready</span>
        <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="btn btn-secondary btn-sm">
            Expiry Check
        </a>
    </div>
</div>

<div class="pos-layout">
    <div>
        <div class="card">
            <div class="pos-search-wrapper">
                <input
                    type="text"
                    id="pos-search"
                    class="input"
                    placeholder="Search by medicine name, generic name, category, or batch code (press Enter to add single match)..."
                    oninput="filterPosCatalog(this.value)"
                    onkeydown="handlePosSearchKeydown(event)"
                >
            </div>
        </div>

        <div id="pos-no-match-box" class="card pos-no-match-box is-hidden">
            <div class="card-body pos-no-match-body">
                <div>
                    <div class="text-bold">No matching medicine found in catalog</div>
                    <div class="text-secondary text-small">Search for an in-stock generic or therapeutic alternative for "<span id="pos-no-match-query"></span>".</div>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="findAlternativeForSearch()">Find Alternative</button>
            </div>
        </div>

        <div class="pos-catalog" id="pos-catalog-container">
            <?php if (empty($products)): ?>
                <div class="card table-empty">
                    No medicines found. Add medicines and stock in Inventory.
                </div>
            <?php else: ?>
                <?php foreach ($products as $p): ?>
                    <?php
                        $isOutOfStock = ((int)$p['available_qty'] <= 0);
                        $isNearExpiry = (!$isOutOfStock && (int)$p['days_to_expiry'] <= 30);
                        $productJson = htmlspecialchars(json_encode([
                            'batch_id'     => (int)$p['batch_id'],
                            'product_id'   => (int)$p['product_id'],
                            'product_name' => $p['product_name'],
                            'batch_number' => $p['batch_number'],
                            'selling_price'=> (float)$p['selling_price'],
                            'available_qty'=> (int)$p['available_qty'],
                            'expiry_date'  => $p['expiry_date']
                        ]), ENT_QUOTES, 'UTF-8');
                        $searchBlob = strtolower(trim(
                            $p['product_name'] . ' ' .
                            ($p['generic_name'] ?? '') . ' ' .
                            ($p['category'] ?? '') . ' ' .
                            ($p['sku'] ?? '') . ' ' .
                            ($p['batch_number'] ?? '')
                        ));
                    ?>
                    <div
                        class="product-card <?= $isOutOfStock ? 'product-card-out' : '' ?>"
                        data-search="<?= htmlspecialchars($searchBlob) ?>"
                        data-available-qty="<?= (int)$p['available_qty'] ?>"
                        data-product-id="<?= (int)$p['product_id'] ?>"
                        data-product-name="<?= htmlspecialchars($p['product_name']) ?>"
                        data-generic-name="<?= htmlspecialchars($p['generic_name'] ?? '') ?>"
                        data-category="<?= htmlspecialchars($p['category'] ?? '') ?>"
                        <?php if (!$isOutOfStock): ?>
                            onclick="addToCart(<?= $productJson ?>)"
                        <?php endif; ?>
                    >
                        <div>
                            <div class="product-card-top">
                                <span class="tag tag-neutral"><?= htmlspecialchars($p['category']) ?></span>
                                <?php if ($isOutOfStock): ?>
                                    <span class="tag tag-danger">Out of Stock</span>
                                <?php elseif ($isNearExpiry): ?>
                                    <span class="tag tag-danger" title="Expiring soon: Sell first">Expires in <?= (int)$p['days_to_expiry'] ?>d</span>
                                <?php else: ?>
                                    <span class="tag tag-info">Exp: <?= htmlspecialchars((string)$p['expiry_date']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="product-card-title">
                                <?= htmlspecialchars($p['product_name']) ?>
                            </div>
                            <div class="product-card-sub">
                                <?php if (!empty($p['generic_name'])): ?>
                                    <?= htmlspecialchars($p['generic_name']) ?> &bull;
                                <?php endif; ?>
                                <?= htmlspecialchars($p['dosage_form']) ?>
                                <?php if (!$isOutOfStock): ?>
                                    &bull; Batch: <code><?= htmlspecialchars($p['batch_number']) ?></code>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="product-card-bottom">
                            <div>
                                <span class="product-stock <?= $isOutOfStock ? 'stat-alert-high' : '' ?>">
                                    Stock: <strong class="text-bold"><?= (int)$p['available_qty'] ?></strong>
                                </span>
                                <div class="product-price">₱<?= number_format((float)$p['selling_price'], 2) ?></div>
                            </div>
                            <div class="product-card-actions">
                                <?php if ($isOutOfStock || $isNearExpiry): ?>
                                    <button
                                        type="button"
                                        class="btn btn-secondary btn-sm"
                                        onclick="event.stopPropagation(); findAlternativeForProduct(<?= (int)$p['product_id'] ?>, '<?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?>', '<?= htmlspecialchars($p['category'] ?? '', ENT_QUOTES) ?>', '<?= htmlspecialchars($p['generic_name'] ?? '', ENT_QUOTES) ?>')"
                                    >Find Alternative</button>
                                <?php endif; ?>
                                <?php if (!$isOutOfStock): ?>
                                    <button type="button" class="btn btn-secondary btn-sm">Add</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="cart-box">
            <div class="card-header">
                <h2 class="card-title">Current Order</h2>
                <button type="button" class="btn btn-secondary btn-sm" onclick="clearCart()">Clear</button>
            </div>

            <div class="cart-items" id="cart-items-container">
                <div id="cart-empty-message" class="cart-empty">
                    <div class="cart-empty-text">Cart is empty.</div>
                    <div class="cart-empty-sub">Click on a medicine on the left to add it to the ticket.</div>
                </div>
            </div>

            <div id="pos-qty-notice" class="pos-qty-notice" role="status"></div>

            <div class="cart-footer">
                <div class="form-group">
                    <button type="button" id="btn-toggle-discount" class="btn btn-secondary btn-full btn-discount-toggle" aria-pressed="false" onclick="toggleSeniorPwdDiscount()">
                        Apply Senior / PWD Discount
                    </button>
                </div>

                <div class="form-group">
                    <label for="pos-customer" class="form-label">Customer Name (Optional)</label>
                    <input type="text" id="pos-customer" class="input" placeholder="Walk-in Customer">
                </div>

                <div class="cart-breakdown">
                    <div class="cart-row">
                        <span>Subtotal</span>
                        <span id="cart-subtotal">₱0.00</span>
                    </div>
                    <div class="cart-row">
                        <span>Less VAT (12%)</span>
                        <span id="cart-less-vat">₱0.00</span>
                    </div>
                    <div class="cart-row">
                        <span>Less Discount (20%)</span>
                        <span id="cart-less-discount">₱0.00</span>
                    </div>
                    <div class="cart-row-total">
                        <span>Total Amount</span>
                        <span id="cart-total">₱0.00</span>
                    </div>
                </div>

                <div class="grid-form-2 form-group">
                    <div>
                        <label for="pos-payment-method" class="form-label">Payment Method</label>
                        <select id="pos-payment-method" class="select">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="qr">Digital / QR</option>
                        </select>
                    </div>
                    <div>
                        <label for="pos-tendered" class="form-label">Cash Received (₱)</label>
                        <input type="number" step="0.01" min="0" id="pos-tendered" class="input" placeholder="0.00" oninput="calculateChange()">
                    </div>
                </div>

                <div class="change-due-box">
                    <span>Change:</span>
                    <strong id="pos-change-due">₱0.00</strong>
                </div>

                <div id="pos-validation-msg" class="pos-validation-msg" role="alert"></div>

                <button type="button" id="btn-checkout" class="btn btn-primary btn-full" onclick="submitCheckout()" disabled>
                    Complete Sale
                </button>
            </div>
        </div>
    </div>
</div>

<div id="modal-receipt" class="modal-overlay">
    <div class="modal-content modal-content-sm">
        <div class="modal-header">
            <h3 class="card-title">Transaction Receipt</h3>
            <button class="modal-close" onclick="closeModal('modal-receipt')">&times;</button>
        </div>
        <div class="modal-body">
            <div id="printable-receipt" class="receipt-paper">
                <div class="receipt-header">
                    <span class="receipt-brand">PILLPOINT PHARMACY</span>
                    <span class="receipt-sub">Official Receipt</span><br>
                    <span id="receipt-date" class="receipt-sub"></span><br>
                    <span id="receipt-invoice" class="text-bold"></span>
                </div>

                <div class="receipt-row">
                    <span>Customer:</span>
                    <strong id="receipt-customer"></strong>
                </div>
                <div id="receipt-discount-info" class="receipt-row receipt-discount-hidden">
                    <span>Discount:</span>
                    <strong>Senior / PWD (20% + VAT Exempt)</strong>
                </div>

                <div class="receipt-divider"></div>

                <div id="receipt-items-list">
                    <!-- Populated via JS -->
                </div>

                <div class="receipt-divider"></div>

                <div class="receipt-row">
                    <span>Subtotal:</span>
                    <span id="receipt-subtotal"></span>
                </div>
                <div id="receipt-vat-row" class="receipt-row receipt-discount-hidden">
                    <span>Less VAT (12%):</span>
                    <span id="receipt-less-vat"></span>
                </div>
                <div id="receipt-disc-row" class="receipt-row receipt-discount-hidden">
                    <span>Less Discount (20%):</span>
                    <span id="receipt-less-discount"></span>
                </div>

                <div class="receipt-row receipt-total">
                    <span>TOTAL:</span>
                    <span id="receipt-total"></span>
                </div>
                <div class="receipt-row">
                    <span>Paid:</span>
                    <span id="receipt-paid"></span>
                </div>
                <div class="receipt-row">
                    <span>Change:</span>
                    <span id="receipt-change"></span>
                </div>

                <div class="receipt-divider"></div>
                <div class="receipt-footer">
                    Thank you for choosing PillPoint.<br>
                    Please consult your pharmacist for dosage instructions.
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="window.print()">Print Receipt</button>
            <button type="button" class="btn btn-primary" onclick="closeModal('modal-receipt')">Done</button>
        </div>
    </div>
</div>

<!-- Modal: AI / Catalog Alternative Finder -->
<div id="modal-pos-alternatives" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <div>
                <h3 class="card-title">In-Stock Alternatives</h3>
                <div class="text-muted text-xs" id="pos-alt-subtitle">Searching catalog...</div>
            </div>
            <div class="header-actions">
                <span id="pos-alt-source-badge" class="tag tag-neutral">Checking</span>
                <button type="button" class="modal-close" onclick="closeModal('modal-pos-alternatives')">&times;</button>
            </div>
        </div>
        <div class="modal-body">
            <div class="alert-box alert-box-warning alt-guardrail-banner" role="note">
                <div class="alert-text">
                    <strong>Pharmacist Notice:</strong> Generic equivalents with the same active ingredient may be substituted directly. Therapeutic alternatives with different active ingredients require prescriber approval and allergy verification.
                </div>
            </div>
            <div id="pos-alt-body">
                <div class="table-empty">Finding matching in-stock medicines...</div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-pos-alternatives')">Close</button>
        </div>
    </div>
</div>
