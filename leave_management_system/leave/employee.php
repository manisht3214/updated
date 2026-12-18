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
$employeeSearch = trim($_GET['search'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $error = 'Invalid request. Please try again.';
    } elseif (isset($_POST['delete_employee'])) {
        $rawEmployeeId = $_POST['employee_id'] ?? '';
        $employeeId = is_string($rawEmployeeId)
            ? filter_var($rawEmployeeId, FILTER_VALIDATE_INT)
            : false;

        if ($employeeId === false || $employeeId < 1) {
            $error = 'Invalid employee selected.';
        } else {
            $delete = $pdo->prepare('DELETE FROM tbl_employee WHERE id = :id');
            $delete->execute(['id' => $employeeId]);

            header('Location: employee.php?deleted=1');
            exit;
        }
    } else {
        $rawFullName = $_POST['full_name'] ?? '';
        $fullName = is_string($rawFullName) ? trim($rawFullName) : '';
        $rawComputerNo = $_POST['computer_no'] ?? '';
        $computerNo = is_string($rawComputerNo) ? trim($rawComputerNo) : '';
        $rawRankId = $_POST['rank_id'] ?? '';
        $rankId = is_string($rawRankId)
            ? filter_var($rawRankId, FILTER_VALIDATE_INT)
            : false;

        if ($fullName === '') {
            $error = 'Employee name is required.';
        } elseif (preg_match('/\A[A-Za-z ]+\z/', $fullName) !== 1) {
            $error = 'Employee name must use English letters only.';
        } elseif (!preg_match('/\A[0-9]{1,6}\z/', $computerNo)) {
            $error = 'Personal No. must contain 1 to 6 digits.';
        } elseif ($rankId === false || $rankId < 1) {
            $error = 'Please select a rank.';
        } else {
            $rankQuery = $pdo->prepare('SELECT rank_id FROM tbl_rank WHERE rank_id = :id');
            $rankQuery->execute(['id' => $rankId]);

            $computerQuery = $pdo->prepare(
                'SELECT id FROM tbl_employee WHERE computer_no = :computer_no LIMIT 1'
            );
            $computerQuery->execute(['computer_no' => $computerNo]);

            if (!$rankQuery->fetch()) {
                $error = 'Selected rank was not found.';
            } elseif ($computerQuery->fetch()) {
                $error = 'This Personal No. is already assigned to another employee.';
            } else {
                $nextSn = (int) $pdo->query(
                    'SELECT COALESCE(MAX(sn), 0) + 1 FROM tbl_employee'
                )->fetchColumn();
                $insert = $pdo->prepare(
                    'INSERT INTO tbl_employee (sn, computer_no, full_name, rank_id)
                     VALUES (:sn, :computer_no, :full_name, :rank_id)'
                );
                try {
                    $insert->execute([
                        'sn' => $nextSn,
                        'computer_no' => $computerNo,
                        'full_name' => $fullName,
                        'rank_id' => $rankId,
                    ]);
                } catch (PDOException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                        throw $exception;
                    }

                    $error = 'This Personal No. is already assigned to another employee.';
                }

                if ($error === '') {
                    header('Location: employee.php?added=1');
                    exit;
                }
            }
        }
    }
}

$ranks = $pdo->query(
    'SELECT rank_id AS id, short_name AS rank_name FROM tbl_rank ORDER BY rank_id ASC'
)->fetchAll();

if ($employeeSearch !== '') {
    $statement = $pdo->prepare(
        'SELECT e.id, e.sn, e.computer_no, e.full_name, r.short_name AS rank_name
         FROM tbl_employee e
         LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
         WHERE e.full_name LIKE :search_name OR e.computer_no LIKE :search_computer
         ORDER BY r.rank_id IS NULL ASC, r.rank_id ASC, e.sn ASC, e.id ASC'
    );
    $searchPattern = '%' . $employeeSearch . '%';
    $statement->execute([
        'search_name' => $searchPattern,
        'search_computer' => $searchPattern,
    ]);
} else {
    $statement = $pdo->query(
        'SELECT e.id, e.sn, e.computer_no, e.full_name, r.short_name AS rank_name
         FROM tbl_employee e
         LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
        ORDER BY r.rank_id IS NULL ASC, r.rank_id ASC, e.sn ASC, e.id ASC'
    );
}

