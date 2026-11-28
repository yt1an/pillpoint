<?php
declare(strict_types=1);

require_once CONFIG_PATH . '/database.php';

class Auth
{
    /**
     * Start session if not started
     */
    public static function init(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }

    public static function check(): bool
    {
        self::init();
        return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
    }

    public static function user(): ?array
    {
        self::init();
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int)$u['id'] : null;
    }

    public static function role(): string
    {
        $u = self::user();
        return $u['role'] ?? 'guest';
    }

    public static function login(string $username, string $password): bool
    {
        self::init();
        $db = get_db_connection();
        $stmt = $db->prepare("SELECT id, username, password_hash, full_name, email, profile_picture, role, receive_expiry_alerts FROM users WHERE username = :u LIMIT 1");
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = [
                'id'                    => (int)$user['id'],
                'username'              => $user['username'],
                'full_name'             => $user['full_name'],
                'email'                 => $user['email'] ?? '',
                'profile_picture'       => $user['profile_picture'] ?? '',
                'role'                  => $user['role'],
                'receive_expiry_alerts' => (int)($user['receive_expiry_alerts'] ?? 0)
            ];
            return true;
        }

        return false;
    }

    public static function updateSessionUser(array $fields): void
    {
        self::init();
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return;
        }
        foreach ($fields as $key => $value) {
            $_SESSION['user'][$key] = $value;
        }
    }

    public static function logout(): void
    {
        self::init();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
