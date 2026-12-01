<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class DashboardModel extends Model
{
    /**
     * Get summary KPI statistics
     */
    public function getSummaryStats(): array
    {
        // 1. Total Inventory Valuation and Stock Count
        $stockStats = $this->fetchOne("
            SELECT 
                COALESCE(SUM(quantity), 0) AS total_units,
                COALESCE(SUM(quantity * selling_price), 0) AS total_inventory_value,
                COUNT(id) AS total_batches
            FROM batches 
            WHERE status != 'depleted'
        ") ?? ['total_units' => 0, 'total_inventory_value' => 0, 'total_batches' => 0];

        // 2. Expiry Metrics
        $expiryStats = $this->fetchOne("
            SELECT 
                COUNT(CASE WHEN expiry_date < CURRENT_DATE AND quantity > 0 THEN 1 END) AS expired_batches,
                COUNT(CASE WHEN expiry_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY) AND quantity > 0 THEN 1 END) AS expiring_soon_30d,
                COUNT(CASE WHEN expiry_date BETWEEN DATE_ADD(CURRENT_DATE, INTERVAL 31 DAY) AND DATE_ADD(CURRENT_DATE, INTERVAL 90 DAY) AND quantity > 0 THEN 1 END) AS expiring_in_90d
            FROM batches
            WHERE status != 'depleted'
        ") ?? ['expired_batches' => 0, 'expiring_soon_30d' => 0, 'expiring_in_90d' => 0];

        // 3. Today's Sales (net of exchanges)
        $todaySales = $this->fetchOne("
            SELECT 
                COALESCE(SUM(total_amount), 0) AS today_revenue,
                COUNT(id) AS today_orders
            FROM sales 
            WHERE DATE(created_at) = CURRENT_DATE
        ") ?? ['today_revenue' => 0, 'today_orders' => 0];

        $todayExchange = $this->fetchOne("
            SELECT COALESCE(SUM(net_difference), 0) AS exchange_diff
            FROM sale_exchanges
            WHERE DATE(created_at) = CURRENT_DATE
        ") ?? ['exchange_diff' => 0];
        $todaySales['today_revenue'] = round((float)$todaySales['today_revenue'] + (float)$todayExchange['exchange_diff'], 2);

        // 4. Products needing reorder
        $lowStock = $this->fetchOne("
            SELECT COUNT(p.id) AS low_stock_count
            FROM products p
            LEFT JOIN (
                SELECT product_id, SUM(quantity) AS current_stock
                FROM batches
                WHERE status = 'active' AND expiry_date >= CURRENT_DATE
                GROUP BY product_id
            ) b ON p.id = b.product_id
            WHERE COALESCE(b.current_stock, 0) <= p.reorder_level
        ") ?? ['low_stock_count' => 0];

        return array_merge($stockStats, $expiryStats, $todaySales, $lowStock);
    }

    /**
     * Get recent sales trend (past 7 days)
     */
    public function getSalesTrend(int $days = 7): array
    {
        $d = (int)$days;
        return $this->fetchAll("
            SELECT 
                DATE(created_at) AS sale_date,
                COUNT(id) AS order_count,
                COALESCE(SUM(total_amount), 0) AS revenue
            FROM sales
            WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$d} DAY)
            GROUP BY DATE(created_at)
            ORDER BY sale_date ASC
        ");
    }

    /**
     * Get top fast-moving medicines
     */
    public function getTopMovingProducts(int $limit = 5): array
    {
        $l = (int)$limit;
        return $this->fetchAll("
            SELECT 
                p.name AS product_name,
                p.category,
                SUM(si.quantity) AS units_sold,
                SUM(si.subtotal) AS total_revenue
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            JOIN sales s ON si.sale_id = s.id
            WHERE s.created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY)
            GROUP BY p.id, p.name, p.category
            ORDER BY units_sold DESC
            LIMIT {$l}
        ");
    }

    /**
     * Get critical expiring batches requiring immediate attention
     */
    public function getCriticalBatches(int $limit = 5): array
    {
        $l = (int)$limit;
        return $this->fetchAll("
            SELECT 
                b.id,
                b.batch_number,
                b.quantity,
                b.expiry_date,
                DATEDIFF(b.expiry_date, CURRENT_DATE) AS days_remaining,
                p.name AS product_name,
                p.dosage_form
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE b.quantity > 0 AND b.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 60 DAY)
            ORDER BY b.expiry_date ASC
            LIMIT {$l}
        ");
    }

    /**
     * Get recent user activity and audit logs
     */
    public function getRecentAuditLogs(int $limit = 10): array
    {
        $l = (int)$limit;
        return $this->fetchAll("
            SELECT 
                a.id,
                a.action,
                a.entity,
                a.entity_id,
                a.details,
                a.created_at,
                COALESCE(u.full_name, 'System') AS user_name,
                COALESCE(u.username, 'system') AS username,
                COALESCE(u.role, 'system') AS user_role
            FROM audit_logs a
            LEFT JOIN users u ON a.user_id = u.id
            ORDER BY a.created_at DESC
            LIMIT {$l}
        ");
    }
}
