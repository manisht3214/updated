<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

ensureDefTeamsSchema($pdo);

$pageTitle = 'Team & Club Directory';
$navActive = 'teams';
$organizationOptions = $pdo->query("
    SELECT id, name FROM def_organizations ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$sportOptions = $pdo->query("
    SELECT id, name FROM tbl_sports ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$teamCsrfToken = $_SESSION['team_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['team_csrf_token'] = $teamCsrfToken;
$teamError = '';
$addTeamModalOpen = false;

$teamValues = [
    'sport_name' => $_POST['sport_id'] ?? '',
    'organization_name' => $_POST['organization_id'] ?? '',
    'team_name' => $_POST['team_name'] ?? '',
    'abbreviation' => $_POST['abbreviation'] ?? '',
    'location' => $_POST['location'] ?? '',   
    'remarks' => $_POST['remarks'] ?? '',
    'contact_number' => $_POST['contact_number'] ?? ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_team'])) {
    requireAdmin('login.php');

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($teamCsrfToken, $_POST['csrf_token'])
    ) {
        redirectWithToast('teams.php', 'The request could not be verified. Please try again.', 'error');
    }

    $teamIdInput = $_POST['team_id'] ?? '';
    $teamId = is_string($teamIdInput) && ctype_digit($teamIdInput) ? (int)$teamIdInput : 0;
    if ($teamId < 1) {
        http_response_code(400);
        exit('Invalid team ID.');
    }

    try {
        ensureUserActionLogsTable($pdo);
        $pdo->beginTransaction();
        $teamStmt = $pdo->prepare("SELECT * FROM def_teams WHERE id = ? FOR UPDATE");
        $teamStmt->execute([$teamId]);
        $oldTeam = $teamStmt->fetch(PDO::FETCH_ASSOC);

        if (!$oldTeam || $oldTeam['is_active'] !== 'Y') {
            $pdo->rollBack();
            redirectWithToast('teams.php', 'The selected team is no longer available.', 'warning');
        }

        $deactivateTeam = $pdo->prepare("UPDATE def_teams SET is_active = 'N' WHERE id = ?");
        $deactivateTeam->execute([$teamId]);
        logUserAction('delete', 'team', $teamId, $oldTeam, null);
        $pdo->commit();
        redirectWithToast('teams.php', 'Team removed successfully.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        redirectWithToast('teams.php', 'Unable to remove the team. Please try again.', 'error');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_team'])) {    
    requireAdmin('login.php');

    $addTeamModalOpen = true;

        try {
            ensureUserActionLogsTable($pdo);
            $pdo->beginTransaction();

            $insert = $pdo->prepare("
                INSERT INTO def_teams
                (
                sports_id, 
                organization_id,
                team_name, 
                abbreviation, 
                location, 
                remarks,
                contact_number, 
                is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Y')
            ");
            $insert->execute([
                $teamValues['sport_name'],
                $teamValues['organization_name'],
                $teamValues['team_name'],
                $teamValues['abbreviation'] !== '' ? $teamValues['abbreviation'] : null,
                $teamValues['location'] !== '' ? $teamValues['location'] : null,
                $teamValues['remarks'] !== '' ? $teamValues['remarks'] : null,
                $teamValues['contact_number'] !== '' ? $teamValues['contact_number'] : null
            ]);

            $teamId = (int)$pdo->lastInsertId();
            logUserAction('create', 'team', $teamId, null, [
                'team_name' => $teamValues['team_name'],
                'abbreviation' => $teamValues['abbreviation'] !== '' ? $teamValues['abbreviation'] : null,
                'location' => $teamValues['location'] !== '' ? $teamValues['location'] : null,
                'organization_name' => $organizationName,
                'remarks' => $teamValues['remarks'] !== '' ? $teamValues['remarks'] : null,
                'contact_number' => $teamValues['contact_number'] !== '' ? $teamValues['contact_number'] : null
            ]);
            $pdo->commit();
            redirectWithToast('teams.php', 'Team or club added successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $teamError = 'Unable to save the team or club. Please try again.';
        }
    }

$queryInput = $_GET['q'] ?? '';
$query = is_string($queryInput) ? trim($queryInput) : '';
$pageInput = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $pageInput && $pageInput > 0 ? (int)$pageInput : 1;
$perPage = 15;
$where = '';
$params = [];
if ($query !== '') {
    $where = 'AND (dt.team_name LIKE ? OR dt.abbreviation LIKE ? OR dt.location LIKE ?
              OR do.name LIKE ? OR dt.contact_number LIKE ? OR dt.remarks LIKE ?)';
    $term = '%' . $query . '%';
    $params = array_fill(0, 6, $term);
}

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM def_teams dt
    LEFT JOIN def_organizations do ON do.id = dt.organization_id
    WHERE dt.is_active = 'Y' $where
");
$countStmt->execute($params);
$totalTeams = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalTeams / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$teamsStmt = $pdo->prepare("
    SELECT dt.id, o.name as org_name, dt.team_name, ts.name as sport_name, dt.abbreviation, dt.location, do.name AS organization_name,
           dt.remarks, dt.contact_number
    FROM def_teams dt
    LEFT JOIN def_organizations do ON do.id = dt.organization_id
    LEFT JOIN tbl_sports ts ON ts.id = dt.sports_id
    LEFT JOIN def_organizations o ON o.id = dt.organization_id
    WHERE dt.is_active = 'Y' $where
    ORDER BY team_name
    LIMIT $perPage OFFSET $offset
");
$teamsStmt->execute($params);
$teams = $teamsStmt->fetchAll();
$pageUrl = static function ($targetPage) use ($query) {
    return 'teams.php?' . http_build_query(array_filter([
        'q' => $query,
        'page' => $targetPage
    ], static fn($value) => $value !== ''));
};

require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h2 class="fw-bold mb-1">Team &amp; Club Directory</h2>
        <p class="text-secondary mb-0">Manage teams and clubs available for sports profiles.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge text-bg-primary fs-6"><?= $totalTeams ?> teams</span>
        <?php if (isAdmin()): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTeamModal">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add Team / Club
            </button>
        <?php endif; ?>
    </div>
</div>

<form method="GET" action="teams.php" class="directory-keyword-search mb-3" role="search">
    <label for="teamSearch" class="form-label fw-semibold">Search teams and clubs</label>
    <div class="input-group">
        <input id="teamSearch" type="search" name="q" class="form-control"
               value="<?= e($query) ?>" placeholder="Search name, abbreviation, location, or organization">
        <button class="btn btn-primary" type="submit">
            <i class="bi bi-search me-1" aria-hidden="true"></i> Search
        </button>
        <?php if ($query !== ''): ?>
            <a href="teams.php" class="btn btn-light">Clear</a>
        <?php endif; ?>
    </div>
</form>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Sports Name</th>
                    <th scope="col">Team Name</th>
                    <th scope="col">Organization Name</th>
                    <th scope="col">Abbreviation</th>
                    <th scope="col">Organization</th>
                    <th scope="col">Location</th>
                    <th scope="col">Contact Number</th>
                    <th scope="col">Remarks</th>
                    <?php if (isAdmin()): ?>
                        <th scope="col">Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teams as $team): ?>
                    <tr>
                        <th scope="row"><?= e($team['sport_name']) ?></th>
                        <td><?= e($team['team_name']) ?></td>
                        <td><?= e($team['org_name']) ?></td>
                        <td><?= e($team['abbreviation'] ?: '-') ?></td>
                        <td><?= e($team['organization_name']) ?></td>
                        <td><?= e($team['location'] ?: '-') ?></td>
                        <td><?= e($team['contact_number'] ?: '-') ?></td>
                        <td><?= e($team['remarks'] ?: '-') ?></td>
                        <?php if (isAdmin()): ?>
                            <td>
                                <form method="POST" action="teams.php"
                                      onsubmit="return confirm('Remove this team from the directory?');">
                                    <input type="hidden" name="delete_team" value="1">
                                    <input type="hidden" name="team_id" value="<?= (int)$team['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($teamCsrfToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash me-1" aria-hidden="true"></i> Delete
                                    </button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$teams): ?>
                    <tr><td colspan="<?= isAdmin() ? 7 : 6 ?>" class="text-center text-secondary py-5">No teams or clubs found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav class="mt-4" aria-label="Team and club directory pages">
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

<?php if (isAdmin()): ?>
    <div class="modal fade" id="addTeamModal" tabindex="-1" aria-labelledby="addTeamModalLabel"
         aria-hidden="true" <?= $addTeamModalOpen ? 'data-open-on-load="true"' : '' ?>>
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form method="POST" action="teams.php" class="modal-form-scroll">
                    <input type="hidden" name="add_team" value="1">
                    <input type="hidden" name="csrf_token" value="<?= e($teamCsrfToken) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="addTeamModalLabel">Add Team / Club</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($teamError !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($teamError) ?></div>
                        <?php endif; ?>
                        <div class="add-person-form-grid">
                            <div class="add-person-form-field">
                                <label for="sportName" class="form-label">Sport Name *</label>
                              <select id="sportName" name="sport_id" class="form-select" required>
                                    <option value="">Select Sport</option>
                                    <?php foreach ($sportOptions as $sports): ?>
                                        <?php $sportID = (string) $sports['id']; ?>
                                        <option value="<?= e($sportID) ?>"
                                            <?= (string) ($teamValues['sport_id'] ?? '') === $sportID ? 'selected' : '' ?>>
                                            <?= e($sports['name']).'-'. e($sports['id']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="teamName" class="form-label">Team Name *</label>
                                <input id="teamName" name="team_name" class="form-control"
                                       value="<?= e($teamValues['team_name']) ?>" maxlength="180" required>
                            </div>
                            <div class="add-person-form-field">
                                <label for="teamAbbreviation" class="form-label">Team Abbreviation</label>
                                <input id="teamAbbreviation" name="abbreviation" class="form-control"
                                       value="<?= e($teamValues['abbreviation']) ?>" maxlength="30">
                            </div>
                            <div class="add-person-form-field">
                                <label for="teamLocation" class="form-label">Location</label>
                                <input id="teamLocation" name="location" class="form-control"
                                       value="<?= e($teamValues['location']) ?>" maxlength="180">
                            </div>
                            <div class="add-person-form-field">
                                <label for="teamOrganization" class="form-label">Organization *</label>
                                <select id="teamOrganization" name="organization_id" class="form-select" required>
                                    <option value="">Select organization</option>
                                    <?php foreach ($organizationOptions as $organization): ?>
                                        <?php $orgId = (string) $organization['id']; ?>
                                        <option value="<?= e($orgId) ?>"
                                            <?= (string) ($teamValues['organization_id'] ?? '') === $orgId ? 'selected' : '' ?>>
                                            <?= e($organization['name']).'-'. e($organization['id']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field" id="otherOrganizationField"
                                 <?= $teamValues['organization_name'] === 'Others' ? '' : 'hidden' ?>>
                                <label for="teamOrganizationOther" class="form-label">Other Organization Name *</label>
                                <input id="teamOrganizationOther" name="organization_other" class="form-control"
                                       value="<?= e($teamValues['organization_other']) ?>" maxlength="100">
                            </div>
                            <div class="add-person-form-field">
                                <label for="teamContactNumber" class="form-label">Contact Number</label>
                                <input id="teamContactNumber" name="contact_number" type="tel" class="form-control"
                                       value="<?= e($teamValues['contact_number']) ?>" maxlength="50">
                            </div>
                            <div class="add-person-form-field add-person-form-wide">
                                <label for="teamRemarks" class="form-label">Remarks</label>
                                <textarea id="teamRemarks" name="remarks" class="form-control" rows="3"><?= e($teamValues['remarks']) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Save Team
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>


<?php require_once 'includes/footer.php'; ?>
