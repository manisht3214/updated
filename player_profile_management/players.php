<?php
error_reporting(E_ALL);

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
$canManagePlayers = in_array($userType, ['1', '2', '3'], true);
$personDeleteCsrfToken = '';
if ($canManagePlayers) {
    $personDeleteCsrfToken = $_SESSION['person_delete_csrf_token'] ?? bin2hex(random_bytes(32));
    $_SESSION['person_delete_csrf_token'] = $personDeleteCsrfToken;
}

$pageTitle = 'Sportsman Directory';
$directoryPhoto = static function ($photo) {
    $filename = basename((string)$photo);
  

    if ($filename === '') {
        return '';
    }

    foreach (['assets/uploads/', 'assets/images/'] as $directory) {
        if (is_file(__DIR__ . '/' . $directory . $filename)) {
            return $directory . rawurlencode($filename);
        }
    }
    return '';
};

if ($assignedSportId !== null) {
    $sportsStmt = $pdo->prepare("
        SELECT id, name, slug
        FROM tbl_sports
        WHERE status = 1 AND id = ?
        ORDER BY name
    ");
    $sportsStmt->execute([$assignedSportId]);
    $sports = $sportsStmt->fetchAll();
    if (!$sports) {
        http_response_code(403);
        exit('Access denied.');
    }

    $categoriesStmt = $pdo->prepare("
        SELECT DISTINCT c.id, c.name, c.slug
        FROM tbl_categories c
        INNER JOIN sport_categories sc ON sc.category_id = c.id
        WHERE c.entity_type = 'person' AND sc.sport_id = ?
        ORDER BY c.name
    ");
    $categoriesStmt->execute([$assignedSportId]);
    $categories = $categoriesStmt->fetchAll();
} else {
    $sports = $pdo->query("
        SELECT id, name, slug
        FROM tbl_sports
        WHERE status = 1
        ORDER BY name
    ")->fetchAll();

    $categories = $pdo->query("
        SELECT id, name, slug
        FROM tbl_categories
        WHERE entity_type = 'person'
        ORDER BY name
    ")->fetchAll();
}

$nationalities = $pdo->query("
    SELECT country
    FROM def_nationality
    ORDER BY country ASC
")->fetchAll(PDO::FETCH_ASSOC);

$rankOptions = $pdo->query("
    SELECT rank_code, RANKNAME
    FROM def_rank
    ORDER BY rank_code
")->fetchAll();


$departmentOptions = $pdo->query("
    SELECT OFFCODE, OFFICE_UNICODE
    FROM def_department
    ORDER BY OFFICE_UNICODE, OFFCODE
")->fetchAll();
if ($assignedSportId === null) {
    $teamOptions = $pdo->query("
        SELECT dt.id, dt.team_name, dt.abbreviation, do.name AS organization_name
        FROM def_teams dt
        LEFT JOIN def_organizations do ON do.id = dt.organization_id
        WHERE dt.is_active = 'Y'
        ORDER BY dt.team_name
    ")->fetchAll();
} else {
    $teamOptionsStmt = $pdo->prepare("
        SELECT dt.id, dt.team_name, dt.abbreviation, do.name AS organization_name
        FROM def_teams dt
        LEFT JOIN def_organizations do ON do.id = dt.organization_id
        WHERE dt.is_active = 'Y' AND dt.sports_id = ?
        ORDER BY dt.team_name
    ");
    $teamOptionsStmt->execute([$assignedSportId]);
    $teamOptions = $teamOptionsStmt->fetchAll();
}
$addPersonCsrfToken = $_SESSION['add_person_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_person_csrf_token'] = $addPersonCsrfToken;
$addPersonError = '';
$addPersonModalOpen = false;
$addPersonValues = [
    'full_name' => '',
    'nationality' => '',
    'email' => '',
    'personal_number' => '',
    'national_id' => '',
    'rank_code' => '',
    'offcode' => '',
    'def_team_id' => '',
    'sport_id' => 0,
    'category_id' => 0,
    'position' => '',
    'gender' => '',
    'date_of_birth' => '',
    'posting_date' => '',
    'contact_no' => '',
    'citizenship_no' => '',
    'passport_no' => '',
    'status' => 'active',
    'biography' => ''
];
$athleticsId = 0;
foreach ($sports as $sport) {
    if ($sport['slug'] === 'athletics') {
        $athleticsId = (int)$sport['id'];
        break;
    }
}
if ($athleticsId > 0) {
    $playersCategoryStmt = $pdo->prepare("
        SELECT c.id
        FROM tbl_categories c
        INNER JOIN sport_categories sc ON sc.category_id = c.id
        WHERE sc.sport_id = ?
          AND c.slug = 'players'
          AND c.entity_type = 'person'
        LIMIT 1
    ");
    $playersCategoryStmt->execute([$athleticsId]);
    $playersCategoryId = (int)$playersCategoryStmt->fetchColumn();
    if ($playersCategoryId > 0) {
        $addPersonValues['sport_id'] = $athleticsId;
        $addPersonValues['category_id'] = $playersCategoryId;
    }
}
if ($assignedSportId !== null) {
    $addPersonValues['sport_id'] = $assignedSportId;
    if ($categories) {
        $addPersonValues['category_id'] = (int)$categories[0]['id'];
    }
}
$categorySportIds = [];
$categorySportStmt = $pdo->query("
    SELECT category_id, sport_id
    FROM sport_categories
");
foreach ($categorySportStmt->fetchAll() as $relation) {
    $categorySportIds[(int)$relation['category_id']][] = (int)$relation['sport_id'];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_person'])) {
    $addPersonModalOpen = true;
    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($addPersonCsrfToken, $_POST['csrf_token'])
    ) {
        $addPersonError = 'The request could not be verified. Please reopen the form and try again.';
    } else {
        foreach (['full_name','citizenship_no','passport_no','contact_no', 'nationality','national_id', 'email', 'personal_number', 'position', 'gender', 'date_of_birth', 'posting_date', 'status', 'biography'] as $field) {
            $value = $_POST[$field] ?? '';
            $addPersonValues[$field] = is_string($value) ? trim($value) : '';
        }

        
        $rankCodeInput = $_POST['rank_code'] ?? '';
        $offcodeInput = $_POST['offcode'] ?? '';
        $rankCode = is_string($rankCodeInput) && ctype_digit($rankCodeInput) && (int)$rankCodeInput > 0
            ? (int)$rankCodeInput
            : null;
        $offcode = is_string($offcodeInput) && ctype_digit($offcodeInput) && (int)$offcodeInput > 0
            ? (int)$offcodeInput
            : null;
        $addPersonValues['rank_code'] = $rankCode;
        $addPersonValues['offcode'] = $offcode;

        $sportIdInput = $_POST['sport_id'] ?? '';
        $categoryIdInput = $_POST['category_id'] ?? '';
        $teamIdInput = $_POST['def_team_id'] ?? '';
        $addPersonValues['sport_id'] = is_string($sportIdInput) && ctype_digit($sportIdInput) ? (int)$sportIdInput : 0;
        $addPersonValues['category_id'] = is_string($categoryIdInput) && ctype_digit($categoryIdInput) ? (int)$categoryIdInput : 0;
        $teamId = is_string($teamIdInput) && ctype_digit($teamIdInput) && (int)$teamIdInput > 0
            ? (int)$teamIdInput
            : null;
        $addPersonValues['def_team_id'] = $teamId;

        $name = $addPersonValues['full_name'];
        $sportId = $addPersonValues['sport_id'];
        $categoryId = $addPersonValues['category_id'];
        $nationality = $addPersonValues['nationality'];
        $email = $addPersonValues['email'];
        $position = $addPersonValues['position'];
        $gender = $addPersonValues['gender'];
        $contactNo = $addPersonValues['contact_no'];
        $citizenshipNo = $addPersonValues['citizenship_no'];
        $passportNo = $addPersonValues['passport_no'];
        $dateOfBirth = $addPersonValues['date_of_birth'];
        $postingDate = $addPersonValues['posting_date'];
        $status = $addPersonValues['status'];
        $biography = $addPersonValues['biography'];
        $national_id = $addPersonValues['national_id'];
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        $validGenders = ['', 'Male', 'Female', 'Other', 'Prefer not to say'];
        $validStatuses = ['active', 'inactive', 'retired'];

        if ($name === '' || $slug === '' || $sportId < 1 || $categoryId < 1) {
            $addPersonError = 'Enter a name and choose a sport and role.';
        } elseif ($assignedSportId !== null && $sportId !== $assignedSportId) {
            $addPersonError = 'Choose a role and sport within your assigned sport.';
        } elseif (strlen($addPersonValues['personal_number']) > 50) {
            $addPersonError = 'Personal number must be 50 characters or fewer.';
        } elseif (($rankCodeInput !== '' && $rankCode === null) || ($offcodeInput !== '' && $offcode === null)) {
            $addPersonError = 'Choose a valid rank and department.';
        } elseif ($teamIdInput !== '' && $teamId === null) {
            $addPersonError = 'Choose a valid team or club.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $addPersonError = 'Enter a valid email address.';
        } elseif (!in_array($gender, $validGenders, true) || !in_array($status, $validStatuses, true)) {
            $addPersonError = 'Choose a valid gender and status.';
           
exit;
        } elseif (
            $dateOfBirth !== ''
             && !preg_match('/^[०-९]{4}-[०-९]{1,2}-[०-९]{1,2}$/u', $dateOfBirth)
                // || !checkdate(
                //     (int)substr($dateOfBirth, 5, 2),
                //     (int)substr($dateOfBirth, 8, 2),
                //     (int)substr($dateOfBirth, 0, 4)
                // )
            )
        {
            $addPersonError = 'Enter a valid date of birth.';
        } elseif (
            $postingDate !== ''
            
            && !preg_match('/^[०-९]{4}-[०-९]{1,2}-[०-९]{1,2}$/u', $postingDate)
                // || !checkdate(
                //     (int)substr($postingDate, 5, 2),
                //     (int)substr($postingDate, 8, 2),
                //     (int)substr($postingDate, 0, 4)
                // )
        )
         {
            $addPersonError = 'Enter a valid posting date.';
        } else {
            if ($rankCode !== null) {
                $rankCheck = $pdo->prepare("SELECT COUNT(*) FROM def_rank WHERE rank_code = ?");
                $rankCheck->execute([$rankCode]);
                if (!(int)$rankCheck->fetchColumn()) {
                    $addPersonError = 'Choose a rank from the available options.';
                }
            }
            if ($addPersonError === '' && $offcode !== null) {
                $departmentCheck = $pdo->prepare("SELECT COUNT(*) FROM def_department WHERE OFFCODE = ?");
                $departmentCheck->execute([$offcode]);
                if (!(int)$departmentCheck->fetchColumn()) {
                    $addPersonError = 'Choose a department from the available options.';
                }
            }
            if ($addPersonError === '' && $teamId !== null) {
                $teamCheck = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM def_teams
                    WHERE id = ? AND is_active = 'Y' AND sports_id = ?
                ");
                $teamCheck->execute([$teamId, $sportId]);
                if (!(int)$teamCheck->fetchColumn()) {
                    $addPersonError = 'Choose an active team or club.';
                }
            }

            $categoryCheck = $pdo->prepare("
                SELECT COUNT(*)
                FROM sport_categories sc
                INNER JOIN tbl_categories c ON c.id = sc.category_id
                INNER JOIN tbl_sports s ON s.id = sc.sport_id
                WHERE sc.sport_id = ?
                  AND sc.category_id = ?
                  AND c.entity_type = 'person'
                  AND s.status = 1
            ");
            $categoryCheck->execute([$sportId, $categoryId]);

            if ($addPersonError === '' && !(int)$categoryCheck->fetchColumn()) {
                $addPersonError = 'Choose a role available for the selected sport.';
            }
        }

        $photo = null;
        $uploadedPhotoPath = null;
        $photoFile = $_FILES['photo'] ?? null;

        if (
            $addPersonError === ''
            && is_array($photoFile)
            && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ) {
            if (($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $addPersonError = 'Photo upload failed. Please choose another image.';
            } elseif (($photoFile['size'] ?? 0) > 5 * 1024 * 1024) {
                $addPersonError = 'The photo must be smaller than 5MB.';
            } elseif (!isset($photoFile['tmp_name']) || !is_uploaded_file($photoFile['tmp_name'])) {
                $addPersonError = 'The uploaded photo could not be verified.';
            } else {
                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($photoFile['tmp_name']);
                $allowedPhotoTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowedPhotoTypes[$mimeType])) {
                    $addPersonError = 'Only JPG, PNG, and WEBP photos are allowed.';
                } else {
                    $uploadDirectory = __DIR__ . '/assets/images/';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $addPersonError = 'Unable to create the photo upload directory.';
                    } else {
                        $fileName = bin2hex(random_bytes(16)) . '.' . $allowedPhotoTypes[$mimeType];
                        $uploadedPhotoPath = $uploadDirectory . $fileName;

                        if (move_uploaded_file($photoFile['tmp_name'], $uploadedPhotoPath)) {
                            $photo = 'assets/images/' . $fileName;
                        } else {
                            $uploadedPhotoPath = null;
                            $addPersonError = 'Unable to save the uploaded photo.';
                        }
                    }
                }
            }
        }

        if ($addPersonError === '') {
            try {
                ensureUserActionLogsTable($pdo);
                $pdo->beginTransaction();
                $insertPerson = $pdo->prepare("
                    INSERT INTO tbl_player
                    (full_name, nationality, email, personal_no, rank_code, offcode,passport_no,contact_no,citizenship_no,
                     gender, date_of_birth,posting_date, biography,national_id, photo, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,?, ?, ?)
                ");
                $insertPerson->execute([
                    $name,
                    $nationality !== '' ? $nationality : null,
                    $email !== '' ? $email : null,
                    $addPersonValues['personal_number'] !== '' ? $addPersonValues['personal_number'] : null,
                    $rankCode,
                    $offcode,
                    $passportNo !== '' ? $passportNo : null,
                    $contactNo !== '' ? $contactNo : null,
                    $citizenshipNo !== '' ? $citizenshipNo : null,
                    $gender !== '' ? $gender : null,
                    $dateOfBirth !== '' ? $dateOfBirth : null,
                    $postingDate !== '' ? $postingDate : null,
                    $biography !== '' ? $biography : null,
                    $national_id !== '' ? $national_id : null,
                    $photo,
                    $status
                ]);
                
                $personId = (int)$pdo->lastInsertId();

                $insertEngagement = $pdo->prepare("
                    INSERT INTO person_sports (person_id, sport_id, category_id, position, def_team_id)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $insertEngagement->execute([
                    $personId,
                    $sportId,
                    $categoryId,
                    $position !== '' ? $position : null,
                    $teamId
                ]);

                logUserAction('create', 'person', $personId, null, [
                    'full_name' => $name,
                    'slug' => $slug,
                    'nationality' => $nationality !== '' ? $nationality : null,
                    'email' => $email !== '' ? $email : null,
                    'personal_number' => $addPersonValues['personal_number'] !== '' ? $addPersonValues['personal_number'] : null,
                    'rank_code' => $rankCode,
                    'offcode' => $offcode,
                    'gender' => $gender !== '' ? $gender : null,
                    'date_of_birth' => $dateOfBirth !== '' ? $dateOfBirth : null,
                    'posting_date' => $postingDate !== '' ? $postingDate : null,
                    'biography' => $biography !== '' ? $biography : null,
                    'national_id' => $national_id !== '' ? $national_id : null,
                    'contact_no' => $contactNo !== '' ? $contactNo : null,
                    'citizenship_no' => $citizenshipNo !== '' ? $citizenshipNo : null,
                    'passport_no' => $passportNo !== '' ? $passportNo : null,
                    'photo' => $photo,
                    'status' => $status,
                    'sport_engagement' => [
                        'sport_id' => $sportId,
                        'category_id' => $categoryId,
                        'position' => $position !== '' ? $position : null,
                        'def_team_id' => $teamId
                    ]
                ]);

                $pdo->commit();
                redirectWithToast('players.php#people', 'Person added successfully.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedPhotoPath !== null && is_file($uploadedPhotoPath)) {
                    unlink($uploadedPhotoPath);
                }
                error_log($e->getMessage());
                $addPersonError = 'Unable to save this person. Please try again.';
            }
        }
    }
}

$queryInput = $_GET['q'] ?? '';
$q = is_string($queryInput) ? trim($queryInput) : '';
$sportFilter = filter_input(INPUT_GET, 'sport', FILTER_VALIDATE_INT);
$categoryFilter = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);
$sportFilter = $sportFilter && $sportFilter > 0 ? (int)$sportFilter : 0;
$categoryFilter = $categoryFilter && $categoryFilter > 0 ? (int)$categoryFilter : 0;
$pageInput = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $pageInput && $pageInput > 0 ? (int)$pageInput : 1;
$perPage = 12;

$where = ["p.status = 'active'", 's.status = 1'];
$params = [];

if ($q !== '') {
    $where[] = "(
        p.full_name LIKE ?
        OR p.personal_no LIKE ?
        OR p.nationality LIKE ?
        OR p.passport_no LIKE ?
        OR p.citizenship_no LIKE ?
        OR p.contact_no LIKE ?
        OR p.email LIKE ?
        OR p.biography LIKE ?
        OR s.name LIKE ?
        OR c.name LIKE ?
        OR ps.position LIKE ?
        OR ps.designation LIKE ?
        OR ps.qualification LIKE ?
        OR t.name LIKE ?
        OR dt.team_name LIKE ?
    )";
    $term = '%' . $q . '%';
    $params = array_merge($params, array_fill(0, 15, $term));
}

if ($sportFilter > 0) {
    $where[] = 'ps.sport_id = ?';
    $params[] = $sportFilter;
}

if ($categoryFilter > 0) {
    $where[] = 'ps.category_id = ?';
    $params[] = $categoryFilter;
}

if ($assignedSportId !== null) {
    $where[] = 'ps.sport_id = ?';
    $params[] = $assignedSportId;
}

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM (
        SELECT ps.person_id, ps.sport_id
        FROM person_sports ps
        INNER JOIN tbl_player p ON p.id = ps.person_id
        INNER JOIN tbl_sports s ON s.id = ps.sport_id
        INNER JOIN tbl_categories c ON c.id = ps.category_id
        LEFT JOIN teams t ON t.id = ps.team_id
        LEFT JOIN def_teams dt ON dt.id = ps.def_team_id
        WHERE $whereSql
        GROUP BY ps.person_id, ps.sport_id
    ) AS grouped_profiles
");

$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRecords / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$recordsStmt = $pdo->prepare("
    SELECT
        p.id,
        p.full_name,
        p.photo,
        p.email,
        p.status,
        s.name AS sport_name,
        GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') AS category_names,
        GROUP_CONCAT(
            DISTINCT COALESCE(
                NULLIF(ps.position, ''),
                NULLIF(ps.designation, ''),
                NULLIF(ps.qualification, ''),
                c.name
            )
            ORDER BY COALESCE(
                NULLIF(ps.position, ''),
                NULLIF(ps.designation, ''),
                NULLIF(ps.qualification, ''),
                c.name
            )
            SEPARATOR ', '
        ) AS role_summaries
    FROM person_sports ps
    INNER JOIN tbl_player p ON p.id = ps.person_id
    INNER JOIN tbl_sports s ON s.id = ps.sport_id
    INNER JOIN tbl_categories c ON c.id = ps.category_id
    LEFT JOIN teams t ON t.id = ps.team_id
    LEFT JOIN def_teams dt ON dt.id = ps.def_team_id
    WHERE $whereSql
    GROUP BY p.id, p.full_name, p.photo, p.email, p.status, s.id, s.name
    ORDER BY p.full_name, s.name
    LIMIT $perPage OFFSET $offset
");
$recordsStmt->execute($params);
$people = $recordsStmt->fetchAll();

$filterParams = [];
if ($q !== '') {
    $filterParams['q'] = $q;
}
if ($sportFilter > 0) {
    $filterParams['sport'] = $sportFilter;
}
if ($categoryFilter > 0) {
    $filterParams['category'] = $categoryFilter;
}
$activeFilterCount = count($filterParams);

$startRecord = $totalRecords > 0 ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalRecords);
$firstPage = max(1, $page - 2);
$lastPage = min($totalPages, $page + 2);
$pageUrl = static function ($targetPage) use ($filterParams) {
    return 'players.php?' . http_build_query($filterParams + ['page' => $targetPage]);
};

require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h2 class="fw-bold mb-1">Sportsman Directory</h2>
        <p class="text-secondary mb-0">Browse players, coaches, referees, officials, and other sports professionals.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary flex-shrink-0"
                data-bs-toggle="modal" data-bs-target="#directoryFilterModal">
            <i class="bi bi-funnel me-1" aria-hidden="true"></i>
            Filter
            <?php if ($activeFilterCount > 0): ?>
                <span class="badge bg-primary ms-1"><?= $activeFilterCount ?></span>
            <?php endif; ?>
        </button>
        <?php if ($canManagePlayers): ?>
            <button type="button" class="btn btn-primary flex-shrink-0"
                    data-bs-toggle="modal" data-bs-target="#addPersonModal">
                <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Add Person
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManagePlayers): ?>
    <div class="modal fade" id="addPersonModal" tabindex="-1"
         aria-labelledby="addPersonModalLabel" aria-hidden="true"
         <?= $addPersonModalOpen ? 'data-open-on-load="true"' : '' ?>>
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form method="POST" action="players.php" enctype="multipart/form-data"
                      class="modal-form-scroll">
                    <input type="hidden" name="add_person" value="1">
                    <input type="hidden" name="csrf_token" value="<?= e($addPersonCsrfToken) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="addPersonModalLabel">Add Person</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($addPersonError !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($addPersonError) ?></div>
                        <?php endif; ?>
                        <div class="add-person-form-grid">
                            <div class="add-person-form-field">
                                <label for="addPersonDepartment" class="form-label">Department</label>
                                <select id="addPersonDepartment" name="offcode" class="form-select">
                                    <option value="">Select department</option>
                                    <?php foreach ($departmentOptions as $department): ?>
                                        <option value="<?= (int)$department['OFFCODE'] ?>"
                                            <?= (int)$addPersonValues['offcode'] === (int)$department['OFFCODE'] ? 'selected' : '' ?>>
                                            <?= e($department['OFFICE_UNICODE']) ?> (<?= (int)$department['OFFCODE'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonPersonalNumber" class="form-label">Personal Number</label>
                                <input type="text" id="addPersonPersonalNumber" name="personal_number" class="form-control"
                                       value="<?= e($addPersonValues['personal_number']) ?>" maxlength="50">
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonRank" class="form-label">Rank</label>
                                <select id="addPersonRank" name="rank_code" class="form-select">
                                    <option value="">Select rank</option>
                                    <?php foreach ($rankOptions as $rank): ?>
                                        <option value="<?= (int)$rank['rank_code'] ?>"
                                            <?= (int)$addPersonValues['rank_code'] === (int)$rank['rank_code'] ? 'selected' : '' ?>>
                                            <?= e($rank['RANKNAME']) ?> (<?= (int)$rank['rank_code'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonName" class="form-label">Full Name *</label>
                                <input type="text" id="addPersonName" name="full_name" class="form-control"
                                       value="<?= e($addPersonValues['full_name']) ?>" required>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonEmail" class="form-label">Email</label>
                                <input type="email" id="addPersonEmail" name="email" class="form-control"
                                       value="<?= e($addPersonValues['email']) ?>">
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonSport" class="form-label">Sport *</label>
                                <select id="addPersonSport" name="sport_id" class="form-select" required>
                                    <option value="">Select sport</option>
                                    <?php foreach ($sports as $sport): ?>
                                        <option value="<?= (int)$sport['id'] ?>"
                                            <?= (int)$addPersonValues['sport_id'] === (int)$sport['id'] ? 'selected' : '' ?>>
                                            <?= e($sport['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonCategory" class="form-label">Role *</label>
                                <select id="addPersonCategory" name="category_id" class="form-select" required>
                                    <option value="">Select role</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= (int)$category['id'] ?>"
                                                data-sport-ids="<?= e(implode(',', $categorySportIds[(int)$category['id']] ?? [])) ?>"
                                            <?= (int)$addPersonValues['category_id'] === (int)$category['id'] ? 'selected' : '' ?>>
                                            <?= e($category['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonTeam" class="form-label">Team / Club</label>
                                <select id="addPersonTeam" name="def_team_id" class="form-select">
                                    <option value="">Select team or club</option>
                                    <?php foreach ($teamOptions as $team): ?>
                                        <option value="<?= (int)$team['id'] ?>"
                                            <?= (int)$addPersonValues['def_team_id'] === (int)$team['id'] ? 'selected' : '' ?>>
                                            <?= e($team['team_name']) ?>
                                            <?php if ($team['abbreviation']): ?>
                                                (<?= e($team['abbreviation']) ?>)
                                            <?php endif; ?>
                                            - <?= e($team['organization_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonPosition" class="form-label">Position / Designation</label>
                                <input type="text" id="addPersonPosition" name="position" class="form-control"
                                       value="<?= e($addPersonValues['position']) ?>" placeholder="e.g. Forward, Head Coach">
                            </div>
                         
                            <div class="add-person-form-field">
                                <label for="addPersonGender" class="form-label">Gender</label>
                                <select id="addPersonGender" name="gender" class="form-select">
                                    <option value="">Prefer not to say</option>
                                    <?php foreach (['Male', 'Female', 'Other', 'Prefer not to say'] as $gender): ?>
                                        <option value="<?= e($gender) ?>" <?= $addPersonValues['gender'] === $gender ? 'selected' : '' ?>>
                                            <?= e($gender) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonDob" class="form-label">Date of Birth</label>
                                <input type="text" id="addPersonDob" name="date_of_birth" class="form-control date-picker" placeholder="वर्ष-महिना-दिन"
                                       value="<?= e($addPersonValues['date_of_birth']) ?>">
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonpostingdate" class="form-label">Posting Date</label>
                                <input type="text" id="addPersonpostingDate" name="posting_date" class="form-control date-picker" placeholder="वर्ष-महिना-दिन"
                                       value="<?= e($addPersonValues['posting_date']) ?>">
                
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonPhoto" class="form-label">Photo</label>
                                <input type="file" id="addPersonPhoto" name="photo" class="form-control"
                                       accept="image/jpeg,image/png,image/webp">
                                <small class="text-secondary">JPG, PNG, or WEBP; maximum 5MB.</small>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonContactNo" class="form-label">Contact no.</label>
                                <input type="text" id="addPersonContactNo" name="contact_no" class="form-control" placeholder="Enter Contact no.">
                                <small class="text-secondary"></small>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonPhoto" class="form-label">Passport no.</label>
                                <input type="text" id="addPersonPassportNo" name="passport_no" class="form-control" placeholder="Enter Password no.">
                                       
                                <small class="text-secondary"></small>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonCitizenshipNo" class="form-label">Citizenship no.</label>
                                <input type="text" id="addPersonCitizenshipNo" name="citizenship_no" class="form-control" placeholder="Enter Citizenship no.">
                                       
                                <small class="text-secondary"></small>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonStatus" class="form-label">Status</label>
                                <select id="addPersonStatus" name="status" class="form-select">
                                    <?php foreach (['active', 'inactive', 'retired'] as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $addPersonValues['status'] === $status ? 'selected' : '' ?>>
                                            <?= e(ucfirst($status)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">                               
                                <label for="addPersonNationality" class="form-label">Nationality</label>

                                <select id="addPersonNationality" name="nationality" class="form-control">
                                    <option value="">Select Nationality</option>

                                    <?php foreach ($nationalities as $nationality): ?>
                                        <option
                                            value="<?= e($nationality['country']) ?>"
                                            <?= ($addPersonValues['nationality'] ?? '') === $nationality['country'] ? 'selected' : '' ?>
                                        >
                                            <?= e($nationality['country']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="add-person-form-field">
                                <label for="addPersonNationalId" class="form-label">National ID</label>
                                <input type="text" id="addPersonNationalId" name="national_id" class="form-control"
                                       value="<?= e($addPersonValues['national_id']?? '') ?>">
                            </div>
                            <div class="add-person-form-field add-person-form-wide">
                                <label for="addPersonBiography" class="form-label">Biography</label>
                                <textarea id="addPersonBiography" name="biography" class="form-control" rows="4"><?= e($addPersonValues['biography']) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Save Person
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal fade" id="directoryFilterModal" tabindex="-1"
     aria-labelledby="directoryFilterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="GET" action="players.php">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="directoryFilterModalLabel">Filter people</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="directoryQuery" class="form-label">Search</label>
                        <input type="search" id="directoryQuery" name="q" value="<?= e($q) ?>"
                               class="form-control" placeholder="Name, email, sport, team, or role">
                    </div>
                    <div class="mb-3">
                        <label for="directorySport" class="form-label">Sport</label>
                        <select id="directorySport" name="sport" class="form-select">
                            <option value="">All sports</option>
                            <?php foreach ($sports as $sport): ?>
                                <option value="<?= (int)$sport['id'] ?>" <?= $sportFilter === (int)$sport['id'] ? 'selected' : '' ?>>
                                    <?= e($sport['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="directoryCategory" class="form-label">Role</label>
                        <select id="directoryCategory" name="category" class="form-select">
                            <option value="">All roles</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int)$category['id'] ?>" <?= $categoryFilter === (int)$category['id'] ? 'selected' : '' ?>>
                                    <?= e($category['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <a href="players.php" class="btn btn-light">Clear filters</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel me-1" aria-hidden="true"></i> Apply filters
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" aria-live="polite">
    <p class="text-secondary mb-0">
        Showing <strong><?= $startRecord ?>–<?= $endRecord ?></strong> of
        <strong><?= $totalRecords ?></strong> player-sport profiles
    </p>
</div>

<form method="GET" action="players.php" class="directory-keyword-search mb-3" role="search">
    <?php if ($sportFilter > 0): ?>
        <input type="hidden" name="sport" value="<?= $sportFilter ?>">
    <?php endif; ?>
    <?php if ($categoryFilter > 0): ?>
        <input type="hidden" name="category" value="<?= $categoryFilter ?>">
    <?php endif; ?>
    <label for="peopleKeywordSearch" class="form-label fw-semibold">Search people by keyword</label>
    <div class="input-group">
        <input type="search" id="peopleKeywordSearch" name="q" value="<?= e($q) ?>"
               class="form-control" placeholder="Name, email, sport, team, role, or position"
               aria-label="Search people by keyword">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-search me-1" aria-hidden="true"></i> Search
        </button>
        <?php if ($q !== ''): ?>
            <a href="<?= e('players.php' . ($filterParams ? '?' . http_build_query(array_diff_key($filterParams, ['q' => true])) : '')) ?>"
               class="btn btn-outline-secondary">Clear search</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($people): ?>
    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive directory-table-wrap">
            <table class="table table-hover align-middle mb-0 directory-table">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Person</th>
                        <th scope="col">Sport</th>
                        <th scope="col">Roles / Positions</th>
                        <th scope="col">Contact</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Profile</th>
                        <?php if ($canManagePlayers): ?>
                            <th scope="col" class="text-end">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
        <?php foreach ($people as $person): ?>
            <?php
            $role = $person['role_summaries'] ?: $person['category_names'];
            $photoUrl = $directoryPhoto($person['photo']);
            ?>
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2 directory-list-person">
                        <?php if ($photoUrl !== ''): ?>
                            <img src="<?= e($photoUrl) ?>"
                                 class="directory-person-photo"
                                 alt=""
                                 loading="lazy"
                                 decoding="async">
                        <?php else: ?>
                            <span class="directory-person-photo directory-person-photo-placeholder" aria-hidden="true">
                                <i class="bi bi-person-fill"></i>
                            </span>
                        <?php endif; ?>
                        <div>
                            <a class="directory-profile-trigger"
                               href="individual_player.php?id=<?= (int)$person['id'] ?>">
                                <?= e($person['full_name']) ?>
                            </a>
                            <div class="small text-secondary"><?= e($person['category_names']) ?></div>
                        </div>
                    </div>
                </td>
                <td>
                    <span class="badge bg-primary-subtle text-primary">
                        <i class="bi bi-trophy" aria-hidden="true"></i>
                        <?= e($person['sport_name']) ?>
                    </span>
                </td>
                <td><?= e($role ?: '-') ?></td>
                <td>
                    <?php if (!empty($person['email'])): ?>
                        <a href="mailto:<?= e($person['email']) ?>"><?= e($person['email']) ?></a>
                    <?php else: ?>
                        <span class="text-secondary">Not provided</span>
                    <?php endif; ?>
                </td>
                <td>
                    <span class="badge <?= $person['status'] === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                        <?= e(ucfirst($person['status'])) ?>
                    </span>
                </td>
                <td class="text-end">
                    <a class="btn btn-sm btn-outline-primary"
                       href="individual_player.php?id=<?= (int)$person['id'] ?>"
                       aria-label="View <?= e($person['full_name']) ?> profile">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                        <span class="d-none d-md-inline ms-1">View</span>
                    </a>
                </td>
                <?php if ($canManagePlayers): ?>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="admin/edit-person.php?id=<?= (int)$person['id'] ?>">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                            <span class="d-none d-md-inline ms-1">Edit</span>
                        </a>
                        <form method="POST" action="admin/delete-person.php" class="d-inline"
                              data-swal-confirm
                              data-swal-title="Delete <?= e($person['full_name']) ?>?"
                              data-swal-text="This action cannot be undone.">
                            <input type="hidden" name="id" value="<?= (int)$person['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($personDeleteCsrfToken) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                <span class="d-none d-md-inline ms-1">Delete</span>
                            </button>
                        </form>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="mt-4" aria-label="Sportsman directory pages">
            <ul class="pagination justify-content-center flex-wrap">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <?php if ($page > 1): ?>
                        <a class="page-link" href="<?= e($pageUrl($page - 1)) ?>" aria-label="Previous page">
                            <i class="bi bi-chevron-left" aria-hidden="true"></i>
                            <span class="d-none d-sm-inline ms-1">Previous</span>
                        </a>
                    <?php else: ?>
                        <span class="page-link" aria-hidden="true">
                            <i class="bi bi-chevron-left"></i>
                            <span class="d-none d-sm-inline ms-1">Previous</span>
                        </span>
                    <?php endif; ?>
                </li>

                <?php if ($firstPage > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= e($pageUrl(1)) ?>">1</a>
                    </li>
                    <?php if ($firstPage > 2): ?>
                        <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++): ?>
                    <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                        <?php if ($pageNumber === $page): ?>
                            <span class="page-link" aria-current="page"><?= $pageNumber ?></span>
                        <?php else: ?>
                            <a class="page-link" href="<?= e($pageUrl($pageNumber)) ?>"><?= $pageNumber ?></a>
                        <?php endif; ?>
                    </li>
                <?php endfor; ?>

                <?php if ($lastPage < $totalPages): ?>
                    <?php if ($lastPage < $totalPages - 1): ?>
                        <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                    <?php endif; ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= e($pageUrl($totalPages)) ?>"><?= $totalPages ?></a>
                    </li>
                <?php endif; ?>

                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <?php if ($page < $totalPages): ?>
                        <a class="page-link" href="<?= e($pageUrl($page + 1)) ?>" aria-label="Next page">
                            <span class="d-none d-sm-inline me-1">Next</span>
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </a>
                    <?php else: ?>
                        <span class="page-link" aria-hidden="true">
                            <span class="d-none d-sm-inline me-1">Next</span>
                            <i class="bi bi-chevron-right"></i>
                        </span>
                    <?php endif; ?>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php else: ?>
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body text-center py-5">
            <i class="bi bi-person-vcard directory-empty-icon" aria-hidden="true"></i>
            <h3 class="h5 fw-bold mt-3">No sports professionals found</h3>
            <p class="text-secondary mb-0">Try changing your search or clearing one or more filters.</p>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
