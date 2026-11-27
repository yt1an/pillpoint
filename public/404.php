<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>404 Not Found - PillPoint</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/css/style.css">
</head>
<body>
    <div class="error-container">
        <div class="card error-card">
            <div class="card-body">
                <h1 class="page-title">Page Not Found</h1>
                <p class="error-desc">
                    <?= $msg ?? 'The requested page or endpoint could not be located.' ?>
                </p>
                <a href="<?= BASE_URL ?>/index.php?r=dashboard" class="btn btn-primary">Return to Dashboard</a>
            </div>
        </div>
    </div>
</body>
</html>
