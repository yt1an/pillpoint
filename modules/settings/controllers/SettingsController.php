<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Auth.php';
require_once CORE_PATH . '/Audit.php';
require_once MODULES_PATH . '/settings/models/SettingsModel.php';

class SettingsController extends Controller
{
    private SettingsModel $model;

    public function __construct()
    {
        $this->model = new SettingsModel();
    }

    /**
     * Account Settings page
     */
    public function index(): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            $this->redirect(BASE_URL . '/index.php?r=auth/login');
            return;
        }

        $user = $this->model->getUserById($userId);
        if (!$user) {
            $this->redirect(BASE_URL . '/index.php?r=auth/logout');
            return;
        }

        $flash = $_SESSION['settings_flash'] ?? null;
        unset($_SESSION['settings_flash']);

        $isAdmin = (strtolower(Auth::role()) === 'admin');
        $allUsers = $isAdmin ? $this->model->getAllUsers() : [];

        $this->view('settings', 'index', [
            'pageTitle' => 'Account Settings',
            'activeNav' => 'settings',
            'user'      => $user,
            'flash'     => $flash,
            'isAdmin'   => $isAdmin,
            'allUsers'  => $allUsers
        ]);
    }

    /**
     * Save personal profile, username, alert preference, and optional password change
     */
    public function update(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=settings');
            return;
        }

        $userId = Auth::id();
        if ($userId === null) {
            $this->redirect(BASE_URL . '/index.php?r=auth/login');
            return;
        }

        $existingUser = $this->model->getUserById($userId);
        if (!$existingUser) {
            $this->redirect(BASE_URL . '/index.php?r=auth/logout');
            return;
        }

        $username      = trim((string)($_POST['username'] ?? ''));
        $fullName      = trim((string)($_POST['full_name'] ?? ''));
        $email         = trim((string)($_POST['email'] ?? ''));
        $receiveAlerts = isset($_POST['receive_expiry_alerts']) ? 1 : 0;

        $isAdmin       = (strtolower(Auth::role()) === 'admin');
        $allowedRoles  = ['admin', 'pharmacist', 'cashier'];
        $requestedRole = strtolower(trim((string)($_POST['role'] ?? $existingUser['role'])));
        $role          = ($isAdmin && in_array($requestedRole, $allowedRoles, true))
            ? $requestedRole
            : $existingUser['role'];

        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword     = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($username === '') {
            $this->setFlashAndRedirect('danger', 'Username is required.');
            return;
        }

        if ($this->model->isUsernameTaken($username, $userId)) {
            $this->setFlashAndRedirect('danger', 'Username is already taken. Please choose another.');
            return;
        }

        if ($fullName === '') {
            $this->setFlashAndRedirect('danger', 'Full Name is required.');
            return;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->setFlashAndRedirect('danger', 'Please enter a valid email address.');
            return;
        }

        if ($receiveAlerts === 1 && $email === '') {
            $this->setFlashAndRedirect('danger', 'Please provide a valid email address to receive expiration alert emails.');
            return;
        }

        if ($existingUser['role'] === 'admin' && $role !== 'admin' && $this->model->countAdmins() <= 1) {
            $this->setFlashAndRedirect('danger', 'Cannot change role: at least one Admin account is required.');
            return;
        }

        $wantsPasswordChange = ($currentPassword !== '' || $newPassword !== '' || $confirmPassword !== '');
        if ($wantsPasswordChange) {
            if ($currentPassword === '' || !$this->model->verifyPassword($userId, $currentPassword)) {
                $this->setFlashAndRedirect('danger', 'Current password is incorrect.');
                return;
            }
            if (strlen($newPassword) < 6) {
                $this->setFlashAndRedirect('danger', 'New password must be at least 6 characters.');
                return;
            }
            if ($newPassword !== $confirmPassword) {
                $this->setFlashAndRedirect('danger', 'New password and confirmation do not match.');
                return;
            }
        }

        $this->model->updateProfile($userId, $username, $fullName, $email, $role, $receiveAlerts);

        $picturePath = $existingUser['profile_picture'] ?? null;
        $hasUpload = isset($_FILES['profile_picture']) && ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $removePicture = isset($_POST['remove_profile_picture']);

        if ($hasUpload) {
            $uploadResult = $this->handleAvatarUpload($userId, $_FILES['profile_picture'], $picturePath);
            if (!$uploadResult['success']) {
                $this->setFlashAndRedirect('danger', $uploadResult['message']);
                return;
            }
            $picturePath = $uploadResult['path'];
            $this->model->updateProfilePicture($userId, $picturePath);
        } elseif ($removePicture && !empty($picturePath)) {
            $this->deleteOldAvatar($picturePath);
            $picturePath = null;
            $this->model->updateProfilePicture($userId, null);
        }

        if ($wantsPasswordChange) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $this->model->updatePassword($userId, $hash);
        }

        // Immediately sync active PHP session
        Auth::updateSessionUser([
            'username'              => $username,
            'full_name'             => $fullName,
            'email'                 => $email,
            'profile_picture'       => $picturePath ?? '',
            'role'                  => $role,
            'receive_expiry_alerts' => $receiveAlerts
        ]);

        $passwordNote = $wantsPasswordChange ? ' (including password change)' : '';
        Audit::log(
            'ACCOUNT_UPDATED',
            'users',
            $userId,
            "Updated account settings for {$fullName} ({$username}){$passwordNote}"
        );

        $this->setFlashAndRedirect('success', 'Account settings saved.');
    }

    /**
     * Admin-only: Create a new staff user account
     */
    public function createUser(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=settings');
            return;
        }

        if (strtolower(Auth::role()) !== 'admin') {
            $this->setFlashAndRedirect('danger', 'Only Admin accounts can create users.');
            return;
        }

        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $role     = strtolower(trim((string)($_POST['role'] ?? 'pharmacist')));
        $password = (string)($_POST['password'] ?? '');

        if ($fullName === '' || $username === '') {
            $this->setFlashAndRedirect('danger', 'Full Name and Username are required.');
            return;
        }

        if ($this->model->isUsernameTaken($username, 0)) {
            $this->setFlashAndRedirect('danger', "Username '{$username}' is already taken.");
            return;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->setFlashAndRedirect('danger', 'Please enter a valid email address for the new user.');
            return;
        }

        $allowedRoles = ['admin', 'pharmacist', 'cashier'];
        if (!in_array($role, $allowedRoles, true)) {
            $this->setFlashAndRedirect('danger', 'Invalid role selected.');
            return;
        }

        if (strlen($password) < 6) {
            $this->setFlashAndRedirect('danger', 'Password for the new user must be at least 6 characters.');
            return;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $newUserId = $this->model->createUser($fullName, $username, $email, $role, $hash);

        Audit::log(
            'ACCOUNT_CREATED',
            'users',
            $newUserId,
            "Created user account for {$fullName} ({$username}) with role {$role}"
        );

        $this->setFlashAndRedirect('success', "Created account for {$fullName} ({$username}).");
    }

    /**
     * Admin-only: Update an existing user's role
     */
    public function updateRole(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=settings');
            return;
        }

        if (strtolower(Auth::role()) !== 'admin') {
            $this->setFlashAndRedirect('danger', 'Only Admin accounts can change user roles.');
            return;
        }

        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        $newRole = strtolower(trim((string)($_POST['role'] ?? '')));
        $allowedRoles = ['admin', 'pharmacist', 'cashier'];

        if ($targetUserId <= 0 || !in_array($newRole, $allowedRoles, true)) {
            $this->setFlashAndRedirect('danger', 'Invalid user or role selected.');
            return;
        }

        $targetUser = $this->model->getUserById($targetUserId);
        if (!$targetUser) {
            $this->setFlashAndRedirect('danger', 'Target user account not found.');
            return;
        }

        if ($targetUser['role'] === 'admin' && $newRole !== 'admin' && $this->model->countAdmins() <= 1) {
            $this->setFlashAndRedirect('danger', 'Cannot demote the only Admin account.');
            return;
        }

        $this->model->updateUserRole($targetUserId, $newRole);

        if ($targetUserId === Auth::id()) {
            Auth::updateSessionUser(['role' => $newRole]);
        }

        Audit::log(
            'ROLE_UPDATED',
            'users',
            $targetUserId,
            "Updated role for {$targetUser['full_name']} ({$targetUser['username']}) to {$newRole}"
        );

        $this->setFlashAndRedirect('success', "Updated role for {$targetUser['full_name']} to " . ucfirst($newRole) . '.');
    }

    /**
     * Validate and store an uploaded profile picture
     */
    private function handleAvatarUpload(int $userId, array $file, ?string $oldPath): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Failed to upload profile picture.'];
        }

        $maxBytes = 2 * 1024 * 1024;
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
            return ['success' => false, 'message' => 'Profile picture must be 2 MB or smaller.'];
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['success' => false, 'message' => 'Invalid uploaded image file.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = $finfo ? finfo_file($finfo, $tmpName) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $allowedMimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];

        if (!isset($allowedMimeMap[$mimeType])) {
            return ['success' => false, 'message' => 'Allowed image formats: JPG, PNG, WEBP, or GIF.'];
        }

        $uploadDir = PUBLIC_PATH . '/uploads/avatars';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            return ['success' => false, 'message' => 'Could not create upload directory.'];
        }

        $filename = 'avatar_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $allowedMimeMap[$mimeType];
        $destination = $uploadDir . '/' . $filename;

        if (!move_uploaded_file($tmpName, $destination)) {
            return ['success' => false, 'message' => 'Could not save uploaded profile picture.'];
        }

        if (!empty($oldPath)) {
            $this->deleteOldAvatar($oldPath);
        }

        return ['success' => true, 'path' => 'uploads/avatars/' . $filename];
    }

    /**
     * Safely delete an existing user avatar inside /public/uploads/avatars
     */
    private function deleteOldAvatar(string $relativePath): void
    {
        $clean = str_replace('\\', '/', ltrim($relativePath, '/'));
        if (!str_starts_with($clean, 'uploads/avatars/')) {
            return;
        }
        $fullPath = PUBLIC_PATH . '/' . $clean;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function setFlashAndRedirect(string $type, string $message): void
    {
        $_SESSION['settings_flash'] = [
            'type'    => $type,
            'message' => $message
        ];
        $this->redirect(BASE_URL . '/index.php?r=settings');
    }
}
