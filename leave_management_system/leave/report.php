<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$reportError = '';
$period = $_GET['period'] ?? 'yearly';
if (!is_string($period) || !in_array($period, ['monthly', 'yearly'], true)) {
    $reportError = 'Invalid report period.';
    $period = 'yearly';
}

$yearValue = $_GET['year'] ?? (string) ((int) date('Y') + 57);
if (!is_string($yearValue) || preg_match('/^\d{4}$/D', $yearValue) !== 1) {
    $reportError = 'Enter a valid four-digit B.S. year.';
    $yearValue = (string) ((int) date('Y') + 57);
}

$months = [
    1 => 'Baisakh',
    2 => 'Jestha',
    3 => 'Ashadh',
    4 => 'Shrawan',
    5 => 'Bhadra',
    6 => 'Ashwin',
    7 => 'Kartik',
    8 => 'Mangsir',
    9 => 'Poush',
    10 => 'Magh',
    11 => 'Falgun',
    12 => 'Chaitra',
];

$monthValue = $_GET['month'] ?? date('m');
if (!is_string($monthValue) || !isset($months[(int) $monthValue]) || sprintf('%02d', (int) $monthValue) !== $monthValue) {
    $reportError = 'Select a valid B.S. month.';
    $monthValue = date('m');
}

$employeeValue = $_GET['employee_id'] ?? '';
$selectedEmployeeId = null;
if ($employeeValue !== '') {
    $selectedEmployeeId = is_string($employeeValue)
        ? filter_var($employeeValue, FILTER_VALIDATE_INT)
        : false;

    if ($selectedEmployeeId === false || $selectedEmployeeId < 1) {
        $reportError = 'Select a valid employee.';
        $selectedEmployeeId = null;
        $employeeValue = '';
    }
}

$employees = $pdo->query(
    'SELECT e.id, e.sn, e.full_name, r.short_name AS rank_name
     FROM tbl_employee e
     LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
     ORDER BY e.sn ASC'
)->fetchAll();

$datePattern = $period === 'monthly'
    ? $yearValue . '-' . $monthValue . '-%'
    : $yearValue . '-%';

$sql = 'SELECT e.id AS employee_id, e.sn, e.full_name,
               r.short_name AS rank_name,
               l.id AS leave_id, l.leave_type, l.leave_from, l.leave_to
        FROM tbl_employee e
        LEFT JOIN tbl_rank r ON r.rank_id = e.rank_id
        LEFT JOIN tbl_leave l ON l.name = e.id AND l.leave_from LIKE :date_pattern';
$params = ['date_pattern' => $datePattern];

if ($selectedEmployeeId !== null) {
    $sql .= ' WHERE e.id = :employee_id';
    $params['employee_id'] = $selectedEmployeeId;
}

$sql .= ' ORDER BY e.sn ASC, l.leave_from ASC, l.id ASC';
$statement = $pdo->prepare($sql);
$statement->execute($params);
$rows = $statement->fetchAll();

$reportEmployees = [];
foreach ($rows as $row) {
    $employeeId = (string) $row['employee_id'];
    if (!isset($reportEmployees[$employeeId])) {
        $reportEmployees[$employeeId] = [
            'sn' => $row['sn'],
            'rank_name' => $row['rank_name'],
            'full_name' => $row['full_name'],
            'entries' => [],
        ];
    }

    if ($row['leave_id'] !== null) {
        $reportEmployees[$employeeId]['entries'][] = $row;
    }
}

$entryCount = 0;
foreach ($reportEmployees as $employee) {
    $entryCount += count($employee['entries']);
}

$periodLabel = $period === 'monthly'
    ? $months[(int) $monthValue] . ' ' . $yearValue
    : $yearValue;

