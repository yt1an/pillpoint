# PillPoint System Documentation

**PillPoint** (*AI-Powered Pharmacy Batch Management and Expiration Risk Analysis System*) is a web-based pharmacy inventory, point-of-sale (POS), and expiration risk management system built with Vanilla PHP 8+, MySQL (PDO), HTML5, CSS3, and Vanilla JavaScript.

---

## 1. System Overview & Architecture

### 1.1 Tech Stack
- **Backend:** Vanilla PHP 8.2+ (`declare(strict_types=1);`), PDO with native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`), no external PHP frameworks or Composer dependencies.
- **Database:** MySQL / MariaDB (`utf8mb4` / `utf8mb4_unicode_ci`), transactional InnoDB tables.
- **Frontend:** HTML5, external CSS3 (`public/css/style.css` — zero inline `style` attributes), Vanilla ES6 JavaScript (`public/js/app.js`).
- **Charting:** Chart.js (`https://cdn.jsdelivr.net/npm/chart.js@latest/dist/chart.umd.min.js`) loaded conditionally on the Sales Reports page.
- **External Integrations (Optional):**
  - Google Gemini REST API (`gemini-2.5-flash` for batch expiration risk analysis; `gemini-3.5-flash-lite` for POS clinical alternatives and daily sales insights) via PHP cURL.
  - Gmail SMTP (`STARTTLS` on port `587` or `SSL` on port `465`) via custom socket client (`core/Mailer.php`).

### 1.2 Custom HMVC Directory Structure
PillPoint uses a `Root -> Module -> MVC` HMVC architecture:

```
pillpointmanagementsystem/
├── config/
│   ├── config.php          # Path constants, env loading, BASE_URL reverse-proxy detection
│   ├── database.php        # Singleton PDO connection with port fallback & DB_SSL_CA support
│   └── schema.sql          # Full relational schema and seed data
├── core/
│   ├── Audit.php           # Audit trail logger (writes to audit_logs)
│   ├── Auth.php            # Session-based authentication and session state helpers
│   ├── Controller.php      # Base controller (view rendering, JSON response, redirects)
│   ├── env.php             # Zero-dependency .env parser (does not overwrite process env)
│   ├── GeminiClient.php    # Shared Gemini REST client (structured JSON output)
│   ├── Mailer.php          # Socket-based SMTP client for High-Risk expiry alerts
│   ├── Model.php           # Base PDO model (fetchAll, fetchOne, execute, transactions)
│   └── Router.php          # Front-controller dispatcher and auth guard
├── modules/
│   ├── auth/               # Login and logout
│   ├── dashboard/          # Operational overview, critical batches, activity log
│   ├── inventory/          # Medicine/batch management and expiration risk analysis
│   ├── pos/                # Point of Sale terminal, FEFO catalog, clinical alternative finder
│   ├── reports/            # Daily/Monthly sales reports, Chart.js, AI insights, CSV export
│   ├── sales/              # Sales history, printable receipts, return & exchange workflow
│   └── settings/           # User profile, role, password, avatar upload, alert opt-in
├── public/
│   ├── index.php           # Web entry point
│   ├── layout.php          # Master shell (fixed left sidebar, content area, footer)
│   ├── 404.php             # Not-found error page
│   ├── .htaccess           # Apache mod_rewrite rules routing to index.php
│   ├── css/style.css       # Single external stylesheet (including @media print rules)
│   ├── js/app.js           # Client-side POS, modals, receipt, chart, exchange logic
│   ├── images/logo.png     # Brand logo slot
│   └── uploads/avatars/    # Uploaded user profile pictures
├── Dockerfile              # PHP 8.2-Apache container (DocumentRoot = /var/www/html/public)
├── .dockerignore           # Excludes .env, .git, logs, scratch files from image
└── .htaccess               # Local root redirect to /public and .env access block
```

### 1.3 Front-Controller Routing Flow
1. All HTTP requests enter `public/index.php`, which loads `config/config.php`, `config/database.php`, `core/Auth.php`, and `core/Router.php`, calls `Auth::init()`, and invokes `Router::dispatch()`.
2. `Router::dispatch()` resolves the route from `?r=module/action` (or `REQUEST_URI` path segments):
   - Segment 1 maps to `modules/{module}/controllers/{Module}Controller.php` (default: `dashboard`).
   - Segment 2 maps from `snake_case` or `kebab-case` to `camelCase` method names (default: `index`).
