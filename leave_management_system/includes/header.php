<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(($pageTitle ?? 'Dashboard') . ' | Leave Management System', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="../assets/css/bootstrap_css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php foreach (($extraStylesheets ?? []) as $stylesheet): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($stylesheet, ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
</head>
<body class="dashboard-body">
    <header class="dashboard-topbar">
        <a class="dashboard-brand" href="dashboard.php">
            <span class="dashboard-brand-icon" aria-hidden="true"><img src="../assets/Uploades/images.png" alt=""></span>
            <span>Leave Management System</span>
        </a>
        <div class="dashboard-user">
            <img class="dashboard-user-avatar" src="../assets/Uploades/avatar.PNG" alt="Admin avatar">
            <span><?= htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8') ?></span>
            <a class="dashboard-logout" href="logout.php" title="Logout">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                <span>Logout</span>
            </a>
        </div>
    </header>