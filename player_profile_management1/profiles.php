<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

ensureDefTeamsSchema($pdo);

$pageTitle = 'Sport Profiles';
$navActive = 'profiles';
$queryInput = $_GET['q'] ?? '';
$query = is_string($queryInput) ? trim($queryInput) : '';
$pageInput = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $pageInput && $pageInput > 0 ? (int)$pageInput : 1;
$perPage = 15;

$where = '';
$params = [];
if ($query !== '') {
    $where = 'WHERE p.full_name LIKE ? OR s.name LIKE ? OR c.name LIKE ?
              OR ps.position LIKE ? OR ps.designation LIKE ?
              OR t.name LIKE ? OR dt.team_name LIKE ?';
    $term = '%' . $query . '%';
    $params = array_fill(0, 7, $term);
}

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM person_sports ps
    INNER JOIN people p ON p.id = ps.person_id
    INNER JOIN sports s ON s.id = ps.sport_id
    INNER JOIN categories c ON c.id = ps.category_id
    LEFT JOIN teams t ON t.id = ps.team_id
    LEFT JOIN def_teams dt ON dt.id = ps.def_team_id
    $where
");
$countStmt->execute($params);
$totalProfiles = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalProfiles / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$profilesStmt = $pdo->prepare("
    SELECT ps.id AS engagement_id, p.id AS person_id, p.full_name, p.status,
           s.name AS sport_name, s.slug AS sport_slug,
           c.name AS category_name, ps.position, ps.designation,
           COALESCE(dt.team_name, t.name) AS team_name
    FROM person_sports ps
    INNER JOIN people p ON p.id = ps.person_id
    INNER JOIN sports s ON s.id = ps.sport_id
    INNER JOIN categories c ON c.id = ps.category_id
    LEFT JOIN teams t ON t.id = ps.team_id
    LEFT JOIN def_teams dt ON dt.id = ps.def_team_id
    $where
    ORDER BY p.full_name, s.name, c.name
    LIMIT $perPage OFFSET $offset
");
$profilesStmt->execute($params);
$profiles = $profilesStmt->fetchAll();
$pageUrl = static function ($targetPage) use ($query) {
    return 'profiles.php?' . http_build_query(array_filter([
        'q' => $query,
        'page' => $targetPage
    ], static fn($value) => $value !== ''));
};

require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h2 class="fw-bold mb-1">Sport Profiles</h2>
        <p class="text-secondary mb-0">Browse each person’s sport, role, and team engagement.</p>
    </div>
    <span class="badge text-bg-primary fs-6"><?= $totalProfiles ?> profiles</span>
</div>

<form method="GET" action="profiles.php" class="directory-keyword-search mb-3" role="search">
    <label for="profileSearch" class="form-label fw-semibold">Search profiles</label>
    <div class="input-group">
        <input id="profileSearch" type="search" name="q" class="form-control"
               value="<?= e($query) ?>" placeholder="Search person, sport, role, or team">
        <button class="btn btn-primary" type="submit">
            <i class="bi bi-search me-1" aria-hidden="true"></i> Search
        </button>
        <?php if ($query !== ''): ?>
            <a href="profiles.php" class="btn btn-light">Clear</a>
        <?php endif; ?>
    </div>
</form>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Person</th>
                    <th scope="col">Sport</th>
                    <th scope="col">Role</th>
                    <th scope="col">Position / Designation</th>
                    <th scope="col">Team</th>
                    <th scope="col">Status</th>
                    <th scope="col">Profile</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($profiles as $profile): ?>
                    <tr>
                        <th scope="row"><?= e($profile['full_name']) ?></th>
                        <td><a href="sport.php?slug=<?= e($profile['sport_slug']) ?>"><?= e($profile['sport_name']) ?></a></td>
                        <td><?= e($profile['category_name']) ?></td>
                        <td><?= e($profile['position'] ?: $profile['designation'] ?: '-') ?></td>
                        <td><?= e($profile['team_name'] ?: '-') ?></td>
                        <td><span class="badge <?= $profile['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= e(ucfirst($profile['status'])) ?>
                        </span></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="profile.php?id=<?= (int)$profile['person_id'] ?>">
                            View profile
                        </a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$profiles): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-5">No sport profiles found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav class="mt-4" aria-label="Sport profile pages">
        <ul class="pagination justify-content-center flex-wrap">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e($pageUrl($pageNumber)) ?>"
                       <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>>
                        <?= $pageNumber ?>
                    </a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
