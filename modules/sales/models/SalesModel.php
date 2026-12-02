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
            $likeTerm = "%{$search}%";
            $where[] = "(s.invoice_number LIKE :search_invoice OR s.customer_name LIKE :search_customer OR u.full_name LIKE :search_cashier_name OR u.username LIKE :search_cashier_user OR CAST(s.id AS CHAR) = :exact_id)";
            $params[':search_invoice'] = $likeTerm;
            $params[':search_customer'] = $likeTerm;
            $params[':search_cashier_name'] = $likeTerm;
            $params[':search_cashier_user'] = $likeTerm;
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
                COALESCE(u.username, 'system') AS cashier_username,
                (SELECT COUNT(*) FROM sale_exchanges se WHERE se.original_sale_id = s.id) AS exchange_count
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
                COALESCE(u.username, 'system') AS cashier_username,
                (SELECT COUNT(*) FROM sale_exchanges se WHERE se.original_sale_id = s.id) AS exchange_count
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
                si.id AS sale_item_id,
                si.batch_id,
                si.product_id,
                si.quantity,
                si.unit_price,
                si.subtotal,
                p.name AS product_name,
                p.dosage_form,
                b.batch_number,
                COALESCE((
                    SELECT SUM(sei.quantity)
                    FROM sale_exchange_items sei
                    JOIN sale_exchanges se ON sei.exchange_id = se.id
                    WHERE se.original_sale_id = si.sale_id
                      AND sei.direction = 'returned'
                      AND sei.batch_id = si.batch_id
                      AND sei.product_id = si.product_id
                ), 0) AS already_returned_qty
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
            $qty = (int)$item['quantity'];
            $returnedQty = (int)($item['already_returned_qty'] ?? 0);
            return [
                'sale_item_id'         => (int)($item['sale_item_id'] ?? 0),
                'batch_id'             => (int)($item['batch_id'] ?? 0),
                'product_id'           => (int)($item['product_id'] ?? 0),
                'product_name'         => $item['product_name'],
                'dosage_form'          => $item['dosage_form'],
                'batch_number'         => $item['batch_number'],
                'quantity'             => $qty,
                'already_returned_qty' => $returnedQty,
                'returnable_qty'       => max(0, $qty - $returnedQty),
                'unit_price'           => (float)$item['unit_price'],
                'subtotal'             => (float)$item['subtotal']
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

    /**
     * Get in-stock FEFO batches for replacement selection
     */
    public function getInStockReplacementBatches(): array
    {
        return $this->fetchAll("
            SELECT
                b.id AS batch_id,
                b.batch_number,
                b.quantity AS available_qty,
                b.selling_price,
                b.expiry_date,
                p.id AS product_id,
                p.name AS product_name,
                p.generic_name,
                p.category,
                p.dosage_form
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE b.status = 'active'
              AND b.quantity > 0
              AND b.expiry_date >= CURRENT_DATE
            ORDER BY b.expiry_date ASC, p.name ASC
        ");
    }

    /**
     * Process an atomic item return and/or exchange transaction
     */
    public function processExchange(
        int $saleId,
        array $returnedItems,
        array $replacementItems,
        float $amountPaid,
        string $paymentMethod,
        ?int $userId,
        string $notes = ''
    ): array {
        if ($saleId <= 0) {
            throw new InvalidArgumentException('Invalid original sale ID.');
        }

        $saleReceipt = $this->getSaleReceipt($saleId);
        if (!$saleReceipt) {
            throw new RuntimeException('Original sale record not found.');
        }

        // Index original sale items by sale_item_id
        $origById = [];
        foreach ($saleReceipt['items'] as $origItem) {
            $origById[(int)$origItem['sale_item_id']] = $origItem;
        }

        $cleanReturns = [];
        $returnedTotal = 0.0;
        $restockedCount = 0;
        $damagedCount = 0;

        foreach ($returnedItems as $ret) {
            $saleItemId = (int)($ret['sale_item_id'] ?? 0);
            $qty = (int)($ret['quantity'] ?? 0);
            $condition = (($ret['condition'] ?? 'restockable') === 'damaged') ? 'damaged' : 'restockable';

            if ($qty <= 0) {
                continue;
            }
            if (!isset($origById[$saleItemId])) {
                throw new InvalidArgumentException('Returned item does not belong to this receipt.');
            }
            $orig = $origById[$saleItemId];
            if ($qty > (int)$orig['returnable_qty']) {
                throw new InvalidArgumentException("Cannot return {$qty} of {$orig['product_name']}. Returnable quantity: {$orig['returnable_qty']}.");
            }

            $lineTotal = round((float)$orig['unit_price'] * $qty, 2);
            $returnedTotal += $lineTotal;

            if ($condition === 'restockable') {
                $restockedCount += $qty;
            } else {
                $damagedCount += $qty;
            }

            $cleanReturns[] = [
                'batch_id'       => (int)$orig['batch_id'],
                'product_id'     => (int)$orig['product_id'],
                'product_name'   => $orig['product_name'],
                'quantity'       => $qty,
                'unit_price'     => (float)$orig['unit_price'],
                'subtotal'       => $lineTotal,
                'item_condition' => $condition
            ];
        }

        if (empty($cleanReturns)) {
            throw new InvalidArgumentException('Select at least one item and quantity to return.');
        }

        $returnedTotal = round($returnedTotal, 2);

        $this->beginTransaction();

        try {
            // 1. Restock sealed/restockable returned batches
            foreach ($cleanReturns as $ret) {
                if ($ret['item_condition'] === 'restockable') {
                    $this->execute("
                        UPDATE batches
                        SET quantity = quantity + :qty,
                            status = CASE WHEN expiry_date >= CURRENT_DATE THEN 'active' ELSE status END
                        WHERE id = :bid
                    ", [
                        ':qty' => $ret['quantity'],
                        ':bid' => $ret['batch_id']
                    ]);
                }
            }

            // 2. Validate and deduct replacement batches
            $cleanReplacements = [];
            $replacementTotal = 0.0;

            foreach ($replacementItems as $rep) {
                $batchId = (int)($rep['batch_id'] ?? 0);
                $qty = (int)($rep['quantity'] ?? 0);
                if ($batchId <= 0 || $qty <= 0) {
                    continue;
                }

                $batch = $this->fetchOne("
                    SELECT b.id, b.product_id, b.batch_number, b.quantity, b.selling_price, p.name AS product_name
                    FROM batches b
                    JOIN products p ON b.product_id = p.id
                    WHERE b.id = :bid AND b.status = 'active' AND b.expiry_date >= CURRENT_DATE
                    LIMIT 1
                ", [':bid' => $batchId]);

                if (!$batch) {
                    throw new RuntimeException("Replacement batch #{$batchId} is no longer available.");
                }
                if ((int)$batch['quantity'] < $qty) {
                    throw new RuntimeException("Insufficient stock for replacement {$batch['product_name']} (Batch {$batch['batch_number']}). Available: {$batch['quantity']}.");
                }

                $unitPrice = (float)$batch['selling_price'];
                $lineTotal = round($unitPrice * $qty, 2);
                $replacementTotal += $lineTotal;
                $newStock = (int)$batch['quantity'] - $qty;

                $this->execute("
                    UPDATE batches
                    SET quantity = :new_qty,
                        status = :status
                    WHERE id = :bid
                ", [
                    ':new_qty' => $newStock,
                    ':status'  => ($newStock <= 0) ? 'depleted' : 'active',
                    ':bid'     => $batchId
                ]);

                $cleanReplacements[] = [
                    'batch_id'       => $batchId,
                    'product_id'     => (int)$batch['product_id'],
                    'product_name'   => $batch['product_name'],
                    'quantity'       => $qty,
                    'unit_price'     => $unitPrice,
                    'subtotal'       => $lineTotal,
                    'item_condition' => 'new'
                ];
            }

            $replacementTotal = round($replacementTotal, 2);
            $netDifference = round($replacementTotal - $returnedTotal, 2);

            $finalPaid = 0.0;
            $changeDue = 0.0;
            if ($netDifference > 0) {
                if ($amountPaid < $netDifference) {
                    $dueFmt = number_format($netDifference, 2);
                    $paidFmt = number_format($amountPaid, 2);
                    throw new InvalidArgumentException("Additional payment due is ₱{$dueFmt}, but received ₱{$paidFmt}.");
                }
                $finalPaid = round($amountPaid, 2);
                $changeDue = round($finalPaid - $netDifference, 2);
            }

            $method = in_array($paymentMethod, ['cash', 'card', 'qr'], true) ? $paymentMethod : 'cash';

            $this->execute("
                INSERT INTO sale_exchanges (
                    original_sale_id, user_id, returned_total, replacement_total,
                    net_difference, amount_paid, change_due, payment_method, notes, created_at
                )
                VALUES (
                    :sid, :uid, :ret, :rep,
                    :diff, :paid, :chg, :method, :notes, NOW()
                )
            ", [
                ':sid'    => $saleId,
                ':uid'    => $userId,
                ':ret'    => $returnedTotal,
                ':rep'    => $replacementTotal,
                ':diff'   => $netDifference,
                ':paid'   => $finalPaid,
                ':chg'    => $changeDue,
                ':method' => $method,
                ':notes'  => trim($notes) !== '' ? trim($notes) : null
            ]);

            $exchangeId = (int)$this->lastInsertId();

            foreach (array_merge($cleanReturns, $cleanReplacements) as $idx => $exItem) {
                $direction = ($idx < count($cleanReturns)) ? 'returned' : 'replacement';
                $this->execute("
                    INSERT INTO sale_exchange_items (
                        exchange_id, direction, batch_id, product_id, quantity, unit_price, subtotal, item_condition
                    )
                    VALUES (:eid, :dir, :bid, :pid, :qty, :price, :sub, :cond)
                ", [
                    ':eid'   => $exchangeId,
                    ':dir'   => $direction,
                    ':bid'   => $exItem['batch_id'],
                    ':pid'   => $exItem['product_id'],
                    ':qty'   => $exItem['quantity'],
                    ':price' => $exItem['unit_price'],
                    ':sub'   => $exItem['subtotal'],
                    ':cond'  => $exItem['item_condition']
                ]);
            }

            $this->commit();

            return [
                'exchange_id'       => $exchangeId,
                'original_sale_id'  => $saleId,
                'invoice_number'    => $saleReceipt['invoice_number'],
                'returned_total'    => $returnedTotal,
                'replacement_total' => $replacementTotal,
                'net_difference'    => $netDifference,
                'amount_paid'       => $finalPaid,
                'change_due'        => $changeDue,
                'restocked_count'   => $restockedCount,
                'damaged_count'     => $damagedCount
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
