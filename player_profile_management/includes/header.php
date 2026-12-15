<?php
$basePath = str_contains($_SERVER['SCRIPT_NAME'], '/admin/') ? '../' : '';
$baseRoot = "http://localhost/player_profile_management";
$pageTitle = $pageTitle ?? 'Sports Directory';
$currentUser = currentUser();
$appToast = consumeAppToast();
$navActive = $navActive ?? basename($_SERVER['SCRIPT_NAME'], '.php');
$headingIcons = [
    'index' => 'bi-speedometer2',
    'players' => 'bi-people-fill',
    'sports' => 'bi-trophy-fill',
    'sport' => 'bi-trophy-fill',
    'listing' => 'bi-trophy-fill',
    'teams' => 'bi-people-fill',
    'profile_lists' => 'bi-person-vcard-fill',
    'injured_sportsmen' => 'bi-heart-pulse-fill',
    'admin' => 'bi-gear-fill',
    'add-users' => 'bi-person-plus-fill',
    'add-person' => 'bi-person-plus-fill'
];
$pageHeadingIcon = $headingIcons[$navActive] ?? 'bi-grid-1x2-fill';

function navActive($target) {
    global $navActive;
    return str_replace(['-', '_'], '', $navActive) === str_replace(['-', '_'], '', $target) ? ' active' : '';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Player Profile Management System</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@300;400;600;700&display=swap">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="<?= $basePath ?>assets/css/style.css?v=<?= (int)filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= $basePath ?>assets/css/nepaliDatePicker.min.css" rel="stylesheet">
</head>
<body>
<?php require __DIR__ . '/loader.php'; ?>
<?php if ($appToast !== null): ?>
    <div id="appToastMessage" data-toast-message="<?= e($appToast['message']) ?>"
         data-toast-type="<?= e($appToast['type']) ?>" hidden></div>
<?php endif; ?>
<div class="wrapper">

    <!-- Navbar -->
    <nav class="main-header navbar navbar-expand navbar-dark">
        <div class="container">
            <button class="btn btn-link text-white p-2 d-lg-none sidebar-toggle"
                    type="button"
                    data-widget="sidebar"
                    aria-label="Open navigation menu"
                    aria-controls="mainSidebar"
                    aria-expanded="false">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            <a class="navbar-brand" href="<?= $basePath ?>index.php">
                <img src="<?= $basePath ?>assets/uploads/logo.png" alt="Logo" class="brand-image">
                <span class="brand-text fw-bold">Player Profile Management System</span>
            </a>

            <ul class="navbar-nav ms-auto list-unstyled">
                <?php if (isLoggedIn()): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle user-menu-link" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="user-avatar"><img src="<?= $baseRoot ?>/assets/uploads/avatar.PNG" alt="Profile"></span>
                            <span class="user-name"><?= e($currentUser['name'] ?? 'User') ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item text-muted small d-block px-4"><i class="bi bi-person-circle"></i><?= e(ucfirst($currentUser['user_type'] ?? 'user')) ?></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= $basePath ?>password.php"><i class="bi bi-key me-2"></i> Change Password</a></li>
                            <li><a class="dropdown-item" href="<?= $basePath ?>logout.php"><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-sm btn-primary ms-2" href="<?= $basePath ?>login.php">Login</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>
    <!-- /.navbar -->

    <!-- Main Sidebar -->
    <aside class="main-sidebar sidebar-dark-primary elevation-4" id="mainSidebar" aria-label="Main navigation">
        <a href="<?= $basePath ?>index.php" class="brand-link" aria-label="Player Profile Management System">
            <!-- <img src="<?= $basePath ?>assets/uploads/logo.png" alt="Logo" class="brand-image"> -->
             <i class="nav-icon bi bi-house-fill text-white"></i>
            <span class="brand-text fw-bold">P P M S</span>
        </a>
        <button class="btn btn-link text-white p-2 d-lg-none position-absolute top-0 end-0 me-2 mt-2 sidebar-close"
                type="button"
                data-widget="sidebar-close"
                aria-label="Close navigation menu">
            <i class="bi bi-x-lg"></i>
        </button>
        <div class="sidebar">
            <nav class="mt-3">
                <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="list">
                    <li class="nav-item">
                        <a href="<?= $basePath ?>index.php" class="nav-link<?= navActive('index') ?>">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                  
                    <li class="nav-item">
                        <a href="<?= $basePath ?>sports.php" class="nav-link<?= navActive('sports') ? navActive('sports') : navActive('sport') ?>">
                            <i class="nav-icon bi bi-trophy"></i>
                            <p>Sports Directory</p>
                        </a>
                    </li>
                   
                   
                    <li class="nav-item">
                        <a href="<?= $basePath ?>players.php" class="nav-link<?= navActive('players') ?>">
                            <i class="nav-icon bi bi-search"></i>
                            <p>Sportsman Directory</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= $basePath ?>injured_sportsmen.php" class="nav-link<?= navActive('injured_sportsmen') ?>">
                            <i class="nav-icon bi bi-heart-pulse"></i>
                            <p>Injured Sportsman</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= $basePath ?>teams.php" class="nav-link<?= navActive('teams') ?>">
                            <i class="nav-icon bi bi-shield"></i>
                            <p>Team-Club Directory</p>
                        </a>
                    </li>
                    <?php if (isUserManager()): ?>
                        <li class="nav-item">
                            <a href="<?= $basePath ?>admin/index.php" class="nav-link<?= navActive('admin') ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Administration</p>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </aside>
    <!-- /.main-sidebar -->
    <button class="sidebar-backdrop" type="button" data-widget="sidebar-backdrop" aria-label="Close navigation menu" hidden></button>

    Content Wrapper
    <div class="content-wrapper">
        <!-- Content Header -->
        <div class="content-header">
            <div class="container-fluid">
                <?php if ($navActive === 'index'): ?>
                    <div class="dashboard-header-content">
                        <h1 class="m-0 dashboard-page-heading">
                            <span class="page-heading-icon" aria-hidden="true">
                                <i class="bi <?= e($pageHeadingIcon) ?>"></i>
                            </span>
                            <span><?= e($pageTitle) ?></span>
                        </h1>
                        <form action="<?= $basePath ?>players.php" method="GET" class="dashboard-search-form" role="search">
                            <label class="visually-hidden" for="dashboardPlayerSearch">Search players</label>
                            <div class="input-group">
                                <input id="dashboardPlayerSearch" type="search" name="q" class="form-control"
                                       placeholder="Search players, sports, or teams">
                                <button class="btn btn-primary" type="submit">
                                    <i class="bi bi-search me-1" aria-hidden="true"></i> Search
                                </button>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="row mb-2 align-items-center">
                        <div class="col-12">
                            <h1 class="m-0 page-heading">
                                <span class="page-heading-icon" aria-hidden="true">
                                    <i class="bi <?= e($pageHeadingIcon) ?>"></i>
                                </span>
                                <span><?= e($pageTitle) ?></span>
                            </h1>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <!-- /.content-header -->

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
