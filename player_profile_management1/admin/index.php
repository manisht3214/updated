<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireAdmin('../login.php');
ensureDefTeamsSchema($pdo);

$pageTitle = "Administration";
$navActive = 'admin';

$addUserCsrfToken = $_SESSION['add_user_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_user_csrf_token'] = $addUserCsrfToken;
$addUserError = '';
$addUserModalOpen = false;
$addUserValues = [
    'name' => '',
    'username' => '',
    'user_type' => 'user'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $addUserModalOpen = true;
    foreach (['name', 'username', 'user_type'] as $field) {
        $value = $_POST[$field] ?? '';
        $addUserValues[$field] = is_string($value) ? trim($value) : '';
    }

    $passwordInput = $_POST['password'] ?? '';
    $password = is_string($passwordInput) ? $passwordInput : '';

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($addUserCsrfToken, $_POST['csrf_token'])
    ) {
        $addUserError = 'The request could not be verified. Please try again.';
    } elseif ($addUserValues['username'] === '' || $password === '') {
        $addUserError = 'Username and password are required.';
    } elseif (!in_array($addUserValues['user_type'], ['admin', 'user'], true)) {
        $addUserError = 'Choose a valid user type.';
    } else {
        try {
            if (!registerUser(
                $addUserValues['username'],
                $password,
                $addUserValues['user_type'],
                $addUserValues['name']
            )) {
                $addUserError = 'That username already exists or is invalid.';
            } else {
                redirectWithToast('index.php', 'User account created successfully.');
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $addUserError = 'Unable to create and record the user account. Please try again.';
        }
    }
}

$counts = [
    'Sports' => $pdo->query("SELECT COUNT(*) FROM tbl_sports")->fetchColumn(),
    'People' => $pdo->query("SELECT COUNT(*) FROM tbl_player")->fetchColumn(),
    'Teams' => $pdo->query("SELECT COUNT(*) FROM def_teams WHERE is_active = 'Y'")->fetchColumn(),
    'Organizations' => $pdo->query("SELECT COUNT(*) FROM def_organizations")->fetchColumn()
];

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-2">Directory overview</h2>
<p class="text-secondary mb-4">Current counts for records managed in the sports directory.</p>

<div class="d-flex justify-content-end mb-3">
    <button type="button" class="btn btn-primary"
            data-bs-toggle="modal" data-bs-target="#addUserModal">
        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Add User
    </button>
</div>
<hr class="admin-section-divider">

<div class="admin-count-grid mb-3">
    <div class="row g-3">
        <?php
        $countIcons = [
            'Sports' => 'bi-trophy',
            'People' => 'bi-people',
            'Teams' => 'bi-shield-check',
            'Organizations' => 'bi-building'
        ];
        foreach ($counts as $label => $count):
        ?>
            <div class="admin-count-column">
                <div class="admin-count-card">
                    <span class="admin-count-icon" aria-hidden="true">
                        <i class="bi <?= e($countIcons[$label]) ?>"></i>
                    </span>
                    <div>
                        <div class="admin-count-value"><?= (int)$count ?></div>
                        <div class="admin-count-label"><?= e($label) ?></div>
                        <div class="admin-count-caption">Currently recorded</div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="modal fade" id="addUserModal" tabindex="-1"
     aria-labelledby="addUserModalLabel" aria-hidden="true"
     <?= $addUserModalOpen ? 'data-open-on-load="true"' : '' ?>>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php" class="modal-form-scroll">
                <input type="hidden" name="add_user" value="1">
                <input type="hidden" name="csrf_token" value="<?= e($addUserCsrfToken) ?>">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="addUserModalLabel">Add User</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($addUserError !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?= e($addUserError) ?></div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label for="addUserName" class="form-label">Full Name</label>
                        <input type="text" id="addUserName" name="name" class="form-control"
                               value="<?= e($addUserValues['name']) ?>" autocomplete="name">
                    </div>
                    <div class="mb-3">
                        <label for="addUserType" class="form-label">User Type</label>
                        <select id="addUserType" name="user_type" class="form-select" required>
                            <option value="user" <?= $addUserValues['user_type'] === 'user' ? 'selected' : '' ?>>User</option>
                            <option value="admin" <?= $addUserValues['user_type'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="addUsername" class="form-label">Username *</label>
                        <input type="text" id="addUsername" name="username" class="form-control"
                               value="<?= e($addUserValues['username']) ?>" autocomplete="username" required>
                    </div>
                    <div>
                        <label for="addUserPassword" class="form-label">Password *</label>
                        <input type="password" id="addUserPassword" name="password" class="form-control"
                               autocomplete="new-password" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Save User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