3. **Authentication Guard:** Any request where `$module !== 'auth'` requires `Auth::check()`. Unauthenticated browser requests redirect to `?r=auth/login`; unauthenticated AJAX/JSON requests receive HTTP `401` JSON.
4. `BASE_URL` in `config/config.php` (`get_base_url()`) inspects `$_SERVER['HTTPS']`, `$_SERVER['HTTP_X_FORWARDED_PROTO']`, `$_SERVER['HTTP_X_FORWARDED_SSL']`, and `$_SERVER['SERVER_PORT']` so asset URLs and form actions remain `https://` behind reverse proxies (such as Render).

### 1.4 Deployment Setup
- **Containerization (`Dockerfile`):** Uses `php:8.2-apache`, installs `pdo` and `pdo_mysql`, enables `mod_rewrite`, sets `APACHE_DOCUMENT_ROOT` to `/var/www/html/public`, enables `AllowOverride All`, and sets `www-data` ownership.
- **Environment Configuration (`core/env.php`):** Loads `.env` locally without overwriting pre-existing process environment variables, allowing Render Dashboard environment variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL_CA`, `GEMINI_API_KEY`, `MAIL_ENABLED`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `OWNER_EMAIL`) to work natively with no `.env` file baked into the Docker image (`.dockerignore` excludes `.env`).
- **Cloud MySQL SSL/TLS (`config/database.php`):** When `DB_SSL_CA` points to an existing CA file (e.g. `/etc/ssl/certs/ca-certificates.crt` for TiDB Cloud Serverless), PDO sets `PDO::MYSQL_ATTR_SSL_CA` and `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT = true`. Local XAMPP connections default to port `3307` with automatic fallback to `3306`.

---

## 2. User Roles & Access Control

### 2.1 Authentication Flow (`core/Auth.php`, `modules/auth/`)
- **Login (`?r=auth/authenticate`):** Verifies `username` against `users` and checks `password` with `password_verify()` against `password_hash` (bcrypt). The login panel presents a clean sign-in form without exposing default account credentials in the UI. On success, calls `session_regenerate_id(true)`, populates `$_SESSION['user']` (`id`, `username`, `full_name`, `email`, `profile_picture`, `role`, `receive_expiry_alerts`), logs `USER_LOGIN` to `audit_logs`, and redirects to `?r=dashboard`.
- **Logout (`?r=auth/logout`):** Logs `USER_LOGOUT` to `audit_logs`, clears `$_SESSION`, destroys the session, and redirects to `?r=auth/login`.

### 2.2 User Roles
The `users.role` column supports `admin` (`Admin`), `pharmacist` (`Pharmacist`), `cashier` (`Cashier`), and legacy `owner` (`Owner`). Staff account creation and role management are restricted strictly to `Admin` (`role === 'admin'`).

### 2.3 Account Settings (`?r=settings`, `modules/settings/`)
- **Profile Management:** Logged-in users can update their `username` (validated for uniqueness via `SettingsModel::isUsernameTaken()`), `full_name`, `email`, `receive_expiry_alerts` toggle, and upload/remove a `profile_picture` (validated server-side via `finfo_file()` for `image/jpeg`, `image/png`, `image/webp`, `image/gif` up to 2 MB, stored in `public/uploads/avatars/`).
- **Admin-Only Role & User Management:**
  - Non-Admin users (`Pharmacist`, `Cashier`) see their role as read-only and cannot access user management controls (enforced in both UI and controller POST handlers).
  - When logged in as `Admin`, a **User Management** section appears below the profile form allowing the Admin to **Create New Account** (`?r=settings/create_user`, hashing passwords with `password_hash()`, logging `ACCOUNT_CREATED`) and **Manage Existing Accounts** (`?r=settings/update_role`, changing roles across `Admin`, `Pharmacist`, and `Cashier`, logging `ROLE_UPDATED`).
  - Sole-Admin protection (`SettingsModel::countAdmins()`) prevents an Admin from demoting the only remaining Admin account.
- **Password Change:** Optional; requires verifying the current password (`password_verify()`), a minimum 6-character new password, and confirmation match before hashing with `password_hash(..., PASSWORD_DEFAULT)`.
- **Immediate Session Sync & Audit:** Calls `Auth::updateSessionUser()` so the sidebar username, name, role, and avatar update immediately, and logs `ACCOUNT_UPDATED` to `audit_logs`.
- **Dynamic Alert Recipients:** Enabling `receive_expiry_alerts` requires a valid email address. High-risk expiration alerts query `users` where `receive_expiry_alerts = 1` and `email` is valid, falling back to `OWNER_EMAIL` in `.env` if no database user has opted in.

---

## 3. Core System Modules & Business Rules

### 3.1 Dashboard (`?r=dashboard`, `modules/dashboard/`)
- Displays operational KPIs (`DashboardModel::getSummaryStats()`):
  - Total stock value (`SUM(quantity * selling_price)`) and total unit count.
  - Active batch count.
  - Batches expiring within 30 days and already-expired batches with remaining stock.
  - Today's sales revenue (`SUM(sales.total_amount)` adjusted by `SUM(sale_exchanges.net_difference)` for `CURRENT_DATE`) and order count.
- Displays **Expiring Batches (60 Days)** (`getCriticalBatches(5)`), **Top Selling Medicines (30 Days)** (`getTopMovingProducts(5)`), and the **Activity Log** (`getRecentAuditLogs(10)` reading from `audit_logs`).

### 3.2 Inventory & Batch Management (`?r=inventory`, `modules/inventory/`)
- **Medicine & Batch Registration:** Supports registering new products (`addProduct`) and incoming batches (`addBatch`), logging `PRODUCT_CREATED` and `BATCH_CREATED` to `audit_logs`.
- **FEFO Ordering & Filtering:** Batches are ordered by `expiry_date ASC, quantity DESC` (First-Expired, First-Out) and filterable by `all`, `active`, `expiring_soon` (<= 60 days), `expired`, `depleted`, and keyword search (`name`, `generic_name`, `batch_number`, `sku`).
- **Stock Adjustments (`adjustStock`):** Updates batch quantity and sets `status` to `depleted` when `<= 0` or `active` when `> 0`, logging `STOCK_ADJUSTED` with reason.
- **High-Risk Email Alert Workflow (`?r=inventory/risk` & `analyzeRiskWithAi`):**
  - Evaluates batches for expiration risk (see Section 4.1).
  - Manual clicks on **Check Expiry & Notify Owner** bypass `last_notified_at` cooldowns and include all active batches classified as **High Risk**, **Medium Risk**, or expiring within **60 days** so every manual trigger sends a fresh notification immediately.
  - When `MAIL_ENABLED` is `true`, sends a plain-text summary email via `Mailer::sendHighRiskAlert()` to all opted-in database user emails (or `OWNER_EMAIL` fallback). If `0` batches are flagged, it sends an **All Clear (0 At-Risk Batches)** inventory status summary email. Updates `last_notified_at = NOW()` for flagged batches.
  - Stores the mailer outcome in `$_SESSION['inventory_mail_flash']` and renders a top visual status banner (`alert-box-success`, `alert-box-warning`, or `alert-box-danger`) on `/inventory` (as well as updating the banner live on AJAX completion), and logs `EXPIRY_CHECK_RUN` to `audit_logs`.

### 3.3 Point of Sale (`?r=pos`, `modules/pos/`)
- **FEFO Catalog & Out-of-Stock Visibility (`PosModel::getPosCatalog()`):** Displays all active, non-expired batches ordered by `expiry_date ASC, name ASC`, plus out-of-stock products (`available_qty = 0`) marked with `Out of Stock` and a **Find Alternative** button.
- **Live Multi-Field Search & Enter-to-Add:** Filters client-side across `product_name`, `generic_name`, `category`, `sku`, and `batch_number`. Pressing `Enter` when 1 matching in-stock card remains adds it directly to the cart (or opens the Alternative Finder if 0 stock).
- **Editable Quantity Controls:** Each cart row provides `-`, `<input type="number" min="1">`, and `+`. Typing updates line totals, cart breakdown, and change live without losing focus, capping at `available_qty` with a visible notice (`#pos-qty-notice`) if exceeded.
- **Senior Citizen / PWD Discount Toggle (`#btn-toggle-discount`):**
  - Regular customer: `Total = Subtotal`.
  - Senior / PWD active: removes 12% VAT (`vat_exempt = round(subtotal / 1.12, 2)`), computes 20% discount (`discount = round(vat_exempt * 0.20, 2)`), and sets `total = round(vat_exempt - discount, 2)`. Recalculated authoritatively on the server in `PosModel::processCheckout()`.