$employees = $statement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="dashboard-content">
        <div class="dashboard-heading">
            <p class="dashboard-eyebrow">MANAGEMENT</p>
            <h1>Employees</h1>
            <p class="dashboard-subtitle">Add employees and search the employee list.</p>
        </div>

        <?php if (isset($_GET['added'])): ?>
            <div class="alert alert-success employee-alert" role="status">
                Employee added successfully.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <div class="alert alert-success employee-alert" role="status">
                Employee deleted successfully.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger employee-alert" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="employee-panel">
            <h2>Add employee</h2>
            <?php if (!$ranks): ?>
                <div class="alert alert-warning" role="alert">
                    Add a rank in the rank table before adding an employee.
                </div>
            <?php endif; ?>
            <form method="post" action="employee.php" class="employee-add-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label for="computer_no">Personal No.</label>
                    <input
                        class="form-control"
                        type="text"
                        id="computer_no"
                        name="computer_no"
                        maxlength="6"
                        inputmode="numeric"
                        pattern="[0-9]{1,6}"
                        placeholder="Enter personal number"
                        title="Enter 1 to 6 digits."
                        required
                    >
                </div>
                <div class="form-group">
                    <label for="rank_id">Rank</label>
                    <select class="form-control" id="rank_id" name="rank_id" required>
                        <option value="">Select a rank</option>
                        <?php foreach ($ranks as $rank): ?>
                            <option value="<?= htmlspecialchars((string) $rank['id'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($rank['rank_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="full_name">Full name</label>
                    <input
                        class="form-control"
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="50"
                        pattern="[A-Za-z ]+"
                        placeholder="Enter employee name"
                        title="Enter the employee name using English letters only."
                        required
                    >
                </div>
                <button class="btn btn-primary employee-submit" type="submit" <?= !$ranks ? 'disabled' : '' ?>>
                    <i class="bi bi-person-plus" aria-hidden="true"></i>
                    <span>Add employee</span>
                </button>
            </form>
        </section>

        <section class="employee-panel employee-list-panel">
            <div class="employee-list-heading">
                <div>
                    <h2>Employee list</h2>
                    <p><?= count($employees) ?> employee(s) found</p>
                </div>
                <form method="get" action="employee.php" class="employee-search-form">
                    <label class="sr-only" for="employee-search">Search employees</label>
                    <input
                        class="form-control"
                        type="search"
                        id="employee-search"
                        name="search"
                        value="<?= htmlspecialchars($employeeSearch, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Search name or personal no."
                    >
                    <button class="btn btn-outline-primary" type="submit">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span>Search</span>
                    </button>
                    <?php if ($employeeSearch !== ''): ?>
                        <a class="btn btn-light" href="employee.php">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                            <span>Clear</span>
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table employee-table">
                    <thead>
                        <tr>
                            <th scope="col">SN</th>
                            <th scope="col">Personal No.</th>
                            <th scope="col">Rank</th>
                            <th scope="col">Name</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($employees): ?>
                            <?php foreach ($employees as $employee): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string) $employee['sn'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($employee['computer_no'] ?? 'Not assigned', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($employee['rank_name'] ?? 'Not assigned', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($employee['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="post" action="employee.php" class="employee-action-form" onsubmit="return confirm('Delete this employee?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="employee_id" value="<?= htmlspecialchars((string) $employee['id'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit" name="delete_employee" value="1">
                                                <i class="bi bi-trash3" aria-hidden="true"></i>
                                                <span>Delete</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="employee-empty">
                                    <?= $employeeSearch !== '' ? 'No matching employees found.' : 'No employees have been added yet.' ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>