<div class="page-header">
    <div>
        <h1 class="page-title">Sales History</h1>
        <p class="page-subtitle">Browse past POS transactions and view or print itemized receipts.</p>
    </div>
    <div class="header-actions">
        <a href="<?= BASE_URL ?>/index.php?r=reports" class="btn btn-secondary">Sales Reports</a>
        <a href="<?= BASE_URL ?>/index.php?r=pos" class="btn btn-primary">Open POS</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="<?= BASE_URL ?>/index.php" class="sales-filter-bar">
        <input type="hidden" name="r" value="sales">

        <div class="sales-filter-group">
            <label for="filter-discount" class="form-label">Discount Type</label>
            <select id="filter-discount" name="discount_type" class="select">
                <option value="all" <?= ($filters['discount_type'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
                <option value="none" <?= ($filters['discount_type'] ?? '') === 'none' ? 'selected' : '' ?>>Regular</option>
                <option value="senior_pwd" <?= ($filters['discount_type'] ?? '') === 'senior_pwd' ? 'selected' : '' ?>>Senior / PWD</option>
            </select>
        </div>

        <div class="sales-filter-group">
            <label for="filter-start-date" class="form-label">From Date</label>
            <input type="date" id="filter-start-date" name="start_date" class="input" value="<?= htmlspecialchars($filters['start_date'] ?? '') ?>">
        </div>

        <div class="sales-filter-group">
            <label for="filter-end-date" class="form-label">To Date</label>
            <input type="date" id="filter-end-date" name="end_date" class="input" value="<?= htmlspecialchars($filters['end_date'] ?? '') ?>">
        </div>

        <div class="sales-filter-search">
            <label for="filter-search" class="form-label">Search Receipt / Cashier / Customer</label>
            <input type="text" id="filter-search" name="search" class="input" placeholder="Invoice #, cashier, or customer..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
        </div>

        <div class="sales-filter-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= BASE_URL ?>/index.php?r=sales" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Completed Transactions</h2>
        <span class="card-subtitle"><?= count($sales) ?> record(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Receipt / Sale #</th>
                    <th>Date &amp; Time</th>
                    <th>Cashier</th>
                    <th>Discount Status</th>
                    <th>Total Amount</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="6" class="table-empty">
                            No sales transactions found matching the selected filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): ?>
                        <tr>
                            <td>
                                <span class="text-bold"><?= htmlspecialchars($s['invoice_number']) ?></span>
                                <div class="text-muted text-xs">Sale #<?= (int)$s['id'] ?> &bull; <?= htmlspecialchars(strtoupper($s['payment_method'])) ?></div>
                            </td>
                            <td class="text-nowrap"><?= htmlspecialchars($s['created_at']) ?></td>
                            <td>
                                <div><?= htmlspecialchars($s['cashier_name']) ?></div>
                                <div class="text-muted text-xs"><?= htmlspecialchars($s['customer_name']) ?></div>
                            </td>
                            <td>
                                <?php if ($s['discount_type'] === 'senior_pwd'): ?>
                                    <span class="tag tag-info">Senior / PWD</span>
                                <?php else: ?>
                                    <span class="tag tag-neutral">Regular</span>
                                <?php endif; ?>
                                <?php if ((int)($s['exchange_count'] ?? 0) > 0): ?>
                                    <span class="tag tag-warning">Exchanged</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-bold">₱<?= number_format((float)$s['total_amount'], 2) ?></span>
                            </td>
                            <td>
                                <div class="header-actions">
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="viewSaleReceipt(<?= (int)$s['id'] ?>)">
                                        View Receipt
                                    </button>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="openExchangeModal(<?= (int)$s['id'] ?>)">
                                        Return / Exchange
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Printable Itemized Receipt -->
<div id="modal-sale-receipt" class="modal-overlay">
    <div class="modal-content modal-content-receipt">
        <div class="modal-header">
            <h3 class="card-title">Transaction Receipt</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-sale-receipt')">&times;</button>
        </div>
        <div class="modal-body">
            <div id="printable-sale-receipt" class="receipt-paper">
                <div class="receipt-header">
                    <span class="receipt-brand">PillPoint</span>
                    <span class="receipt-sub">Official Pharmacy Receipt</span><br>
                    <span id="sale-receipt-date" class="receipt-sub"></span><br>
                    <span id="sale-receipt-invoice" class="text-bold"></span>
                </div>

                <div class="receipt-row">
                    <span>Cashier:</span>
                    <strong id="sale-receipt-cashier"></strong>
                </div>
                <div class="receipt-row">
                    <span>Customer:</span>
                    <strong id="sale-receipt-customer"></strong>
                </div>
                <div class="receipt-row">
                    <span>Discount Status:</span>
                    <strong id="sale-receipt-discount-status"></strong>
                </div>

                <div class="receipt-divider"></div>

                <table class="receipt-items-table">
                    <thead>
                        <tr>
                            <th>Medicine</th>
                            <th>Batch</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Price</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody id="sale-receipt-items-body">
                        <!-- Populated via JS -->
                    </tbody>
                </table>

                <div class="receipt-divider"></div>

                <div class="receipt-row">
                    <span>Subtotal:</span>
                    <span id="sale-receipt-subtotal"></span>
                </div>
                <div id="sale-receipt-vat-row" class="receipt-row receipt-discount-hidden">
                    <span>Less VAT (12%):</span>
                    <span id="sale-receipt-less-vat"></span>
                </div>
                <div id="sale-receipt-disc-row" class="receipt-row receipt-discount-hidden">
                    <span>Less Senior/PWD Discount (20%):</span>
                    <span id="sale-receipt-less-discount"></span>
                </div>

                <div class="receipt-row receipt-total">
                    <span>Total Paid:</span>
                    <span id="sale-receipt-total"></span>
                </div>
                <div class="receipt-row">
                    <span>Cash Received:</span>
                    <span id="sale-receipt-paid"></span>
                </div>
                <div class="receipt-row">
                    <span>Change:</span>
                    <span id="sale-receipt-change"></span>
                </div>

                <div class="receipt-divider"></div>
                <div class="receipt-footer">
                    Thank you for choosing PillPoint.<br>
                    Please consult your pharmacist for dosage instructions.
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="openExchangeFromReceipt()">Return / Exchange</button>
            <button type="button" class="btn btn-secondary" onclick="window.print()">Print Receipt</button>
            <button type="button" class="btn btn-primary" onclick="closeModal('modal-sale-receipt')">Close</button>
        </div>
    </div>
</div>

<!-- Modal: Customer Item Return & Exchange -->
<div id="modal-sale-exchange" class="modal-overlay">
    <div class="modal-content modal-content-wide">
        <div class="modal-header">
            <div>
                <h3 class="card-title">Return / Exchange</h3>
                <div class="text-muted text-xs" id="exchange-invoice-label">Receipt #</div>
            </div>
            <button type="button" class="modal-close" onclick="closeModal('modal-sale-exchange')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="exchange-step">
                <div class="exchange-step-title">Step 1: Select Returned Item(s)</div>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Medicine (Batch)</th>
                                <th>Returnable</th>
                                <th>Unit Price</th>
                                <th>Return Qty</th>
                                <th>Condition</th>
                            </tr>
                        </thead>
                        <tbody id="exchange-return-items-body"></tbody>
                    </table>
                </div>
            </div>

            <div class="exchange-step">
                <div class="exchange-step-title">Step 2: Select Replacement Item(s)</div>
                <div class="form-group">
                    <input type="text" id="exchange-catalog-search" class="input" placeholder="Search in-stock replacement medicine or batch..." oninput="filterExchangeCatalog(this.value)">
                </div>
                <div id="exchange-catalog-list" class="exchange-catalog-list"></div>

                <div class="exchange-selected-header">Selected Replacements</div>
                <div id="exchange-selected-list" class="exchange-selected-list">
                    <div class="text-muted text-small">No replacement items selected (return only).</div>
                </div>
            </div>

            <div class="exchange-step">
                <div class="exchange-step-title">Step 3: Price Difference Calculation</div>
                <div class="exchange-summary-box">
                    <div class="cart-row">
                        <span>Returned Value</span>
                        <strong id="exchange-returned-total">₱0.00</strong>
                    </div>
                    <div class="cart-row">
                        <span>Replacement Value</span>
                        <strong id="exchange-replacement-total">₱0.00</strong>
                    </div>
                    <div class="cart-row-total">
                        <span id="exchange-diff-label">Even Exchange</span>
                        <span id="exchange-diff-amount">₱0.00</span>
                    </div>
                </div>

                <div id="exchange-payment-box" class="grid-form-2 form-group is-hidden">
                    <div>
                        <label for="exchange-payment-method" class="form-label">Payment Method</label>
                        <select id="exchange-payment-method" class="select">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="qr">Digital / QR</option>
                        </select>
                    </div>
                    <div>
                        <label for="exchange-amount-paid" class="form-label">Cash Received (₱)</label>
                        <input type="number" step="0.01" min="0" id="exchange-amount-paid" class="input" placeholder="0.00" oninput="recalculateExchangeTotals()">
                    </div>
                </div>

                <div id="exchange-change-box" class="change-due-box is-hidden">
                    <span>Change:</span>
                    <strong id="exchange-change-due">₱0.00</strong>
                </div>

                <div class="form-group">
                    <label for="exchange-notes" class="form-label">Reason / Notes (Optional)</label>
                    <input type="text" id="exchange-notes" class="input" placeholder="e.g. Wrong dosage purchased, swapped for 500mg">
                </div>

                <div id="exchange-validation-msg" class="pos-validation-msg" role="alert"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-sale-exchange')">Cancel</button>
            <button type="button" id="btn-submit-exchange" class="btn btn-primary" onclick="submitSaleExchange()">Complete Return / Exchange</button>
        </div>
    </div>
</div>
