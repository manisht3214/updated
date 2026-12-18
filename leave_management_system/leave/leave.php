<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../config/database.php';

$error = '';

$leaveTypes = [
    'घ.बि.',
    'भैपरी बिदा',
    ' क्या.बि.',
    'पर्व',
    'सुत्केरी स्याहार',
    'क्रिया',
    ' बेतलबी बिदा',
    'अध्ययन बिदा',
    'अन्य',
    'बक्साको'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
$submittedToken = $_POST['csrf_token'] ?? '';

if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
    $error = 'Invalid request. Please try again.';
} elseif (($_POST['action'] ?? 'add_leave') === 'delete_leave') {
    $leaveId = filter_var($_POST['leave_id'] ?? '', FILTER_VALIDATE_INT);
    if ($leaveId === false || $leaveId < 1) {
        $error = 'Invalid leave entry selected.';
    } else {
        $delete = $pdo->prepare('DELETE FROM tbl_leave WHERE id = :id');
        $delete->execute(['id' => $leaveId]);
        header('Location: leave.php?deleted=1');
        exit;
    }
} else {
    $rawEmployeeId = $_POST['employee_id'] ?? '';
    $employeeId = is_string($rawEmployeeId)
        ? filter_var($rawEmployeeId, FILTER_VALIDATE_INT)
        : false;
    $leaveType = $_POST['leave_type'] ?? '';
    $leaveFrom = $_POST['leave_from'] ?? '';
    $leaveTo = $_POST['leave_to'] ?? '';
    $currentBsDate = $_POST['current_bs_date'] ?? '';
    $bsDatePattern = '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[0-2])$/D';

    if (!is_string($leaveType) || !in_array($leaveType, $leaveTypes, true)) {
        $error = 'Please select a leave type.';
    } elseif ($employeeId === false || $employeeId < 1) {
        $error = 'Please select an employee.';
    } elseif (
        !is_string($leaveFrom) || preg_match($bsDatePattern, $leaveFrom) !== 1 ||
        !is_string($leaveTo) || preg_match($bsDatePattern, $leaveTo) !== 1 ||
        !is_string($currentBsDate) || preg_match($bsDatePattern, $currentBsDate) !== 1
    ) {
        $error = 'Please select valid Bikram Sambat dates. Refresh the page and try again.';
    } elseif (strcmp($leaveTo, $leaveFrom) < 0) {
        $error = 'The leave end date cannot be before the start date.';
    } else {
        $employeeQuery = $pdo->prepare('SELECT id FROM tbl_employee WHERE id = :id');
        $employeeQuery->execute(['id' => $employeeId]);

        if (!$employeeQuery->fetch()) {
            $error = 'Selected employee was not found.';
        } else {
            $activeLeaveQuery = $pdo->prepare(
                'SELECT leave_to FROM tbl_leave
                 WHERE name = :employee_id AND leave_to >= :today
                 ORDER BY leave_to DESC
                 LIMIT 1'
            );
            $activeLeaveQuery->execute([
                'employee_id' => $employeeId,
                'today' => $currentBsDate,
            ]);
            $activeLeave = $activeLeaveQuery->fetch();

            if ($activeLeave) {
                $error = 'This employee already has a leave that ends on ' . $activeLeave['leave_to'] . '. Add another after it ends.';
            } else {
                $duplicateQuery = $pdo->prepare(
                    'SELECT id FROM tbl_leave
                     WHERE name = :employee_id
                       AND leave_from = :leave_from
                       AND leave_to = :leave_to
                     LIMIT 1'
                );
                $duplicateQuery->execute([
                    'employee_id' => $employeeId,
                    'leave_from' => $leaveFrom,
                    'leave_to' => $leaveTo,
                ]);

                if ($duplicateQuery->fetch()) {
                    $error = 'This employee already has a leave entry for those dates.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO tbl_leave (name, leave_type, leave_from, leave_to)
                         VALUES (:employee_id, :leave_type, :leave_from, :leave_to)'
                    );

                    try {
                        $insert->execute([
                            'employee_id' => $employeeId,
                            'leave_type' => $leaveType,
                            'leave_from' => $leaveFrom,
                            'leave_to' => $leaveTo,
                        ]);
                    } catch (PDOException $exception) {
                        if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                            throw $exception;
                        }
                        $error = 'This employee already has a leave entry for those dates.';
                    }

                    if ($error === '') {
                        header('Location: leave.php?added=1');
                        exit;
                    }
                }
            }
        }
    }
}
}

$employees = $pdo->query(
    'SELECT e.id, e.sn, e.full_name, r.short_name AS rank_name
     FROM tbl_employee e
     LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
     ORDER BY r.rank_id IS NULL ASC, r.rank_id ASC, e.sn ASC, e.id ASC'
)->fetchAll();

