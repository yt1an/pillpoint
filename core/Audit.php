<?php
declare(strict_types=1);

require_once CONFIG_PATH . '/database.php';

class Audit
{
    /**
     * Log an action to the audit_logs table
     */
    public static function log(string $action, string $entity, ?int $entityId = null, ?string $details = null, ?int $userId = null): bool
    {
        try {
            $db = get_db_connection();
            if ($userId === null && isset($_SESSION['user']['id'])) {
                $userId = (int)$_SESSION['user']['id'];
            }

            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

            $stmt = $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip_address, created_at)
                VALUES (:user_id, :action, :entity, :entity_id, :details, :ip, NOW())
            ");

            return $stmt->execute([
                ':user_id'   => $userId,
                ':action'    => $action,
                ':entity'    => $entity,
                ':entity_id' => $entityId,
                ':details'   => $details,
                ':ip'        => $ip
            ]);
        } catch (Throwable $e) {
            // Fail silently so audit failures don't disrupt business logic
            error_log("Audit log failed: " . $e->getMessage());
            return false;
        }
    }
}
