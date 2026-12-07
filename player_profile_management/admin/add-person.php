<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');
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

$pageTitle = "Add Person";
$error = '';
$csrfToken = $_SESSION['add_person_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_person_csrf_token'] = $csrfToken;
$personalNumber = '';
$rankCode = null;
$offcode = null;

if ($assignedSportId === null) {
    $sports = getSports($pdo);
} else {
    $sportsStmt = $pdo->prepare("
        SELECT id, name, slug
        FROM tbl_sports
        WHERE id = ? AND status = 1
    ");
    $sportsStmt->execute([$assignedSportId]);
    $sports = $sportsStmt->fetchAll();
    if (!$sports) {
        http_response_code(403);
        exit('Access denied.');
    }
}
if ($assignedSportId === null) {
    $categories = $pdo->query("
        SELECT * FROM tbl_categories WHERE entity_type = 'person'
        ORDER BY name
    ")->fetchAll();
} else {
    $categoriesStmt = $pdo->prepare("
        SELECT c.*
        FROM tbl_categories c
        INNER JOIN sport_categories sc ON sc.category_id = c.id
        WHERE c.entity_type = 'person' AND sc.sport_id = ?
        ORDER BY c.name
    ");
    $categoriesStmt->execute([$assignedSportId]);
    $categories = $categoriesStmt->fetchAll();
}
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
$sportSlugInput = $_GET['sport'] ?? '';
$categorySlugInput = $_GET['category'] ?? '';
$sportSlug = is_string($sportSlugInput) ? $sportSlugInput : '';
$categorySlug = is_string($categorySlugInput) ? $categorySlugInput : '';
$selectedSportId = $assignedSportId ?? 0;
$selectedCategoryId = $assignedSportId !== null && $categories
    ? (int)$categories[0]['id']
    : 0;
$teamId = null;

if ($sportSlug !== '') {
    $selectedSport = getSport($pdo, $sportSlug);
    if ($selectedSport) {
        if (!canAccessSport($selectedSport)) {
            http_response_code(403);
            exit('Access denied.');
        }
        $selectedSportId = (int)$selectedSport['id'];
        $categoryStmt = $pdo->prepare("
            SELECT c.id
            FROM tbl_categories c
            INNER JOIN sport_categories sc ON sc.category_id = c.id
            WHERE sc.sport_id = ?
              AND c.slug = ?
              AND c.entity_type = 'person'
            LIMIT 1
        ");
        $categoryStmt->execute([$selectedSportId, $categorySlug]);
        $selectedCategoryId = (int)$categoryStmt->fetchColumn();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('The request could not be verified.');
    }

    $name = trim($_POST['full_name'] ?? '');
    $sportId = (int)($_POST['sport_id'] ?? 0);
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $teamIdInput = $_POST['def_team_id'] ?? '';
    $teamId = is_string($teamIdInput) && ctype_digit($teamIdInput) && (int)$teamIdInput > 0
        ? (int)$teamIdInput
        : null;

    $nationality = trim($_POST['nationality'] ?? '');
    $personalNumberInput = $_POST['personal_number'] ?? '';
    $personalNumber = is_string($personalNumberInput) ? trim($personalNumberInput) : '';
    $rankCodeInput = $_POST['rank_code'] ?? '';
    $offcodeInput = $_POST['offcode'] ?? '';
    $rankCode = is_string($rankCodeInput) && ctype_digit($rankCodeInput) && (int)$rankCodeInput > 0
        ? (int)$rankCodeInput
        : null;
    $offcode = is_string($offcodeInput) && ctype_digit($offcodeInput) && (int)$offcodeInput > 0
        ? (int)$offcodeInput
        : null;
    $gender = trim($_POST['gender'] ?? '');
    $dob = $_POST['date_of_birth'] ?: null;
    $position = trim($_POST['position'] ?? '');
    $biography = trim($_POST['biography'] ?? '');
    $biography = trim($_POST['biography'] ?? '');
$photo = null;

// Process uploaded photo
if (isset($_FILES['photo']) &&
    $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {

    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        $error = "Photo upload failed.";
    } else {

        $uploadDir = __DIR__ . "/../assets/images/";

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $tmpName = $_FILES['photo']['tmp_name'];
        $mime = mime_content_type($tmpName);

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($allowedTypes[$mime])) {
            $error = "Only JPG, PNG and WEBP images allowed.";

        } elseif ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
            $error = "Image must be smaller than 5MB.";

        } else {

            $fileName = uniqid('person_', true) . '.' . $allowedTypes[$mime];

            if (move_uploaded_file($tmpName, $uploadDir . $fileName)) {
                $photo = "assets/images/" . $fileName;
            } else {
                $error = "Unable to save photo.";
            }
        }
    }
}

    $status = $_POST['status'] ?? 'active';

    if (strlen($personalNumber) > 50) {
        $error = 'Personal number must be 50 characters or fewer.';
    } elseif ($teamIdInput !== '' && $teamId === null) {
        $error = 'Choose a valid team or club.';
    } elseif (($rankCodeInput !== '' && $rankCode === null) || ($offcodeInput !== '' && $offcode === null)) {
        $error = 'Choose a valid rank and department.';
    } elseif (
        !$name
        || !$sportId
        || !$categoryId
        || ($assignedSportId !== null && $sportId !== $assignedSportId)
    ) {
        $error = "Please complete all required fields.";
    } else {

        $check = $pdo->prepare("
            SELECT COUNT(*) FROM sport_categories sc
            JOIN tbl_categories c ON c.id = sc.category_id
            WHERE sc.sport_id = ?
              AND sc.category_id = ?
              AND c.entity_type = 'person'
        ");

        $check->execute([$sportId, $categoryId]);

        if (!$check->fetchColumn()) {
            $error = "Invalid sport or category selection.";
        } else {
            if ($rankCode !== null) {
                $rankCheck = $pdo->prepare("SELECT COUNT(*) FROM def_rank WHERE rank_code = ?");
                $rankCheck->execute([$rankCode]);
                if (!(int)$rankCheck->fetchColumn()) {
                    $error = 'Choose a rank from the available options.';
                }
            }
            if ($error === '' && $offcode !== null) {
                $departmentCheck = $pdo->prepare("SELECT COUNT(*) FROM def_department WHERE OFFCODE = ?");
                $departmentCheck->execute([$offcode]);
                if (!(int)$departmentCheck->fetchColumn()) {
                    $error = 'Choose a department from the available options.';
                }
            }
            if ($error === '' && $teamId !== null) {
                $teamCheck = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM def_teams
                    WHERE id = ? AND is_active = 'Y' AND sports_id = ?
                ");
                $teamCheck->execute([$teamId, $sportId]);
                if (!(int)$teamCheck->fetchColumn()) {
                    $error = 'Choose an active team or club.';
                }
            }

            if ($error === '') {
                try {
                    ensureUserActionLogsTable($pdo);
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        INSERT INTO tbl_player
                        (full_name, nationality, personal_number, rank_code, offcode, gender,
                         date_of_birth, biography, photo, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $name, $nationality, $personalNumber !== '' ? $personalNumber : null,
                        $rankCode, $offcode, $gender, $dob, $biography, $photo, $status
                    ]);

                    $personId = $pdo->lastInsertId();

                    $stmt = $pdo->prepare("
                        INSERT INTO person_sports
                        (person_id, sport_id, category_id, position, def_team_id)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $personId, $sportId, $categoryId, $position, $teamId
                    ]);

                    logUserAction('create', 'person', $personId, null, [
                        'full_name' => $name,
                        'slug' => null,
                        'nationality' => $nationality,
                        'personal_number' => $personalNumber !== '' ? $personalNumber : null,
                        'rank_code' => $rankCode,
                        'offcode' => $offcode,
                        'gender' => $gender,
                        'date_of_birth' => $dob,
                        'biography' => $biography,
                        'photo' => $photo,
                        'status' => $status,
                        'sport_engagement' => [
                            'sport_id' => $sportId,
                            'category_id' => $categoryId,
                            'position' => $position,
                            'def_team_id' => $teamId
                        ]
                    ]);
                    $pdo->commit();

                    redirectWithToast('../individual_profile.php?id=' . $personId, 'Person added successfully.');

                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($e->getMessage());
                    $error = "Unable to save the record.";
                }
            }
        }
    }
}

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-4">Add New Person</h2>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="row g-3 add-person-form-grid add-person-page-grid">

                <div class="col-md-6">
                    <label class="form-label">Department</label>
                    <select name="offcode" class="form-select">
                        <option value="">Select department</option>
                        <?php foreach ($departmentOptions as $department): ?>
                            <option value="<?= (int)$department['OFFCODE'] ?>"
                                <?= $offcode === (int)$department['OFFCODE'] ? 'selected' : '' ?>>
                                <?= e($department['OFFICE_UNICODE']) ?> (<?= (int)$department['OFFCODE'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Personal Number</label>
                    <input type="text" name="personal_number" class="form-control"
                           value="<?= e($personalNumber) ?>" maxlength="50">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Rank</label>
                    <select name="rank_code" class="form-select">
                        <option value="">Select rank</option>
                        <?php foreach ($rankOptions as $rank): ?>
                            <option value="<?= (int)$rank['rank_code'] ?>"
                                <?= $rankCode === (int)$rank['rank_code'] ? 'selected' : '' ?>>
                                <?= e($rank['RANKNAME']) ?> (<?= (int)$rank['rank_code'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Full Name *</label>
                    <input type="text"
                           name="full_name"
                           class="form-control"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Nationality</label>
                    <select name="nationality" class="form-select" required>
                        <option value=""> Select Country</option>
                        <option value="Nepal"> Nepal</option>
                        <option value="India"> India</option>
                        <option value="Pakistan"> Pakistan</option>
                        <option value="Bhutan"> Bhutan</option>
                        <option value="America"> America</option>
                        <option value="China"> China</option>
                        <option value="Ghana"> Ghana</option>
                        <option value="Maldives"> Maldives</option>
                        <option value="Canada"> Canada</option>
                        <option value="UK"> UK</option>
                        <option value="Germany"> Germany</option>
                        <option value="France"> France</option>
                        <option value="South Korea"> South Korea</option>
                        <option value="Bangladesh"> Bangladesh</option>
                        <option value="Japan"> Japan</option>
        </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Sport *</label>
                    <select name="sport_id" class="form-select" required>
                        <option value="">Select sport</option>
                        <?php foreach ($sports as $sport): ?>
                            <option value="<?= (int)$sport['id'] ?>" <?= $selectedSportId === (int)$sport['id'] ? 'selected' : '' ?>>
                                <?= e($sport['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Category *</label>
                    <select name="category_id" class="form-select" required>
                        <option value="">Select category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int)$category['id'] ?>" <?= $selectedCategoryId === (int)$category['id'] ? 'selected' : '' ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Team / Club</label>
                    <select name="def_team_id" class="form-select">
                        <option value="">Select team or club</option>
                        <?php foreach ($teamOptions as $team): ?>
                            <option value="<?= (int)$team['id'] ?>"
                                <?= $teamId === (int)$team['id'] ? 'selected' : '' ?>>
                                <?= e($team['team_name']) ?>
                                <?php if ($team['abbreviation']): ?>
                                    (<?= e($team['abbreviation']) ?>)
                                <?php endif; ?>
                                - <?= e($team['organization_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Position / Designation</label>
                    <input type="text"
                           name="position"
                           class="form-control"
                           placeholder="e.g. Forward, Head Coach">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                        <option value="">Select</option>
                        <option>Male</option>
                        <option>Female</option>
                        <option>Other</option>
                        <option>Prefer not to say</option>
                    </select>
                </div>

                               <div class="col-md-6">
                    <label class="form-label">Upload Photo</label>
                    <input type="file"
                           name="photo"
                           class="form-control"
                           accept="image/jpeg, image/png, image/webp">
                           placeholder="image">
                    <small class="text-secondary">
                        Select JPG, PNG or WEBP (maximum 5MB).
                    </small>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="retired">Retired</option>
                    </select>
                <div class="col-md-6">
                    <label class="form-label">Date of Birth</label>
                    <input type="date"
                           name="date_of_birth"
                           class="form-control">
                </div>
                </div>

                <div class="col-12">
                    <label class="form-label">Biography</label>
                    <textarea name="biography"
                              class="form-control"
                              rows="5"></textarea>
                </div>

                <div class="col-12">
                    <button class="btn btn-primary px-4">
                        <i class="bi bi-save me-2"></i>
                        Save Person
                    </button>

                    <a href="../index.php"
                       class="btn btn-light ms-2">
                        Cancel
                    </a>
                </div>

            </div>

        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
