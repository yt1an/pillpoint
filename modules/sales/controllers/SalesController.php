<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Auth.php';
require_once CORE_PATH . '/Audit.php';
require_once MODULES_PATH . '/sales/models/SalesModel.php';

class SalesController extends Controller
{
    private SalesModel $model;

    public function __construct()
    {
        $this->model = new SalesModel();
    }

    /**
     * Sales History listing with date and discount filters
     */
    public function index(): void
    {
        $filters = [
            'search'        => trim((string)($_GET['search'] ?? '')),
            'start_date'    => trim((string)($_GET['start_date'] ?? '')),
            'end_date'      => trim((string)($_GET['end_date'] ?? '')),
            'discount_type' => (string)($_GET['discount_type'] ?? 'all')
        ];

        $sales = $this->model->getSalesHistory($filters);

        $this->view('sales', 'index', [
            'pageTitle' => 'Sales History',
            'activeNav' => 'sales',
            'sales'     => $sales,
            'filters'   => $filters
        ]);
    }

    /**
     * Fetch itemized receipt details as JSON for the receipt modal
     */
    public function receipt(): void
    {
        $saleId = (int)($_GET['id'] ?? 0);
        if ($saleId <= 0) {
            $this->json(['success' => false, 'message' => 'Invalid sale ID.'], 400);
            return;
        }

        $receipt = $this->model->getSaleReceipt($saleId);
        if (!$receipt) {
            $this->json(['success' => false, 'message' => 'Sale record not found.'], 404);
            return;
        }

        $this->json([
            'success' => true,
            'receipt' => $receipt
        ]);
    }

    /**
     * Load original sale items + in-stock replacement catalog for Return / Exchange modal
     */
    public function exchangeData(): void
    {
        $saleId = (int)($_GET['id'] ?? 0);
        if ($saleId <= 0) {
            $this->json(['success' => false, 'message' => 'Invalid sale ID.'], 400);
            return;
        }

        $sale = $this->model->getSaleReceipt($saleId);
        if (!$sale) {
            $this->json(['success' => false, 'message' => 'Sale record not found.'], 404);
            return;
        }

        $catalog = $this->model->getInStockReplacementBatches();

        $this->json([
            'success' => true,
            'sale'    => $sale,
            'catalog' => $catalog
        ]);
    }

    /**
     * Process an item return and/or exchange
     */
    public function processExchange(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'message' => 'POST request required.'], 405);
            return;
        }

        $input = $this->getJsonInput();
        $saleId = (int)($input['sale_id'] ?? 0);
        $returnedItems = is_array($input['returned_items'] ?? null) ? $input['returned_items'] : [];
        $replacementItems = is_array($input['replacement_items'] ?? null) ? $input['replacement_items'] : [];
        $amountPaid = is_numeric($input['amount_paid'] ?? null) ? (float)$input['amount_paid'] : 0.0;
        $paymentMethod = (string)($input['payment_method'] ?? 'cash');
        $notes = trim((string)($input['notes'] ?? ''));

        try {
            $result = $this->model->processExchange(
                $saleId,
                $returnedItems,
                $replacementItems,
                $amountPaid,
                $paymentMethod,
                Auth::id(),
                $notes
            );

            $retFmt = number_format((float)$result['returned_total'], 2);
            $repFmt = number_format((float)$result['replacement_total'], 2);
            $diffFmt = number_format((float)$result['net_difference'], 2);
            $details = "Return/Exchange for {$result['invoice_number']}: Returned ₱{$retFmt} ({$result['restocked_count']} restocked, {$result['damaged_count']} damaged), Replacement ₱{$repFmt}, Net Difference ₱{$diffFmt}";

            Audit::log('SALE_EXCHANGE', 'sale_exchanges', (int)$result['exchange_id'], $details);

            $this->json([
                'success'  => true,
                'message'  => 'Return / exchange completed successfully.',
                'exchange' => $result
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