- **Cash Validation & Atomic Checkout:** Blocks submission in both JS and PHP if cash received is empty, `<= 0`, or `< total`. Inside a PDO transaction, validates batch stock, inserts `sales` and `sale_items`, decrements batch quantities (marking `depleted` if `0`), logs `SALE_COMPLETED` to `audit_logs`, and opens the printable receipt modal.

### 3.4 Sales History & Return/Exchange (`?r=sales`, `modules/sales/`)
- **Filterable Transaction History (`SalesModel::getSalesHistory()`):** Filters by discount type (`All`, `Regular`, `Senior / PWD`), date range (`start_date`, `end_date`), and keyword search (`invoice_number`, `customer_name`, cashier `full_name`/`username`, or exact `sales.id` using unique named PDO placeholders).
- **Printable Itemized Receipts (`?r=sales/receipt&id=...`):** Displays `PillPoint` header, invoice `#`, date/time, cashier, customer, discount status, itemized table (Medicine, Batch, Qty, Price, Total), Subtotal, Less VAT (12%), Less Senior/PWD Discount (20%), Total Paid, Cash Received, and Change. External `@media print` rules in `public/css/style.css` hide navigation chrome and output only the active receipt.
- **Return & Exchange Workflow (`?r=sales/exchange_data`, `?r=sales/process_exchange`):**
  1. **Select Returned Item(s):** Chooses return quantities up to `returnable_qty` (`purchased_qty - already_returned_qty`) and marks condition as `Sealed / Restockable` (restocks original batch and sets `status = 'active'` if unexpired) or `Opened / Damaged` (does not restock; recorded as damaged loss).
  2. **Select Replacement Item(s):** Selects replacement items from current in-stock FEFO batches (deducted atomically on submit).
  3. **Price Difference Calculation:** Compares `Returned Value` vs. `Replacement Value`:
     - `Replacement > Returned`: Displays **Additional Payment Due** with payment method, cash received, and change validation.
     - `Replacement == Returned`: Displays **Even Exchange (`₱0.00`)**.
     - `Replacement < Returned`: Displays **Balance / Refund Difference**.
  - Records the transaction in `sale_exchanges` and `sale_exchange_items` and logs `SALE_EXCHANGE` to `audit_logs`.

