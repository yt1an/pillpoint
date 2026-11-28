<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class SalesModel extends Model
{
    /**
     * Fetch filtered sales history records
     */
    public function getSalesHistory(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = "(s.invoice_number LIKE :kw OR s.customer_name LIKE :kw OR u.full_name LIKE :kw OR u.username LIKE :kw OR CAST(s.id AS CHAR) = :exact_id)";
            $params[':kw'] = "%{$search}%";
            $params[':exact_id'] = $search;
        }

        $startDate = trim((string)($filters['start_date'] ?? ''));
        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $where[] = "DATE(s.created_at) >= :start_date";
            $params[':start_date'] = $startDate;
        }

        $endDate = trim((string)($filters['end_date'] ?? ''));
        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $where[] = "DATE(s.created_at) <= :end_date";
            $params[':end_date'] = $endDate;
        }

        $discountType = (string)($filters['discount_type'] ?? 'all');
        if (in_array($discountType, ['none', 'senior_pwd'], true)) {
            $where[] = "s.discount_type = :discount_type";
            $params[':discount_type'] = $discountType;
        }

        $whereClause = implode(' AND ', $where);

        return $this->fetchAll("
            SELECT
                s.id,
                s.invoice_number,
                s.subtotal,
                s.discount_type,
                s.vat_exempt_amount,
                s.discount_amount,
                s.total_amount,
                s.amount_paid,
                s.change_due,
                s.payment_method,
                s.customer_name,
                s.created_at,
                COALESCE(u.full_name, 'System') AS cashier_name,
                COALESCE(u.username, 'system') AS cashier_username
            FROM sales s
            LEFT JOIN users u ON s.user_id = u.id
            WHERE {$whereClause}
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT 250
        ", $params);
    }

    /**
     * Fetch a single sale with itemized products and batch codes for receipt rendering
     */
    public function getSaleReceipt(int $saleId): ?array
    {
        $sale = $this->fetchOne("
            SELECT
                s.id,
                s.invoice_number,
                s.subtotal,
                s.discount_type,
                s.vat_exempt_amount,
                s.discount_amount,
                s.total_amount,
                s.amount_paid,
                s.change_due,
                s.payment_method,
                s.customer_name,
                s.created_at,
                COALESCE(u.full_name, 'System') AS cashier_name,
                COALESCE(u.username, 'system') AS cashier_username
            FROM sales s
            LEFT JOIN users u ON s.user_id = u.id
            WHERE s.id = :id
            LIMIT 1
        ", [':id' => $saleId]);

        if (!$sale) {
            return null;
        }

        $items = $this->fetchAll("
            SELECT
                si.quantity,
                si.unit_price,
                si.subtotal,
                p.name AS product_name,
                p.dosage_form,
                b.batch_number
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            JOIN batches b ON si.batch_id = b.id
            WHERE si.sale_id = :sale_id
            ORDER BY si.id ASC
        ", [':sale_id' => $saleId]);

        $totalAmount = (float)$sale['total_amount'];
        $subtotal = (float)$sale['subtotal'];
        if ($subtotal <= 0 && $totalAmount > 0) {
            $subtotal = $totalAmount;
        }

        $hasDiscount = ($sale['discount_type'] === 'senior_pwd');
        $vatExemptAmount = (float)$sale['vat_exempt_amount'];
        $discountAmount = (float)$sale['discount_amount'];
        $lessVat = ($hasDiscount && $vatExemptAmount > 0)
            ? round(max(0.0, $subtotal - $vatExemptAmount), 2)
            : 0.0;

        $formattedItems = array_map(static function (array $item): array {
            return [
                'product_name' => $item['product_name'],
                'dosage_form'  => $item['dosage_form'],
                'batch_number' => $item['batch_number'],
                'quantity'     => (int)$item['quantity'],
                'unit_price'   => (float)$item['unit_price'],
                'subtotal'     => (float)$item['subtotal']
            ];
        }, $items);

        return [
            'sale_id'           => (int)$sale['id'],
            'invoice_number'    => $sale['invoice_number'],
            'date_time'         => $sale['created_at'],
            'cashier_name'      => $sale['cashier_name'],
            'cashier_username'  => $sale['cashier_username'],
            'customer_name'     => $sale['customer_name'],
            'has_discount'      => $hasDiscount,
            'discount_type'     => $sale['discount_type'],
            'subtotal'          => $subtotal,
            'vat_exempt_amount' => $vatExemptAmount,
            'less_vat'          => $lessVat,
            'discount_amount'   => $discountAmount,
            'total_amount'      => $totalAmount,
            'amount_paid'       => (float)$sale['amount_paid'],
            'change_due'        => (float)$sale['change_due'],
            'payment_method'    => $sale['payment_method'],
            'items'             => $formattedItems
        ];
    }
}
