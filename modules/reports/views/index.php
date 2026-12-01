<div class="page-header">
    <div>
        <h1 class="page-title">Sales Reports</h1>
        <p class="page-subtitle">
            <?= $period === 'monthly' ? 'Monthly sales summary over the last 12 months.' : 'Daily sales summary over the last 30 days.' ?>
        </p>
    </div>
    <div class="header-actions">
        <div class="filter-tabs">
            <a href="<?= BASE_URL ?>/index.php?r=reports&amp;period=daily" class="filter-tab <?= $period === 'daily' ? 'active' : '' ?>">
                Daily Sales (30 Days)
            </a>
            <a href="<?= BASE_URL ?>/index.php?r=reports&amp;period=monthly" class="filter-tab <?= $period === 'monthly' ? 'active' : '' ?>">
                Monthly Sales (12 Months)
            </a>
        </div>
        <a href="<?= BASE_URL ?>/index.php?r=reports/export&amp;period=<?= htmlspecialchars($period) ?>" class="btn btn-primary">Export CSV</a>
        <a href="<?= BASE_URL ?>/index.php?r=sales" class="btn btn-secondary">Sales History</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Revenue</div>
        <div class="stat-value stat-alert-success">₱<?= number_format((float)$summary['total_revenue'], 2) ?></div>
        <div class="stat-subtext"><?= $period === 'monthly' ? 'Past 12 months' : 'Past 30 days' ?></div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Total Transactions</div>
        <div class="stat-value"><?= number_format((int)$summary['total_transactions']) ?></div>
        <div class="stat-subtext">Completed POS orders</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Senior / PWD Discounts Given</div>
        <div class="stat-value">₱<?= number_format((float)$summary['total_discounts'], 2) ?></div>
        <div class="stat-subtext">20% discount total applied</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Average Sale Value</div>
        <div class="stat-value">₱<?= number_format((float)$summary['average_sale'], 2) ?></div>
        <div class="stat-subtext">Per completed transaction</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Insights Summary</h2>
            <span class="card-subtitle">
                Updated: <?= htmlspecialchars((string)($insights['updated_at'] ?? date('Y-m-d H:i:s'))) ?>
            </span>
        </div>
        <div class="header-actions">
            <span class="tag <?= ($insights['source'] ?? '') === 'Gemini AI' ? 'tag-success' : 'tag-neutral' ?>">
                <?= htmlspecialchars((string)($insights['source'] ?? 'Standard Summary')) ?>
            </span>
            <a href="<?= BASE_URL ?>/index.php?r=reports/refresh_insights&amp;period=<?= htmlspecialchars($period) ?>" class="btn btn-secondary btn-sm">
                Refresh Summary
            </a>
        </div>
    </div>
    <div class="card-body">
        <ul class="insights-list">
            <?php foreach (($insights['bullets'] ?? []) as $bullet): ?>
                <li><?= htmlspecialchars($bullet) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?= $period === 'monthly' ? 'Monthly Revenue Chart' : 'Daily Revenue Chart' ?></h2>
        <span class="card-subtitle"><?= $period === 'monthly' ? 'Last 12 months' : 'Last 30 days' ?></span>
    </div>
    <div class="card-body">
        <div class="chart-container">
            <canvas id="sales-report-chart"></canvas>
        </div>
        <script type="application/json" id="sales-report-chart-data"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?= $period === 'monthly' ? 'Monthly Breakdown' : 'Daily Breakdown' ?></h2>
        <span class="card-subtitle"><?= count($breakdown) ?> period(s) with sales</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th><?= $period === 'monthly' ? 'Month' : 'Date' ?></th>
                    <th>Transactions</th>
                    <th>Subtotal</th>
                    <th>Senior / PWD Discounts</th>
                    <th>Total Revenue</th>
                    <th>Average Sale</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($breakdown)): ?>
                    <tr>
                        <td colspan="6" class="table-empty">
                            No completed sales recorded in this period.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($breakdown as $row): ?>
                        <tr>
                            <td><span class="text-bold"><?= htmlspecialchars($row['period_label']) ?></span></td>
                            <td><?= number_format((int)$row['transaction_count']) ?></td>
                            <td>₱<?= number_format((float)$row['gross_subtotal'], 2) ?></td>
                            <td>₱<?= number_format((float)$row['discount_total'], 2) ?></td>
                            <td><span class="text-bold">₱<?= number_format((float)$row['net_revenue'], 2) ?></span></td>
                            <td>₱<?= number_format((float)$row['avg_sale'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
