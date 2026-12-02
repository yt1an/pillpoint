<div class="page-header">
    <div>
        <h1 class="page-title">Inventory</h1>
        <p class="page-subtitle">Manage medicines, batch stock, and expiry dates.</p>
    </div>
    <div class="header-actions">
        <button class="btn btn-secondary" onclick="openModal('modal-add-product')">
            New Medicine
        </button>
        <button class="btn btn-primary" onclick="openModal('modal-add-batch')">
            New Batch
        </button>
        <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="btn btn-secondary">
            Expiry Check
        </a>
        <button type="button" id="btn-inv-check-notify" class="btn btn-secondary" onclick="triggerInventoryExpiryCheck()">
            <span id="inv-check-text">Check Expiry &amp; Notify Owner</span>
            <span id="inv-check-spinner" class="spinner-text-hidden">Checking...</span>
        </button>
        <button type="button" id="btn-inv-check-low-stock" class="btn btn-secondary" onclick="triggerInventoryLowStockCheck()">
            <span id="inv-low-stock-text">Check Low Stock &amp; Notify Owner</span>
            <span id="inv-low-stock-spinner" class="spinner-text-hidden">Checking...</span>
        </button>
    </div>
</div>

<?php
    $flashStatus = $mailFlash['status'] ?? '';
    $flashClass = match ($flashStatus) {
        'sent'     => 'alert-box-success',
        'error'    => 'alert-box-danger',
        'disabled' => 'alert-box-warning',
        default    => 'status-banner-hidden',
    };
    $flashTitle = match ($flashStatus) {
        'sent'  => 'Email Sent:',
        'error' => 'Email Error:',
        default => 'Expiry Check:',
    };
?>
<div id="inventory-status-banner" class="alert-box <?= $flashClass ?>" role="status">
    <div>
        <span class="alert-title" id="inventory-status-title"><?= $flashTitle ?></span>
        <span class="alert-text" id="inventory-status-text"><?= htmlspecialchars($mailFlash['message'] ?? '') ?></span>
    </div>
    <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="btn btn-secondary btn-sm">View Details</a>
</div>

<div class="card">
    <div class="filter-bar">
        <div class="filter-tabs">
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=all" class="filter-tab <?= ($filter ?? 'all') === 'all' ? 'active' : '' ?>">All Batches</a>
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=active" class="filter-tab <?= ($filter ?? '') === 'active' ? 'active' : '' ?>">Active Stock</a>
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=expiring_soon" class="filter-tab <?= ($filter ?? '') === 'expiring_soon' ? 'active' : '' ?>">Expiring Soon (&le;60d)</a>
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=expired" class="filter-tab <?= ($filter ?? '') === 'expired' ? 'active' : '' ?>">Expired</a>
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=depleted" class="filter-tab <?= ($filter ?? '') === 'depleted' ? 'active' : '' ?>">Depleted</a>
        </div>

        <form method="GET" action="<?= BASE_URL ?>/index.php" class="search-form">
            <input type="hidden" name="r" value="inventory">
            <input type="hidden" name="filter" value="<?= htmlspecialchars($filter ?? 'all') ?>">
            <input type="text" name="search" class="input" placeholder="Search medicine, SKU, batch..." value="<?= htmlspecialchars($search ?? '') ?>">
            <button type="submit" class="btn btn-secondary">Search</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Batch</th>
                    <th>Medicine (SKU)</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Price</th>
                    <th>Expiry Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($batches)): ?>
                    <tr>
                        <td colspan="8" class="table-empty">
                            No inventory batches found matching the selected filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td>
                                <span class="text-bold"><?= htmlspecialchars($b['batch_number']) ?></span>
                                <div class="text-muted text-xs">Mfg: <?= htmlspecialchars($b['manufacture_date']) ?></div>
                            </td>
                            <td>
                                <div><span class="text-bold"><?= htmlspecialchars($b['product_name']) ?></span></div>
                                <div class="text-secondary text-small">
                                    <?= htmlspecialchars($b['sku']) ?> &bull; <?= htmlspecialchars($b['dosage_form']) ?>
                                </div>
                            </td>
                            <td>
                                <span class="tag tag-neutral"><?= htmlspecialchars($b['category']) ?></span>
                            </td>
                            <td>
                                <span class="text-bold"><?= (int)$b['quantity'] ?></span>
                                <span class="text-muted text-small">/ <?= (int)$b['initial_quantity'] ?></span>
                            </td>
                            <td>
                                <div>₱<?= number_format((float)$b['selling_price'], 2) ?></div>
                                <div class="text-muted text-xs">Cost: ₱<?= number_format((float)$b['cost_price'], 2) ?></div>
                            </td>
                            <td>
                                <span class="text-bold"><?= htmlspecialchars($b['expiry_date']) ?></span>
                            </td>
                            <td>
                                <?php if ($b['quantity'] <= 0): ?>
                                    <span class="tag tag-neutral">Depleted</span>
                                <?php elseif ($b['days_remaining'] < 0): ?>
                                    <span class="tag tag-danger">Expired (<?= abs((int)$b['days_remaining']) ?>d ago)</span>
                                <?php elseif ($b['days_remaining'] <= 30): ?>
                                    <span class="tag tag-danger"><?= (int)$b['days_remaining'] ?> days left</span>
                                <?php elseif ($b['days_remaining'] <= 60): ?>
                                    <span class="tag tag-warning"><?= (int)$b['days_remaining'] ?> days left</span>
                                <?php else: ?>
                                    <span class="tag tag-success"><?= (int)$b['days_remaining'] ?> days left</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-secondary btn-sm" onclick="openAdjustModal(<?= $b['id'] ?>, '<?= htmlspecialchars($b['batch_number']) ?>', <?= $b['quantity'] ?>)">
                                    Adjust Stock
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Add New Product -->
<div id="modal-add-product" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="card-title">Register Medicine</h3>
            <button class="modal-close" onclick="closeModal('modal-add-product')">&times;</button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>/index.php?r=inventory/add_product">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">SKU / Code *</label>
                    <input type="text" name="sku" class="input" required placeholder="e.g. SKU-AMX500">
                </div>
                <div class="form-group">
                    <label class="form-label">Brand / Product Name *</label>
                    <input type="text" name="name" class="input" required placeholder="e.g. Amoxicillin 500mg">
                </div>
                <div class="form-group">
                    <label class="form-label">Generic Name</label>
                    <input type="text" name="generic_name" class="input" placeholder="e.g. Amoxicillin Trihydrate">
                </div>
                <div class="grid-form-2">
                    <div class="form-group">
                        <label class="form-label">Category *</label>
                        <select name="category" class="select" required>
                            <option value="Antibiotics">Antibiotics</option>
                            <option value="Analgesics">Analgesics</option>
                            <option value="Antihistamines">Antihistamines</option>
                            <option value="Antidiabetic">Antidiabetic</option>
                            <option value="Cardiovascular">Cardiovascular</option>
                            <option value="Gastrointestinal">Gastrointestinal</option>
                            <option value="NSAID">NSAID</option>
                            <option value="Vitamins">Vitamins</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Dosage Form</label>
                        <select name="dosage_form" class="select">
                            <option value="Tablet">Tablet</option>
                            <option value="Capsule">Capsule</option>
                            <option value="Syrup">Syrup</option>
                            <option value="Injection">Injection</option>
                            <option value="Ointment">Ointment</option>
                        </select>
                    </div>
                </div>
                <div class="grid-form-2">
                    <div class="form-group">
                        <label class="form-label">Default Price (₱) *</label>
                        <input type="number" step="0.01" name="unit_price" class="input" required placeholder="10.00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Low Stock Alert Level</label>
                        <input type="number" name="reorder_level" class="input" value="15">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-add-product')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Medicine</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Add New Batch Stock -->
