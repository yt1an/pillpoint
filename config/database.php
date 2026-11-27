<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

define('DB_SSL_CA', (string)env('DB_SSL_CA', ''));

function get_db_connection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host   = DB_HOST;
    $dbname = DB_NAME;
    $user   = DB_USER;
    $pass   = DB_PASS;
    $port   = DB_PORT;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ];

    // Add SSL CA for TiDB Cloud or other SSL-required hosts
    if (DB_SSL_CA !== '' && is_file(DB_SSL_CA)) {
        $options[PDO::MYSQL_ATTR_SSL_CA]                  = DB_SSL_CA;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]  = true;
    }

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, $options);
        return $pdo;
    } catch (PDOException $e) {
        // Fallback: If 3307 failed, attempt standard port 3306
        if ($port !== 3306) {
            try {
                $dsn = "mysql:host={$host};port=3306;dbname={$dbname};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, $options);
                return $pdo;
            } catch (PDOException $fallbackError) {
                // Both ports failed — rethrow original error
            }
        }
        throw new PDOException("Database connection failed: " . $e->getMessage(), (int)$e->getCode());
    }
}
