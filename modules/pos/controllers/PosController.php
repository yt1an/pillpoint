<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Audit.php';
require_once CORE_PATH . '/GeminiClient.php';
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
        $products = $this->model->getPosCatalog();

        $this->view('pos', 'index', [
            'pageTitle' => 'Point of Sale',
            'activeNav' => 'pos',
            'products'  => $products
        ]);
    }

    /**
     * AI / Local Generic & Therapeutic Alternative Finder for out-of-stock or near-expiry items
     */
    public function findAlternative(): void
    {
        $input = $this->getJsonInput();
        $queryName = trim((string)($input['query'] ?? ($_POST['query'] ?? '')));
        $excludeProductId = (int)($input['product_id'] ?? ($_POST['product_id'] ?? 0));
        $targetCategory = trim((string)($input['category'] ?? ($_POST['category'] ?? '')));
        $targetGeneric = trim((string)($input['generic_name'] ?? ($_POST['generic_name'] ?? '')));

        if ($queryName === '') {
            $this->json(['success' => false, 'message' => 'Please enter or select a medicine name.'], 400);
            return;
        }

        $allInStock = $this->model->searchAvailableProducts();
        $candidates = array_values(array_filter(
            $allInStock,
            fn($item) => (int)$item['product_id'] !== $excludeProductId
        ));

        if (empty($candidates)) {
            $this->json([
                'success'      => true,
                'source'       => 'Catalog Match',
                'query'        => $queryName,
                'alternatives' => []
            ]);
            return;
        }

        $alternatives = [];
        $source = 'Catalog Match';

        if (!empty(GEMINI_API_KEY)) {
            $catalogForPrompt = [];
            foreach ($candidates as $c) {
                $catalogForPrompt[] = [
                    'batch_id'       => (int)$c['batch_id'],
                    'product_name'   => $c['product_name'],
                    'generic_name'   => $c['generic_name'],
                    'category'       => $c['category'],
                    'dosage_form'    => $c['dosage_form'],
                    'selling_price'  => (float)$c['selling_price'],
                    'available_qty'  => (int)$c['available_qty'],
                    'days_to_expiry' => (int)$c['days_to_expiry'],
                ];
            }

            $prompt = "You are a clinical pharmacy assistant helping a pharmacist find in-stock alternatives.\n"
                . "Requested medicine: \"{$queryName}\""
                . ($targetGeneric !== '' ? " (Generic: {$targetGeneric})" : '')
                . ($targetCategory !== '' ? " (Category: {$targetCategory})" : '')
                . "\n\nCurrent in-stock catalog:\n"
                . json_encode($catalogForPrompt, JSON_PRETTY_PRINT)
                . "\n\nSelect 1 to 3 best alternatives from the in-stock catalog above using this two-tier ranking:\n"
                . "1. Rank exact generic_name matches FIRST with match_type = 'generic_equivalent' and badge_label = 'Generic Equivalent'.\n"
                . "2. Rank different active ingredients in the same therapeutic category SECOND with match_type = 'therapeutic_alternative' and badge_label = 'Therapeutic Alternative - MD Approval Required'. "
                . "For therapeutic alternatives, clearly note drug class differences (e.g., Penicillin vs. Macrolide) and required allergy/prescriber checks.\n"
                . "Return ONLY valid JSON with key 'alternatives' as an array of objects: "
                . "{\"batch_id\": integer, \"match_type\": \"generic_equivalent\"|\"therapeutic_alternative\", \"badge_label\": string, \"clinical_note\": string}.";

            $geminiRes = GeminiClient::generateJson($prompt, 'gemini-3.5-flash-lite');
            if (is_array($geminiRes) && isset($geminiRes['alternatives']) && is_array($geminiRes['alternatives'])) {
                $byBatchId = [];
                foreach ($candidates as $c) {
                    $byBatchId[(int)$c['batch_id']] = $c;
                }

                $seenProductIds = [];
                foreach ($geminiRes['alternatives'] as $alt) {
                    $bid = (int)($alt['batch_id'] ?? 0);
                    if ($bid > 0 && isset($byBatchId[$bid])) {
                        $matched = $byBatchId[$bid];
                        $pid = (int)$matched['product_id'];
                        if (isset($seenProductIds[$pid])) {
                            continue;
                        }
                        $seenProductIds[$pid] = true;

                        $rawType = strtolower(trim((string)($alt['match_type'] ?? '')));
                        $isGenericEq = ($rawType === 'generic_equivalent')
                            || ($targetGeneric !== '' && strtolower(trim((string)($matched['generic_name'] ?? ''))) === strtolower($targetGeneric));

                        $matched['match_type'] = $isGenericEq ? 'generic_equivalent' : 'therapeutic_alternative';
                        $matched['badge_label'] = $isGenericEq
                            ? 'Generic Equivalent'
                            : 'Therapeutic Alternative - MD Approval Required';
                        $matched['clinical_note'] = trim((string)($alt['clinical_note'] ?? ''))
                            ?: ($isGenericEq
                                ? 'Same active ingredient. May be substituted directly.'
                                : 'Different active ingredient. Verify drug class differences, allergies, and prescriber approval.');

                        $alternatives[] = $matched;
                        if (count($alternatives) >= 3) {
                            break;
                        }
                    }
                }

                usort($alternatives, function (array $a, array $b): int {
                    $rankA = ($a['match_type'] === 'generic_equivalent') ? 0 : 1;
                    $rankB = ($b['match_type'] === 'generic_equivalent') ? 0 : 1;
                    return $rankA <=> $rankB;
                });

                if (!empty($alternatives)) {
                    $source = 'Gemini AI';
                }
            }
        }

        if (empty($alternatives)) {
            $alternatives = $this->model->findLocalAlternatives($queryName, $candidates, $targetCategory, $targetGeneric);
        }

        $formatted = array_map(static function (array $item): array {
            $matchType = ($item['match_type'] ?? '') === 'generic_equivalent'
                ? 'generic_equivalent'
                : 'therapeutic_alternative';
            $badgeLabel = $item['badge_label'] ?? ($matchType === 'generic_equivalent'
                ? 'Generic Equivalent'
                : 'Therapeutic Alternative - MD Approval Required');

            return [
                'batch_id'      => (int)$item['batch_id'],
                'product_id'    => (int)$item['product_id'],
                'product_name'  => $item['product_name'],
                'generic_name'  => $item['generic_name'] ?? '',
                'category'      => $item['category'] ?? '',
                'dosage_form'   => $item['dosage_form'] ?? '',
                'batch_number'  => $item['batch_number'],
                'selling_price' => (float)$item['selling_price'],
                'available_qty' => (int)$item['available_qty'],
                'expiry_date'   => $item['expiry_date'],
                'match_type'    => $matchType,
                'badge_label'   => $badgeLabel,
                'clinical_note' => $item['clinical_note'] ?? 'In-stock alternative.'
            ];
        }, $alternatives);

        $this->json([
            'success'      => true,
            'source'       => $source,
            'query'        => $queryName,
            'alternatives' => $formatted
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
