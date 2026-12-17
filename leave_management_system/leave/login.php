<?php
session_start();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginUsername = trim($_POST['username'] ?? '');
    $loginPassword = $_POST['password'] ?? '';

    if ($loginUsername === '' || $loginPassword === '') {
        $error = 'Username and password are required.';
    } else {
        require_once __DIR__ . '/../config/database.php';

        $statement = $pdo->prepare(
            'SELECT id, username, password FROM tbl_user WHERE username = :username LIMIT 1'
        );
        $statement->execute(['username' => $loginUsername]);
        $user = $statement->fetch();

        if ($user && $loginPassword === $user['password']) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            header('Location: dashboard.php');
            exit;
        }

        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Leave Management System</title>
    <link rel="stylesheet" href="../assets/css/bootstrap_css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <main class="login-page">
        <section class="login-card" aria-labelledby="login-title">
            <div class="login-icon" aria-hidden="true">
                <img src="../assets/Uploades/images.png" alt="">
            </div>
            <p class="login-eyebrow">LEAVE MANAGEMENT SYSTEM</p>
            <h1 id="login-title">Welcome to Software Department</h1>
            <p class="login-description">Sign in to continue to your account.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="post">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input
                        class="form-control"
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter your username"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-input-wrapper">
                        <input
                            class="form-control"
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >
                        <button class="password-toggle" type="button" id="password-toggle" aria-label="Show password" aria-controls="password" aria-pressed="false">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button class="btn btn-primary btn-block login-button" type="submit">
                    <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                    <span>Sign in</span>
                </button>
            </form>

            <p class="login-footer">Please contact your administrator if you need help signing in.</p>
        </section>
    </main>
    <script>
    document.getElementById('password-toggle').addEventListener('click', function () {
        var passwordInput = document.getElementById('password');
        var icon = this.querySelector('i');
        var isVisible = passwordInput.type === 'password';

        passwordInput.type = isVisible ? 'text' : 'password';
        icon.classList.toggle('bi-eye', !isVisible);
        icon.classList.toggle('bi-eye-slash', isVisible);
        this.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
        this.setAttribute('aria-pressed', String(isVisible));
    });
    </script>
</body>
</html>