<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireUserManagementAccess('../login.php');
ensureDefaultUsersTable();
ensureDefTeamsSchema($pdo);

$pageTitle = "Administration";
$navActive = 'admin';
$actorUserType = (string)currentUser()['user_type'];
$userTypeRows = $pdo->query("
    SELECT id, user_type, is_active
    FROM def_usertype
    ORDER BY id
")->fetchAll();
$userTypeLabels = [];
$activeUserTypes = [];
foreach ($userTypeRows as $userTypeRow) {
    $typeId = (string)$userTypeRow['id'];
    $userTypeLabels[$typeId] = ucwords(str_replace('_', ' ', (string)$userTypeRow['user_type']));
    if ((string)$userTypeRow['is_active'] === 'Y') {
        $activeUserTypes[] = $userTypeRow;
    }
}

$userManagementCsrfToken = $_SESSION['user_management_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['user_management_csrf_token'] = $userManagementCsrfToken;
$addUserError = '';
$addUserModalOpen = false;
$addUserValues = [
    'name' => '',
    'username' => '',
    'user_type' => $actorUserType === '2' ? '3' : '2',
    'sports_type' => ''
];
$availableSports = $pdo->query("
    SELECT id, name
    FROM tbl_sports
    WHERE status = 1
    ORDER BY name
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $addUserModalOpen = true;
    foreach (['name', 'username', 'user_type', 'sports_type'] as $field) {
        $value = $_POST[$field] ?? '';
        $addUserValues[$field] = is_string($value) ? trim($value) : '';
    }

    $passwordInput = $_POST['password'] ?? '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $activeUserTypeIds = array_map(static function ($userTypeRow) {
        return (string)$userTypeRow['id'];
    }, $activeUserTypes);
    $allowedUserTypes = $actorUserType === '1'
        ? $activeUserTypeIds
        : (in_array('3', $activeUserTypeIds, true) ? ['3'] : []);

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($userManagementCsrfToken, $_POST['csrf_token'])
    ) {
        $addUserError = 'The request could not be verified. Please try again.';
    } elseif ($addUserValues['username'] === '' || $password === '') {
        $addUserError = 'Username and password are required.';
    } elseif (strlen($addUserValues['username']) > 100 || preg_match('/\s/', $addUserValues['username'])) {
        $addUserError = 'Username must be 100 characters or fewer and cannot contain spaces.';
    } elseif (strlen(trim($password)) < 8) {
        $addUserError = 'Password must be at least 8 characters long.';
    } elseif (!in_array($addUserValues['user_type'], $allowedUserTypes, true)) {
        $addUserError = 'Choose a valid user type.';
    } elseif ($addUserValues['user_type'] === '3' && $addUserValues['sports_type'] === '') {
        $addUserError = 'Choose a sport for a sports-specific user.';
    } else {
        try {
            if (!registerUser(
                $addUserValues['username'],
                $password,
                $addUserValues['user_type'],
                $addUserValues['name'],
                $addUserValues['sports_type']
            )) {
                $duplicateUserStmt = $pdo->prepare("
                    SELECT COUNT(*) FROM users WHERE username = ?
                ");
                $duplicateUserStmt->execute([strtolower($addUserValues['username'])]);
                $addUserError = (int)$duplicateUserStmt->fetchColumn() > 0
                    ? 'That username is already in use. Choose another username.'
                    : 'Unable to create the account. Check the selected user type and sport.';
            } else {
                redirectWithToast('index.php', 'User account created successfully.');
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $addUserError = 'Unable to create and record the user account. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_user'])) {
    $idInput = $_POST['id'] ?? '';
    $userId = is_string($idInput) && ctype_digit($idInput) ? (int)$idInput : 0;
    $passwordInput = $_POST['new_password'] ?? '';
    $newPassword = is_string($passwordInput) ? $passwordInput : '';
    $targetStmt = $pdo->prepare("SELECT id, username, user_type, status FROM users WHERE id = ? LIMIT 1");
    $targetStmt->execute([$userId]);
    $targetUser = $targetStmt->fetch();

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($userManagementCsrfToken, $_POST['csrf_token'])
    ) {
        redirectWithToast('index.php', 'The request could not be verified. Please try again.', 'error');
    } elseif (!$targetUser || !canManageUserAccount($targetUser)) {
        http_response_code($targetUser ? 403 : 404);
        exit($targetUser ? 'Access denied.' : 'User not found.');
    } elseif (strlen($newPassword) < 8) {
        redirectWithToast('index.php', 'Password must be at least 8 characters long.', 'error');
    }

    try {
        ensureUserActionLogsTable($pdo);
        $pdo->beginTransaction();
        $resetStmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $resetStmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        logUserAction('password_reset', 'user', $userId, null, [
            'username' => $targetUser['username'],
            'user_type' => $targetUser['user_type']
        ]);
        $pdo->commit();
        redirectWithToast('index.php', 'Password reset successfully.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        redirectWithToast('index.php', 'Unable to reset the password. Please try again.', 'error');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_user_status'])) {
    $idInput = $_POST['id'] ?? '';
    $userId = is_string($idInput) && ctype_digit($idInput) ? (int)$idInput : 0;
    $targetStmt = $pdo->prepare("SELECT id, username, user_type, status FROM users WHERE id = ? LIMIT 1");
    $targetStmt->execute([$userId]);
    $targetUser = $targetStmt->fetch();

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($userManagementCsrfToken, $_POST['csrf_token'])
    ) {
        redirectWithToast('index.php', 'The request could not be verified. Please try again.', 'error');
    } elseif (!$targetUser || !canManageUserAccount($targetUser)) {
        http_response_code($targetUser ? 403 : 404);
        exit($targetUser ? 'Access denied.' : 'User not found.');
    } elseif ((int)$targetUser['id'] === (int)currentUser()['id']) {
        redirectWithToast('index.php', 'You cannot deactivate your own account.', 'error');
    }

    $newStatus = $targetUser['status'] === 'active' ? 'inactive' : 'active';
    try {
        ensureUserActionLogsTable($pdo);
        $pdo->beginTransaction();
        $statusStmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
        $statusStmt->execute([$newStatus, $userId]);
        logUserAction('update', 'user_status', $userId, [
            'username' => $targetUser['username'],
            'status' => $targetUser['status']
        ], [
            'username' => $targetUser['username'],
            'status' => $newStatus
        ]);
        $pdo->commit();
        redirectWithToast('index.php', $newStatus === 'active' ? 'User activated.' : 'User deactivated.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        redirectWithToast('index.php', 'Unable to change user status. Please try again.', 'error');
    }
}

