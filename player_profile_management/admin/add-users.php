<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireAdmin('../login.php');

$pageTitle = 'Add User';
$error = '';
$csrfToken = $_SESSION['add_user_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_user_csrf_token'] = $csrfToken;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameInput = $_POST['name'] ?? '';
    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $userTypeInput = $_POST['user_type'] ?? 'user';
    $name = is_string($nameInput) ? trim($nameInput) : '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $userType = is_string($userTypeInput) ? $userTypeInput : '';

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'The request could not be verified. Please try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } elseif (!in_array($userType, ['admin', 'user'], true)) {
        $error = 'Choose a valid user type.';
    } else {
        $created = false;
        try {
            $created = registerUser($username, $password, $userType, $name);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'Unable to create and record the user account. Please try again.';
        }

        if ($error === '') {
            if (!$created) {
                $error = 'That username already exists or is invalid.';
            } else {
                redirectWithToast('index.php', 'User account created successfully.');
            }
        }
    }
}

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-4">Add User</h2>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="name" class="form-control" placeholder="Jane Doe">
                </div>

                <div class="col-md-6">
                    <label class="form-label">User Type</label>
                    <select name="user_type" class="form-select">
                        <option value="user">User</option>
                        <option value="admin">Admin</option>
                      
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>

                <div class="col-12">
                    <button class="btn btn-primary">
                        <i class="bi bi-person-plus me-2"></i> Save User
                    </button>
                    <a href="index.php" class="btn btn-light ms-2">Back to Admin</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