$pageTitle = 'Leave Reports';
$extraStylesheets = ['../js/nepali_date_picker/nepali-date-picker.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout report-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="dashboard-content report-content">
        <div class="report-screen-heading">
            <div class="dashboard-heading">
                <p class="dashboard-eyebrow">REPORTS</p>
                <h1>Employee Leave Reports</h1>
                <p class="dashboard-subtitle">View monthly or yearly leave records by employee.</p>
            </div>
            <button class="btn btn-primary report-print-button" type="button" onclick="window.print()">
                <i class="bi bi-printer" aria-hidden="true"></i>
                <span>Print report</span>
            </button>
        </div>

        <?php if ($reportError !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($reportError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="employee-panel report-filters">
            <form method="get" action="report.php" class="report-filter-form">
                <div class="form-group">
                    <label for="period">Report period</label>
                    <select class="form-control" id="period" name="period">
                        <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                        <option value="yearly" <?= $period === 'yearly' ? 'selected' : '' ?>>Yearly</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="report-year">B.S. year</label>
                    <input class="form-control" type="number" id="report-year" name="year" min="2000" max="2199" value="<?= htmlspecialchars($yearValue, ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="form-group" id="report-month-group">
                    <label for="report-month">B.S. month</label>
                    <select class="form-control" id="report-month" name="month">
                        <?php foreach ($months as $monthNumber => $monthName): ?>
                            <?php $monthCode = sprintf('%02d', $monthNumber); ?>
                            <option value="<?= $monthCode ?>" <?= $monthValue === $monthCode ? 'selected' : '' ?>>
                                <?= htmlspecialchars($monthName, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="employee_id">Employee</label>
                    <select class="form-control" id="employee_id" name="employee_id">
                        <option value="">All employees</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?= htmlspecialchars((string) $employee['id'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) $selectedEmployeeId === (string) $employee['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($employee['sn'] . ' - ' . ($employee['rank_name'] ?? 'Not assigned') . ' - ' . $employee['full_name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary report-filter-button" type="submit">
                    <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                    <span>Generate report</span>
                </button>
            </form>
        </section>

        <section class="report-print-area">
            <div class="report-title">
                <h2><?= $period === 'monthly' ? 'Monthly' : 'Yearly' ?> Leave Report</h2>
                <p>Period: <?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?> B.S.</p>
                <p><?= count($reportEmployees) ?> employee(s), <?= $entryCount ?> leave entry/entries</p>
                <p class="report-note">Records are grouped by leave start date. New entries use B.S.</p>
            </div>

            <div class="table-responsive">
                <table class="table employee-table report-table">
                    <thead>
                        <tr>
                            <th scope="col">SN</th>
                            <th scope="col">Rank</th>
                            <th scope="col">Name</th>
                            <th scope="col">Leave type</th>
                            <th scope="col">Leave from</th>
                            <th scope="col">Leave to</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($reportEmployees): ?>
                            <?php foreach ($reportEmployees as $employee): ?>
                                <?php if ($employee['entries']): ?>
                                    <?php foreach ($employee['entries'] as $entry): ?>
                                        <tr>
                                            <td><?= htmlspecialchars((string) $employee['sn'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($employee['rank_name'] ?? 'Not assigned', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($employee['full_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['leave_type'] ?? 'Not specified', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['leave_from'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['leave_to'], ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $employee['sn'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($employee['rank_name'] ?? 'Not assigned', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($employee['full_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td colspan="3" class="employee-empty">No leave entries in this period.</td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="employee-empty">No employees found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<input class="sr-only" type="text" id="report-today-bs" aria-hidden="true" tabindex="-1">
<script src="../js/nepali_date_picker/nepali-date-picker.bundle.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const currentDateInput = document.getElementById('report-today-bs');
    new NepaliDatePicker(currentDateInput, {
        format: 'YYYY-MM-DD',
        locale: 'np',
        setCurrentDate: true
    });

    const dateParts = currentDateInput.value.split('-');
    const query = new URLSearchParams(window.location.search);
    if (!query.has('year')) {
        document.getElementById('report-year').value = dateParts[0];
    }
    if (!query.has('month')) {
        document.getElementById('report-month').value = dateParts[1];
    }

    const periodSelect = document.getElementById('period');
    const monthGroup = document.getElementById('report-month-group');
    const toggleMonth = function () {
        monthGroup.hidden = periodSelect.value !== 'monthly';
    };

    periodSelect.addEventListener('change', toggleMonth);
    toggleMonth();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>