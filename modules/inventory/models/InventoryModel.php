<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class InventoryModel extends Model
{
    /**
     * Get all products with current aggregated active stock
     */
    public function getProducts(): array
    {
        return $this->fetchAll("
            SELECT 
                p.*,
                COALESCE(SUM(CASE WHEN b.status = 'active' AND b.expiry_date >= CURRENT_DATE THEN b.quantity ELSE 0 END), 0) AS total_stock,
                COUNT(b.id) AS batch_count
            FROM products p
            LEFT JOIN batches b ON p.id = b.product_id
            GROUP BY p.id
            ORDER BY p.name ASC
        ");
    }

    /**
     * Get all batches with product info, expiration status, and days remaining
     */
    public function getBatches(string $filter = 'all', string $search = ''): array
    {
        $params = [];
        $whereClauses = ["1=1"];

        if (!empty($search)) {
            $whereClauses[] = "(p.name LIKE :search OR p.generic_name LIKE :search OR b.batch_number LIKE :search OR p.sku LIKE :search)";
            $params[':search'] = "%{$search}%";
        }

        switch ($filter) {
            case 'active':
                $whereClauses[] = "b.status = 'active' AND b.quantity > 0 AND b.expiry_date >= CURRENT_DATE";
                break;
            case 'expiring_soon':
                $whereClauses[] = "b.status = 'active' AND b.quantity > 0 AND b.expiry_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 60 DAY)";
                break;
            case 'expired':
                $whereClauses[] = "(b.status = 'expired' OR (b.expiry_date < CURRENT_DATE AND b.quantity > 0))";
                break;
            case 'depleted':
                $whereClauses[] = "b.quantity <= 0";
                break;
        }

        $whereSql = implode(' AND ', $whereClauses);

        return $this->fetchAll("
            SELECT 
                b.*,
                p.sku,
                p.name AS product_name,
                p.generic_name,
                p.category,
                p.dosage_form,
                p.unit_price,
                DATEDIFF(b.expiry_date, CURRENT_DATE) AS days_remaining,
                (b.quantity * b.selling_price) AS batch_market_value,
                (b.quantity * b.cost_price) AS batch_cost_value
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE {$whereSql}
            ORDER BY b.expiry_date ASC, b.quantity DESC
        ", $params);
    }

    /**
     * Add a new product
     */
    public function createProduct(array $data): int
    {
        $sql = "INSERT INTO products (sku, name, generic_name, category, dosage_form, unit_price, reorder_level)
                VALUES (:sku, :name, :generic_name, :category, :dosage_form, :unit_price, :reorder_level)";
        
        $this->execute($sql, [
            ':sku'           => $data['sku'],
            ':name'          => $data['name'],
            ':generic_name'  => $data['generic_name'] ?? null,
            ':category'      => $data['category'],
            ':dosage_form'   => $data['dosage_form'] ?? 'Tablet',
            ':unit_price'    => (float)$data['unit_price'],
            ':reorder_level' => (int)($data['reorder_level'] ?? 15)
        ]);

        return (int)$this->lastInsertId();
    }

    /**
     * Add a new batch
     */
    public function createBatch(array $data): int
    {
        $sql = "INSERT INTO batches (product_id, batch_number, quantity, initial_quantity, cost_price, selling_price, manufacture_date, expiry_date, status)
                VALUES (:product_id, :batch_number, :initial_quantity, :quantity, :cost_price, :selling_price, :manufacture_date, :expiry_date, :status)";

        $qty = (int)$data['quantity'];
        $expiryDate = $data['expiry_date'];
        $status = (strtotime($expiryDate) < time()) ? 'expired' : ($qty > 0 ? 'active' : 'depleted');

        $this->execute($sql, [
            ':product_id'       => (int)$data['product_id'],
            ':batch_number'     => $data['batch_number'],
            ':initial_quantity' => $qty,
            ':quantity'         => $qty,
            ':cost_price'       => (float)$data['cost_price'],
            ':selling_price'    => (float)$data['selling_price'],
            ':manufacture_date' => $data['manufacture_date'],
            ':expiry_date'      => $expiryDate,
            ':status'           => $status
        ]);

        return (int)$this->lastInsertId();
    }

    /**
     * Adjust batch stock manually
     */
    public function adjustStock(int $batchId, int $newQuantity, string $reason = ''): bool
    {
        $status = ($newQuantity <= 0) ? 'depleted' : 'active';
        return $this->execute("
            UPDATE batches 
            SET quantity = :qty, status = :status 
            WHERE id = :id
        ", [
            ':qty'    => $newQuantity,
            ':status' => $status,
            ':id'     => $batchId
        ]) > 0;
    }

    /**
     * Core Risk Engine: Calculate Sales Velocity and Expiration Runout Metrics
     * Analyzes past 30-day velocity to forecast whether active stock will run out before expiring.
     */
    public function getBatchExpirationRiskData(int $analysisDays = 30): array
    {
        $d = (int)$analysisDays;
        // 1. Fetch sales velocity per product in past $analysisDays
        $velocityData = $this->fetchAll("
            SELECT 
                si.product_id,
                COALESCE(SUM(si.quantity), 0) AS units_sold_period,
                ROUND(COALESCE(SUM(si.quantity), 0) / {$d}, 2) AS daily_velocity
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            WHERE s.created_at >= DATE_SUB(CURRENT_DATE, INTERVAL {$d} DAY)
            GROUP BY si.product_id
        ");

        $velocityMap = [];
        $soldMap = [];
        foreach ($velocityData as $row) {
            $velocityMap[$row['product_id']] = (float)$row['daily_velocity'];
            $soldMap[$row['product_id']] = (int)$row['units_sold_period'];
        }

        // 2. Fetch all active or expiring batches
        $batches = $this->fetchAll("
            SELECT 
                b.id AS batch_id,
                b.batch_number,
                b.quantity AS current_stock,
                b.initial_quantity,
                b.cost_price,
                b.selling_price,
                b.manufacture_date,
                b.expiry_date,
                b.status,
                b.last_notified_at,
                DATEDIFF(b.expiry_date, CURRENT_DATE) AS days_to_expiry,
                p.id AS product_id,
                p.sku,
                p.name AS product_name,
                p.category,
                p.dosage_form
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE b.quantity > 0 AND b.status != 'depleted'
            ORDER BY b.expiry_date ASC
        ");

        $results = [];

        foreach ($batches as $b) {
            $prodId = (int)$b['product_id'];
            $stock = (int)$b['current_stock'];
            $daysToExpiry = (int)$b['days_to_expiry'];
            $costPrice = (float)$b['cost_price'];
            $sellingPrice = (float)$b['selling_price'];

            // Daily sales velocity for this medicine
            $dailyVelocity = $velocityMap[$prodId] ?? 0.0;
            $unitsSoldPeriod = $soldMap[$prodId] ?? 0;

            // Calculate estimated days required to sell out at current velocity
            if ($dailyVelocity > 0) {
                $daysToSellOut = round($stock / $dailyVelocity, 1);
                $projectedSoldBeforeExpiry = round($dailyVelocity * max(0, $daysToExpiry));
                $projectedExpiredUnits = max(0, $stock - $projectedSoldBeforeExpiry);
            } else {
                // Zero recent sales = extreme stagnation
                $daysToSellOut = 999;
                $projectedSoldBeforeExpiry = 0;
                $projectedExpiredUnits = $stock;
            }

            // Capital / Revenue at risk
            $capitalAtRisk = round($projectedExpiredUnits * $costPrice, 2);
            $revenueAtRisk = round($projectedExpiredUnits * $sellingPrice, 2);

            // Risk Scoring & Classification
            if ($daysToExpiry <= 0) {
                $riskLevel = 'EXPIRED';
                $riskTier = 'High';
                $riskScore = 100;
                $riskTag = 'danger';
                $defaultAction = 'Expired. Remove from shelves and dispose.';
            } elseif ($daysToExpiry <= 30 && $daysToSellOut > $daysToExpiry) {
                $riskLevel = 'CRITICAL';
                $riskTier = 'High';
                $riskScore = 95;
                $riskTag = 'danger';
                $defaultAction = 'Expires soon and selling slowly. Offer a 30-40% discount, sell first at checkout, or return to supplier.';
            } elseif ($daysToSellOut > $daysToExpiry) {
                $riskLevel = 'HIGH';
                $riskTier = 'High';
                $riskScore = 80;
                $riskTag = 'danger';
                $defaultAction = 'Selling too slowly before expiry. Offer a 15-20% discount or sell earliest expiry first.';
            } elseif ($daysToSellOut >= ($daysToExpiry * 0.75)) {
                $riskLevel = 'MODERATE';
                $riskTier = 'Medium';
                $riskScore = 50;
                $riskTag = 'warning';
                $defaultAction = 'Getting close to expiry. Watch weekly sales and sell first at checkout.';
            } else {
                $riskLevel = 'LOW';
                $riskTier = 'Low';
                $riskScore = 15;
                $riskTag = 'success';
                $defaultAction = 'Selling fast enough to clear before expiry.';
            }

            $results[] = [
                'batch_id'                  => $b['batch_id'],
                'batch_number'              => $b['batch_number'],
                'product_id'                => $b['product_id'],
                'product_name'              => $b['product_name'],
                'category'                  => $b['category'],
                'dosage_form'               => $b['dosage_form'],
                'current_stock'             => $stock,
                'cost_price'                => $costPrice,
                'selling_price'             => $sellingPrice,
                'expiry_date'               => $b['expiry_date'],
                'last_notified_at'          => $b['last_notified_at'] ?? null,
                'days_to_expiry'            => $daysToExpiry,
                'units_sold_30d'            => $unitsSoldPeriod,
                'daily_velocity'            => $dailyVelocity,
                'days_to_sell_out'          => $daysToSellOut,
                'projected_expired_units'   => $projectedExpiredUnits,
                'capital_at_risk'           => $capitalAtRisk,
                'revenue_at_risk'           => $revenueAtRisk,
                'risk_level'                => $riskLevel,
                'risk_tier'                 => $riskTier,
                'risk_score'                => $riskScore,
                'risk_tag'                  => $riskTag,
                'recommendation'            => $defaultAction
            ];
        }

        // Sort by risk score descending (highest risk first)
        usort($results, fn($a, $b) => $b['risk_score'] <=> $a['risk_score']);

        return $results;
    }

    /**
     * Mark batches as notified with the current timestamp to prevent duplicate email alerts.
     */
    public function markBatchesAsNotified(array $batchIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $batchIds), fn($id) => $id > 0));
        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->execute(
            "UPDATE batches SET last_notified_at = NOW() WHERE id IN ({$placeholders})",
            $ids
        );
    }

    /**
     * Get recipient emails from users who opted in to expiration alert emails.
     */
    public function getExpiryAlertRecipients(): array
    {
        $rows = $this->fetchAll("
            SELECT DISTINCT TRIM(email) AS email
            FROM users
            WHERE receive_expiry_alerts = 1
              AND email IS NOT NULL
              AND TRIM(email) != ''
        ");

        $emails = [];
        foreach ($rows as $row) {
            $email = trim((string)($row['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    /**
     * Get medicines whose total active non-expired stock is at or below their reorder threshold.
     */
    public function getLowStockMedicines(int $defaultReorderLevel = 20): array
    {
        return $this->fetchAll("
            SELECT
                p.id AS product_id,
                p.sku,
                p.name AS product_name,
                p.generic_name,
                p.category,
                p.dosage_form,
                CASE WHEN p.reorder_level > 0 THEN p.reorder_level ELSE :default_level END AS reorder_threshold,
                COALESCE(SUM(CASE WHEN b.status = 'active' AND b.expiry_date >= CURRENT_DATE THEN b.quantity ELSE 0 END), 0) AS total_stock
            FROM products p
            LEFT JOIN batches b ON p.id = b.product_id
            GROUP BY p.id, p.sku, p.name, p.generic_name, p.category, p.dosage_form, p.reorder_level
            HAVING total_stock <= reorder_threshold
            ORDER BY total_stock ASC, p.name ASC
        ", [':default_level' => $defaultReorderLevel]);
    }
}
