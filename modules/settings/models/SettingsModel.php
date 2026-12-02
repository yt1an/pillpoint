<?php
declare(strict_types=1);

require_once CORE_PATH . '/Model.php';

class SettingsModel extends Model
{
    /**
     * Fetch user profile record by ID
     */
    public function getUserById(int $userId): ?array
    {
        return $this->fetchOne("
            SELECT id, username, full_name, email, profile_picture, role, receive_expiry_alerts, created_at
            FROM users
            WHERE id = :id
            LIMIT 1
        ", [':id' => $userId]);
    }

    /**
     * Update profile picture path
     */
    public function updateProfilePicture(int $userId, ?string $picturePath): bool
    {
        $this->execute("
            UPDATE users
            SET profile_picture = :pic
            WHERE id = :id
        ", [
            ':pic' => ($picturePath !== null && trim($picturePath) !== '') ? trim($picturePath) : null,
            ':id'  => $userId
        ]);

        return true;
    }

    /**
     * Check whether a username is already used by another user
     */
    public function isUsernameTaken(string $username, int $excludeUserId = 0): bool
    {
        $row = $this->fetchOne("
            SELECT id
            FROM users
            WHERE username = :username
              AND id != :exclude_id
            LIMIT 1
        ", [
            ':username'   => $username,
            ':exclude_id' => $excludeUserId
        ]);

        return $row !== null;
    }

    /**
     * Update profile details and alert preference
     */
    public function updateProfile(
        int $userId,
        string $username,
        string $fullName,
        ?string $email,
        string $role,
        int $receiveAlerts
    ): bool {
        $this->execute("
            UPDATE users
            SET username = :username,
                full_name = :full_name,
                email = :email,
                role = :role,
                receive_expiry_alerts = :receive_alerts
            WHERE id = :id
        ", [
            ':username'       => $username,
            ':full_name'      => $fullName,
            ':email'          => ($email !== null && trim($email) !== '') ? trim($email) : null,
            ':role'           => $role,
            ':receive_alerts' => $receiveAlerts ? 1 : 0,
            ':id'             => $userId
        ]);

        return true;
    }

    /**
     * List all user accounts for Admin user management
     */
    public function getAllUsers(): array
    {
        return $this->fetchAll("
            SELECT id, username, full_name, email, role, receive_expiry_alerts, created_at
            FROM users
            ORDER BY FIELD(role, 'admin', 'pharmacist', 'cashier', 'owner'), full_name ASC
        ");
    }

    /**
     * Count active Admin accounts
     */
    public function countAdmins(): int
    {
        $row = $this->fetchOne("SELECT COUNT(*) AS cnt FROM users WHERE role = 'admin'");
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Create a new staff user account
     */
    public function createUser(
        string $fullName,
        string $username,
        ?string $email,
        string $role,
        string $passwordHash
    ): int {
        $this->execute("
            INSERT INTO users (username, password_hash, full_name, email, role, receive_expiry_alerts)
            VALUES (:username, :password_hash, :full_name, :email, :role, 0)
        ", [
            ':username'      => $username,
            ':password_hash' => $passwordHash,
            ':full_name'     => $fullName,
            ':email'         => ($email !== null && trim($email) !== '') ? trim($email) : null,
            ':role'          => $role
        ]);

        return (int)$this->lastInsertId();
    }

    /**
     * Update a user's role
     */
    public function updateUserRole(int $userId, string $role): bool
    {
        $this->execute("
            UPDATE users
            SET role = :role
            WHERE id = :id
        ", [
            ':role' => $role,
            ':id'   => $userId
        ]);

        return true;
    }

    /**
     * Verify current password against stored hash
     */
    public function verifyPassword(int $userId, string $currentPassword): bool
    {
        $row = $this->fetchOne("
            SELECT password_hash
            FROM users
            WHERE id = :id
            LIMIT 1
        ", [':id' => $userId]);

        if (!$row || empty($row['password_hash'])) {
            return false;
        }

        return password_verify($currentPassword, $row['password_hash']);
    }

    /**
     * Update stored password hash
     */
    public function updatePassword(int $userId, string $newPasswordHash): bool
    {
        $this->execute("
            UPDATE users
            SET password_hash = :hash
            WHERE id = :id
        ", [
            ':hash' => $newPasswordHash,
            ':id'   => $userId
        ]);

        return true;
    }
}
