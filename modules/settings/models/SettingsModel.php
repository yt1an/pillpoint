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
     * Update profile details and alert preference
     */
    public function updateProfile(
        int $userId,
        string $fullName,
        ?string $email,
        string $role,
        int $receiveAlerts
    ): bool {
        $this->execute("
            UPDATE users
            SET full_name = :full_name,
                email = :email,
                role = :role,
                receive_expiry_alerts = :receive_alerts
            WHERE id = :id
        ", [
            ':full_name'      => $fullName,
            ':email'          => ($email !== null && trim($email) !== '') ? trim($email) : null,
            ':role'           => $role,
            ':receive_alerts' => $receiveAlerts ? 1 : 0,
            ':id'             => $userId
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
