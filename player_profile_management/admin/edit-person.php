<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid person ID.');
}

$stmt = $pdo->prepare("SELECT * FROM tbl_player WHERE id = ?");
$stmt->execute([$id]);
$person = $stmt->fetch();

if (!$person) {
    http_response_code(404);
    exit('Person not found.');
}

if (!canManagePerson($pdo, $id)) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Edit Person';
$error = '';
$csrfToken = $_SESSION['person_edit_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['person_edit_csrf_token'] = $csrfToken;
$formPerson = $person;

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'The request could not be verified. Please try again.';
    } else {
        $fields = [
            'full_name' => 'full_name',
            'nationality' => 'nationality',
            'gender' => 'gender',
            'date_of_birth' => 'date_of_birth',
            'biography' => 'biography',
            'photo' => 'photo',
            'status' => 'status',
            'personal_no' => 'personal_no',
            'rank_code' => 'rank_code',
            'offcode' => 'offcode'
        ];
        $values = [];
        foreach ($fields as $field => $column) {
            $value = $_POST[$field] ?? (string)($person[$column] ?? '');
            if (!is_string($value)) {
                $error = 'Please enter valid profile details.';
                break;
            }
            $values[$column] = trim($value);
        }

        if ($error === '') {
            $formPerson = array_merge($person, $values);
            $name = $values['full_name'];
            $nationality = $values['nationality'];
            $gender = $values['gender'];
            $dobInput = $values['date_of_birth'];
            $biography = $values['biography'];
            $photo = $values['photo'];
            $status = $values['status'];
            $personalNumber = $values['personal_no'];
            $rankCodeInput = $values['rank_code'];
            $offcodeInput = $values['offcode'];
            $rankCode = $rankCodeInput !== '' && ctype_digit($rankCodeInput) && (int)$rankCodeInput > 0
                ? (int)$rankCodeInput
                : null;
            $offcode = $offcodeInput !== '' && ctype_digit($offcodeInput) && (int)$offcodeInput > 0
                ? (int)$offcodeInput
                : null;
            $dob = null;
            if ($dobInput !== '') {
                $date = DateTime::createFromFormat('!Y-m-d', $dobInput);
                if (!$date || $date->format('Y-m-d') !== $dobInput) {
                    $error = 'Enter a valid date of birth.';
                } else {
                    $dob = $dobInput;
                }
            }
        }

        if (
            $error === ''
            && (
                $name === ''
                || strlen($name) > 180
                || strlen($nationality) > 100
                || strlen($personalNumber) > 50
                || strlen($gender) > 30
                || strlen($photo) > 255
                || !in_array($status, ['active', 'inactive', 'retired'], true)
                || ($rankCodeInput !== '' && $rankCode === null)
                || ($offcodeInput !== '' && $offcode === null)
            )
        ) {
            $error = 'Please enter valid profile details.';
        }

        if ($error === '') {
            try {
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

                ensureUserActionLogsTable($pdo);
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    UPDATE tbl_player SET
                        full_name = ?,
                        nationality = ?,
                        personal_no = ?,
                        rank_code = ?,
                        offcode = ?,
                        gender = ?,
                        date_of_birth = ?,
                        biography = ?,
                        photo = ?,
                        status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $name, $nationality, $personalNumber !== '' ? $personalNumber : null,
                    $rankCode, $offcode, $gender, $dob,
                    $biography, $photo, $status, $id
                ]);

                logUserAction('update', 'person', $id, [
                    'full_name' => $person['full_name'],
                    'nationality' => $person['nationality'],
                    'personal_no' => $person['personal_no'],
                    'rank_code' => $person['rank_code'],
                    'offcode' => $person['offcode'],
                    'gender' => $person['gender'],
                    'date_of_birth' => $person['date_of_birth'],
                    'biography' => $person['biography'],
                    'photo' => $person['photo'],
                    'status' => $person['status']
                ], [
                    'full_name' => $name,
                    'nationality' => $nationality,
                    'personal_no' => $personalNumber !== '' ? $personalNumber : null,
                    'rank_code' => $rankCode,
                    'offcode' => $offcode,
                    'gender' => $gender,
                    'date_of_birth' => $dob,
                    'biography' => $biography,
                    'photo' => $photo,
                    'status' => $status
                ]);
                $pdo->commit();
                redirectWithToast('../individual_profile.php?id=' . $id, 'Person updated successfully.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $error = $e instanceof InvalidArgumentException
                    ? $e->getMessage()
                    : 'Unable to update the person. Please try again.';
            }
        }
    }
}

require_once '../includes/header.php';
?>

<h2 class="fw-bold mb-4">Edit Person</h2>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input class="form-control"
                       name="full_name"
                       required
                       value="<?= e($formPerson['full_name']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Nationality</label>
                <input class="form-control"
                       name="nationality"
                       value="<?= e($formPerson['nationality']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Personal Number</label>
                <input class="form-control" name="personal_no" maxlength="50"
                       value="<?= e($formPerson['personal_no']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Rank</label>
                <select name="rank_code" class="form-select">
                    <option value="">Select rank</option>
                    <?php foreach ($rankOptions as $rank): ?>
                        <option value="<?= (int)$rank['rank_code'] ?>"
                            <?= (int)$formPerson['rank_code'] === (int)$rank['rank_code'] ? 'selected' : '' ?>>
                            <?= e($rank['RANKNAME']) ?> (<?= (int)$rank['rank_code'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">Department</label>
                <select name="offcode" class="form-select">
                    <option value="">Select department</option>
                    <?php foreach ($departmentOptions as $department): ?>
                        <option value="<?= (int)$department['OFFCODE'] ?>"
                            <?= (int)$formPerson['offcode'] === (int)$department['OFFCODE'] ? 'selected' : '' ?>>
                            <?= e($department['OFFICE_UNICODE']) ?> (<?= (int)$department['OFFCODE'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">Gender</label>
                <input class="form-control"
                       name="gender"
                       value="<?= e($formPerson['gender']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Date of Birth</label>
                <input type="date"
                       class="form-control"
                       name="date_of_birth"
                       value="<?= e($formPerson['date_of_birth']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Photo Filename</label>
                <input class="form-control"
                       name="photo"
                       value="<?= e($formPerson['photo']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Biography</label>
                <textarea name="biography"
                          class="form-control"
                          rows="5"><?= e($formPerson['biography']) ?></textarea>
            </div>

            <div class="mb-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <?php foreach (['active','inactive','retired'] as $status): ?>
                        <option value="<?= $status ?>"
                            <?= $formPerson['status'] === $status ? 'selected' : '' ?>>
                            <?= ucfirst($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button class="btn btn-primary">Update Profile</button>

            <a href="../individual_profile.php?id=<?= $id ?>"
               class="btn btn-light">Cancel</a>

        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
