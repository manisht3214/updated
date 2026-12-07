<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$sport = getSport($pdo, $_GET['slug'] ?? '');

if (!$sport) {
    http_response_code(404);
    exit('Sport not found.');
}

if (!canAccessSport($sport)) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = $sport['name'];
$categoryCsrfToken = $_SESSION['sport_category_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['sport_category_csrf_token'] = $categoryCsrfToken;
$categoryError = '';
$categoryModalOpen = false;
$categoryName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $categoryModalOpen = true;
    $categoryNameInput = $_POST['category_name'] ?? '';
    $categoryName = is_string($categoryNameInput) ? trim($categoryNameInput) : '';

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($categoryCsrfToken, $_POST['csrf_token'])
    ) {
        $categoryError = 'The request could not be verified. Please try again.';
    } elseif ($categoryName === '' || strlen($categoryName) > 100) {
        $categoryError = 'Enter a category name of 100 characters or fewer.';
    } else {
        $categorySlug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $categoryName), '-'));
        if ($categorySlug === '') {
            $categoryError = 'Category name must contain at least one letter or number.';
        } else {
            $existingCategoryStmt = $pdo->prepare("
                SELECT id, entity_type
                FROM tbl_categories
                WHERE slug = ?
                LIMIT 1
            ");
            $existingCategoryStmt->execute([$categorySlug]);
            $existingCategory = $existingCategoryStmt->fetch(PDO::FETCH_ASSOC);

            if ($existingCategory && $existingCategory['entity_type'] !== 'person') {
                $categoryError = 'A category with this name already exists for a different record type.';
            } else {
                $categoryId = $existingCategory ? (int)$existingCategory['id'] : 0;
                $relationStmt = $pdo->prepare("
                    SELECT 1 FROM sport_categories WHERE sport_id = ? AND category_id = ?
                ");
                if ($categoryId > 0) {
                    $relationStmt->execute([(int)$sport['id'], $categoryId]);
                    if ($relationStmt->fetchColumn()) {
                        $categoryError = 'This category is already available for the selected sport.';
                    }
                }

                if ($categoryError === '') {
                    try {
                        ensureUserActionLogsTable($pdo);
                        $pdo->beginTransaction();
                        if ($categoryId === 0) {
                            $insertCategory = $pdo->prepare("
                                INSERT INTO tbl_categories (name, slug, entity_type)
                                VALUES (?, ?, 'person')
                            ");
                            $insertCategory->execute([$categoryName, $categorySlug]);
                            $categoryId = (int)$pdo->lastInsertId();
                        }

                        $insertRelation = $pdo->prepare("
                            INSERT INTO sport_categories (sport_id, category_id)
                            VALUES (?, ?)
                        ");
                        $insertRelation->execute([(int)$sport['id'], $categoryId]);
                        logUserAction('create', 'sport_category', $categoryId, null, [
                            'sport_id' => (int)$sport['id'],
                            'sport_name' => $sport['name'],
                            'category_name' => $categoryName,
                            'category_slug' => $categorySlug
                        ]);
                        $pdo->commit();
                        redirectWithToast(
                            'sport.php?slug=' . rawurlencode((string)$sport['slug']),
                            'Category added to the sport.'
                        );
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log($e->getMessage());
                        $categoryError = 'Unable to add this category. Please try again.';
                    }
                }
            }
        }
    }
}

$categories = getCategories($pdo, $sport['id']);

require_once 'includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="index.php">Dashboard</a>
        </li>
        <li class="breadcrumb-item active">
            <?= e($sport['name']) ?>
        </li>
    </ol>
</nav>

<div class="sport-banner mb-4">
    <span class="badge bg-warning text-dark mb-2">SPORT DIRECTORY</span>
    <h1 class="fw-bold"><?= e($sport['name']) ?></h1>
    <p class="mb-0">
        <?= e($sport['description']) ?>
    </p>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h4 class="fw-bold mb-0">Explore Categories</h4>
    <button type="button" class="btn btn-primary"
            data-bs-toggle="modal" data-bs-target="#addCategoryModal">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add Category
    </button>
</div>

<div class="row g-3">

<?php foreach ($categories as $category): ?>

    <?php
    $count = 0;

    if ($category['entity_type'] === 'person') {
        $count = countCategory($pdo, $sport['id'], $category['id']);
    } elseif ($category['entity_type'] === 'team') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM teams WHERE sport_id = ?");
        $stmt->execute([$sport['id']]);
        $count = $stmt->fetchColumn();
    } elseif ($category['entity_type'] === 'organization') {
        $count = $pdo->query("SELECT COUNT(*) FROM def_organizations")->fetchColumn();
    }

    $icons = [
        'players' => 'bi-person-badge',
        'coaches' => 'bi-person-video3',
        'referees-umpires' => 'bi-clipboard-check',
        'judges-officials' => 'bi-gavel',
        'other-staff' => 'bi-people',
        // 'teams-clubs' => 'bi-shield',
        // 'organizations' => 'bi-building'
    ];

    $icon = $icons[$category['slug']] ?? 'bi-grid';
    ?>

    <div class="col-12 col-sm-6 col-lg-4">
        <a href="listing.php?sport=<?= e($sport['slug']) ?>&category=<?= e($category['slug']) ?>"
           class="text-decoration-none">

            <div class="category-card">
                <div class="category-icon">
                    <i class="bi <?= e($icon) ?>"></i>
                </div>

                <div class="flex-grow-1">
                    <h5 class="fw-bold text-dark mb-1">
                        <?= e($category['name']) ?>
                    </h5>

                    <span class="text-secondary small">
                        <?= $count ?> registered records
                    </span>
                </div>

                <i class="bi bi-chevron-right text-secondary"></i>
            </div>
        </a>
    </div>

<?php endforeach; ?>

</div>

<div class="modal fade" id="addCategoryModal" tabindex="-1"
     aria-labelledby="addCategoryModalLabel" aria-hidden="true"
     <?= $categoryModalOpen ? 'data-open-on-load="true"' : '' ?>>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="sport.php?slug=<?= e($sport['slug']) ?>">
                <input type="hidden" name="add_category" value="1">
                <input type="hidden" name="csrf_token" value="<?= e($categoryCsrfToken) ?>">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="addCategoryModalLabel">
                        Add Category to <?= e($sport['name']) ?>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($categoryError !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?= e($categoryError) ?></div>
                    <?php endif; ?>
                    <label for="sportCategoryName" class="form-label">Player category</label>
                    <input type="text" id="sportCategoryName" name="category_name" class="form-control"
                           value="<?= e($categoryName) ?>" maxlength="100" required>
                    <div class="form-text">The category will be available only within this sport.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
