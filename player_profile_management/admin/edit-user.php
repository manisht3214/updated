<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireUserManagementAccess('../login.php');
ensureDefaultUsersTable();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid user ID.');
}

$userStmt = $pdo->prepare("
    SELECT id, username, full_name, user_type, sports_type, status
    FROM users
    WHERE id = ?
    LIMIT 1
");
$userStmt->execute([$id]);
$user = $userStmt->fetch();
if (!$user) {
    http_response_code(404);
    exit('User not found.');
}
if (!canManageUserAccount($user)) {
    http_response_code(403);
    exit('Access denied.');
}

$actorUserType = (string)currentUser()['user_type'];
$userTypeLabels = ['1' => 'Administrator', '2' => 'General User', '3' => 'Sports User'];
$availableSports = $pdo->query("
    SELECT id, name, status
    FROM tbl_sports
    ORDER BY name
")->fetchAll();
$csrfToken = $_SESSION['user_management_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['user_management_csrf_token'] = $csrfToken;
$error = '';
$values = [
    'username' => (string)$user['username'],
    'full_name' => (string)($user['full_name'] ?? ''),
    'user_type' => (string)$user['user_type'],
    'sports_type' => (string)($user['sports_type'] ?? '')
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $field) {
        $input = $_POST[$field] ?? '';
        $values[$field] = is_string($input) ? trim($input) : '';
    }

    $allowedTypes = $actorUserType === '1' ? ['1', '2', '3'] : ['3'];
    if (
        $csrfToken === ''
        || !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'The request could not be verified. Reload the page and try again.';
    } elseif (
        $values['username'] === ''
        || strlen($values['username']) > 100
        || preg_match('/\s/', $values['username'])
    ) {
        $error = 'Enter a valid username (up to 100 characters, without spaces).';
    } elseif (strlen($values['full_name']) > 150) {
        $error = 'Full name must be 150 characters or fewer.';
    } elseif (!in_array($values['user_type'], $allowedTypes, true)) {
        $error = 'Choose a user type you are allowed to manage.';
    } elseif ($values['user_type'] === '3' && (
        $values['sports_type'] === ''
        || !ctype_digit($values['sports_type'])
        || (int)$values['sports_type'] < 1
    )) {
        $error = 'Choose a valid sport for a sports-specific user.';
    } else {
        $duplicateStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?");
        $duplicateStmt->execute([strtolower($values['username']), $id]);
        if ((int)$duplicateStmt->fetchColumn() > 0) {
            $error = 'That username is already in use.';
        } elseif ($values['user_type'] === '3') {
            $sportStmt = $pdo->prepare("SELECT COUNT(*) FROM tbl_sports WHERE id = ?");
            $sportStmt->execute([(int)$values['sports_type']]);
            if (!(int)$sportStmt->fetchColumn()) {
                $error = 'Choose a valid sport.';
            }
        }
    }

    if ($error === '') {
        try {
            ensureUserActionLogsTable($pdo);
            $pdo->beginTransaction();
            $sportsType = $values['user_type'] === '3' ? (int)$values['sports_type'] : null;
            $updateStmt = $pdo->prepare("
                UPDATE users
                SET username = ?, full_name = ?, user_type = ?, sports_type = ?
                WHERE id = ?
            ");
            $updateStmt->execute([
                strtolower($values['username']),
                $values['full_name'] !== '' ? $values['full_name'] : null,
                $values['user_type'],
                $sportsType,
                $id
            ]);
            logUserAction('update', 'user', $id, [
                'username' => $user['username'],
                'full_name' => $user['full_name'],
                'user_type' => $user['user_type'],
                'sports_type' => $user['sports_type']
            ], [
                'username' => strtolower($values['username']),
                'full_name' => $values['full_name'],
                'user_type' => $values['user_type'],
                'sports_type' => $sportsType
            ]);
            $pdo->commit();
            redirectWithToast('index.php', 'User details updated successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'Unable to update the user. Please try again.';
        }
    }
}

$pageTitle = 'Edit User';
$navActive = 'admin';
require_once '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold mb-0">Edit User</h2>
    <a href="index.php" class="btn btn-light">Back to Administration</a>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="edit-user.php?id=<?= (int)$id ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="editUserName" class="form-label">Full Name</label>
                    <input type="text" id="editUserName" name="full_name" class="form-control"
                           maxlength="150" value="<?= e($values['full_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="editUsername" class="form-label">Username</label>
                    <input type="text" id="editUsername" name="username" class="form-control"
                           maxlength="100" required value="<?= e($values['username']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="editUserType" class="form-label">User Type</label>
                    <?php if ($actorUserType === '1'): ?>
                        <select id="editUserType" name="user_type" class="form-select" required>
                            <?php foreach ($userTypeLabels as $typeId => $typeLabel): ?>
                                <option value="<?= e($typeId) ?>"
                                    <?= $values['user_type'] === $typeId ? 'selected' : '' ?>>
                                    <?= e($typeLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="hidden" name="user_type" value="3">
                        <input type="text" class="form-control" value="Sports User" readonly>
                    <?php endif; ?>
                </div>
                <div class="col-md-6" id="editUserSportField"
                     <?= $values['user_type'] === '3' ? '' : 'hidden' ?>>
                    <label for="editUserSport" class="form-label">Sport Name</label>
                    <select id="editUserSport" name="sports_type" class="form-select"
                            <?= $values['user_type'] === '3' ? 'required' : '' ?>>
                        <option value="">Select sport</option>
                        <?php foreach ($availableSports as $sport): ?>
                            <option value="<?= (int)$sport['id'] ?>"
                                <?= $values['sports_type'] === (string)$sport['id'] ? 'selected' : '' ?>>
                                <?= e($sport['name']) ?><?= (int)$sport['status'] === 1 ? '' : ' (Inactive)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1" aria-hidden="true"></i> Save Changes
                </button>
                <a href="index.php" class="btn btn-light ms-2">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var userTypeSelect = document.getElementById('editUserType');
    var sportField = document.getElementById('editUserSportField');
    var sportSelect = document.getElementById('editUserSport');
    if (userTypeSelect && sportField && sportSelect) {
        userTypeSelect.addEventListener('change', function () {
            var isSportsUser = userTypeSelect.value === '3';
            sportField.hidden = !isSportsUser;
            sportSelect.required = isSportsUser;
            if (!isSportsUser) {
                sportSelect.value = '';
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