$leaveRecords = $pdo->query(
    'SELECT l.id, l.employee_id, e.sn, e.full_name,
            r.short_name AS rank_name, l.leave_type, l.leave_from, l.leave_to
     FROM (
         SELECT id, name AS employee_id, leave_type, leave_from, leave_to
         FROM tbl_leave
         ORDER BY id DESC
         LIMIT 5
     ) l
     LEFT JOIN tbl_employee e ON e.id = l.employee_id
     LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
     ORDER BY r.rank_id IS NULL ASC, r.rank_id ASC, e.sn ASC, l.id DESC'
)->fetchAll();

$pageTitle = 'Leave';
$extraStylesheets = ['../js/nepali_date_picker/nepali-date-picker.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="dashboard-content">
        <div class="dashboard-heading">
            <p class="dashboard-eyebrow">MANAGEMENT</p>
            <h1>Employee Leave</h1>
            <p class="dashboard-subtitle">Record and view employee leave dates using Bikram Sambat.</p>
        </div>

        <?php if (isset($_GET['added'])): ?>
            <div class="alert alert-success employee-alert" role="status">
                Leave entry added successfully.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <div class="alert alert-success employee-alert" role="status">
                Leave entry deleted successfully.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger employee-alert" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="employee-panel leave-entry-panel">
            <h2>Add leave entry</h2>
            <?php if (!$employees): ?>
                <p class="leave-empty-message">Add an employee before recording leave.</p>
            <?php else: ?>
                <form method="post" action="leave.php" class="leave-entry-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <label class="sr-only" for="current_bs_date">Current Bikram Sambat date</label>
                    <input class="sr-only" type="text" id="current_bs_date" name="current_bs_date" tabindex="-1" aria-hidden="true">

                    <div class="form-group">
                        <label for="employee_id">Employee</label>
                        <select class="form-control" id="employee_id" name="employee_id" required>
                            <option value="">Select an employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= htmlspecialchars((string) $employee['id'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(
                                        ($employee['rank_name'] ?? 'Not assigned') . ' ' . $employee['full_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="leave_type">Leave type</label>
                        <select class="form-control" id="leave_type" name="leave_type" required>
                            <option value="">Select leave type</option>
                            <?php foreach ($leaveTypes as $leaveType): ?>
                                <option value="<?= htmlspecialchars($leaveType, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($leaveType, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="leave_from">बिदा शुरु</label>
                        <input class="form-control nepali-date-input" type="text" id="leave_from" name="leave_from" placeholder="वि.सं. मिति छान्नुहोस्" autocomplete="off" required>
                    </div>

                    <div class="form-group">
                        <label for="leave_to">बिदा अन्त</label>
                        <input class="form-control nepali-date-input" type="text" id="leave_to" name="leave_to" placeholder="वि.सं. मिति छान्नुहोस्" autocomplete="off" required>
                    </div>

                    <button class="btn btn-primary employee-submit" type="submit">
                        <i class="bi bi-calendar-check" aria-hidden="true"></i>
                        <span>Save leave</span>
                    </button>
                </form>
            <?php endif; ?>
        </section>

        <section class="employee-panel employee-list-panel">
            <div class="employee-list-heading">
                <div>
                    <h2>Leave entries</h2>
                    <p><?= count($leaveRecords) ?> leave entry/entries</p>
                    <p class="leave-date-note">New entries use B.S.; previously saved dates remain unchanged.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table employee-table">
                    <thead>
                        <tr>
                            <th scope="col">SN</th>
                            <th scope="col">Rank</th>
                            <th scope="col">Name</th>
                            <th scope="col">Leave type</th>
                            <th scope="col">Leave from</th>
                            <th scope="col">Leave to</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($leaveRecords): ?>
                            <?php $serialNumber = 1; ?>
                            <?php foreach ($leaveRecords as $leave): ?>
                                <tr>
                                    <td><?= $serialNumber++ ?></td>
                                    <td><?= htmlspecialchars($leave['rank_name'] ?? 'Not assigned', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($leave['full_name'] ?? 'Employee #' . $leave['employee_id'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($leave['leave_type'] ?? 'Not specified', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($leave['leave_from'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($leave['leave_to'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="post" action="leave.php" class="employee-action-form" onsubmit="return confirm('Delete this leave entry?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_leave">
                                            <input type="hidden" name="leave_id" value="<?= (int) $leave['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm" type="submit">
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                                <span>Delete</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="employee-empty">No leave entries yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<script src="../js/nepali_date_picker/nepali-date-picker.bundle.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.nepali-date-input').forEach(function (input) {
        new NepaliDatePicker(input, {
            format: 'YYYY-MM-DD',
            locale: 'np',
            theme: 'flat'
        });
    });

    var currentBsDateInput = document.getElementById('current_bs_date');
    if (currentBsDateInput) {
        new NepaliDatePicker(currentBsDateInput, {
            format: 'YYYY-MM-DD',
            locale: 'np',
            setCurrentDate: true
        });
    }

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
