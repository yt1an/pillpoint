<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Sign In') ?> - PillPoint</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/css/style.css">
</head>
<body class="login-body">
    <main class="login-wrapper">
        <div class="card login-card">
            <div class="login-header">
                <div class="brand-logo-slot login-logo-slot">
                    <img src="<?= BASE_URL ?>/images/logo.png" alt="PillPoint Logo" class="login-logo" onerror="this.classList.add('is-missing')">
                </div>
                <h1 class="login-title">PillPoint</h1>
                <p class="login-subtitle">Pharmacy Management</p>
            </div>

            <div class="card-body">
                <?php if (!empty($error)): ?>
                    <div class="alert-box alert-box-danger login-error" role="alert">
                        <span class="alert-text"><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= BASE_URL ?>/index.php?r=auth/authenticate">
                    <div class="form-group">
                        <label for="login-username" class="form-label">Username</label>
                        <input type="text" id="login-username" name="username" class="input" value="<?= htmlspecialchars($username ?? '') ?>" required autofocus autocomplete="username">
                    </div>

                    <div class="form-group">
                        <label for="login-password" class="form-label">Password</label>
                        <input type="password" id="login-password" name="password" class="input" required autocomplete="current-password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-full">Sign In</button>
                </form>

                <div class="login-help">
                    <div class="login-help-title">Default Accounts</div>
                    <div class="login-help-row">Admin: <code>admin</code> / <code>admin123</code></div>
                    <div class="login-help-row">Cashier: <code>cashier</code> / <code>cash123</code></div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
