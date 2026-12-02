<div class="page-header">
    <div>
        <h1 class="page-title">Account Settings</h1>
        <p class="page-subtitle">Manage your profile, role, password, and expiration email alert recipient preferences.</p>
    </div>
</div>

<?php if (!empty($flash)): ?>
    <div class="alert-box alert-box-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="alert">
        <div>
            <span class="alert-title"><?= $flash['type'] === 'success' ? 'Saved:' : 'Error:' ?></span>
            <span class="alert-text"><?= htmlspecialchars($flash['message']) ?></span>
        </div>
    </div>
<?php endif; ?>

<form method="POST" action="<?= BASE_URL ?>/index.php?r=settings/update" enctype="multipart/form-data">
    <div class="grid-2-col">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Profile Information</h2>
                <span class="card-subtitle">Active session updates on save</span>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Profile Picture</label>
                    <div class="settings-avatar-row">
                        <div class="settings-avatar-slot">
                            <?php $hasAvatar = !empty($user['profile_picture']); ?>
                            <img
                                id="settings-avatar-img"
                                src="<?= $hasAvatar ? BASE_URL . '/' . htmlspecialchars($user['profile_picture']) : '' ?>"
                                alt="Profile Picture"
                                class="settings-avatar-preview <?= $hasAvatar ? '' : 'is-hidden' ?>"
                            >
                            <span
                                id="settings-avatar-initial"
                                class="settings-avatar-initial <?= $hasAvatar ? 'is-hidden' : '' ?>"
                            ><?= strtoupper(substr($user['username'] ?? 'U', 0, 1)) ?></span>
                        </div>
                        <div class="settings-avatar-controls">
                            <input
                                type="file"
                                id="settings-profile-picture"
                                name="profile_picture"
                                class="input input-file"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                onchange="previewSettingsAvatar(this)"
                            >
                            <div class="form-hint">JPG, PNG, WEBP, or GIF. Max 2 MB.</div>
                            <?php if ($hasAvatar): ?>
                                <label class="checkbox-label settings-remove-avatar" for="settings-remove-avatar">
                                    <input type="checkbox" id="settings-remove-avatar" name="remove_profile_picture" value="1">
                                    <span>Remove current picture</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="settings-username" class="form-label">Username *</label>
                    <input type="text" id="settings-username" name="username" class="input" value="<?= htmlspecialchars($user['username']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="settings-full-name" class="form-label">Full Name *</label>
                    <input type="text" id="settings-full-name" name="full_name" class="input" value="<?= htmlspecialchars($user['full_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="settings-email" class="form-label">Email Address</label>
                    <input type="email" id="settings-email" name="email" class="input" value="<?= htmlspecialchars($user['email'] ?? '') ?>" placeholder="owner@pharmacy.com">
                    <div class="form-hint">Used for High-Risk batch expiration email alerts when notifications are enabled below.</div>
                </div>

                <?php if (!empty($isAdmin)): ?>
                    <div class="form-group">
                        <label for="settings-role" class="form-label">Role</label>
                        <select id="settings-role" name="role" class="select">
                            <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="pharmacist" <?= $user['role'] === 'pharmacist' ? 'selected' : '' ?>>Pharmacist</option>
                            <option value="cashier" <?= $user['role'] === 'cashier' ? 'selected' : '' ?>>Cashier</option>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <input type="text" class="input input-readonly" value="<?= htmlspecialchars(ucfirst($user['role'])) ?>" readonly>
                    </div>
                <?php endif; ?>

                <div class="form-group settings-checkbox-group">
                    <label class="checkbox-label" for="settings-receive-alerts">
                        <input type="checkbox" id="settings-receive-alerts" name="receive_expiry_alerts" value="1" <?= !empty($user['receive_expiry_alerts']) ? 'checked' : '' ?>>
                        <span>Receive Expiration Alert Emails</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Change Password</h2>
                <span class="card-subtitle">Optional</span>
            </div>
            <div class="card-body">
                <p class="text-secondary text-small form-group">
                    Leave all password fields blank to keep your current password.
                </p>

                <div class="form-group">
                    <label for="settings-current-password" class="form-label">Current Password</label>
                    <input type="password" id="settings-current-password" name="current_password" class="input" autocomplete="current-password">
                </div>

                <div class="form-group">
                    <label for="settings-new-password" class="form-label">New Password</label>
                    <input type="password" id="settings-new-password" name="new_password" class="input" minlength="6" autocomplete="new-password">
                    <div class="form-hint">Minimum 6 characters.</div>
                </div>

                <div class="form-group">
                    <label for="settings-confirm-password" class="form-label">Confirm New Password</label>
                    <input type="password" id="settings-confirm-password" name="confirm_password" class="input" minlength="6" autocomplete="new-password">
                </div>
            </div>
        </div>
    </div>

    <div class="settings-actions">
        <button type="submit" class="btn btn-primary">Save Settings</button>
    </div>
