<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once MODULES_PATH . '/dashboard/models/DashboardModel.php';

class DashboardController extends Controller
{
    private DashboardModel $model;

    public function __construct()
    {
        $this->model = new DashboardModel();
    }

    public function index(): void
    {
        $stats = $this->model->getSummaryStats();
        $salesTrend = $this->model->getSalesTrend(7);
        $topProducts = $this->model->getTopMovingProducts(5);
        $criticalBatches = $this->model->getCriticalBatches(5);
        $auditLogs = $this->model->getRecentAuditLogs(10);

        $this->view('dashboard', 'index', [
            'pageTitle'       => 'Dashboard',
            'activeNav'       => 'dashboard',
            'stats'           => $stats,
            'salesTrend'      => $salesTrend,
            'topProducts'     => $topProducts,
            'criticalBatches' => $criticalBatches,
            'auditLogs'       => $auditLogs
        ]);
    }

    /**
     * API endpoint for dynamic dashboard refresh
     */
    public function apiStats(): void
    {
        $stats = $this->model->getSummaryStats();
        $this->json(['success' => true, 'data' => $stats]);
    }
}
