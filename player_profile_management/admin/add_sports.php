<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');
if (!isUserManager()) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Add Sports';
$error = '';
$csrfToken = $_SESSION['sports_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['sports_csrf_token'] = $csrfToken;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'The request could not be verified. Please try again.';
    } else {
        $nameInput = $_POST['name'] ?? '';
        $descriptionInput = $_POST['description'] ?? '';
        $name = is_string($nameInput) ? trim($nameInput) : '';
        $description = is_string($descriptionInput) ? trim($descriptionInput) : '';
        $status = isset($_POST['status']) && $_POST['status'] === '0' ? 0 : 1;

        if ($name === '') {
            $error = 'Sport name is required.';
        } else {
            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));

            if ($slug === '') {
                $error = 'Sport name must contain at least one letter or number.';
            } else {
                try {
                    ensureUserActionLogsTable($pdo);
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        "INSERT INTO tbl_sports (name, slug, description, status) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->execute([$name, $slug, $description, $status]);
                    $sportId = (int)$pdo->lastInsertId();
                    logUserAction('create', 'sport', $sportId, null, [
                        'name' => $name,
                        'slug' => $slug,
                        'description' => $description,
                        'status' => $status
                    ]);
                    $pdo->commit();
                    redirectWithToast('../sports.php', 'Sport added successfully.');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log($e->getMessage());
                    $error = 'Unable to save the sport. Check that the name is unique and try again.';
                }
            }
        }
    }
}

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-4">Add Sport</h2>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Sport Name</label>
                    <input type="text" name="name" class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="4"></textarea>
                </div>

                <div class="col-12">
                    <button class="btn btn-primary">
                        <i class="bi bi-save me-2"></i> Save Sport
                    </button>
                    <a href="../sports.php" class="btn btn-light ms-2">Back to Sports</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
