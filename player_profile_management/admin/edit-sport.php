<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');
if (!isUserManager()) {
    http_response_code(403);
    exit('Access denied.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid sport ID.');
}

$stmt = $pdo->prepare("SELECT * FROM tbl_sports WHERE id = ?");
$stmt->execute([$id]);
$sport = $stmt->fetch();

if (!$sport) {
    http_response_code(404);
    exit('Sport not found.');
}

$pageTitle = 'Edit Sport';
$error = '';
$csrfToken = $_SESSION['sports_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['sports_csrf_token'] = $csrfToken;
$name = $sport['name'];
$description = $sport['description'] ?? '';
$status = (string)$sport['status'];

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
        $status = $_POST['status'] ?? '';
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));

        if ($name === '' || $slug === '') {
            $error = 'Enter a sport name containing at least one letter or number.';
        } elseif (!in_array($status, ['0', '1'], true)) {
            $error = 'Choose a valid sport status.';
        } else {
            $slugCheck = $pdo->prepare("SELECT id FROM tbl_sports WHERE slug = ? AND id <> ?");
            $slugCheck->execute([$slug, $id]);

            if ($slugCheck->fetch()) {
                $error = 'A sport with this name already exists.';
            } else {
                try {
                    ensureUserActionLogsTable($pdo);
                    $pdo->beginTransaction();
                    $update = $pdo->prepare("
                        UPDATE tbl_sports
                        SET name = ?, slug = ?, description = ?, status = ?
                        WHERE id = ?
                    ");
                    $update->execute([$name, $slug, $description, (int)$status, $id]);

                    logUserAction('update', 'sport', $id, [
                        'name' => $sport['name'],
                        'slug' => $sport['slug'],
                        'description' => $sport['description'],
                        'status' => (int)$sport['status']
                    ], [
                        'name' => $name,
                        'slug' => $slug,
                        'description' => $description,
                        'status' => (int)$status
                    ]);
                    $pdo->commit();
                    redirectWithToast('../sports.php', 'Sport updated successfully.');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log($e->getMessage());
                    $error = 'Unable to update the sport. Please try again.';
                }
            }
        }
    }
}

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-4">Edit Sport</h2>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="sportName" class="form-label">Sport Name</label>
                    <input type="text" id="sportName" name="name" class="form-control" required value="<?= e($name) ?>">
                </div>

                <div class="col-md-6">
                    <label for="sportStatus" class="form-label">Status</label>
                    <select id="sportStatus" name="status" class="form-select">
                        <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active</option>
                        <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <div class="col-12">
                    <label for="sportDescription" class="form-label">Description</label>
                    <textarea id="sportDescription" name="description" class="form-control" rows="4"><?= e($description) ?></textarea>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-2"></i> Update Sport
                    </button>
                    <a href="../sports.php" class="btn btn-light ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
