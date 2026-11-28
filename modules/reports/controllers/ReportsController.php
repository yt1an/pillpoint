<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Audit.php';
require_once MODULES_PATH . '/reports/models/ReportsModel.php';

class ReportsController extends Controller
{
    private ReportsModel $model;

    public function __construct()
    {
        $this->model = new ReportsModel();
    }

    /**
     * Sales Reports page with Daily (30d) and Monthly (12m) analytics
     */
    public function index(): void
    {
        $period = (($_GET['period'] ?? 'daily') === 'monthly') ? 'monthly' : 'daily';

        $summary = $this->model->getReportSummary($period);
        $reportData = ($period === 'monthly')
            ? $this->model->getMonthlyReportData(12)
            : $this->model->getDailyReportData(30);

        $this->view('reports', 'index', [
            'pageTitle'   => 'Sales Reports',
            'activeNav'   => 'reports',
            'period'      => $period,
            'summary'     => $summary,
            'chartData'   => $reportData['chart'],
            'breakdown'   => $reportData['breakdown'],
            'loadChartJs' => true
        ]);
    }

    /**
     * Stream Daily or Monthly sales breakdown as a UTF-8 CSV download
     */
    public function export(): void
    {
        $period = (($_GET['period'] ?? 'daily') === 'monthly') ? 'monthly' : 'daily';
        $reportData = ($period === 'monthly')
            ? $this->model->getMonthlyReportData(12)
            : $this->model->getDailyReportData(30);

        $rows = $reportData['breakdown'] ?? [];
        $periodLabel = ($period === 'monthly') ? 'Monthly' : 'Daily';
        $filename = 'pillpoint-sales-report-' . $period . '-' . date('Y-m-d') . '.csv';

        Audit::log(
            'REPORT_EXPORTED',
            'sales',
            null,
            "Exported {$periodLabel} Sales Report CSV"
        );

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            exit;
        }

        // UTF-8 BOM for Microsoft Excel compatibility
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            ($period === 'monthly') ? 'Month' : 'Date',
            'Transactions',
            'Gross Sales (PHP)',
            'Senior/PWD Discounts (PHP)',
            'Net Revenue (PHP)'
        ]);

        $totalTransactions = 0;
        $totalGross = 0.0;
        $totalDiscounts = 0.0;
        $totalNet = 0.0;

        foreach ($rows as $row) {
            $txCount = (int)($row['transaction_count'] ?? 0);
            $gross = (float)($row['gross_subtotal'] ?? 0);
            $discounts = (float)($row['discount_total'] ?? 0);
            $net = (float)($row['net_revenue'] ?? 0);

            $totalTransactions += $txCount;
            $totalGross += $gross;
            $totalDiscounts += $discounts;
            $totalNet += $net;

            fputcsv($output, [
                (string)($row['period_label'] ?? $row['period_key'] ?? ''),
                $txCount,
                number_format($gross, 2, '.', ''),
                number_format($discounts, 2, '.', ''),
                number_format($net, 2, '.', '')
            ]);
        }

        fputcsv($output, [
            'Total',
            $totalTransactions,
            number_format($totalGross, 2, '.', ''),
            number_format($totalDiscounts, 2, '.', ''),
            number_format($totalNet, 2, '.', '')
        ]);

        fclose($output);
        exit;
    }
}
