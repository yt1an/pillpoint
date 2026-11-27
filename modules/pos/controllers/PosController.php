<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Audit.php';
require_once MODULES_PATH . '/pos/models/PosModel.php';

class PosController extends Controller
{
    private PosModel $model;

    public function __construct()
    {
        $this->model = new PosModel();
    }

    /**
     * Point of Sale terminal screen
     */
    public function index(): void
    {
        $products = $this->model->searchAvailableProducts();

        $this->view('pos', 'index', [
            'pageTitle' => 'Point of Sale',
            'activeNav' => 'pos',
            'products'  => $products
        ]);
    }

    /**
     * AJAX product search for quick barcode/name lookup
     */
    public function search(): void
    {
        $kw = trim($_GET['q'] ?? '');
        $results = $this->model->searchAvailableProducts($kw);
        $this->json(['success' => true, 'data' => $results]);
    }

    /**
     * AJAX checkout submission
     */
    public function checkout(): void
    {
        $input = $this->getJsonInput();

        // Support standard POST or raw JSON body
        $cartItems     = $input['items'] ?? ($_POST['items'] ?? []);
        $rawAmountPaid = $input['amount_paid'] ?? ($_POST['amount_paid'] ?? null);
        $amountPaid    = is_numeric($rawAmountPaid) ? (float)$rawAmountPaid : 0.0;
        $paymentMethod = (string)($input['payment_method'] ?? ($_POST['payment_method'] ?? 'cash'));
        $customerName  = trim((string)($input['customer_name'] ?? ($_POST['customer_name'] ?? 'Walk-in Customer')));
        $rawDiscount   = $input['has_discount'] ?? ($_POST['has_discount'] ?? false);
        $hasDiscount   = filter_var($rawDiscount, FILTER_VALIDATE_BOOLEAN)
            || (($input['discount_type'] ?? ($_POST['discount_type'] ?? '')) === 'senior_pwd');
        $currentUser   = Auth::user();
        $userId        = Auth::id();
        $staffLabel    = $currentUser ? ($currentUser['full_name'] . ' (' . $currentUser['username'] . ')') : 'Staff';

        if (empty($cartItems)) {
            $this->json(['success' => false, 'message' => 'Cart cannot be empty.'], 400);
        }

        if ($rawAmountPaid === null || $rawAmountPaid === '' || $amountPaid <= 0) {
            $this->json(['success' => false, 'message' => 'Enter cash received before completing sale.'], 400);
        }

        try {
            $receipt = $this->model->processCheckout(
                $cartItems,
                $amountPaid,
                $paymentMethod,
                $customerName,
                $userId,
                $hasDiscount
            );

            // Audit logging
            $totalFmt = number_format((float)$receipt['total_amount'], 2);
            $discountText = $hasDiscount ? ' (Senior/PWD Discount Applied)' : '';

            Audit::log(
                'SALE_COMPLETED',
                'sales',
                $receipt['sale_id'],
                "Completed Sale #{$receipt['sale_id']}{$discountText} - Total: ₱{$totalFmt} (Cashier: {$staffLabel}, Invoice: {$receipt['invoice_number']})"
            );

            $this->json([
                'success' => true,
                'message' => 'Sale completed successfully.',
                'receipt' => $receipt
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
