<div class="page-header">
    <div>
        <h1 class="page-title">Expiry Check</h1>
        <p class="page-subtitle">Compare sales speed against expiry dates to spot slow-moving stock.</p>
    </div>
    <div class="header-actions">
        <?php if ($hasGeminiKey): ?>
            <span class="tag tag-success">AI Connected</span>
        <?php else: ?>
            <span class="tag tag-neutral">Standard Check</span>
        <?php endif; ?>

        <button id="btn-run-ai" class="btn btn-primary" onclick="triggerAiRiskAnalysis()">
            <span id="ai-btn-text">Check Expiry &amp; Notify Owner</span>
            <span id="ai-spinner" class="spinner-text-hidden">Checking...</span>
        </button>
    </div>
</div>

<div id="risk-mail-status-banner" class="alert-box status-banner-hidden" role="status">
    <div>
        <span class="alert-title" id="risk-mail-status-title">Alert Status:</span>
        <span class="alert-text" id="risk-mail-status-text"></span>
    </div>
</div>

<div class="risk-banner">
    <div class="risk-banner-title">How This Works</div>
    <p class="risk-banner-text">
        Average daily sales (units sold over the last 30 days divided by 30) are compared against the days left before expiry.
        If current stock will take longer to sell out than the days remaining, the batch is flagged as High or Urgent.
    </p>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Urgent (Expiring Soon)</div>
        <div class="stat-value stat-alert-high"><?= $criticalCount ?></div>
        <div class="stat-subtext">Likely to expire before selling out</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Slow Moving</div>
        <div class="stat-value stat-alert-medium"><?= $highCount ?></div>
        <div class="stat-subtext">Selling too slowly for expiry date</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Value at Risk</div>
        <div class="stat-value stat-alert-high">₱<?= number_format((float)$totalCapitalAtRisk, 2) ?></div>
        <div class="stat-subtext">Estimated loss at cost price</div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Est. Unsold Units</div>
        <div class="stat-value"><?= number_format((int)$totalUnitsAtRisk) ?></div>
        <div class="stat-subtext">Units left unsold at current sales speed</div>
    </div>
</div>

<div id="ai-summary-card" class="card">
    <div class="card-header">
        <h2 class="card-title">Summary</h2>
        <span id="ai-source-badge" class="tag tag-info">Standard Check</span>
    </div>
    <div class="card-body">
        <p id="ai-executive-text" class="risk-executive-box">
            Found <strong><?= $criticalCount ?> batch(es)</strong> at urgent risk of expiring unsold. 
            Estimated value at risk is <strong>₱<?= number_format((float)$totalCapitalAtRisk, 2) ?></strong>. 
            Click <strong>Run Expiry Check</strong> above to refresh recommendations.
        </p>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Batch Breakdown</h2>
        <span class="card-subtitle">Sorted by urgency</span>
    </div>
    <div class="table-responsive">
        <table class="table" id="risk-table">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Batch / Medicine</th>
                    <th>Stock</th>
                    <th>Sales Speed</th>
                    <th>Expiry vs Sell-Out</th>
                    <th>Value at Risk</th>
                    <th>Suggested Action</th>
                </tr>
            </thead>
            <tbody id="risk-table-body">
                <?php if (empty($riskData)): ?>
                    <tr>
                        <td colspan="7" class="table-empty">
                            No active batches to analyze.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riskData as $r): ?>
                        <?php
                            $tier = $r['risk_tier'] ?? 'Low';
                            $tagClass = match ($tier) {
                                'High'   => 'tag-danger',
                                'Medium' => 'tag-warning',
                                default  => 'tag-success',
                            };
                            $label = $r['risk_level'] === 'EXPIRED' ? 'Expired' : ($tier . ' Risk');
                        ?>
                        <tr id="batch-row-<?= $r['batch_id'] ?>" class="<?= $tier === 'High' ? 'table-row-alert' : '' ?>">
                            <td class="ai-risk-badge-cell">
                                <span class="tag <?= $tagClass ?>"><?= htmlspecialchars($label) ?></span>
                            </td>
                            <td>
                                <div><span class="text-bold"><?= htmlspecialchars($r['product_name']) ?></span></div>
                                <div class="text-secondary text-small">
                                    Batch: <code><?= htmlspecialchars($r['batch_number']) ?></code> &bull; <?= htmlspecialchars($r['category']) ?>
                                </div>
                                <div id="batch-notify-<?= $r['batch_id'] ?>" class="text-muted text-xs">
                                    <?php if (!empty($r['last_notified_at'])): ?>
                                        Notified: <?= htmlspecialchars($r['last_notified_at']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="text-bold"><?= (int)$r['current_stock'] ?></span> units
                            </td>
                            <td>
                                <div><span class="text-bold"><?= number_format((float)$r['daily_velocity'], 2) ?></span> /day</div>
                                <div class="text-muted text-xs">Past 30 days</div>
                            </td>
                            <td>
                                <div>
                                    <span class="text-bold"><?= (int)$r['days_to_expiry'] ?>d</span> to expiry
                                </div>
                                <div class="text-small <?= $r['days_to_sell_out'] > $r['days_to_expiry'] ? 'stat-alert-high' : 'text-muted' ?>">
                                    ~<?= $r['days_to_sell_out'] >= 999 ? 'No sales' : (int)$r['days_to_sell_out'] . 'd to sell out' ?>
                                </div>
                            </td>
                            <td>
                                <?php if ((float)$r['capital_at_risk'] > 0): ?>
                                    <span class="risk-capital-alert">₱<?= number_format((float)$r['capital_at_risk'], 2) ?></span>
                                    <div class="text-muted text-xs">(<?= (int)$r['projected_expired_units'] ?> units)</div>
                                <?php else: ?>
                                    <span class="stat-alert-success">₱0.00</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="risk-action-text ai-action-text">
                                    <?= htmlspecialchars($r['recommendation']) ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
