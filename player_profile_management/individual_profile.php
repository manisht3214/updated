<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

ensureDefTeamsSchema($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    http_response_code(404);
    exit('Invalid profile.');
}

$stmt = $pdo->prepare("
    SELECT p.*, r.RANKNAME AS rank_name, d.OFFICE_UNICODE AS department_name
    FROM tbl_player p
    LEFT JOIN def_rank r ON r.rank_code = p.rank_code
    LEFT JOIN def_department d ON d.OFFCODE = p.offcode
    WHERE p.id = ?
    LIMIT 1
");

$stmt->execute([$id]);
$person = $stmt->fetch();

if (!$person) {
    http_response_code(404);
    exit('Profile not found.');
}
if (!canManagePerson($pdo, $id)) {
    http_response_code(403);
    exit('Access denied.');
}

$currentProfileUser = currentUser() ?? [];
$isSportsUser = (string)($currentProfileUser['user_type'] ?? '') === '3';
$assignedProfileSportId = null;
if ($isSportsUser) {
    $assignedSportInput = $currentProfileUser['sports_type'] ?? '';
    if (!is_scalar($assignedSportInput) || !ctype_digit(trim((string)$assignedSportInput))) {
        http_response_code(403);
        exit('Access denied.');
    }
    $assignedProfileSportId = (int)$assignedSportInput;
}

$statisticsSql = "
    SELECT statistics
    FROM person_sports
    WHERE person_id = ? AND is_active = 'Y'
";
$statisticsParams = [$id];
if ($assignedProfileSportId !== null) {
    $statisticsSql .= " AND sport_id = ?";
    $statisticsParams[] = $assignedProfileSportId;
}
$statisticsSql .= " ORDER BY id DESC LIMIT 1";
$statisticsStmt = $pdo->prepare($statisticsSql);
$statisticsStmt->execute($statisticsParams);
$statistics = json_decode($statisticsStmt->fetchColumn() ?: '{}', true) ?: [];

$profileEditFields = [
    'full_name', 'personal_no', 'rank_code', 'offcode', 'gender', 'date_of_birth',
    'nationality', 'passport_no', 'citizenship_no', 'contact_no', 'email',
    'biography', 'status'
];
$profileEditValues = $person;
$profileEditError = '';
$profileEditModalOpen = false;
$profileEditCsrfToken = '';
if (isUserManager()) {
    $profileEditCsrfToken = $_SESSION['profile_edit_csrf_token'] ?? bin2hex(random_bytes(32));
    $_SESSION['profile_edit_csrf_token'] = $profileEditCsrfToken;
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
$nationalityOptions = $pdo->query("
    SELECT country
    FROM def_nationality
    ORDER BY country ASC
")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireUserManagementAccess('login.php');
    $profileEditModalOpen = true;

    foreach ($profileEditFields as $field) {
        $postedValue = $_POST[$field] ?? '';
        $profileEditValues[$field] = is_string($postedValue) ? trim($postedValue) : '';
    }

    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($profileEditCsrfToken, $_POST['csrf_token'])
    ) {
        $profileEditError = 'The request could not be verified. Reload the page and try again.';
    } else {
        $uploadedPhotoPath = null;
        try {
            $readText = function ($field, $maxLength = null) {
                $value = $_POST[$field] ?? '';
                if (!is_string($value)) {
                    throw new InvalidArgumentException('Please enter valid profile details.');
                }
                $value = trim($value);
                $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
                if ($maxLength !== null && $length > $maxLength) {
                    throw new InvalidArgumentException('One or more profile values are too long.');
                }
                return $value;
            };

            $name = $readText('full_name', 180);
            $personalNo = $readText('personal_no', 50);
            $gender = $readText('gender', 30);
            $nationality = $readText('nationality', 100);
            $passportNo = $readText('passport_no', 100);
            $citizenshipNo = $readText('citizenship_no', 100);
            $contactNo = $readText('contact_no', 100);
            $email = $readText('email', 180);
            $biography = $readText('biography');
            $status = $readText('status', 10);
            $dateOfBirthInput = $readText('date_of_birth', 10);
            $rankInput = $readText('rank_code', 20);
            $departmentInput = $readText('offcode', 20);

            $rankCode = $rankInput === '' ? null : (ctype_digit($rankInput) && (int)$rankInput > 0 ? (int)$rankInput : null);
            $offcode = $departmentInput === '' ? null : (ctype_digit($departmentInput) && (int)$departmentInput > 0 ? (int)$departmentInput : null);
            $dateOfBirth = null;
            if ($dateOfBirthInput !== '') {
                $dateValue = DateTime::createFromFormat('!Y-m-d', $dateOfBirthInput);
                if (!$dateValue || $dateValue->format('Y-m-d') !== $dateOfBirthInput) {
                    throw new InvalidArgumentException('Enter a valid date of birth.');
                }
                $dateOfBirth = $dateOfBirthInput;
            }

            if ($name === '' || ($rankInput !== '' && $rankCode === null) || ($departmentInput !== '' && $offcode === null)) {
                throw new InvalidArgumentException('Please enter a name and choose valid rank and department values.');
            }
            if (!in_array($status, ['active', 'inactive', 'retired'], true)) {
                throw new InvalidArgumentException('Choose a valid profile status.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid email address.');
            }

            if ($rankCode !== null) {
                $rankCheck = $pdo->prepare("SELECT COUNT(*) FROM def_rank WHERE rank_code = ?");
                $rankCheck->execute([$rankCode]);
                if (!(int)$rankCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Choose a rank from the available options.');
                }
            }
            if ($offcode !== null) {
                $departmentCheck = $pdo->prepare("SELECT COUNT(*) FROM def_department WHERE OFFCODE = ?");
                $departmentCheck->execute([$offcode]);
                if (!(int)$departmentCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Choose a department from the available options.');
                }
            }

            $photo = (string)($person['photo'] ?? '');
            $photoFile = $_FILES['photo'] ?? null;
            if (is_array($photoFile) && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('Photo upload failed. Please choose another image.');
                }
                if (($photoFile['size'] ?? 0) > 5 * 1024 * 1024) {
                    throw new InvalidArgumentException('The photo must be smaller than 5MB.');
                }
                if (!isset($photoFile['tmp_name']) || !is_uploaded_file($photoFile['tmp_name'])) {
                    throw new InvalidArgumentException('The uploaded photo could not be verified.');
                }

                $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($photoFile['tmp_name']);
                $allowedPhotoTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];
                if (!isset($allowedPhotoTypes[$mimeType])) {
                    throw new InvalidArgumentException('Only JPG, PNG, and WEBP photos are allowed.');
                }

                $uploadDirectory = __DIR__ . '/assets/images/';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('Unable to create the photo upload directory.');
                }
                $fileName = bin2hex(random_bytes(16)) . '.' . $allowedPhotoTypes[$mimeType];
                $uploadedPhotoPath = $uploadDirectory . $fileName;
                if (!move_uploaded_file($photoFile['tmp_name'], $uploadedPhotoPath)) {
                    $uploadedPhotoPath = null;
                    throw new RuntimeException('Unable to save the uploaded photo.');
                }
                $photo = 'assets/images/' . $fileName;
            }

            $newData = [
                'full_name' => $name,
                'personal_no' => $personalNo !== '' ? $personalNo : null,
                'rank_code' => $rankCode,
                'offcode' => $offcode,
                'gender' => $gender !== '' ? $gender : null,
                'date_of_birth' => $dateOfBirth,
                'nationality' => $nationality !== '' ? $nationality : null,
                'passport_no' => $passportNo !== '' ? $passportNo : null,
                'citizenship_no' => $citizenshipNo !== '' ? $citizenshipNo : null,
                'contact_no' => $contactNo !== '' ? $contactNo : null,
                'email' => $email !== '' ? $email : null,
                'photo' => $photo !== '' ? $photo : null,
                'biography' => $biography !== '' ? $biography : null,
                'status' => $status
            ];

            ensureUserActionLogsTable($pdo);
            $pdo->beginTransaction();
            $updatePerson = $pdo->prepare("
                UPDATE tbl_player SET
                    full_name = ?, personal_no = ?, rank_code = ?, offcode = ?, gender = ?,
                    date_of_birth = ?, nationality = ?, passport_no = ?, citizenship_no = ?,
                    contact_no = ?, email = ?, photo = ?, biography = ?, status = ?
                WHERE id = ?
            ");
            $updatePerson->execute([
                $newData['full_name'], $newData['personal_no'], $newData['rank_code'], $newData['offcode'],
                $newData['gender'], $newData['date_of_birth'], $newData['nationality'], $newData['passport_no'],
                $newData['citizenship_no'], $newData['contact_no'], $newData['email'], $newData['photo'],
                $newData['biography'], $newData['status'], $id
            ]);
            logUserAction('update', 'person', $id, $person, $newData);
            $pdo->commit();
            redirectWithToast('individual_profile.php?id=' . $id, 'Person updated successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploadedPhotoPath !== null && is_file($uploadedPhotoPath)) {
                unlink($uploadedPhotoPath);
            }
            if ($e instanceof InvalidArgumentException) {
                $profileEditError = $e->getMessage();
            } else {
                error_log($e->getMessage());
                $profileEditError = 'Unable to update the person. Please try again.';
            }
        }
    }
}

