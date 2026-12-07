<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

ensureDefTeamsSchema($pdo);

$currentUser = currentUser() ?? [];
$userType = (string)($currentUser['user_type'] ?? '');
if (!in_array($userType, ['1', '2', '3'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$assignedSportId = null;
if ($userType === '3') {
    $sportsType = $currentUser['sports_type'] ?? null;
    $sportsType = is_scalar($sportsType) ? trim((string)$sportsType) : '';
    if ($sportsType === '' || !ctype_digit($sportsType) || (int)$sportsType < 1) {
        http_response_code(403);
        exit('Access denied.');
    }
    $assignedSportId = (int)$sportsType;
}
$canManageTeams = in_array($userType, ['1', '2', '3'], true);

$pageTitle = 'Team & Club Directory';
$navActive = 'teams';
$organizationOptions = $pdo->query("
    SELECT id, name FROM def_organizations ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

if ($assignedSportId === null) {
    $sportOptions = $pdo->query("
        SELECT id, name FROM tbl_sports ORDER BY name
    ")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sportStmt = $pdo->prepare("
        SELECT id, name
        FROM tbl_sports
        WHERE id = ? AND status = 1
    ");
    $sportStmt->execute([$assignedSportId]);
    $sportOptions = $sportStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$sportOptions) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$teamCsrfToken = $_SESSION['team_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['team_csrf_token'] = $teamCsrfToken;
$teamError = '';
$addTeamModalOpen = false;

$teamValues = [
    'sport_id' => is_string($_POST['sport_id'] ?? null) ? trim($_POST['sport_id']) : '',
    'organization_id' => is_string($_POST['organization_id'] ?? null) ? trim($_POST['organization_id']) : '',
    'team_name' => is_string($_POST['team_name'] ?? null) ? trim($_POST['team_name']) : '',
    'abbreviation' => is_string($_POST['abbreviation'] ?? null) ? trim($_POST['abbreviation']) : '',
    'location' => is_string($_POST['location'] ?? null) ? trim($_POST['location']) : '',
    'remarks' => is_string($_POST['remarks'] ?? null) ? trim($_POST['remarks']) : '',
    'contact_number' => is_string($_POST['contact_number'] ?? null) ? trim($_POST['contact_number']) : '',
    'organization_other' => is_string($_POST['organization_other'] ?? null) ? trim($_POST['organization_other']) : ''
];
$editTeamModalOpenId = 0;
$editTeamError = '';
$editTeamValues = [
    'sport_id' => '',
    'organization_id' => '',
    'team_name' => '',
    'abbreviation' => '',
    'location' => '',
    'remarks' => '',
    'contact_number' => ''
];

$editTeamIdInput = $_GET['edit_team'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $editTeamIdInput !== '') {
    $editTeamModalOpenId = is_string($editTeamIdInput) && ctype_digit($editTeamIdInput)
        ? (int)$editTeamIdInput
        : 0;
    if ($editTeamModalOpenId < 1) {
        http_response_code(400);
        exit('Invalid team ID.');
    }

    $editTeamStmt = $pdo->prepare("
        SELECT * FROM def_teams WHERE id = ? AND is_active = 'Y'
    ");
    $editTeamStmt->execute([$editTeamModalOpenId]);
    $editTeam = $editTeamStmt->fetch(PDO::FETCH_ASSOC);
    if (!$editTeam) {
        http_response_code(404);
        exit('Team not found.');
    }
    if ($assignedSportId !== null && (int)$editTeam['sports_id'] !== $assignedSportId) {
        http_response_code(403);
        exit('Access denied.');
    }

    foreach (array_keys($editTeamValues) as $field) {
        $column = $field === 'sport_id' ? 'sports_id' : $field;
        $editTeamValues[$field] = (string)($editTeam[$column] ?? '');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_team'])) {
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
        if ($assignedSportId !== null && (int)$oldTeam['sports_id'] !== $assignedSportId) {
            $pdo->rollBack();
            http_response_code(403);
            exit('Access denied.');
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_team'])) {
    $teamIdInput = $_POST['team_id'] ?? '';
    $editTeamModalOpenId = is_string($teamIdInput) && ctype_digit($teamIdInput)
        ? (int)$teamIdInput
        : 0;
    foreach (array_keys($editTeamValues) as $field) {
        $value = $_POST[$field] ?? '';
        $editTeamValues[$field] = is_string($value) ? trim($value) : '';
    }

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($teamCsrfToken, $_POST['csrf_token'])
    ) {
        $editTeamError = 'The request could not be verified. Please try again.';
    } elseif ($editTeamModalOpenId < 1) {
        http_response_code(400);
        exit('Invalid team ID.');
    } elseif (
        $editTeamValues['team_name'] === ''
        || strlen($editTeamValues['team_name']) > 180
    ) {
        $editTeamError = 'Enter a team name of 180 characters or fewer.';
    } elseif (
        strlen($editTeamValues['abbreviation']) > 30
        || strlen($editTeamValues['location']) > 180
        || strlen($editTeamValues['contact_number']) > 50
    ) {
        $editTeamError = 'One or more team details exceed the allowed length.';
    } else {
        $sportId = $assignedSportId !== null
            ? $assignedSportId
            : (ctype_digit($editTeamValues['sport_id']) ? (int)$editTeamValues['sport_id'] : 0);
        $organizationId = ctype_digit($editTeamValues['organization_id'])
            ? (int)$editTeamValues['organization_id']
            : 0;

        if ($sportId < 1 || $organizationId < 1) {
            $editTeamError = 'Choose a valid sport and organization.';
        } else {
            $sportStmt = $pdo->prepare("SELECT id FROM tbl_sports WHERE id = ?");
            $sportStmt->execute([$sportId]);
            $organizationStmt = $pdo->prepare("SELECT name FROM def_organizations WHERE id = ?");
            $organizationStmt->execute([$organizationId]);
            $organizationName = $organizationStmt->fetchColumn();

            if (!$sportStmt->fetchColumn() || $organizationName === false) {
                $editTeamError = 'Choose a valid sport and organization.';
            } else {
                try {
                    ensureUserActionLogsTable($pdo);
                    $pdo->beginTransaction();
                    $teamStmt = $pdo->prepare("
                        SELECT * FROM def_teams WHERE id = ? FOR UPDATE
                    ");
                    $teamStmt->execute([$editTeamModalOpenId]);
                    $oldTeam = $teamStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$oldTeam || $oldTeam['is_active'] !== 'Y') {
                        $pdo->rollBack();
                        http_response_code($oldTeam ? 409 : 404);
                        exit($oldTeam ? 'Team is no longer available.' : 'Team not found.');
                    }
                    if ($assignedSportId !== null && (int)$oldTeam['sports_id'] !== $assignedSportId) {
                        $pdo->rollBack();
                        http_response_code(403);
                        exit('Access denied.');
                    }

                    $updateTeam = $pdo->prepare("
                        UPDATE def_teams
                        SET sports_id = ?, organization_id = ?, team_name = ?, abbreviation = ?,
                            location = ?, remarks = ?, contact_number = ?
                        WHERE id = ?
                    ");
                    $updateTeam->execute([
                        $sportId,
                        $organizationId,
                        $editTeamValues['team_name'],
                        $editTeamValues['abbreviation'] !== '' ? $editTeamValues['abbreviation'] : null,
                        $editTeamValues['location'] !== '' ? $editTeamValues['location'] : null,
                        $editTeamValues['remarks'] !== '' ? $editTeamValues['remarks'] : null,
                        $editTeamValues['contact_number'] !== '' ? $editTeamValues['contact_number'] : null,
                        $editTeamModalOpenId
                    ]);
                    logUserAction('update', 'team', $editTeamModalOpenId, $oldTeam, [
                        'sports_id' => $sportId,
                        'organization_id' => $organizationId,
                        'organization_name' => $organizationName,
                        'team_name' => $editTeamValues['team_name'],
                        'abbreviation' => $editTeamValues['abbreviation'] !== '' ? $editTeamValues['abbreviation'] : null,
                        'location' => $editTeamValues['location'] !== '' ? $editTeamValues['location'] : null,
                        'remarks' => $editTeamValues['remarks'] !== '' ? $editTeamValues['remarks'] : null,
                        'contact_number' => $editTeamValues['contact_number'] !== '' ? $editTeamValues['contact_number'] : null
                    ]);
                    $pdo->commit();
                    redirectWithToast('teams.php', 'Team or club updated successfully.');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log($e->getMessage());
                    $editTeamError = 'Unable to update the team or club. Please try again.';
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_team'])) {
    $addTeamModalOpen = true;

    $csrfIsValid = isset($_POST['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($teamCsrfToken, $_POST['csrf_token']);
    $sportIdInput = $assignedSportId !== null
        ? $assignedSportId
        : (ctype_digit($teamValues['sport_id']) ? (int)$teamValues['sport_id'] : 0);
    $organizationId = ctype_digit($teamValues['organization_id'])
        ? (int)$teamValues['organization_id']
        : 0;

    if (!$csrfIsValid) {
        $teamError = 'The request could not be verified. Please try again.';
    } elseif ($teamValues['team_name'] === '' || strlen($teamValues['team_name']) > 180) {
        $teamError = 'Enter a team name of 180 characters or fewer.';
    } elseif ($sportIdInput < 1 || $organizationId < 1) {
        $teamError = 'Choose a valid sport and organization.';
    } elseif (
        strlen($teamValues['abbreviation']) > 30
        || strlen($teamValues['location']) > 180
        || strlen($teamValues['contact_number']) > 50
    ) {
        $teamError = 'One or more team details exceed the allowed length.';
    } else {
        $sportStmt = $pdo->prepare("SELECT id FROM tbl_sports WHERE id = ?");
        $sportStmt->execute([$sportIdInput]);
        $organizationStmt = $pdo->prepare("SELECT name FROM def_organizations WHERE id = ?");
        $organizationStmt->execute([$organizationId]);
        $organizationName = $organizationStmt->fetchColumn();

        if (!$sportStmt->fetchColumn() || $organizationName === false) {
            $teamError = 'Choose a valid sport and organization.';
        } else {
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
                    $sportIdInput,
                    $organizationId,
                    $teamValues['team_name'],
                    $teamValues['abbreviation'] !== '' ? $teamValues['abbreviation'] : null,
                    $teamValues['location'] !== '' ? $teamValues['location'] : null,
                    $teamValues['remarks'] !== '' ? $teamValues['remarks'] : null,
                    $teamValues['contact_number'] !== '' ? $teamValues['contact_number'] : null
                ]);

                $teamId = (int)$pdo->lastInsertId();
                logUserAction('create', 'team', $teamId, null, [
                    'sports_id' => $sportIdInput,
                    'team_name' => $teamValues['team_name'],
                    'abbreviation' => $teamValues['abbreviation'] !== '' ? $teamValues['abbreviation'] : null,
                    'location' => $teamValues['location'] !== '' ? $teamValues['location'] : null,
                    'organization_id' => $organizationId,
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
    }
}

$queryInput = $_GET['q'] ?? '';
$query = is_string($queryInput) ? trim($queryInput) : '';
$pageInput = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $pageInput && $pageInput > 0 ? (int)$pageInput : 1;
$perPage = 15;
$where = ["dt.is_active = 'Y'"];
$params = [];
if ($assignedSportId !== null) {
    $where[] = 'dt.sports_id = ?';
    $params[] = $assignedSportId;
}
if ($query !== '') {
    $where[] = '(dt.team_name LIKE ? OR dt.abbreviation LIKE ? OR dt.location LIKE ?
              OR do.name LIKE ? OR dt.contact_number LIKE ? OR dt.remarks LIKE ?)';
    $term = '%' . $query . '%';
    $params = array_merge($params, array_fill(0, 6, $term));
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM def_teams dt
    LEFT JOIN def_organizations do ON do.id = dt.organization_id
    WHERE $whereSql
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
    WHERE $whereSql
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
        <?php if ($canManageTeams): ?>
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
                    <?php if ($canManageTeams): ?>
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
                        <?php if ($canManageTeams): ?>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-outline-primary mb-1"
                                   href="<?= e('teams.php?' . http_build_query([
                                       'edit_team' => (int)$team['id'],
                                       'q' => $query
                                   ])) ?>">
                                    <i class="bi bi-pencil me-1" aria-hidden="true"></i> Edit
                                </a>
                                <form method="POST" action="teams.php"
                                      class="d-inline"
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
                    <tr><td colspan="<?= $canManageTeams ? 9 : 8 ?>" class="text-center text-secondary py-5">No teams or clubs found.</td></tr>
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

<?php if ($canManageTeams): ?>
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
                                <?php if ($assignedSportId !== null): ?>
                                    <input type="hidden" name="sport_id" value="<?= $assignedSportId ?>">
                                    <input id="sportName" class="form-control"
                                           value="<?= e($sportOptions[0]['name']) ?>" readonly>
                                <?php else: ?>
                                    <select id="sportName" name="sport_id" class="form-select" required>
                                        <option value="">Select Sport</option>
                                        <?php foreach ($sportOptions as $sports): ?>
                                            <?php $sportID = (string)$sports['id']; ?>
                                            <option value="<?= e($sportID) ?>"
                                                <?= $teamValues['sport_id'] === $sportID ? 'selected' : '' ?>>
                                                <?= e($sports['name']) ?> - <?= (int)$sports['id'] ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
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
                                 <?= $teamValues['organization_id'] === 'Others' ? '' : 'hidden' ?>>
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
    <div class="modal fade" id="editTeamModal" tabindex="-1" aria-labelledby="editTeamModalLabel"
         aria-hidden="true" <?= $editTeamModalOpenId > 0 ? 'data-open-on-load="true"' : '' ?>>
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form method="POST" action="teams.php" class="modal-form-scroll">
                    <input type="hidden" name="edit_team" value="1">
                    <input type="hidden" name="team_id" value="<?= $editTeamModalOpenId ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($teamCsrfToken) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="editTeamModalLabel">Edit Team / Club</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($editTeamError !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($editTeamError) ?></div>
                        <?php endif; ?>
                        <div class="add-person-form-grid">
                            <div class="add-person-form-field">
                                <label for="editTeamSport" class="form-label">Sport Name *</label>
                                <?php if ($assignedSportId !== null): ?>
                                    <input type="hidden" name="sport_id" value="<?= $assignedSportId ?>">
                                    <input id="editTeamSport" class="form-control"
                                           value="<?= e($sportOptions[0]['name']) ?>" readonly>
                                <?php else: ?>
                                    <select id="editTeamSport" name="sport_id" class="form-select" required>
                                        <option value="">Select Sport</option>
                                        <?php foreach ($sportOptions as $sports): ?>
                                            <?php $sportID = (string)$sports['id']; ?>
                                            <option value="<?= e($sportID) ?>"
                                                <?= $editTeamValues['sport_id'] === $sportID ? 'selected' : '' ?>>
                                                <?= e($sports['name']) ?> - <?= (int)$sports['id'] ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <div class="add-person-form-field">
                                <label for="editTeamName" class="form-label">Team Name *</label>
                                <input id="editTeamName" name="team_name" class="form-control"
                                       value="<?= e($editTeamValues['team_name']) ?>" maxlength="180" required>
                            </div>
                            <div class="add-person-form-field">
                                <label for="editTeamAbbreviation" class="form-label">Team Abbreviation</label>
                                <input id="editTeamAbbreviation" name="abbreviation" class="form-control"
                                       value="<?= e($editTeamValues['abbreviation']) ?>" maxlength="30">
                            </div>
                            <div class="add-person-form-field">
                                <label for="editTeamLocation" class="form-label">Location</label>
                                <input id="editTeamLocation" name="location" class="form-control"
                                       value="<?= e($editTeamValues['location']) ?>" maxlength="180">
                            </div>
                            <div class="add-person-form-field">
                                <label for="editTeamOrganization" class="form-label">Organization *</label>
                                <select id="editTeamOrganization" name="organization_id" class="form-select" required>
                                    <option value="">Select organization</option>
                                    <?php foreach ($organizationOptions as $organization): ?>
                                        <?php $orgId = (string)$organization['id']; ?>
                                        <option value="<?= e($orgId) ?>"
                                            <?= $editTeamValues['organization_id'] === $orgId ? 'selected' : '' ?>>
                                            <?= e($organization['name']) ?> - <?= (int)$organization['id'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="editTeamContactNumber" class="form-label">Contact Number</label>
                                <input id="editTeamContactNumber" name="contact_number" type="tel" class="form-control"
                                       value="<?= e($editTeamValues['contact_number']) ?>" maxlength="50">
                            </div>
                            <div class="add-person-form-field add-person-form-wide">
                                <label for="editTeamRemarks" class="form-label">Remarks</label>
                                <textarea id="editTeamRemarks" name="remarks" class="form-control" rows="3"><?= e($editTeamValues['remarks']) ?></textarea>
                            </div>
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
<?php endif; ?>


<?php require_once 'includes/footer.php'; ?>