<div id="modal-add-batch" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="card-title">Add Batch</h3>
            <button class="modal-close" onclick="closeModal('modal-add-batch')">&times;</button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>/index.php?r=inventory/add_batch">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Select Medicine *</label>
                    <select name="product_id" class="select" required>
                        <option value="">-- Choose Medicine --</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= $p['id'] ?>">
                                <?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['sku']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid-form-3">
                    <div class="form-group">
                        <label class="form-label">Batch Number *</label>
                        <input type="text" name="batch_number" class="input" required placeholder="e.g. BATCH-2026-X1">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Quantity *</label>
                        <input type="number" name="quantity" class="input" required min="1" placeholder="100">
                    </div>
                </div>
                <div class="grid-form-2">
                    <div class="form-group">
                        <label class="form-label">Cost Price (₱) *</label>
                        <input type="number" step="0.01" name="cost_price" class="input" required placeholder="6.50">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Selling Price (₱) *</label>
                        <input type="number" step="0.01" name="selling_price" class="input" required placeholder="10.00">
                    </div>
                </div>
                <div class="grid-form-2">
                    <div class="form-group">
                        <label class="form-label">Manufacture Date</label>
                        <input type="date" name="manufacture_date" class="input" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Expiration Date *</label>
                        <input type="date" name="expiry_date" class="input" required value="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-add-batch')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Batch</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Adjust Stock -->
<div id="modal-adjust-stock" class="modal-overlay">
    <div class="modal-content modal-content-sm">
        <div class="modal-header">
            <h3 class="card-title">Adjust Stock</h3>
            <button class="modal-close" onclick="closeModal('modal-adjust-stock')">&times;</button>
        </div>
        <form id="form-adjust-stock" onsubmit="submitAdjustStock(event)">
            <input type="hidden" id="adjust-batch-id" name="batch_id">
            <div class="modal-body">
                <p class="text-secondary text-small form-group">
                    Adjusting stock for batch: <strong id="adjust-batch-name">-</strong>
                </p>
                <div class="form-group">
                    <label class="form-label">Actual Stock Quantity *</label>
                    <input type="number" id="adjust-new-quantity" name="new_quantity" class="input" required min="0">
                </div>
                <div class="form-group">
                    <label class="form-label">Reason</label>
                    <select name="reason" class="select">
                        <option value="Physical count correction">Physical count correction</option>
                        <option value="Damaged / broken container">Damaged container</option>
                        <option value="Supplier return">Supplier return</option>
                        <option value="Expired stock write-off">Expired stock write-off</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-adjust-stock')">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Stock</button>
            </div>
        </form>
    </div>
</div>