</form>

<?php if (!empty($isAdmin)): ?>
    <div class="settings-admin-section">
        <div class="page-header">
            <div>
                <h2 class="page-title">User Management</h2>
                <p class="page-subtitle">Create new staff accounts and manage user roles.</p>
            </div>
        </div>

        <div class="grid-2-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Create New Account</h3>
                    <span class="card-subtitle">Admin only</span>
                </div>
                <div class="card-body">
                    <form method="POST" action="<?= BASE_URL ?>/index.php?r=settings/create_user">
                        <div class="form-group">
                            <label for="new-user-full-name" class="form-label">Full Name *</label>
                            <input type="text" id="new-user-full-name" name="full_name" class="input" required placeholder="e.g. Maria Santos, RPh">
                        </div>

                        <div class="form-group">
                            <label for="new-user-username" class="form-label">Username *</label>
                            <input type="text" id="new-user-username" name="username" class="input" required placeholder="e.g. msantos">
                        </div>

                        <div class="form-group">
                            <label for="new-user-email" class="form-label">Email Address</label>
                            <input type="email" id="new-user-email" name="email" class="input" placeholder="staff@pharmacy.com">
                        </div>

                        <div class="grid-form-2">
                            <div class="form-group">
                                <label for="new-user-role" class="form-label">Role *</label>
                                <select id="new-user-role" name="role" class="select" required>
                                    <option value="pharmacist">Pharmacist</option>
                                    <option value="cashier">Cashier</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="new-user-password" class="form-label">Password *</label>
                                <input type="password" id="new-user-password" name="password" class="input" required minlength="6" autocomplete="new-password">
                            </div>
                        </div>

                        <div class="settings-actions">
                            <button type="submit" class="btn btn-primary">Create Account</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Manage Existing Accounts</h3>
                    <span class="card-subtitle"><?= count($allUsers ?? []) ?> user(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($allUsers)): ?>
                                <tr>
                                    <td colspan="5" class="table-empty">No user accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($allUsers as $u): ?>
                                    <tr>
                                        <td><span class="text-bold"><?= htmlspecialchars($u['full_name']) ?></span></td>
                                        <td><code><?= htmlspecialchars($u['username']) ?></code></td>
                                        <td class="text-small text-secondary"><?= !empty($u['email']) ? htmlspecialchars($u['email']) : '-' ?></td>
                                        <td colspan="2">
                                            <form method="POST" action="<?= BASE_URL ?>/index.php?r=settings/update_role" class="role-update-form">
                                                <input type="hidden" name="target_user_id" value="<?= (int)$u['id'] ?>">
                                                <select name="role" class="select select-compact" aria-label="Role for <?= htmlspecialchars($u['username']) ?>">
                                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                                    <option value="pharmacist" <?= $u['role'] === 'pharmacist' ? 'selected' : '' ?>>Pharmacist</option>
                                                    <option value="cashier" <?= $u['role'] === 'cashier' ? 'selected' : '' ?>>Cashier</option>
                                                </select>
                                                <button type="submit" class="btn btn-secondary btn-sm">Update Role</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
