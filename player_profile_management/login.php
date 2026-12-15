<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$pageTitle = 'Login';
$appToast = consumeAppToast();
$error = '';

try {
    ensureDefaultUsersTable();
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'Login is temporarily unavailable. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';

    try {
        $authenticated = $error === '' && loginUser($username, $password);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $authenticated = false;
        $error = 'Login is temporarily unavailable. Please try again later.';
    }

    if ($authenticated) {
        try {
            $user = currentUser();
            ensureUserActionLogsTable($pdo);
            $pdo->beginTransaction();

            logUserAction('login', 'user_session', $user['id'] ?? $user['username'], null, [
                'username' => $user['username'] ?? '',
                'user_type' => $user['user_type'] ?? 'user',
                'sports_type' => $user['sports_type'] ?? ''
            ]);

            $pdo->commit();
            
            redirectWithToast('index.php', 'Signed in successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'Unable to record the sign-in action. Please try again.';
        }
    } elseif ($error === '') {
        $error = 'Invalid username or password.';
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Player Profile Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        body.login-standalone {
            min-height: 100vh;
            display: grid;
            place-items: center;
            margin: 0;
            padding: 1.5rem;
            background: linear-gradient(135deg, #f3f6fb 0%, #e8eef8 100%);
        }
        .login-shell { width: min(100%, 440px); }
        .login-brand { color: #23395d; }
        .login-logo {
            display: block;
            width: 76px;
            height: 76px;
            margin: 0 auto 1rem;
            padding: 0.35rem;
            border: 3px solid #fff;
            border-radius: 50%;
            background: #fff;
            object-fit: cover;
            box-shadow: 0 0.25rem 0.75rem rgb(35 57 93 / 15%);
        }
        .login-card { border: 0; border-radius: 1rem; }
        .login-icon {
            display: inline-grid;
            width: 4.25rem;
            height: 4.25rem;
            place-items: center;
            border-radius: 50%;
            color: #fff;
            background: #23395d;
            font-size: 1.75rem;
        }
    </style>

</head>
<body class="login-standalone">
<?php require __DIR__ . '/includes/loader.php'; ?>
<?php if ($appToast !== null): ?>
    <div id="appToastMessage" data-toast-message="<?= e($appToast['message']) ?>"
         data-toast-type="<?= e($appToast['type']) ?>" hidden></div>
<?php endif; ?>
<main class="login-shell">
    <div class="text-center mb-4 login-brand">
        <img src="assets/uploads/logo.png" alt="" class="login-logo">
        <div class="fw-bold fs-5">Player Profile Management System</div>
        <div class="text-secondary">Secure sign in</div>
    </div>

    <section class="card login-card shadow-lg">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <!-- <span class="login-icon mb-3" aria-hidden="true"><i class="bi bi-person-lock"></i></span> -->
                <h1 class="h3 fw-bold mb-1">User Login</h1>
                <p class="text-secondary mb-0">Sign in to continue to the system.</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input id="username" type="text" name="username" class="form-control form-control-lg"
                           autocomplete="username" required autofocus placeholder="Enter username">
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <input id="password" type="password" name="password" class="form-control form-control-lg"
                           autocomplete="current-password" required placeholder="Enter password">
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">
                    <i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>Sign In
                </button>
            </form>
        </div>
    </section>

    <footer class="text-center text-secondary small mt-4">
        Player Profile Management System &middot; &copy; <?= date('Y') ?> Army HQ, Bhadrakali
    </footer>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
