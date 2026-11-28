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
                COALESCE(SUM(discount_amount), 0) AS total_discounts,
                COALESCE(AVG(total_amount), 0) AS average_sale
            FROM sales
            WHERE {$dateCondition}
        ");

        return [
            'total_revenue'      => (float)($row['total_revenue'] ?? 0),
            'total_transactions' => (int)($row['total_transactions'] ?? 0),
            'total_discounts'    => (float)($row['total_discounts'] ?? 0),
            'average_sale'       => (float)($row['average_sale'] ?? 0),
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

        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['period_key']] = $r;
        }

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

        $byMonth = [];
        foreach ($rows as $r) {
            $byMonth[$r['period_key']] = $r;
        }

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
}
