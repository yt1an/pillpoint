<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Audit.php';
require_once CORE_PATH . '/Mailer.php';
require_once MODULES_PATH . '/inventory/models/InventoryModel.php';

class InventoryController extends Controller
{
    private InventoryModel $model;

    public function __construct()
    {
        $this->model = new InventoryModel();
    }

    /**
     * Inventory list and batch management
     */
    public function index(): void
    {
        $filter = $_GET['filter'] ?? 'all';
        $search = trim($_GET['search'] ?? '');

        $batches = $this->model->getBatches($filter, $search);
        $products = $this->model->getProducts();

        $mailFlash = $_SESSION['inventory_mail_flash'] ?? null;
        unset($_SESSION['inventory_mail_flash']);

        $this->view('inventory', 'index', [
            'pageTitle' => 'Inventory',
            'activeNav' => 'inventory',
            'batches'   => $batches,
            'products'  => $products,
            'filter'    => $filter,
            'search'    => $search,
            'mailFlash' => $mailFlash
        ]);
    }

    /**
     * Dedicated AI Expiration Risk Analysis view
     */
    public function risk(): void
    {
        $riskData = $this->model->getBatchExpirationRiskData(30);

        // Calculate aggregate risk numbers
        $criticalCount = 0;
        $highCount = 0;
        $totalCapitalAtRisk = 0.0;
        $totalUnitsAtRisk = 0;

        foreach ($riskData as $r) {
            if ($r['risk_level'] === 'CRITICAL' || $r['risk_level'] === 'EXPIRED') {
                $criticalCount++;
            } elseif ($r['risk_level'] === 'HIGH') {
                $highCount++;
            }
            $totalCapitalAtRisk += $r['capital_at_risk'];
            $totalUnitsAtRisk += $r['projected_expired_units'];
        }

        $this->view('inventory', 'risk', [
            'pageTitle'          => 'Expiry Check',
            'activeNav'          => 'risk',
            'riskData'           => $riskData,
            'criticalCount'      => $criticalCount,
            'highCount'          => $highCount,
            'totalCapitalAtRisk' => $totalCapitalAtRisk,
            'totalUnitsAtRisk'   => $totalUnitsAtRisk,
            'hasGeminiKey'       => !empty(GEMINI_API_KEY)
        ]);
    }

    /**
     * Add new batch
     */
    public function addBatch(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=inventory');
            return;
        }

        $productId       = (int)($_POST['product_id'] ?? 0);
        $batchNumber     = trim($_POST['batch_number'] ?? '');
        $quantity        = (int)($_POST['quantity'] ?? 0);
        $costPrice       = (float)($_POST['cost_price'] ?? 0.0);
        $sellingPrice    = (float)($_POST['selling_price'] ?? 0.0);
        $manufactureDate = $_POST['manufacture_date'] ?? date('Y-m-d');
        $expiryDate      = $_POST['expiry_date'] ?? date('Y-m-d', strtotime('+1 year'));

