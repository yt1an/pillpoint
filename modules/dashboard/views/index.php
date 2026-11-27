<div class="page-header">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Overview of stock, total sales, expiring items, and staff activity.</p>
    </div>
    <div class="header-actions">
        <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="btn btn-secondary">
            Expiry Check
        </a>
        <a href="<?= BASE_URL ?>/index.php?r=pos" class="btn btn-primary">
            Open POS
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Stock Value</div>
        <div class="stat-value">₱<?= number_format((float)$stats['total_inventory_value'], 2) ?></div>
        <div class="stat-subtext"><?= number_format((int)$stats['total_units']) ?> units in stock</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Active Batches</div>
        <div class="stat-value"><?= number_format((int)$stats['total_batches']) ?></div>
        <div class="stat-subtext">Earliest expiry sold first</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Expiring Within 30 Days</div>
        <div class="stat-value <?= (int)$stats['expiring_soon_30d'] > 0 ? 'stat-alert-medium' : '' ?>">
            <?= (int)$stats['expiring_soon_30d'] ?>
        </div>
        <div class="stat-subtext">Batches to sell soon</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Expired Batches</div>
        <div class="stat-value <?= (int)$stats['expired_batches'] > 0 ? 'stat-alert-high' : '' ?>">
            <?= (int)$stats['expired_batches'] ?>
        </div>
        <div class="stat-subtext">Remove from shelves</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Sales Today</div>
        <div class="stat-value stat-alert-success">₱<?= number_format((float)$stats['today_revenue'], 2) ?></div>
        <div class="stat-subtext"><?= (int)$stats['today_orders'] ?> orders completed</div>
    </div>
</div>

<?php if ((int)$stats['expiring_soon_30d'] > 0 || (int)$stats['expired_batches'] > 0): ?>
    <div class="alert-box alert-box-warning">
        <div>
            <span class="alert-title">Expiry Notice:</span>
            <span class="alert-text">
                <?= (int)$stats['expiring_soon_30d'] ?> batch(es) will expire within 30 days and <?= (int)$stats['expired_batches'] ?> batch(es) have expired.
            </span>
        </div>
        <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="btn btn-secondary btn-sm">
            Check Expiry
        </a>
    </div>
<?php endif; ?>

<div class="grid-2-col">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Expiring Batches (60 Days)</h2>
            <a href="<?= BASE_URL ?>/index.php?r=inventory&amp;filter=expiring_soon" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Batch</th>
                        <th>Medicine</th>
                        <th>Stock</th>
                        <th>Expiry Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($criticalBatches)): ?>
                        <tr>
                            <td colspan="5" class="table-empty">
                                No batches expiring in the next 60 days. Stock is healthy.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($criticalBatches as $b): ?>
                            <tr>
                                <td><span class="text-bold"><?= htmlspecialchars($b['batch_number']) ?></span></td>
                                <td>
                                    <div><?= htmlspecialchars($b['product_name']) ?></div>
                                    <div class="text-muted text-small"><?= htmlspecialchars($b['dosage_form']) ?></div>
                                </td>
                                <td><span class="text-bold"><?= (int)$b['quantity'] ?></span></td>
                                <td><?= htmlspecialchars($b['expiry_date']) ?></td>
                                <td>
                                    <?php if ($b['days_remaining'] < 0): ?>
                                        <span class="tag tag-danger">Expired (<?= abs((int)$b['days_remaining']) ?>d ago)</span>
                                    <?php elseif ($b['days_remaining'] <= 30): ?>
                                        <span class="tag tag-warning"><?= (int)$b['days_remaining'] ?> days left</span>
                                    <?php else: ?>
                                        <span class="tag tag-info"><?= (int)$b['days_remaining'] ?> days left</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Top Selling Medicines (30 Days)</h2>
            <span class="card-subtitle">Units Sold</span>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Category</th>
                        <th>Units Sold</th>
                        <th>Total Sales</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($topProducts)): ?>
                        <tr>
                            <td colspan="4" class="table-empty">
                                No recent sales transactions recorded.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($topProducts as $tp): ?>
                            <tr>
                                <td><span class="text-bold"><?= htmlspecialchars($tp['product_name']) ?></span></td>
                                <td><span class="tag tag-neutral"><?= htmlspecialchars($tp['category']) ?></span></td>
                                <td><span class="text-bold"><?= (int)$tp['units_sold'] ?> units</span></td>
                                <td>₱<?= number_format((float)$tp['total_revenue'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Activity Log</h2>
        <span class="card-subtitle">Recent sales, login, and stock changes</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Staff</th>
                    <th>Action</th>
                    <th>Section</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($auditLogs)): ?>
                    <tr>
                        <td colspan="5" class="table-empty">
                            No recent activity.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td class="text-muted text-nowrap text-small">
                                <?= htmlspecialchars($log['created_at']) ?>
                            </td>
                            <td>
                                <span class="text-bold"><?= htmlspecialchars($log['user_name']) ?></span>
                                <span class="text-muted text-xs">(<?= htmlspecialchars($log['username'] ?? $log['user_role']) ?>)</span>
                            </td>
                            <td>
                                <span class="tag tag-neutral"><?= htmlspecialchars($log['action']) ?></span>
                            </td>
                            <td><code><?= htmlspecialchars($log['entity']) ?></code></td>
                            <td class="text-small"><?= htmlspecialchars($log['details'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