$usersSql = "
    SELECT u.id, u.username, u.full_name, u.user_type, u.sports_type, u.status, u.created_at,
           s.name AS sport_name
    FROM users u
    LEFT JOIN tbl_sports s ON s.id = u.sports_type
";
if ($actorUserType === '2') {
    $usersSql .= " WHERE u.user_type = '3'";
}
$usersSql .= " ORDER BY u.created_at DESC, u.id DESC";
$users = $pdo->query($usersSql)->fetchAll();

$counts = [
    'Sports' => $pdo->query("SELECT COUNT(*) FROM tbl_sports")->fetchColumn(),
    'People' => $pdo->query("SELECT COUNT(*) FROM tbl_player")->fetchColumn(),
    'Teams' => $pdo->query("SELECT COUNT(*) FROM def_teams WHERE is_active = 'Y'")->fetchColumn(),
    'Organizations' => $pdo->query("SELECT COUNT(*) FROM def_organizations")->fetchColumn()
];

require_once dirname(__DIR__, 1) . '/includes/header.php';
?>

<h2 class="fw-bold mb-2">Directory overview</h2>
<p class="text-secondary mb-4">Current counts for records managed in the sports directory.</p>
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

<div class="card border-0 shadow-sm rounded-4 mt-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <div>
            <h2 class="h5 fw-bold mb-0">User Management</h2>
            <span class="small text-secondary">Manage accounts and access status.</span>
        </div>
        <button type="button" class="btn btn-primary"
                data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Add User
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">Username</th>
                    <th scope="col">User type</th>
                    <th scope="col">Sport</th>
                    <th scope="col">Status</th>
                    <th scope="col">Created</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= e($user['full_name'] ?: '-') ?></td>
                        <td><?= e($user['username']) ?></td>
                        <td><?= e($userTypeLabels[(string)$user['user_type']] ?? 'Unknown') ?></td>
                        <td><?= e($user['sport_name'] ?? '-') ?></td>
                        <td>
                            <span class="badge <?= $user['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                <?= e(ucfirst($user['status'])) ?>
                            </span>
                        </td>
                        <td><?= e(date('Y-m-d', strtotime($user['created_at']))) ?></td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    data-bs-toggle="modal" data-bs-target="#resetUserModal"
                                    data-user-id="<?= (int)$user['id'] ?>"
                                    data-username="<?= e($user['username']) ?>">
                                <i class="bi bi-key" aria-hidden="true"></i>
                                <span class="d-none d-lg-inline ms-1">Reset</span>
                            </button>
                            <a class="btn btn-sm btn-outline-primary"
                               href="edit-user.php?id=<?= (int)$user['id'] ?>">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                <span class="d-none d-lg-inline ms-1">Edit</span>
                            </a>
                            <form method="POST" action="index.php" class="d-inline"
                                  data-swal-confirm
                                  data-swal-title="<?= $user['status'] === 'active' ? 'Deactivate' : 'Activate' ?> <?= e($user['username']) ?>?"
                                  data-swal-text="This changes the account status and does not delete the account.">
                                <input type="hidden" name="toggle_user_status" value="1">
                                <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($userManagementCsrfToken) ?>">
                                <button type="submit" class="btn btn-sm <?= $user['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                    <?= (int)$user['id'] === (int)currentUser()['id'] ? 'disabled' : '' ?>>
                                    <i class="bi bi-person-slash" aria-hidden="true"></i>
                                    <span class="d-none d-lg-inline ms-1">
                                        <?= $user['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </span>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">No users found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="addUserModal" tabindex="-1"
     aria-labelledby="addUserModalLabel" aria-hidden="true"
     <?= $addUserModalOpen ? 'data-open-on-load="true"' : '' ?>>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php" class="modal-form-scroll">
                <input type="hidden" name="add_user" value="1">
                <input type="hidden" name="csrf_token" value="<?= e($userManagementCsrfToken) ?>">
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
                               value="<?= e($addUserValues['name']) ?>" autocomplete="name" maxlength="150">
                    </div>
                    <div class="mb-3">
                        <?php if ($actorUserType === '1'): ?>
                            <label for="addUserType" class="form-label">User Type</label>
                            <select id="addUserType" name="user_type" class="form-select"
                                    data-native-select="true" required>
                                <?php foreach ($activeUserTypes as $userTypeRow): ?>
                                    <option value="<?= (int)$userTypeRow['id'] ?>"
                                        <?= (string)$addUserValues['user_type'] === (string)$userTypeRow['id'] ? 'selected' : '' ?>>
                                        <?= e($userTypeLabels[(string)$userTypeRow['id']]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <label class="form-label">User Type</label>
                            <input type="hidden" name="user_type" value="3">
                            <input type="text" class="form-control" value="Sports User" readonly>
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label for="addUsername" class="form-label">Username (Login) *</label>
                        <input type="text" id="addUsername" name="username" class="form-control"
                               value="<?= e($addUserValues['username']) ?>" autocomplete="username"
                               maxlength="100" required>
                    </div>
                    <div class="mb-3" id="addUserSportField">
                        <label for="addUserSport" id="addUserSportLabel" class="form-label"
                               <?= $addUserValues['user_type'] === '3' ? '' : 'hidden' ?>>Sports Type</label>
                        <label for="addUserSportReadonly" id="addUserSportReadonlyLabel" class="form-label"
                               <?= $addUserValues['user_type'] === '3' ? 'hidden' : '' ?>>Sports Type</label>
                        <select id="addUserSport"
                                <?= $addUserValues['user_type'] === '3' ? 'name="sports_type"' : '' ?>
                                class="form-select"
                                data-native-select="true"
                                <?= $addUserValues['user_type'] === '3' ? 'required' : 'hidden' ?>>
                            <option value="">Select sport</option>
                            <?php foreach ($availableSports as $sport): ?>
                                <option value="<?= (int)$sport['id'] ?>"
                                    <?= $addUserValues['sports_type'] === (string)$sport['id'] ? 'selected' : '' ?>>
                                    <?= e($sport['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="addUserSportReadonly" class="form-control"
                               value="Not applicable for this user type" readonly
                               <?= $addUserValues['user_type'] === '3' ? 'hidden' : '' ?>>
                        <div class="form-text">
                            Required for Sports User (type 3). The selected sport ID is saved as sports_type.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="addUserPassword" class="form-label">Password *</label>
                        <input type="password" id="addUserPassword" name="password" class="form-control"
                               autocomplete="new-password" minlength="8" required>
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

<div class="modal fade" id="resetUserModal" tabindex="-1"
     aria-labelledby="resetUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="reset_user" value="1">
                <input type="hidden" name="id" id="resetUserId">
                <input type="hidden" name="csrf_token" value="<?= e($userManagementCsrfToken) ?>">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="resetUserModalLabel">Reset password</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Set a new password for <strong id="resetUsername"></strong>.</p>
                    <label for="resetUserPassword" class="form-label">New password</label>
                    <input type="password" id="resetUserPassword" name="new_password"
                           class="form-control" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Reset password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var resetUserModal = document.getElementById('resetUserModal');
    if (resetUserModal) {
        resetUserModal.addEventListener('show.bs.modal', function (event) {
            var trigger = event.relatedTarget;
            document.getElementById('resetUserId').value = trigger.getAttribute('data-user-id');
            document.getElementById('resetUsername').textContent = trigger.getAttribute('data-username');
        });
    }

})();
</script>

<?php require_once '../includes/footer.php'; ?>
