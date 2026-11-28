<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'PillPoint') ?> - Pharmacy System</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/css/style.css">
</head>
<body class="app-body">
    <div class="app-shell">
        <aside class="sidebar">
            <div class="sidebar-header">
                <a href="<?= BASE_URL ?>/index.php?r=dashboard" class="sidebar-brand">
                    <div class="sidebar-brand-row">
                        <div class="brand-logo-slot">
                            <img src="<?= BASE_URL ?>/images/logo.png" alt="PillPoint Logo" class="sidebar-logo" onerror="this.classList.add('is-missing')">
                        </div>
                        <div class="sidebar-brand-text">
                            <span class="sidebar-brand-title">PillPoint</span>
                            <span class="sidebar-brand-subtitle">Pharmacy Management</span>
                        </div>
                    </div>
                </a>
            </div>

            <nav class="sidebar-nav">
                <a href="<?= BASE_URL ?>/index.php?r=dashboard" class="sidebar-link <?= ($activeNav ?? '') === 'dashboard' ? 'active' : '' ?>">
                    Dashboard
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=pos" class="sidebar-link <?= ($activeNav ?? '') === 'pos' ? 'active' : '' ?>">
                    Point of Sale
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=sales" class="sidebar-link <?= ($activeNav ?? '') === 'sales' ? 'active' : '' ?>">
                    Sales History
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=reports" class="sidebar-link <?= ($activeNav ?? '') === 'reports' ? 'active' : '' ?>">
                    Sales Reports
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=inventory" class="sidebar-link <?= ($activeNav ?? '') === 'inventory' ? 'active' : '' ?>">
                    Inventory
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=inventory/risk" class="sidebar-link <?= ($activeNav ?? '') === 'risk' ? 'active' : '' ?>">
                    Expiry Check
                </a>
                <a href="<?= BASE_URL ?>/index.php?r=settings" class="sidebar-link <?= ($activeNav ?? '') === 'settings' ? 'active' : '' ?>">
                    Account Settings
                </a>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <div class="user-avatar">
                        <?php if (!empty($currentUser['profile_picture'])): ?>
                            <img src="<?= BASE_URL ?>/<?= htmlspecialchars($currentUser['profile_picture']) ?>" alt="Profile Picture" class="user-avatar-img">
                        <?php else: ?>
                            <?= strtoupper(substr($currentUser['username'] ?? 'U', 0, 1)) ?>
                        <?php endif; ?>
                    </div>
                    <div class="user-details">
                        <div class="user-name"><?= htmlspecialchars($currentUser['full_name'] ?? 'Staff') ?></div>
                        <div class="user-role"><?= htmlspecialchars($currentUser['role'] ?? 'Staff') ?></div>
                    </div>
                </div>
                <a href="<?= BASE_URL ?>/index.php?r=auth/logout" class="sidebar-logout-link">Logout</a>
            </div>
        </aside>

        <div class="main-content-area">
            <main class="main-wrapper">
                <?= $content ?>
            </main>

            <footer class="footer">
                PillPoint Pharmacy Management System
            </footer>
        </div>
    </div>

    <script>
        const APP_BASE_URL = "<?= BASE_URL ?>";
    </script>
    <?php if (!empty($loadChartJs)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@latest/dist/chart.umd.min.js"></script>
    <?php endif; ?>
    <script src="<?= BASE_URL ?>/js/app.js"></script>
</body>
</html>
