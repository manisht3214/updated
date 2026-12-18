<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$totalEmployeeCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM tbl_employee'
)->fetchColumn();

$leavePeriods = $pdo->query(
    'SELECT l.name AS employee_id, l.leave_type, l.leave_from, l.leave_to
     FROM tbl_leave l
     INNER JOIN tbl_employee e ON e.id = l.name'
)->fetchAll();
$leavePeriodsJson = json_encode(
    $leavePeriods,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
if ($leavePeriodsJson === false) {
    throw new RuntimeException('Unable to prepare dashboard leave data.');
}

$pageTitle = 'Dashboard';
$extraStylesheets = ['../js/nepali_date_picker/nepali-date-picker.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="dashboard-content" id="dashboard">
        <div class="dashboard-heading">
            <div>
                <p class="dashboard-eyebrow">OVERVIEW</p>
                <h1>Dashboard</h1>
                <p class="dashboard-subtitle">Employee and leave overview.</p>
            </div>
        </div>

        <input class="sr-only" type="text" id="dashboard-current-bs-date" tabindex="-1" aria-hidden="true">

        <section class="dashboard-stat-grid" aria-label="Employee summary">
            <article class="dashboard-stat-card">
                <p><i class="bi bi-people-fill" aria-hidden="true"></i> जम्मा संख्या</p>
                <strong><?= $totalEmployeeCount ?></strong>
            </article>
            <article class="dashboard-stat-card">
                <p><i class="bi bi-person-dash" aria-hidden="true"></i> बिदामा</p>
                <strong id="dashboard-on-leave-count">Loading...</strong>
            </article>
            <article class="dashboard-stat-card">
                <p><i class="bi bi-calendar2-check" aria-hidden="true"></i> बक्साको</p>
                <strong id="dashboard-baksako-count">Loading...</strong>
            </article>
            <article class="dashboard-stat-card">
                <p><i class="bi bi-person-check" aria-hidden="true"></i>खडा</p>
                <strong id="dashboard-available-count">Loading...</strong>
            </article>
        </section>

        <section class="dashboard-chart-panel" aria-labelledby="dashboard-chart-title">
            <div class="dashboard-chart-heading">
                <div>
                    <h2 id="dashboard-chart-title">Employee leave chart</h2>
                    <p id="dashboard-chart-date">Calculating today's B.S. date...</p>
                </div>
            </div>
            <div class="dashboard-donut-layout">
                <div
                    id="dashboard-leave-donut"
                    class="dashboard-donut-chart"
                    role="img"
                    aria-label="Employee leave chart"
                >
                    <div class="dashboard-donut-center">
                        <strong><?= $totalEmployeeCount ?></strong>
                        <span>Total employees</span>
                    </div>
                </div>
                <div class="dashboard-donut-legend" aria-label="Chart legend">
                    <div class="dashboard-donut-legend-item">
                        <span class="dashboard-donut-key dashboard-donut-key-leave" aria-hidden="true"></span>
                        <span>बिदामा</span>
                        <strong id="dashboard-on-leave-chart-count">Loading...</strong>
                    </div>
                    <div class="dashboard-donut-legend-item">
                        <span class="dashboard-donut-key dashboard-donut-key-baksako" aria-hidden="true"></span>
                        <span>बक्साको</span>
                        <strong id="dashboard-baksako-chart-count">Loading...</strong>
                    </div>
                    <div class="dashboard-donut-legend-item">
                        <span class="dashboard-donut-key dashboard-donut-key-available" aria-hidden="true"></span>
                        <span>खडा</span>
                        <strong id="dashboard-available-chart-count">Loading...</strong>
                    </div>
                </div>
            </div>
            <p id="dashboard-chart-status" class="dashboard-chart-status" role="status" hidden></p>
        </section>

        <section class="welcome-panel">
            <h2>Welcome, <?= htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8') ?></h2>
            <p>Use the sidebar to manage employees, leave calendar, and reports.</p>
        </section>
    </main>
</div>

<script src="../js/nepali_date_picker/nepali-date-picker.bundle.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var currentBsDateInput = document.getElementById('dashboard-current-bs-date');
    var totalEmployeeCount = <?= $totalEmployeeCount ?>;
    var leavePeriods = <?= $leavePeriodsJson ?>;
    var status = document.getElementById('dashboard-chart-status');
    var onLeaveCount = document.getElementById('dashboard-on-leave-count');
    var baksakoCount = document.getElementById('dashboard-baksako-count');
    var availableCount = document.getElementById('dashboard-available-count');
    var donut = document.getElementById('dashboard-leave-donut');
    var onLeaveChartCount = document.getElementById('dashboard-on-leave-chart-count');
    var baksakoChartCount = document.getElementById('dashboard-baksako-chart-count');
    var availableChartCount = document.getElementById('dashboard-available-chart-count');

    new NepaliDatePicker(currentBsDateInput, {
        format: 'YYYY-MM-DD',
        locale: 'np',
        setCurrentDate: true
    });

    var currentBsDate = currentBsDateInput.value;
    var datePattern = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[0-2])$/;
    if (!datePattern.test(currentBsDate)) {
        onLeaveCount.textContent = 'Unavailable';
        baksakoCount.textContent = 'Unavailable';
        availableCount.textContent = 'Unavailable';
        onLeaveChartCount.textContent = 'Unavailable';
        baksakoChartCount.textContent = 'Unavailable';
        availableChartCount.textContent = 'Unavailable';
        donut.classList.add('dashboard-donut-empty');
        donut.setAttribute('aria-label', 'Employee leave chart unavailable');
        status.textContent = 'Could not determine today’s B.S. date. Refresh the page and try again.';
        status.hidden = false;
        return;
    }

    var employeesOnLeave = new Set();
    var employeesOnBaksakoLeave = new Set();
    var employeesOnOtherLeave = new Set();
    leavePeriods.forEach(function (leave) {
        if (leave.leave_from <= currentBsDate && leave.leave_to >= currentBsDate) {
            var employeeId = String(leave.employee_id);
            employeesOnLeave.add(employeeId);
            var leaveType = String(leave.leave_type || '').trim();
            if (leaveType === 'बक्साको' || leaveType === 'बक्सको') {
                employeesOnBaksakoLeave.add(employeeId);
            } else {
                employeesOnOtherLeave.add(employeeId);
            }
        }
    });

    employeesOnOtherLeave.forEach(function (employeeId) {
        if (employeesOnBaksakoLeave.has(employeeId)) {
            employeesOnOtherLeave.delete(employeeId);
        }
    });

    var leaveCount = employeesOnLeave.size;
    var baksakoLeaveCount = employeesOnBaksakoLeave.size;
    var otherLeaveCount = employeesOnOtherLeave.size;
    var availableEmployeeCount = Math.max(totalEmployeeCount - leaveCount, 0);
    var baksakoPercentage = totalEmployeeCount > 0
        ? (baksakoLeaveCount / totalEmployeeCount) * 100
        : 0;
    var otherLeavePercentage = totalEmployeeCount > 0
        ? (otherLeaveCount / totalEmployeeCount) * 100
        : 0;

    onLeaveCount.textContent = String(leaveCount);
    baksakoCount.textContent = String(baksakoLeaveCount);
    availableCount.textContent = String(availableEmployeeCount);
    onLeaveChartCount.textContent = String(leaveCount);
    baksakoChartCount.textContent = String(baksakoLeaveCount);
    availableChartCount.textContent = String(availableEmployeeCount);
    donut.style.setProperty('--baksako-share', baksakoPercentage + '%');
    donut.style.setProperty('--other-leave-share', (baksakoPercentage + otherLeavePercentage) + '%');
    if (totalEmployeeCount === 0) {
        donut.classList.add('dashboard-donut-empty');
    }
    donut.setAttribute(
        'aria-label',
        'Total employees: ' + totalEmployeeCount +
        ', on leave today: ' + leaveCount +
        ', बक्साको today: ' + baksakoLeaveCount +
        ', other leave today: ' + otherLeaveCount +
        ', available today: ' + availableEmployeeCount
    );
    document.getElementById('dashboard-chart-date').textContent =
        'Today: ' + currentBsDate + ' B.S.';
    status.hidden = true;
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>