$profileDataCsrfToken = '';
if (isUserManager()) {
    $profileDataCsrfToken = $_SESSION['profile_data_csrf_token'] ?? bin2hex(random_bytes(32));
    $_SESSION['profile_data_csrf_token'] = $profileDataCsrfToken;
}

$pageTitle = $person['full_name'];
$profileDataPage = true;
$editDateOfBirth = (string)($profileEditValues['date_of_birth'] ?? '');
$profileEditNationality = (string)($profileEditValues['nationality'] ?? '');
$profileNationalityOptionExists = false;
foreach ($nationalityOptions as $nationalityOption) {
    if ($nationalityOption['country'] === $profileEditNationality) {
        $profileNationalityOptionExists = true;
        break;
    }
}
if ($editDateOfBirth === '0000-00-00') {
    $editDateOfBirth = '';
}
$displayProfileValue = static function ($value) {
    $value = trim((string)$value);
    return $value === '' || $value === '0000-00-00' ? '-' : e($value);
};
$profilePhotoPath = profilePhoto($person['photo']);
$hasProfilePhoto = $profilePhotoPath !== 'assets/uploads/default-avatar.png';

require_once 'includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="index.php">Dashboard</a>
        </li>
        <li class="breadcrumb-item active">
            Profile
        </li>
    </ol>
