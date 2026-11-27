<?php
declare(strict_types=1);

// Report errors in development
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// Load Configuration and Core dependencies
require_once dirname(__DIR__) . '/config/config.php';
require_once CONFIG_PATH . '/database.php';
require_once CORE_PATH . '/Auth.php';
require_once CORE_PATH . '/Router.php';

// Initialize session authentication
Auth::init();

// Dispatch route
try {
    Router::dispatch();
} catch (Throwable $e) {
    http_response_code(500);
    $msg = htmlspecialchars($e->getMessage());
    $trace = htmlspecialchars($e->getTraceAsString());
    echo "<!DOCTYPE html><html><head><title>System Exception</title><link rel='stylesheet' href='" . BASE_URL . "/css/style.css'></head><body>";
    echo "<div class='main-wrapper'><div class='card error-card-wide'><div class='card-body'>";
    echo "<h2 class='page-title text-danger'>Unhandled System Exception</h2>";
    echo "<p class='error-desc'><strong>Error:</strong> {$msg}</p>";
    echo "<pre class='error-trace'>{$trace}</pre>";
    echo "<div><a href='" . BASE_URL . "/index.php?r=dashboard' class='btn btn-primary'>Return to Dashboard</a></div>";
    echo "</div></div></div></body></html>";
}
