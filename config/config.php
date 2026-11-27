<?php
declare(strict_types=1);

// Application paths
define('ROOT_PATH', dirname(__DIR__));
define('CORE_PATH', ROOT_PATH . '/core');
define('MODULES_PATH', ROOT_PATH . '/modules');
define('CONFIG_PATH', ROOT_PATH . '/config');
define('PUBLIC_PATH', ROOT_PATH . '/public');

// Load environment variables from .env
require_once CORE_PATH . '/env.php';
load_env(ROOT_PATH . '/.env');

// Application info
define('APP_NAME', 'PillPoint Management System');
define('APP_VERSION', '1.0.0');

// Database configuration
define('DB_HOST', (string)env('DB_HOST', '127.0.0.1'));
define('DB_NAME', (string)env('DB_NAME', 'pillpoint_management'));
define('DB_USER', (string)env('DB_USER', 'root'));
define('DB_PASS', (string)env('DB_PASS', ''));
define('DB_PORT', (int)env('DB_PORT', 3307)); // Defaults to 3307 for MariaDB in XAMPP

// Gemini API Configuration for Expiry Check
define('GEMINI_API_KEY', (string)env('GEMINI_API_KEY', ''));

// Email Alert Configuration (Gmail SMTP)
define('MAIL_ENABLED', env_bool('MAIL_ENABLED', false));
define('SMTP_HOST', (string)env('SMTP_HOST', 'smtp.gmail.com'));
define('SMTP_PORT', (int)env('SMTP_PORT', 587));
define('SMTP_USER', (string)env('SMTP_USER', ''));
define('SMTP_PASS', (string)env('SMTP_PASS', ''));
define('OWNER_EMAIL', (string)env('OWNER_EMAIL', ''));

// Base URL detection helper
function get_base_url(): string {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || strtolower($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on'
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    $protocol = $isHttps ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    
    // Detect subfolder in web server
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptDir = str_replace('\\', '/', $scriptDir);
    $scriptDir = rtrim($scriptDir, '/');
    
    return $protocol . $host . $scriptDir;
}

define('BASE_URL', get_base_url());