</nav>

<div class="profile-header rounded-4 mb-4">
    <div class="row align-items-start g-4">
        <div class="col-12 col-md-auto text-center">
            <?php if ($hasProfilePhoto): ?>
                <img src="<?= e($profilePhotoPath) ?>" class="profile-photo" alt="<?= e($person['full_name']) ?>">
            <?php else: ?>
                <div class="profile-photo profile-photo-placeholder" aria-hidden="true">
                    <i class="bi bi-person-fill"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="col profile-header-content">
            <div class="profile-header-title-row">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h2 class="profile-name mb-0"><?= e($person['full_name']) ?></h2>
                    <span class="badge <?= $person['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>">
                        <?= e(ucfirst($person['status'] ?? '')) ?>
                    </span>
                </div>
                <div class="profile-header-actions">
                    <?php if (isUserManager()): ?>
                        <button type="button" class="btn btn-sm btn-warning profile-edit-trigger"
                                data-bs-toggle="modal" data-bs-target="#editProfileModal"
                                aria-controls="editProfileModal">
                            <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit Profile
                        </button>
                    <?php endif; ?>
                    <a href="javascript:history.back()" class="btn btn-sm btn-outline-light">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back
                    </a>
                </div>
            </div>

            <div class="profile-details-grid">
                <div class="profile-detail">
                    <span>Profile ID</span><strong><?= (int)$person['id'] ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Personal Number</span><strong><?= $displayProfileValue($person['personal_no'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Rank</span><strong><?= $displayProfileValue($person['rank_name'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Department / Unit</span><strong><?= $displayProfileValue($person['department_name'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Posting Date</span><strong><?= $displayProfileValue($person['posting_date'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Gender</span><strong><?= $displayProfileValue($person['gender'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Date of Birth</span><strong><?= $displayProfileValue($person['date_of_birth'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Nationality</span><strong><?= $displayProfileValue($person['nationality'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>National ID</span><strong><?= $displayProfileValue($person['national_id'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Passport Number</span><strong><?= $displayProfileValue($person['passport_no'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Citizenship Number</span><strong><?= $displayProfileValue($person['citizenship_no'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Contact Number</span><strong><?= $displayProfileValue($person['contact_no'] ?? '') ?></strong>
                </div>
                <div class="profile-detail">
                    <span>Email</span><strong><?= $displayProfileValue($person['email'] ?? '') ?></strong>
                </div>
            </div>

            <div class="profile-header-biography mt-3">
                <span>Biography</span>
                <p class="mb-0"><?= nl2br(e($person['biography'] ?: 'No biography available.')) ?></p>
            </div>
        </div>

    </div>
</div>

<div class="row g-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 career-professional-card">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-3">Career & Professional Information</h5>
                <div class="table-responsive">
                    <table class="table align-middle profile-career-table" data-profile-section="career">
                        <thead>
                            <tr>
                                <th>Sport</th>
                                <th>Category</th>
                                <th>Position / Role</th>
                                <th>Qualification</th>
                                <th>Team / Club</th>
                                <th>Organization</th>
                                <th>Jersey Number</th>
                                <th>Club Joining Date</th>
                                <th>Status</th>
                                
                                <?php if (isUserManager()): ?><th>Action</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php if ($statistics): ?>
        <div class="col-12 col-xl-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3">Performance Statistics</h5>
                    <div class="row g-3">
                        <?php foreach ($statistics as $key => $value): ?>
                            <div class="col-6 col-md-4 col-xl-6">
                                <div class="stat-card">
                                    <h3><?= e($value) ?></h3>
                                    <span><?= e(ucwords(str_replace('_', ' ', $key))) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-3">Achievements & Awards</h5>
                <div class="table-responsive">
                    <table class="table align-middle" data-profile-section="achievements">
                        <thead>
                            <tr>
                                <th>Sport Name</th>
                                <th>Achievement Type</th>
                                <th>Title</th>
                                <th>Position - Rank</th>
                                <th>Event Name</th>
                                <th>Event Category</th>
                                <th>Achievement Date</th>
                                <?php if (isUserManager()): ?><th>Action</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php if (!$isSportsUser): ?>
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-3">Medical History</h5>
                <div class="table-responsive">
                    <table class="table align-middle" data-profile-section="medical">
                        <thead>
                            <tr>
                                <th>Player Status</th>
                                <th>Health Status</th>
                                <th>Injury Type</th>
                                <th>Injured Date</th>
                                <th>Injured Body Part</th>
                                <th>Possible Return Date</th>
                                <th>Recovered Date</th>
                                <th>Attachments</th>
                                <th>Doctor Notes - Remarks</th>
                                <?php if (isUserManager()): ?><th>Action</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if (isUserManager()): ?>
    <div class="modal fade" id="editProfileModal" tabindex="-1" aria-labelledby="editProfileModalLabel"
         aria-hidden="true" data-open-on-load="<?= $profileEditModalOpen ? 'true' : 'false' ?>">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <form method="POST" enctype="multipart/form-data" class="modal-content profile-edit-form">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editProfileModalLabel">Edit Profile</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($profileEditError !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($profileEditError) ?></div>
                        <?php endif; ?>
                        <input type="hidden" name="csrf_token" value="<?= e($profileEditCsrfToken) ?>">
                        <div class="profile-edit-grid">
                            <div class="profile-edit-field">
                                <label for="profileEditPhoto" class="form-label">Profile Photo</label>
                                <input type="file" id="profileEditPhoto" name="photo"
                                       class="form-control profile-edit-photo-input" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG, or WEBP; maximum 5MB. The path is saved to this person's photo field.</div>
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditName" class="form-label">Full Name</label>
                                <input id="profileEditName" class="form-control" name="full_name" maxlength="180"
                                       required value="<?= e($profileEditValues['full_name'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditPersonalNo" class="form-label">Personal Number</label>
                                <input id="profileEditPersonalNo" class="form-control" name="personal_no" maxlength="50"
                                       value="<?= e($profileEditValues['personal_no'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditRank" class="form-label">Rank</label>
                                <select id="profileEditRank" name="rank_code" class="form-select">
                                    <option value="">Select rank</option>
                                    <?php foreach ($rankOptions as $rank): ?>
                                        <option value="<?= (int)$rank['rank_code'] ?>"
                                            <?= (string)($profileEditValues['rank_code'] ?? '') === (string)$rank['rank_code'] ? 'selected' : '' ?>>
                                            <?= e($rank['RANKNAME']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditDepartment" class="form-label">Department / Unit</label>
                                <select id="profileEditDepartment" name="offcode" class="form-select">
                                    <option value="">Select department</option>
                                    <?php foreach ($departmentOptions as $department): ?>
                                        <option value="<?= (int)$department['OFFCODE'] ?>"
                                            <?= (string)($profileEditValues['offcode'] ?? '') === (string)$department['OFFCODE'] ? 'selected' : '' ?>>
                                            <?= e($department['OFFICE_UNICODE']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditGender" class="form-label">Posting Date</label>
                                <input id="profileEditGender" class="form-control" name="posting_date" maxlength="30"
                                       value="<?= e($profileEditValues['posting_date'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditGender" class="form-label">Gender</label>
                                <input id="profileEditGender" class="form-control" name="gender" maxlength="30"
                                       value="<?= e($profileEditValues['gender'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditDob" class="form-label">Date of Birth</label>
                                <input type="date" id="profileEditDob" class="form-control" name="date_of_birth"
                                       value="<?= e($editDateOfBirth) ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditPassport" class="form-label">Passport Number</label>
                                <input id="profileEditPassport" class="form-control" name="passport_no" maxlength="100"
                                       value="<?= e($profileEditValues['passport_no'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditCitizenship" class="form-label">Citizenship Number</label>
                                <input id="profileEditCitizenship" class="form-control" name="citizenship_no" maxlength="100"
                                       value="<?= e($profileEditValues['citizenship_no'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditContact" class="form-label">Contact Number</label>
                                <input id="profileEditContact" class="form-control" name="contact_no" maxlength="100"
                                       value="<?= e($profileEditValues['contact_no'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditNationalID" class="form-label">National ID</label>
                                <input id="profileEditNationalID" class="form-control" name="national_id" maxlength="100"
                                       value="<?= e($profileEditValues['national_id'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditNationality" class="form-label">Nationality</label>
                                <select id="profileEditNationality" name="nationality" class="form-select">
                                    <option value="">Select Nationality</option>
                                    <?php if ($profileEditNationality !== '' && !$profileNationalityOptionExists): ?>
                                        <option value="<?= e($profileEditNationality) ?>" selected>
                                            <?= e($profileEditNationality) ?>
                                        </option>
                                    <?php endif; ?>
                                    <?php foreach ($nationalityOptions as $nationalityOption): ?>
                                        <option value="<?= e($nationalityOption['country']) ?>"
                                            <?= $profileEditNationality === $nationalityOption['country'] ? 'selected' : '' ?>>
                                            <?= e($nationalityOption['country']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditEmail" class="form-label">Email</label>
                                <input type="email" id="profileEditEmail" class="form-control" name="email" maxlength="180"
                                       value="<?= e($profileEditValues['email'] ?? '') ?>">
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditStatus" class="form-label">Status</label>
                                <select id="profileEditStatus" name="status" class="form-select">
                                    <?php foreach (['active', 'inactive', 'retired'] as $status): ?>
                                        <option value="<?= e($status) ?>"
                                            <?= ($profileEditValues['status'] ?? '') === $status ? 'selected' : '' ?>>
                                            <?= e(ucfirst($status)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="profile-edit-field">
                                <label for="profileEditBiography" class="form-label">Biography</label>
                                <textarea id="profileEditBiography" name="biography" class="form-control"
                                          rows="4"><?= e($profileEditValues['biography'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer profile-edit-modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save Changes
                        </button>
                    </div>
                </form>
        </div>
    </div>
<?php endif; ?>

<div id="profileData" data-person-id="<?= (int)$person['id'] ?>"
     data-endpoint="ajax/profile-data.php"
     data-csrf-token="<?= e($profileDataCsrfToken) ?>"
     data-admin="<?= isUserManager() ? '1' : '0' ?>"></div>
<?php require_once 'includes/footer.php'; ?>