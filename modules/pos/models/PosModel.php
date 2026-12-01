<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class PosModel extends Model
{
    /**
     * Search products available for dispensing with active non-expired batches
     * Batches are sorted FEFO (First Expired, First Out)
     */
    public function searchAvailableProducts(string $keyword = ''): array
    {
        $params = [];
        $where = "b.status = 'active' AND b.quantity > 0 AND b.expiry_date >= CURRENT_DATE";

        if (!empty($keyword)) {
            $where .= " AND (p.name LIKE :kw OR p.generic_name LIKE :kw OR p.sku LIKE :kw OR b.batch_number LIKE :kw)";
            $params[':kw'] = "%{$keyword}%";
        }

        $sql = "
            SELECT 
                b.id AS batch_id,
                b.batch_number,
                b.quantity AS available_qty,
                b.selling_price,
                b.expiry_date,
                DATEDIFF(b.expiry_date, CURRENT_DATE) AS days_to_expiry,
                p.id AS product_id,
                p.sku,
                p.name AS product_name,
                p.generic_name,
                p.category,
                p.dosage_form
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE {$where}
            ORDER BY b.expiry_date ASC, p.name ASC
        ";

        return $this->fetchAll($sql, $params);
    }

    /**
     * Get POS catalog including in-stock FEFO batches plus out-of-stock products
     * so cashiers can see stock levels and trigger Alternative Finder on 0-stock items.
     */
    public function getPosCatalog(): array
    {
        $inStock = $this->searchAvailableProducts();

        $outOfStock = $this->fetchAll("
            SELECT
                0 AS batch_id,
                'OUT-OF-STOCK' AS batch_number,
                0 AS available_qty,
                p.unit_price AS selling_price,
                NULL AS expiry_date,
                9999 AS days_to_expiry,
                p.id AS product_id,
                p.sku,
                p.name AS product_name,
                p.generic_name,
                p.category,
                p.dosage_form
            FROM products p
            WHERE NOT EXISTS (
                SELECT 1
                FROM batches b
                WHERE b.product_id = p.id
                  AND b.status = 'active'
                  AND b.quantity > 0
                  AND b.expiry_date >= CURRENT_DATE
            )
            ORDER BY p.name ASC
        ");

        return array_merge($inStock, $outOfStock);
    }

    /**
     * Deterministic two-tier local fallback for finding 1-3 in-stock alternative medicines:
     * Tier 1: generic_equivalent (exact generic_name match)
     * Tier 2: therapeutic_alternative (different active ingredient in same category/class)
     */
    public function findLocalAlternatives(
        string $queryName,
        array $inStockCatalog,
        string $targetCategory = '',
        string $targetGeneric = ''
    ): array {
        $qLower = strtolower(trim($queryName));
        $catLower = strtolower(trim($targetCategory));
        $genLower = strtolower(trim($targetGeneric));
        $tokens = array_values(array_filter(
            preg_split('/[\s,\/\-]+/', $qLower . ' ' . $genLower) ?: [],
            fn($t) => strlen($t) >= 3
        ));

        $scored = [];
        $seenProducts = [];

        foreach ($inStockCatalog as $item) {
            $pid = (int)$item['product_id'];
            if (isset($seenProducts[$pid])) {
                continue;
            }

            $itemCat = strtolower(trim((string)($item['category'] ?? '')));
            $itemGen = strtolower(trim((string)($item['generic_name'] ?? '')));
            $itemName = strtolower(trim((string)($item['product_name'] ?? '')));

            $isExactGeneric = ($genLower !== '' && $itemGen !== '' && $itemGen === $genLower)
                || ($genLower === '' && $itemGen !== '' && $qLower !== '' && str_contains($qLower, $itemGen));

            $isSameCategory = ($catLower !== '' && $itemCat !== '' && $itemCat === $catLower);

            $keywordScore = 0;
            foreach ($tokens as $tok) {
                if (str_contains($itemName, $tok) || str_contains($itemGen, $tok) || str_contains($itemCat, $tok)) {
                    $keywordScore += 10;
                }
            }

            if (!$isExactGeneric && !$isSameCategory && $keywordScore === 0) {
                continue;
            }

            $seenProducts[$pid] = true;

            if ($isExactGeneric) {
                $matchType = 'generic_equivalent';
                $badgeLabel = 'Generic Equivalent';
                $genericDisplay = !empty($item['generic_name']) ? $item['generic_name'] : $item['product_name'];
                $clinicalNote = "Same active ingredient ({$genericDisplay}). May be substituted directly.";
                $tierRank = 200;
            } else {
                $matchType = 'therapeutic_alternative';
                $badgeLabel = 'Therapeutic Alternative - MD Approval Required';
                $genericDisplay = !empty($item['generic_name']) ? $item['generic_name'] : 'different active ingredient';
                $catDisplay = !empty($item['category']) ? $item['category'] : 'same therapeutic area';
                $clinicalNote = "Different active ingredient ({$genericDisplay}) in {$catDisplay}. Verify drug class differences, patient allergies, and obtain prescriber approval.";
                $tierRank = $isSameCategory ? 100 : 20;
            }

            $expiryBonus = ((int)$item['days_to_expiry'] > 30) ? 5 : 0;

            $item['match_type'] = $matchType;
            $item['badge_label'] = $badgeLabel;
            $item['clinical_note'] = $clinicalNote;
            $item['_score'] = $tierRank + $keywordScore + $expiryBonus;
            $scored[] = $item;
        }

        usort($scored, fn($a, $b) => $b['_score'] <=> $a['_score']);
        $top = array_slice($scored, 0, 3);
        foreach ($top as &$t) {
            unset($t['_score']);
        }
        unset($t);

        return $top;
    }

    /**
     * Get single batch by ID with stock check
     */
    public function getBatchForSale(int $batchId): ?array
    {
        return $this->fetchOne("
            SELECT 
                b.*,
                p.name AS product_name,
                p.sku,
                p.dosage_form
            FROM batches b
            JOIN products p ON b.product_id = p.id
            WHERE b.id = :id AND b.status = 'active' AND b.expiry_date >= CURRENT_DATE
        ", [':id' => $batchId]);
    }

    /**
     * Process POS Checkout atomically inside a database transaction
     */
    public function processCheckout(
        array $cartItems,
        float $amountPaid,
        string $paymentMethod,
        string $customerName,
        ?int $userId,
        bool $hasDiscount = false
    ): array {
        if (empty($cartItems)) {
            throw new InvalidArgumentException("Cart is empty.");
        }

        $discountType = $hasDiscount ? 'senior_pwd' : 'none';

        $this->beginTransaction();

        try {
            // 1. Calculate subtotal and validate stock for all items
            $subtotalAmount = 0.0;
            $validatedItems = [];

            foreach ($cartItems as $item) {
                $batchId = (int)$item['batch_id'];
                $qty = (int)$item['quantity'];

                if ($qty <= 0) {
                    throw new InvalidArgumentException("Invalid quantity for batch {$batchId}");
                }

                $batch = $this->getBatchForSale($batchId);
                if (!$batch) {
                    throw new RuntimeException("Batch #{$batchId} is not available or has expired.");
                }

                if ($batch['quantity'] < $qty) {
                    throw new RuntimeException("Insufficient stock for {$batch['product_name']} (Batch {$batch['batch_number']}). Available: {$batch['quantity']}, Requested: {$qty}");
                }

                $price = (float)$batch['selling_price'];
                $itemSubtotal = round($price * $qty, 2);
                $subtotalAmount += $itemSubtotal;

                $validatedItems[] = [
                    'batch_id'     => $batchId,
                    'product_id'   => (int)$batch['product_id'],
                    'product_name' => $batch['product_name'],
                    'batch_number' => $batch['batch_number'],
                    'quantity'     => $qty,
                    'unit_price'   => $price,
                    'subtotal'     => $itemSubtotal,
                    'new_stock'    => $batch['quantity'] - $qty
                ];
            }

            $subtotalAmount = round($subtotalAmount, 2);

            // Server-side Senior / PWD VAT-exempt + 20% discount calculation
            if ($hasDiscount) {
                $vatExemptAmount = round($subtotalAmount / 1.12, 2);
                $lessVat         = round($subtotalAmount - $vatExemptAmount, 2);
                $discountAmount  = round($vatExemptAmount * 0.20, 2);
                $totalAmount     = round($vatExemptAmount - $discountAmount, 2);
            } else {
                $vatExemptAmount = 0.0;
                $lessVat         = 0.0;
                $discountAmount  = 0.0;
                $totalAmount     = $subtotalAmount;
            }

            if ($amountPaid <= 0) {
                throw new InvalidArgumentException("Enter cash received before completing sale.");
            }

            if ($amountPaid < $totalAmount) {
                $paidFormatted = number_format($amountPaid, 2);
                $totalFormatted = number_format($totalAmount, 2);
                throw new InvalidArgumentException("Not enough cash. Received ₱{$paidFormatted}, total is ₱{$totalFormatted}.");
            }

            $changeDue = round($amountPaid - $totalAmount, 2);

            // 2. Generate unique sequential invoice number
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

            // 3. Insert into sales
            $this->execute("
                INSERT INTO sales (
                    invoice_number, user_id, subtotal, discount_type, id_number,
                    vat_exempt_amount, discount_amount, total_amount, amount_paid,
                    change_due, payment_method, customer_name, created_at
                )
                VALUES (
                    :inv, :uid, :sub, :dtype, :idnum,
                    :vatex, :disc, :total, :paid,
                    :change, :method, :cust, NOW()
                )
            ", [
                ':inv'    => $invoiceNumber,
                ':uid'    => $userId,
                ':sub'    => $subtotalAmount,
                ':dtype'  => $discountType,
                ':idnum'  => null,
                ':vatex'  => $vatExemptAmount,
                ':disc'   => $discountAmount,
                ':total'  => $totalAmount,
                ':paid'   => $amountPaid,
                ':change' => $changeDue,
                ':method' => in_array($paymentMethod, ['cash', 'card', 'qr']) ? $paymentMethod : 'cash',
                ':cust'   => !empty($customerName) ? $customerName : 'Walk-in Customer'
            ]);

            $saleId = (int)$this->lastInsertId();

            // 4. Insert sale items and decrement batch inventory
            foreach ($validatedItems as $item) {
                $this->execute("
                    INSERT INTO sale_items (sale_id, batch_id, product_id, quantity, unit_price, subtotal)
                    VALUES (:sid, :bid, :pid, :qty, :price, :sub)
                ", [
                    ':sid'   => $saleId,
                    ':bid'   => $item['batch_id'],
                    ':pid'   => $item['product_id'],
                    ':qty'   => $item['quantity'],
                    ':price' => $item['unit_price'],
                    ':sub'   => $item['subtotal']
                ]);

                // Update batch quantity and status
                $status = ($item['new_stock'] <= 0) ? 'depleted' : 'active';
                $this->execute("
                    UPDATE batches 
                    SET quantity = :new_qty, status = :status 
                    WHERE id = :bid
                ", [
                    ':new_qty' => $item['new_stock'],
                    ':status'  => $status,
                    ':bid'     => $item['batch_id']
                ]);
            }

            $this->commit();

            return [
                'sale_id'           => $saleId,
                'invoice_number'    => $invoiceNumber,
                'subtotal'          => $subtotalAmount,
                'has_discount'      => $hasDiscount,
                'discount_type'     => $discountType,
                'vat_exempt_amount' => $vatExemptAmount,
                'less_vat'          => $lessVat,
                'discount_amount'   => $discountAmount,
                'total_amount'      => $totalAmount,
                'amount_paid'       => $amountPaid,
                'change_due'        => $changeDue,
                'payment_method'    => $paymentMethod,
                'customer_name'     => !empty($customerName) ? $customerName : 'Walk-in Customer',
                'date_time'         => date('Y-m-d H:i:s'),
                'items'             => $validatedItems
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