### 3.5 Sales Reports (`?r=reports`, `modules/reports/`)
- **Period Views:** Toggles between **Daily Sales (30 Days)** and **Monthly Sales (12 Months)**.
- **Summary Cards & Exchange-Adjusted Totals:** Displays `Total Revenue`, `Total Transactions`, `Senior / PWD Discounts Given`, and `Average Sale Value`, incorporating `sale_exchanges.net_difference` alongside `sales.total_amount`.
- **Chart.js Visualization & Breakdown Table:** Renders a continuous 30-day or 12-month bar chart (`initSalesReportChart()` in `public/js/app.js`) paired with a breakdown table of periods with sales.
- **UTF-8 CSV Export (`?r=reports/export&period=daily|monthly`):** Streams a clean CSV download with UTF-8 BOM (`\xEF\xBB\xBF`) for Excel compatibility, header row, per-period rows, and a `Total` summary row, while logging `REPORT_EXPORTED` to `audit_logs`.

---

## 4. AI Decision-Support Architecture (Hybrid Model)

PillPoint uses a hybrid architecture where deterministic PHP calculations run first and Google Gemini provides structured JSON enrichment, with automatic offline/no-key fallbacks.

### 4.1 Portfolio-Level Batch Expiration Risk Analysis (`modules/inventory/`)
- **Baseline PHP Computation (`InventoryModel::getBatchExpirationRiskData()`):**
  - Calculates 30-day sales velocity per product (`units_sold_30d / 30`).
  - Computes `days_to_expiry`, `days_to_sell_out` (`current_stock / daily_velocity`, or `999` if zero sales), `projected_expired_units`, and `capital_at_risk`.
  - Assigns baseline tiers (`EXPIRED`, `CRITICAL`, `HIGH`, `MODERATE`, `LOW` mapped to `risk_tier`: `High`, `Medium`, `Low`).
- **Gemini Enrichment (`InventoryController::analyzeRiskWithAi()`):**
  - Sends flagged batch metrics to `gemini-2.5-flash` with `responseMimeType: "application/json"`, requesting `executive_summary` and `batch_actions` (`batch_id`, `risk_level`, `recommended_action`).
  - If `GEMINI_API_KEY` is blank or the API request fails, falls back cleanly to the deterministic PHP tier and action text (`Standard Check`).

