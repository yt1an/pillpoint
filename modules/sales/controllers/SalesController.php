<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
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
}
