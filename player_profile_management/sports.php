<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$currentUser = currentUser() ?? [];
$userType = (string)($currentUser['user_type'] ?? '');
$sportsType = $currentUser['sports_type'] ?? null;
$sportsType = is_scalar($sportsType) ? trim((string)$sportsType) : '';

if (!in_array($userType, ['1', '2', '3'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

if ($userType === '3' && $sportsType === '') {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Sports Directory';
$navActive = 'sports';
$sportCsrfToken = $_SESSION['sports_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['sports_csrf_token'] = $sportCsrfToken;
$addSportError = '';
$addSportModalOpen = false;
$editSportError = '';
$editSportModalOpenId = 0;
$editSportValues = [
    'id' => 0,
    'name' => '',
    'description' => '',
    'status' => '1'
];
$addSportValues = [
    'name' => '',
    'description' => '',
    'status' => '1'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_sport'])) {
    requireLogin('login.php');
    if (!isUserManager()) {
        http_response_code(403);
        exit('Access denied.');
    }

    $addSportModalOpen = true;
    foreach (['name', 'description'] as $field) {
        $value = $_POST[$field] ?? '';
        $addSportValues[$field] = is_string($value) ? trim($value) : '';
    }
    $statusInput = $_POST['status'] ?? '';
    $addSportValues['status'] = is_string($statusInput) ? $statusInput : '';

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($sportCsrfToken, $_POST['csrf_token'])
    ) {
        $addSportError = 'The request could not be verified. Please try again.';
    } elseif ($addSportValues['name'] === '') {
        $addSportError = 'Sport name is required.';
    } elseif (!in_array($addSportValues['status'], ['0', '1'], true)) {
        $addSportError = 'Choose a valid sport status.';
    } else {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $addSportValues['name']), '-'));

        if ($slug === '') {
            $addSportError = 'Sport name must contain at least one letter or number.';
        } else {
            try {
                ensureUserActionLogsTable($pdo);
                $pdo->beginTransaction();
                $insertSport = $pdo->prepare(
                    "INSERT INTO tbl_sports (name, slug, description, status) VALUES (?, ?, ?, ?)"
                );
                $insertSport->execute([
                    $addSportValues['name'],
                    $slug,
                    $addSportValues['description'],
                    (int)$addSportValues['status']
                ]);
                $sportId = (int)$pdo->lastInsertId();
                logUserAction('create', 'sport', $sportId, null, [
                    'name' => $addSportValues['name'],
                    'slug' => $slug,
                    'description' => $addSportValues['description'],
                    'status' => (int)$addSportValues['status']
                ]);
                $pdo->commit();
                redirectWithToast('sports.php', 'Sport added successfully.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $addSportError = 'Unable to save the sport. Check that the name is unique and try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_sport'])) {
    requireLogin('login.php');
    if (!isUserManager()) {
        http_response_code(403);
        exit('Access denied.');
    }

    $editSportIdInput = $_POST['id'] ?? '';
    $editSportValues['id'] = is_string($editSportIdInput) && ctype_digit($editSportIdInput)
        ? (int)$editSportIdInput
        : 0;
    $editSportModalOpenId = $editSportValues['id'];
    foreach (['name', 'description'] as $field) {
        $value = $_POST[$field] ?? '';
        $editSportValues[$field] = is_string($value) ? trim($value) : '';
    }
    $editSportStatus = $_POST['status'] ?? '';
    $editSportValues['status'] = is_string($editSportStatus) ? $editSportStatus : '';

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($sportCsrfToken, $_POST['csrf_token'])
    ) {
        $editSportError = 'The request could not be verified. Please try again.';
    } elseif ($editSportValues['id'] < 1) {
        $editSportError = 'Choose a valid sport to edit.';
    } elseif ($editSportValues['name'] === '') {
        $editSportError = 'Sport name is required.';
    } elseif (!in_array($editSportValues['status'], ['0', '1'], true)) {
        $editSportError = 'Choose a valid sport status.';
    } else {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $editSportValues['name']), '-'));

        if ($slug === '') {
            $editSportError = 'Sport name must contain at least one letter or number.';
        } else {
            $existingSport = $pdo->prepare("SELECT * FROM tbl_sports WHERE id = ?");
            $existingSport->execute([$editSportValues['id']]);
            $oldSport = $existingSport->fetch();

            if (!$oldSport) {
                $editSportError = 'The selected sport no longer exists.';
            } else {
                $slugCheck = $pdo->prepare("SELECT id FROM tbl_sports WHERE slug = ? AND id <> ?");
                $slugCheck->execute([$slug, $editSportValues['id']]);

                if ($slugCheck->fetch()) {
                    $editSportError = 'A sport with this name already exists.';
                } else {
                    try {
                        ensureUserActionLogsTable($pdo);
                        $pdo->beginTransaction();
                        $updateSport = $pdo->prepare("
                            UPDATE tbl_sports SET
                            name = ?, slug = ?, description = ?, status = ?
                            WHERE id = ?
                        ");
                        $updateSport->execute([
                            $editSportValues['name'],
                            $slug,
                            $editSportValues['description'],
                            (int)$editSportValues['status'],
                            $editSportValues['id']
                        ]);
                        logUserAction('update', 'sport', $editSportValues['id'], [
                            'name' => $oldSport['name'],
                            'slug' => $oldSport['slug'],
                            'description' => $oldSport['description'],
                            'status' => (int)$oldSport['status']
                        ], [
                            'name' => $editSportValues['name'],
                            'slug' => $slug,
                            'description' => $editSportValues['description'],
                            'status' => (int)$editSportValues['status']
                        ]);
                        $pdo->commit();
                        redirectWithToast('sports.php', 'Sport updated successfully.');
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log($e->getMessage());
                        $editSportError = 'Unable to update the sport. Please try again.';
                    }
                }
            }
        }
    }
}

$sportsQuery = "
    SELECT
        s.*,
        (
            SELECT COUNT(*)
            FROM person_sports ps
            WHERE ps.sport_id = s.id
        ) AS people_count
    FROM tbl_sports s
";

if ($userType === '3') {
    $sportsQuery .= "
        WHERE s.status = 1
          AND (CAST(s.id AS CHAR) = ? OR s.slug = ? OR s.name = ?)
    ";
    $sportsStatement = $pdo->prepare($sportsQuery . " ORDER BY s.name");
    $sportsStatement->execute([$sportsType, $sportsType, $sportsType]);
    $sports = $sportsStatement->fetchAll();
} else {
    $sports = $pdo->query($sportsQuery . " ORDER BY s.name")->fetchAll();
}

require_once 'includes/header.php';
?>

<div class="box">
    <div class="box-header with-border d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="box-title mb-1">Explore Sports</h2>
            <span class="badge bg-primary"><?= count($sports) ?> sports</span>
        </div>
        <?php if (isUserManager()): ?>
            <button type="button" class="btn btn-primary flex-shrink-0"
                    data-bs-toggle="modal" data-bs-target="#addSportModal">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add Sport
            </button>
        <?php endif; ?>
    </div>
    <div class="box-body">
        <div class="mb-3">
            <label for="sportSearch" class="form-label">Search sports</label>
            <input type="search" id="sportSearch" class="form-control form-control-lg"
                   placeholder="Filter sports..." aria-controls="sportsGrid">
        </div>

        <div id="sportsGrid" class="sports-grid">
            <?php foreach ($sports as $sport): ?>
                <?php $isSportActive = (int)$sport['status'] === 1; ?>
                <div class="sport-item" data-name="<?= e(strtolower($sport['name'])) ?>">
                    <div class="sport-card h-100">
                        <?php if ($isSportActive): ?>
                            <a href="sport.php?slug=<?= e($sport['slug']) ?>" class="sport-card-link text-decoration-none">
                        <?php else: ?>
                            <div class="sport-card-link">
                        <?php endif; ?>
                            <div class="sport-card-image">
                                <?php if (!empty($sport['image'])): ?>
                                    <img src="assets/images/<?= e(basename($sport['image'])) ?>" alt="<?= e($sport['name']) ?>">
                                <?php else: ?>
                                    <div class="sport-placeholder"><i class="bi bi-trophy" aria-hidden="true"></i></div>
                                <?php endif; ?>
                            </div>
                        <?php if ($isSportActive): ?>
                            </a>
                        <?php else: ?>
                            </div>
                        <?php endif; ?>
                        <div class="p-3 d-flex flex-column flex-grow-1">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <?php if ($isSportActive): ?>
                                    <a href="sport.php?slug=<?= e($sport['slug']) ?>" class="text-decoration-none">
                                        <h3 class="h5 fw-bold text-dark"><?= e($sport['name']) ?></h3>
                                    </a>
                                <?php else: ?>
                                    <h3 class="h5 fw-bold text-dark"><?= e($sport['name']) ?></h3>
                                <?php endif; ?>
                                <?php if (isUserManager()): ?>
                                    <span class="badge bg-<?= $isSportActive ? 'success' : 'secondary' ?>">
                                        <?= $isSportActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <p class="text-secondary small mb-3"><?= e($sport['description']) ?></p>
                            <div class="d-flex justify-content-between align-items-center mt-auto">
                                <span class="small text-secondary"><?= (int)$sport['people_count'] ?> profiles</span>
                                <?php if ($isSportActive): ?>
                                    <a href="sport.php?slug=<?= e($sport['slug']) ?>" class="text-primary small fw-semibold">
                                        View <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <?php if (isUserManager()): ?>
                                <div class="sport-card-actions d-flex flex-wrap gap-2 mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editSportModal<?= (int)$sport['id'] ?>">
                                        <i class="bi bi-pencil me-1" aria-hidden="true"></i> Edit
                                    </button>
                                    <form method="POST" action="admin/delete-sport.php"
                                          data-swal-confirm
                                          data-swal-title="Delete <?= e($sport['name']) ?>?"
                                          data-swal-text="This action cannot be undone.">
                                        <input type="hidden" name="id" value="<?= (int)$sport['id'] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($sportCsrfToken) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$sports): ?>
            <p class="text-secondary text-center py-4 mb-0">No sports are available yet.</p>
        <?php endif; ?>
    </div>
</div>

<?php if (isUserManager()): ?>
    <?php foreach ($sports as $sport): ?>
        <div class="modal fade" id="editSportModal<?= (int)$sport['id'] ?>" tabindex="-1"
             aria-labelledby="editSportModalLabel<?= (int)$sport['id'] ?>" aria-hidden="true"
             <?= $editSportModalOpenId === (int)$sport['id'] && $editSportError !== '' ? 'data-open-on-load="true"' : '' ?>>
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="sports.php" class="modal-form-scroll">
                        <input type="hidden" name="edit_sport" value="1">
                        <input type="hidden" name="id" value="<?= (int)$sport['id'] ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($sportCsrfToken) ?>">
                        <div class="modal-header">
                            <h2 class="modal-title fs-5 fw-bold" id="editSportModalLabel<?= (int)$sport['id'] ?>">
                                Edit Sport
                            </h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <?php if ($editSportModalOpenId === (int)$sport['id'] && $editSportError !== ''): ?>
                                <div class="alert alert-danger" role="alert"><?= e($editSportError) ?></div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label for="editSportName<?= (int)$sport['id'] ?>" class="form-label">Sport Name *</label>
                                <input type="text" id="editSportName<?= (int)$sport['id'] ?>" name="name"
                                       class="form-control"
                                       value="<?= e($editSportModalOpenId === (int)$sport['id'] && $editSportError !== '' ? $editSportValues['name'] : $sport['name']) ?>"
                                       required>
                            </div>
                            <div class="mb-3">
                                <label for="editSportStatus<?= (int)$sport['id'] ?>" class="form-label">Status</label>
                                <?php $sportStatusValue = $editSportModalOpenId === (int)$sport['id'] && $editSportError !== '' ? $editSportValues['status'] : (string)$sport['status']; ?>
                                <select id="editSportStatus<?= (int)$sport['id'] ?>" name="status" class="form-select" required>
                                    <option value="1" <?= $sportStatusValue === '1' ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= $sportStatusValue === '0' ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                            <div>
                                <label for="editSportDescription<?= (int)$sport['id'] ?>" class="form-label">Description</label>
                                <textarea id="editSportDescription<?= (int)$sport['id'] ?>" name="description"
                                          class="form-control" rows="4"><?= e($editSportModalOpenId === (int)$sport['id'] && $editSportError !== '' ? $editSportValues['description'] : ($sport['description'] ?? '')) ?></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1" aria-hidden="true"></i> Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (isUserManager()): ?>
    <div class="modal fade" id="addSportModal" tabindex="-1"
         aria-labelledby="addSportModalLabel" aria-hidden="true"
         <?= $addSportModalOpen ? 'data-open-on-load="true"' : '' ?>>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="sports.php" class="modal-form-scroll">
                    <input type="hidden" name="add_sport" value="1">
                    <input type="hidden" name="csrf_token" value="<?= e($sportCsrfToken) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="addSportModalLabel">Add Sport</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($addSportError !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($addSportError) ?></div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="addSportName" class="form-label">Sport Name *</label>
                            <input type="text" id="addSportName" name="name" class="form-control"
                                   value="<?= e($addSportValues['name']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="addSportStatus" class="form-label">Status</label>
                            <select id="addSportStatus" name="status" class="form-select" required>
                                <option value="1" <?= $addSportValues['status'] === '1' ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?= $addSportValues['status'] === '0' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div>
                            <label for="addSportDescription" class="form-label">Description</label>
                            <textarea id="addSportDescription" name="description" class="form-control"
                                      rows="4"><?= e($addSportValues['description']) ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Save Sport
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