### 4.2 POS Clinical Alternative Finder (`modules/pos/`, RA 6675 Compliance)
- **Two-Tier Clinical Ranking (`PosController::findAlternative()`, `PosModel::findLocalAlternatives()`):**
  - **Tier 1 (`generic_equivalent` — `Generic Equivalent`):** Exact `generic_name` matches (same active ingredient). Ranked first, tagged with a green badge, and rendered with a primary **Add to Cart** button for direct substitution.
  - **Tier 2 (`therapeutic_alternative` — `Therapeutic Alternative - MD Approval Required`):** Different active ingredients within the same therapeutic category/class. Ranked second, tagged with a warning badge, notes drug class differences and required checks, and uses a secondary **Select Alternative** button gated by a `confirm()` prompt requiring prescriber (MD) approval and patient allergy verification.
- **Structured Output & Guardrails:** Calls `gemini-3.5-flash-lite` via `GeminiClient::generateJson()` requesting `{ "alternatives": [{ "batch_id", "match_type", "badge_label", "clinical_note" }] }`, with server-side normalization/sorting and a deterministic local PHP fallback. The modal displays a top **Pharmacist Notice** banner summarizing substitution rules.

### 4.3 Sales Report Executive Insights (`modules/reports/`)
- **Daily Cached Brief (`ReportsController::getOrBuildDailyInsights()`, `ReportsModel::getInsightsContext()`):**
  - Aggregates the past 30 days of daily revenue totals, Senior/PWD discount share, transaction counts, and top-5 selling medicines.
  - Checks `ai_report_cache` for `report_date = CURRENT_DATE`; if absent (or if **Refresh Summary** is clicked via `?r=reports/refresh_insights`), calls `gemini-3.5-flash-lite` (`GeminiClient::generateJson()`) to generate 3 plain-English operational bullet points, or falls back to `ReportsModel::buildDeterministicInsights()` when offline.
  - Stores the result in `ai_report_cache` so page reloads do not consume API quota.
  - Displays an italic attribution caption (`.ai-attribution`) below the bullets: `Summary Generated by Gemini AI` when generated by Gemini, or `Summary Generated by Local Analytics` when using the offline fallback.

---

## 5. Database Schema Summary

Defined in `config/schema.sql` (database: `pillpoint_management`, engine: `InnoDB`, charset: `utf8mb4`):

| Table | Primary Key | Foreign Keys | Purpose |
|-------|-------------|--------------|---------|
| `users` | `id` | — | Staff accounts (`username`, `password_hash`, `full_name`, `email`, `profile_picture`, `role`, `receive_expiry_alerts`). |
| `products` | `id` | — | Medicine master catalog (`sku`, `name`, `generic_name`, `category`, `dosage_form`, `unit_price`, `reorder_level`). |
| `batches` | `id` | `product_id` -> `products(id)` (`ON DELETE CASCADE`) | Batch-level stock, cost/selling prices, manufacture/expiry dates, status (`active`, `expired`, `depleted`), and `last_notified_at`. |
| `sales` | `id` | `user_id` -> `users(id)` (`ON DELETE SET NULL`) | Completed POS transactions (`invoice_number`, `subtotal`, `discount_type`, `vat_exempt_amount`, `discount_amount`, `total_amount`, `amount_paid`, `change_due`, `payment_method`, `customer_name`). |
| `sale_items` | `id` | `sale_id` -> `sales(id)`, `batch_id` -> `batches(id)`, `product_id` -> `products(id)` (`ON DELETE CASCADE`) | Line items per sale linking dispensed quantities to specific FEFO batches. |
| `audit_logs` | `id` | — (stores `user_id` reference) | System activity log recording logins, logouts, product/batch creation, stock adjustments, sales, exchanges, expiry checks, report exports, and account updates. |
| `sale_exchanges` | `id` | `original_sale_id` -> `sales(id)` (`ON DELETE CASCADE`), `user_id` -> `users(id)` (`ON DELETE SET NULL`) | Customer return/exchange header records (`returned_total`, `replacement_total`, `net_difference`, `amount_paid`, `change_due`, `payment_method`, `notes`). |
| `sale_exchange_items` | `id` | `exchange_id` -> `sale_exchanges(id)`, `batch_id` -> `batches(id)`, `product_id` -> `products(id)` (`ON DELETE CASCADE`) | Returned and replacement line items with `direction` (`returned`, `replacement`) and `item_condition` (`restockable`, `damaged`, `new`). |
| `ai_report_cache` | `id` | — (`report_date` `UNIQUE`) | Daily cached Sales Reports Insights Summary (`source`, `bullets_json`, `updated_at`). |
