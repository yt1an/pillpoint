<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class ReportsModel extends Model
{
    /**
     * Get summary metrics for the selected report period ('daily' = last 30 days, 'monthly' = last 12 months)
     */
    public function getReportSummary(string $period = 'daily'): array
    {
        if ($period === 'monthly') {
            $dateCondition = "created_at >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL 11 MONTH), '%Y-%m-01')";
        } else {
            $dateCondition = "created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 29 DAY)";
        }

        $row = $this->fetchOne("
            SELECT
                COALESCE(SUM(total_amount), 0) AS total_revenue,
                COUNT(id) AS total_transactions,
                COALESCE(SUM(discount_amount), 0) AS total_discounts
            FROM sales
            WHERE {$dateCondition}
        ");

        $exRow = $this->fetchOne("
            SELECT COALESCE(SUM(net_difference), 0) AS exchange_diff
            FROM sale_exchanges
            WHERE {$dateCondition}
        ");

        $totalRevenue = (float)($row['total_revenue'] ?? 0) + (float)($exRow['exchange_diff'] ?? 0);
        $totalTx = (int)($row['total_transactions'] ?? 0);

        return [
            'total_revenue'      => round($totalRevenue, 2),
            'total_transactions' => $totalTx,
            'total_discounts'    => (float)($row['total_discounts'] ?? 0),
            'average_sale'       => $totalTx > 0 ? round($totalRevenue / $totalTx, 2) : 0.0,
        ];
    }

    /**
     * Get daily sales aggregations for the past 30 days
     * Returns continuous chart series + non-empty breakdown rows
     */
    public function getDailyReportData(int $days = 30): array
    {
        $lookback = max(1, $days - 1);

        $rows = $this->fetchAll("
            SELECT
                DATE(created_at) AS period_key,
                COUNT(id) AS transaction_count,
                COALESCE(SUM(CASE WHEN subtotal > 0 THEN subtotal ELSE total_amount END), 0) AS gross_subtotal,
                COALESCE(SUM(discount_amount), 0) AS discount_total,
                COALESCE(SUM(total_amount), 0) AS net_revenue,
                COALESCE(AVG(total_amount), 0) AS avg_sale
            FROM sales
            WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} DAY)
            GROUP BY DATE(created_at)
            ORDER BY period_key ASC
        ");

        $exchangeRows = $this->fetchAll("
            SELECT
                DATE(created_at) AS period_key,
                COALESCE(SUM(net_difference), 0) AS exchange_diff
            FROM sale_exchanges
            WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} DAY)
            GROUP BY DATE(created_at)
        ");

        $exchangeByDate = [];
        foreach ($exchangeRows as $er) {
            $exchangeByDate[$er['period_key']] = (float)$er['exchange_diff'];
        }

        $byDate = [];
        foreach ($rows as &$r) {
            $k = $r['period_key'];
            $diff = $exchangeByDate[$k] ?? 0.0;
            $r['net_revenue'] = round((float)$r['net_revenue'] + $diff, 2);
            $r['avg_sale'] = ((int)$r['transaction_count'] > 0)
                ? round($r['net_revenue'] / (int)$r['transaction_count'], 2)
                : 0.0;
            $byDate[$k] = $r;
        }
        unset($r);

        $labels = [];
        $revenues = [];
        $transactions = [];

        $today = new DateTimeImmutable('today');
        $start = $today->modify("-{$lookback} days");

        for ($i = 0; $i < $days; $i++) {
            $d = $start->modify("+{$i} days");
            $key = $d->format('Y-m-d');
            $labels[] = $d->format('M j');
            $revenues[] = isset($byDate[$key]) ? round((float)$byDate[$key]['net_revenue'], 2) : 0.0;
            $transactions[] = isset($byDate[$key]) ? (int)$byDate[$key]['transaction_count'] : 0;
        }

        // Breakdown table rows sorted newest first
        $breakdown = array_reverse($rows);
        foreach ($breakdown as &$b) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $b['period_key']);
            $b['period_label'] = $dt ? $dt->format('M j, Y') : $b['period_key'];
        }
        unset($b);

        return [
            'chart' => [
                'labels'       => $labels,
                'revenues'     => $revenues,
                'transactions' => $transactions,
                'seriesLabel'  => 'Daily Revenue (₱)'
            ],
            'breakdown' => $breakdown
        ];
    }

    /**
     * Get monthly sales aggregations for the past 12 months
     */
    public function getMonthlyReportData(int $months = 12): array
    {
        $lookback = max(1, $months - 1);

        $rows = $this->fetchAll("
            SELECT
                DATE_FORMAT(created_at, '%Y-%m') AS period_key,
                COUNT(id) AS transaction_count,
                COALESCE(SUM(CASE WHEN subtotal > 0 THEN subtotal ELSE total_amount END), 0) AS gross_subtotal,
                COALESCE(SUM(discount_amount), 0) AS discount_total,
                COALESCE(SUM(total_amount), 0) AS net_revenue,
                COALESCE(AVG(total_amount), 0) AS avg_sale
            FROM sales
            WHERE created_at >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} MONTH), '%Y-%m-01')
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY period_key ASC
        ");

        $exchangeRows = $this->fetchAll("
            SELECT
                DATE_FORMAT(created_at, '%Y-%m') AS period_key,
                COALESCE(SUM(net_difference), 0) AS exchange_diff
            FROM sale_exchanges
            WHERE created_at >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} MONTH), '%Y-%m-01')
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ");

        $exchangeByMonth = [];
        foreach ($exchangeRows as $er) {
            $exchangeByMonth[$er['period_key']] = (float)$er['exchange_diff'];
        }

        $byMonth = [];
        foreach ($rows as &$r) {
            $k = $r['period_key'];
            $diff = $exchangeByMonth[$k] ?? 0.0;
            $r['net_revenue'] = round((float)$r['net_revenue'] + $diff, 2);
            $r['avg_sale'] = ((int)$r['transaction_count'] > 0)
                ? round($r['net_revenue'] / (int)$r['transaction_count'], 2)
                : 0.0;
            $byMonth[$k] = $r;
        }
        unset($r);

        $labels = [];
        $revenues = [];
        $transactions = [];

        $firstOfThisMonth = new DateTimeImmutable(date('Y-m-01'));
        $startMonth = $firstOfThisMonth->modify("-{$lookback} months");

        for ($i = 0; $i < $months; $i++) {
            $m = $startMonth->modify("+{$i} months");
            $key = $m->format('Y-m');
            $labels[] = $m->format('M Y');
            $revenues[] = isset($byMonth[$key]) ? round((float)$byMonth[$key]['net_revenue'], 2) : 0.0;
            $transactions[] = isset($byMonth[$key]) ? (int)$byMonth[$key]['transaction_count'] : 0;
        }

        $breakdown = array_reverse($rows);
        foreach ($breakdown as &$b) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $b['period_key'] . '-01');
            $b['period_label'] = $dt ? $dt->format('F Y') : $b['period_key'];
        }
        unset($b);

        return [
            'chart' => [
                'labels'       => $labels,
                'revenues'     => $revenues,
                'transactions' => $transactions,
                'seriesLabel'  => 'Monthly Revenue (₱)'
            ],
            'breakdown' => $breakdown
        ];
    }

    /**
     * Gather 30-day sales, Senior/PWD discount share, and top-selling medicines for AI Insights Summary
     */
    public function getInsightsContext(int $days = 30): array
    {
        $lookback = max(1, $days - 1);

        $dailyRows = $this->fetchAll("
            SELECT
                DATE(created_at) AS sale_date,
                COUNT(id) AS transactions,
                COALESCE(SUM(total_amount), 0) AS revenue
            FROM sales
            WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} DAY)
            GROUP BY DATE(created_at)
            ORDER BY sale_date ASC
        ");

        $discountRow = $this->fetchOne("
            SELECT
                COUNT(id) AS total_transactions,
                COUNT(CASE WHEN discount_type = 'senior_pwd' THEN 1 END) AS senior_pwd_count,
                COALESCE(SUM(discount_amount), 0) AS total_discount_amount,
                COALESCE(SUM(total_amount), 0) AS total_revenue
            FROM sales
            WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} DAY)
        ") ?? [];

        $topMedicines = $this->fetchAll("
            SELECT
                p.name AS medicine,
                SUM(si.quantity) AS units_sold,
                COALESCE(SUM(si.subtotal), 0) AS revenue
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            JOIN sales s ON si.sale_id = s.id
            WHERE s.created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$lookback} DAY)
            GROUP BY p.id, p.name
            ORDER BY units_sold DESC
            LIMIT 5
        ");

        $totalTx = (int)($discountRow['total_transactions'] ?? 0);
        $seniorTx = (int)($discountRow['senior_pwd_count'] ?? 0);
        $seniorSharePct = $totalTx > 0 ? round(($seniorTx / $totalTx) * 100, 1) : 0.0;

        return [
            'period_days'           => $days,
            'total_transactions'    => $totalTx,
            'total_revenue'         => round((float)($discountRow['total_revenue'] ?? 0), 2),
            'senior_pwd_count'      => $seniorTx,
            'senior_pwd_share_pct'  => $seniorSharePct,
            'total_discount_amount' => round((float)($discountRow['total_discount_amount'] ?? 0), 2),
            'daily_totals'          => $dailyRows,
            'top_medicines'         => $topMedicines
        ];
    }

    /**
     * Fetch cached daily insights summary if present for the given date (YYYY-MM-DD)
     */
    public function getCachedInsights(string $date): ?array
    {
        $row = $this->fetchOne("
            SELECT report_date, source, bullets_json, updated_at
            FROM ai_report_cache
            WHERE report_date = :d
            LIMIT 1
        ", [':d' => $date]);

        if (!$row) {
            return null;
        }

        $bullets = json_decode((string)$row['bullets_json'], true);
        if (!is_array($bullets) || empty($bullets)) {
            return null;
        }

        return [
            'source'     => $row['source'],
            'bullets'    => array_values(array_map('strval', $bullets)),
            'updated_at' => $row['updated_at']
        ];
    }

    /**
     * Store or replace today's insights summary in MySQL cache
     */
    public function saveCachedInsights(string $date, string $source, array $bullets): void
    {
        $json = json_encode(array_values($bullets), JSON_UNESCAPED_UNICODE);
        $this->execute("
            INSERT INTO ai_report_cache (report_date, source, bullets_json, updated_at)
            VALUES (:d, :src, :json, NOW())
            ON DUPLICATE KEY UPDATE
                source = VALUES(source),
                bullets_json = VALUES(bullets_json),
                updated_at = NOW()
        ", [
            ':d'    => $date,
            ':src'  => $source,
            ':json' => $json
        ]);
    }

    /**
     * Deterministic offline fallback generating 3 plain-English operational bullet points
     */
    public function buildDeterministicInsights(array $ctx): array
    {
        $totalRev = number_format((float)($ctx['total_revenue'] ?? 0), 2);
        $totalTx = (int)($ctx['total_transactions'] ?? 0);
        $avgSale = $totalTx > 0 ? number_format((float)$ctx['total_revenue'] / $totalTx, 2) : '0.00';

        $bullet1 = "Over the past {$ctx['period_days']} days, PillPoint recorded {$totalTx} transaction(s) totaling ₱{$totalRev} (average ₱{$avgSale} per sale).";

        $seniorCount = (int)($ctx['senior_pwd_count'] ?? 0);
        $seniorShare = (float)($ctx['senior_pwd_share_pct'] ?? 0);
        $discTotal = number_format((float)($ctx['total_discount_amount'] ?? 0), 2);
        $bullet2 = "Senior / PWD discounts accounted for {$seniorCount} sale(s) ({$seniorShare}% of transactions), totaling ₱{$discTotal} in discounts given.";

        $top = $ctx['top_medicines'][0] ?? null;
        if ($top) {
            $topName = $top['medicine'];
            $topUnits = (int)$top['units_sold'];
            $bullet3 = "Top-selling medicine is {$topName} with {$topUnits} units sold; keep reorder levels stocked for fast-moving items.";
        } else {
            $bullet3 = "No medicine sales recorded in the past {$ctx['period_days']} days; check POS activity and stock availability.";
        }

        return [$bullet1, $bullet2, $bullet3];
    }
}