        if ($productId <= 0 || empty($batchNumber) || $quantity <= 0) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'message' => 'Please provide valid batch details and quantity.'], 400);
            }
            $this->redirect(BASE_URL . '/index.php?r=inventory&error=invalid_data');
            return;
        }

        $batchId = $this->model->createBatch([
            'product_id'       => $productId,
            'batch_number'     => $batchNumber,
            'quantity'         => $quantity,
            'cost_price'       => $costPrice,
            'selling_price'    => $sellingPrice,
            'manufacture_date' => $manufactureDate,
            'expiry_date'      => $expiryDate
        ]);

        Audit::log('BATCH_CREATED', 'batches', $batchId, "Batch {$batchNumber} created with qty {$quantity}, expires {$expiryDate}");

        if ($this->isAjax()) {
            $this->json(['success' => true, 'batch_id' => $batchId, 'message' => 'Batch added successfully.']);
        }

        $this->redirect(BASE_URL . '/index.php?r=inventory&success=batch_added');
    }

    /**
     * Add new medicine product
     */
    public function addProduct(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=inventory');
            return;
        }

        $sku          = trim($_POST['sku'] ?? '');
        $name         = trim($_POST['name'] ?? '');
        $genericName  = trim($_POST['generic_name'] ?? '');
        $category     = trim($_POST['category'] ?? 'General');
        $dosageForm   = trim($_POST['dosage_form'] ?? 'Tablet');
        $unitPrice    = (float)($_POST['unit_price'] ?? 0.0);
        $reorderLevel = (int)($_POST['reorder_level'] ?? 15);

        if (empty($sku) || empty($name)) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'message' => 'SKU and Medicine Name are required.'], 400);
            }
            $this->redirect(BASE_URL . '/index.php?r=inventory&error=invalid_product');
            return;
        }

        $productId = $this->model->createProduct([
            'sku'           => $sku,
            'name'          => $name,
            'generic_name'  => $genericName,
            'category'      => $category,
            'dosage_form'   => $dosageForm,
            'unit_price'    => $unitPrice,
            'reorder_level' => $reorderLevel
        ]);

        Audit::log('PRODUCT_CREATED', 'products', $productId, "Product {$name} ({$sku}) created.");

        if ($this->isAjax()) {
            $this->json(['success' => true, 'product_id' => $productId, 'message' => 'Product registered successfully.']);
        }

        $this->redirect(BASE_URL . '/index.php?r=inventory&success=product_added');
    }

    /**
     * Adjust stock for a batch
     */
    public function adjustStock(): void
    {
        $batchId = (int)($_POST['batch_id'] ?? 0);
        $newQty  = (int)($_POST['new_quantity'] ?? 0);
        $reason  = trim($_POST['reason'] ?? 'Manual stock adjustment');

        if ($batchId <= 0 || $newQty < 0) {
            $this->json(['success' => false, 'message' => 'Invalid batch ID or quantity.'], 400);
        }

        $success = $this->model->adjustStock($batchId, $newQty, $reason);
        if ($success) {
            Audit::log('STOCK_ADJUSTED', 'batches', $batchId, "Adjusted stock to {$newQty}. Reason: {$reason}");
            $this->json(['success' => true, 'message' => 'Stock updated successfully.']);
        } else {
            $this->json(['success' => false, 'message' => 'Failed to adjust stock.'], 500);
        }
    }

    /**
     * AI Expiration Risk Engine API:
     * Correlates sales velocity against expiry dates, prepares batch payload,
     * and queries Gemini REST endpoint (with local deterministic fallback).
     */
    public function analyzeRiskWithAi(): void
    {
        $riskData = $this->model->getBatchExpirationRiskData(30);

        // Filter batches that have risk (Critical, High, Moderate, Expired)
        $flaggedBatches = array_filter($riskData, fn($item) => in_array($item['risk_level'], ['CRITICAL', 'HIGH', 'MODERATE', 'EXPIRED']));

        if (empty($flaggedBatches)) {
            $flaggedBatches = $riskData; // Analyze all if none high
        }

        // Prepare compact metrics summary for AI
        $payloadSummary = [];
        foreach ($flaggedBatches as $b) {
            $payloadSummary[] = [
                'batch_id'         => (int)$b['batch_id'],
                'batch_number'     => $b['batch_number'],
                'medicine'         => $b['product_name'],
                'current_stock'    => (int)$b['current_stock'],
                'days_to_expiry'   => (int)$b['days_to_expiry'],
                'units_sold_30d'   => (int)$b['units_sold_30d'],
                'daily_sales_speed'=> (float)$b['daily_velocity'],
            ];
        }

        $apiKey = GEMINI_API_KEY;
        $aiSource = 'Standard Check';
        $aiExecutiveSummary = '';
        $aiBatchRecommendations = [];

        // If Gemini API Key is available, call Gemini API REST endpoint
        if (!empty($apiKey)) {
            $promptText = "You are a pharmacy inventory assistant. "
                . "Classify each medicine batch as 'Low', 'Medium', or 'High' expiry risk based on remaining stock, days until expiry, and recent 30-day POS sales speed:\n\n"
                . json_encode($payloadSummary, JSON_PRETTY_PRINT) . "\n\n"
                . "Return ONLY valid JSON with two keys:\n"
                . "1. 'executive_summary': A plain 1-2 sentence summary of batches at risk.\n"
                . "2. 'batch_actions': An array of objects, each with: 'batch_id' (integer), 'risk_level' ('Low', 'Medium', or 'High'), and 'recommended_action' (a short 1-sentence plain recommendation).";

            $geminiResponse = $this->callGeminiApi($promptText, $apiKey);

            if ($geminiResponse && isset($geminiResponse['candidates'][0]['content']['parts'][0]['text'])) {
                $rawText = $geminiResponse['candidates'][0]['content']['parts'][0]['text'];
                // Clean potential markdown code blocks
                $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText));
                $parsed = json_decode($cleanJson, true);

                if (is_array($parsed) && isset($parsed['batch_actions']) && is_array($parsed['batch_actions'])) {
                    $aiSource = 'Gemini AI';
                    $aiExecutiveSummary = trim((string)($parsed['executive_summary'] ?? ''));
                    foreach ($parsed['batch_actions'] as $act) {
                        if (isset($act['batch_id'])) {
                            $rawTier = ucfirst(strtolower(trim((string)($act['risk_level'] ?? ($act['urgency'] ?? 'High')))));
                            if (!in_array($rawTier, ['Low', 'Medium', 'High'], true)) {
                                $rawTier = ($rawTier === 'Critical') ? 'High' : 'Medium';
                            }
                            $aiBatchRecommendations[(int)$act['batch_id']] = [
                                'risk_tier' => $rawTier,
                                'action'    => trim((string)($act['recommended_action'] ?? ''))
                            ];
                        }
                    }
                }
            }
        }

        // Merge AI recommendations into batch data (falling back cleanly to local calculation)
        foreach ($riskData as &$item) {
            $bid = (int)$item['batch_id'];
            if (isset($aiBatchRecommendations[$bid])) {
                $tier = $aiBatchRecommendations[$bid]['risk_tier'];
                $item['risk_tier'] = $tier;
                $item['risk_tag'] = match ($tier) {
                    'High'   => 'danger',
                    'Medium' => 'warning',
                    default  => 'success',
                };
                $item['ai_recommendation'] = $aiBatchRecommendations[$bid]['action'] ?: $item['recommendation'];
                $item['ai_urgency'] = $tier;
            } else {
                $item['ai_recommendation'] = $item['recommendation'];
                $item['ai_urgency'] = $item['risk_tier'];
            }
        }
        unset($item);

        if (empty($aiExecutiveSummary)) {
            $highRiskCount = count(array_filter($riskData, fn($b) => ($b['risk_tier'] ?? '') === 'High'));
            $atRiskVal = array_sum(array_column($riskData, 'capital_at_risk'));
            $aiExecutiveSummary = "Expiry check found {$highRiskCount} high-risk batch(es) that may not sell before expiring, worth ₱" . number_format((float)$atRiskVal, 2) . ". Sell earliest expiry stock first or offer a discount.";
        }

        // Include all High Risk, Medium Risk, or expiring-within-60-days batches;
        // bypass last_notified_at cooldown so every manual click sends a fresh email.
        $flaggedForEmail = array_values(array_filter(
            $riskData,
            fn($b) => in_array($b['risk_tier'] ?? '', ['High', 'Medium'], true)
                || ((int)($b['days_to_expiry'] ?? 999) <= 60)
        ));

        $mailStatus = 'disabled';
        $mailMessage = 'Expiry check complete, but email was not sent: MAIL_ENABLED is false or no recipient email is configured in Account Settings / .env.';

        if (MAIL_ENABLED) {
            $recipients = $this->model->getExpiryAlertRecipients();
            if (empty($recipients) && trim(OWNER_EMAIL) !== '' && filter_var(trim(OWNER_EMAIL), FILTER_VALIDATE_EMAIL)) {
                $recipients = [trim(OWNER_EMAIL)];
            }

            if (empty($recipients)) {
                $mailStatus = 'disabled';
                $mailMessage = 'Expiry check complete, but email was not sent: MAIL_ENABLED is false or no recipient email is configured in Account Settings / .env.';
            } else {
                $sentTo = [];
                $errors = [];
                foreach ($recipients as $recipientEmail) {
                    $mailResult = Mailer::sendHighRiskAlert($recipientEmail, $flaggedForEmail);
                    if ($mailResult['success']) {
                        $sentTo[] = $recipientEmail;
                    } else {
                        $errors[] = $recipientEmail . ' (' . $mailResult['message'] . ')';
                    }
                }

                if (!empty($sentTo)) {
                    if (!empty($flaggedForEmail)) {
                        $notifiedIds = array_column($flaggedForEmail, 'batch_id');
                        $this->model->markBatchesAsNotified($notifiedIds);
                        $nowStamp = date('Y-m-d H:i:s');
                        foreach ($riskData as &$item) {
                            if (in_array((int)$item['batch_id'], array_map('intval', $notifiedIds), true)) {
                                $item['last_notified_at'] = $nowStamp;
                            }
                        }
                        unset($item);
                    }

                    $mailStatus = 'sent';
                    $mailMessage = 'Expiry check complete. Notification email sent to ' . implode(', ', $sentTo) . '.';
                    if (!empty($errors)) {
                        $mailMessage .= ' Failed for: ' . implode('; ', $errors);
                    }
                } else {
                    $mailStatus = 'error';
                    $mailMessage = 'Expiry check complete, but email delivery failed: ' . implode('; ', $errors);
                }
            }
        }

        $_SESSION['inventory_mail_flash'] = [
            'status'  => $mailStatus,
            'message' => $mailMessage
        ];

        Audit::log(
            'EXPIRY_CHECK_RUN',
            'batches',
            null,
            "{$mailMessage} Source: {$aiSource} (" . count($riskData) . " batches checked, " . count($flaggedForEmail) . " flagged)."
        );

        $this->json([
            'success'           => true,
            'source'            => $aiSource,
            'executive_summary' => $aiExecutiveSummary,
            'mail_status'       => $mailStatus,
            'mail_message'      => $mailMessage,
            'notified_count'    => $mailStatus === 'sent' ? count($flaggedForEmail) : 0,
            'data'              => $riskData
        ]);
    }

    /**
     * Manual Low-Stock Reorder Check & Owner Email Alert:
     * Aggregates non-expired stock per medicine, cross-checks with High-Risk expiring batches,
     * and always sends an email on manual click (or All Clear summary if all stock is healthy).
     */
    public function checkLowStock(): void
    {
        $lowStockItems = $this->model->getLowStockMedicines(20);
        $riskData = $this->model->getBatchExpirationRiskData(30);

        // Map any High-Risk expiring batches per product_id for smart reorder guidance
        $highRiskByProduct = [];
        foreach ($riskData as $batch) {
            if (($batch['risk_tier'] ?? '') === 'High') {
                $pid = (int)$batch['product_id'];
                if (!isset($highRiskByProduct[$pid])) {
                    $highRiskByProduct[$pid] = $batch;
                }
            }
        }

        foreach ($lowStockItems as &$item) {
            $pid = (int)$item['product_id'];
            $item['stock_status'] = ((int)$item['total_stock'] <= 0) ? 'Out of Stock' : 'Low Stock';
            if (isset($highRiskByProduct[$pid])) {
                $b = $highRiskByProduct[$pid];
                $item['has_high_risk_expiry'] = true;
                $item['expiry_guidance'] = "Clear expiring stock first (Batch {$b['batch_number']} expires {$b['expiry_date']}).";
            } else {
                $item['has_high_risk_expiry'] = false;
                $item['expiry_guidance'] = 'Reorder normally.';
            }
        }
        unset($item);

        $lowCount = count($lowStockItems);
        $mailStatus = 'disabled';
        $mailMessage = 'Low-stock check complete, but email was not sent: MAIL_ENABLED is false or no recipient email is configured in Account Settings / .env.';

        if (MAIL_ENABLED) {
            $recipients = $this->model->getExpiryAlertRecipients();
            if (empty($recipients) && trim(OWNER_EMAIL) !== '' && filter_var(trim(OWNER_EMAIL), FILTER_VALIDATE_EMAIL)) {
                $recipients = [trim(OWNER_EMAIL)];
            }

            if (empty($recipients)) {
                $mailStatus = 'disabled';
                $mailMessage = 'Low-stock check complete, but email was not sent: MAIL_ENABLED is false or no recipient email is configured in Account Settings / .env.';
            } else {
                $sentTo = [];
                $errors = [];
                foreach ($recipients as $recipientEmail) {
                    $mailResult = Mailer::sendLowStockAlert($recipientEmail, $lowStockItems);
                    if ($mailResult['success']) {
                        $sentTo[] = $recipientEmail;
                    } else {
                        $errors[] = $recipientEmail . ' (' . $mailResult['message'] . ')';
                    }
                }

                if (!empty($sentTo)) {
                    $mailStatus = 'sent';
                    $mailMessage = 'Low-stock check complete. Reorder alert email sent to ' . implode(', ', $sentTo) . " ({$lowCount} low-stock item(s)).";
                    if (!empty($errors)) {
                        $mailMessage .= ' Failed for: ' . implode('; ', $errors);
                    }
                } else {
                    $mailStatus = 'error';
                    $mailMessage = 'Low-stock check complete, but email delivery failed: ' . implode('; ', $errors);
                }
            }
        }

        $_SESSION['inventory_mail_flash'] = [
            'status'  => $mailStatus,
            'message' => $mailMessage
        ];

        Audit::log(
            'LOW_STOCK_CHECK_RUN',
            'products',
            null,
            $mailMessage
        );

        $this->json([
            'success'         => true,
            'mail_status'     => $mailStatus,
            'mail_message'    => $mailMessage,
            'low_stock_count' => $lowCount,
            'data'            => $lowStockItems
        ]);
    }

    /**
     * Lightweight cURL / REST caller to Gemini API
     */
    private function callGeminiApi(string $prompt, string $apiKey): ?array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}";

        $postData = [
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature'     => 0.2,
                'responseMimeType'=> 'application/json'
            ]
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($postData),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false // For local XAMPP compatibility
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || !$response) {
            error_log("Gemini API Request Error: " . $error);
            return null;
        }

        return json_decode($response, true);
    }
}
