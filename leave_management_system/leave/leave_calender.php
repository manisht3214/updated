<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$calendarLeaveRecords = $pdo->query(
    'SELECT l.name AS employee_id, e.full_name, l.leave_type, l.leave_from, l.leave_to
     FROM tbl_leave l
     LEFT JOIN tbl_employee e ON e.id = l.name
     ORDER BY l.id DESC'
)->fetchAll();
$calendarLeaveJson = json_encode(
    $calendarLeaveRecords,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
if ($calendarLeaveJson === false) {
    throw new RuntimeException('Unable to prepare leave calendar data.');
}

$pageTitle = 'Leave Calendar';
$extraStylesheets = ['../js/nepali_date_picker/nepali-date-picker.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="dashboard-content">
        <div class="dashboard-heading">
            <p class="dashboard-eyebrow">MANAGEMENT</p>
            <h1>Leave Calendar</h1>
            <p class="dashboard-subtitle">View employee leave dates in the Bikram Sambat calendar.</p>
        </div>

        <section class="employee-panel leave-calendar-panel">
            <div class="employee-list-heading">
                <div>
                    <h2>Leave calendar (B.S.)</h2>
                    <p>Employees are shown on each day of their leave.</p>
                </div>
            </div>
            <div class="leave-calendar-controls">
                <button class="btn btn-outline-primary" id="leave-calendar-previous" type="button">
                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    <span>Previous month</span>
                </button>
                <strong id="leave-calendar-period" aria-live="polite"></strong>
                <button class="btn btn-outline-primary" id="leave-calendar-next" type="button">
                    <span>Next month</span>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>
            </div>
            <div id="leave-calendar" class="leave-calendar-widget">
                <input id="leave-calendar-source" type="text" aria-hidden="true" tabindex="-1">
            </div>
            <p id="leave-calendar-status" class="leave-date-note" role="status" hidden></p>
        </section>
    </main>
</div>

<script src="../js/nepali_date_picker/nepali-date-picker.bundle.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var calendarInput = document.getElementById('leave-calendar-source');
    var calendarHost = document.getElementById('leave-calendar');
    var calendarStatus = document.getElementById('leave-calendar-status');
    var calendarPeriod = document.getElementById('leave-calendar-period');

    var calendarPicker = new NepaliDatePicker(calendarInput, {
        format: 'YYYY-MM-DD',
        locale: 'np',
        setCurrentDate: true,
        inline: true
    });

    var calendarPanel = calendarInput.querySelector('.ap-card-inline');
    if (!calendarPanel) {
        calendarStatus.textContent = 'Could not load the leave calendar. Refresh the page and try again.';
        calendarStatus.hidden = false;
        return;
    }

    calendarPanel.classList.add('leave-calendar-grid');
    var pickerHeader = calendarPanel.querySelector('.ap-header');
    if (pickerHeader) {
        pickerHeader.style.display = 'none';
    }
    calendarHost.appendChild(calendarPanel);
    calendarInput.hidden = true;

    var calendarLeaveRecords = <?= $calendarLeaveJson ?>;

    function renderLeaveCalendar() {
        var monthSelect = calendarPanel.querySelector('select.ap-calendar-month');
        var yearSelect = calendarPanel.querySelector('select.ap-calendar-year');
        var month = Number(monthSelect.value) + 1;
        var year = Number(yearSelect.value);
        calendarPeriod.textContent =
            monthSelect.options[monthSelect.selectedIndex].textContent + ' ' +
            yearSelect.options[yearSelect.selectedIndex].textContent;

        calendarPanel.querySelectorAll('td.ap-cell').forEach(function (cell) {
            var oldNames = cell.querySelector('.leave-calendar-people');
            if (oldNames) {
                oldNames.remove();
            }
            cell.classList.remove('leave-calendar-day-has-leave');

            var dayButton = cell.querySelector('button[data-ap-day]');
            if (!dayButton) {
                return;
            }

            var day = Number(dayButton.dataset.apDay);
            var date = String(year).padStart(4, '0') + '-' +
                String(month).padStart(2, '0') + '-' +
                String(day).padStart(2, '0');
            var peopleOnLeave = calendarLeaveRecords.filter(function (leave) {
                return leave.leave_from <= date && leave.leave_to >= date;
            });

            if (peopleOnLeave.length === 0) {
                return;
            }

            cell.classList.add('leave-calendar-day-has-leave');
            var peopleList = document.createElement('div');
            peopleList.className = 'leave-calendar-people';
            var displayedEmployees = new Set();

            peopleOnLeave.forEach(function (leave) {
                var employeeKey = String(leave.employee_id);
                if (displayedEmployees.has(employeeKey)) {
                    return;
                }
                displayedEmployees.add(employeeKey);

                var name = document.createElement('span');
                name.className = 'leave-calendar-person';
                var fullName = String(leave.full_name || '').trim();
                var leaveType = String(leave.leave_type || 'Leave').trim();
                var displayName = fullName
                    ? fullName.split(/\s+/)[0]
                    : 'Employee #' + leave.employee_id;
                name.textContent = leaveType === 'बक्साको'
                    ? displayName + ' (' + leaveType + ')'
                    : displayName;
                name.title = leaveType + ': ' +
                    leave.leave_from + ' to ' + leave.leave_to;
                name.classList.add(
                    leaveType === 'बक्साको' || leaveType === 'बक्सको'
                        ? 'leave-calendar-person-baksako'
                        : 'leave-calendar-person-other'
                );
                peopleList.appendChild(name);
            });

            cell.appendChild(peopleList);
        });
    }

    function moveCalendarMonth(offset) {
        var month = Number(calendarPanel.querySelector('select.ap-calendar-month').value) + 1 + offset;
        var year = Number(calendarPanel.querySelector('select.ap-calendar-year').value);

        if (month < 1) {
            month = 12;
            year -= 1;
        } else if (month > 12) {
            month = 1;
            year += 1;
        }

        if (year < 2000 || year > 2090) {
            return;
        }

        calendarPicker.goTo(year, month);
        renderLeaveCalendar();
    }

    document.getElementById('leave-calendar-previous').addEventListener('click', function () {
        moveCalendarMonth(-1);
    });
    document.getElementById('leave-calendar-next').addEventListener('click', function () {
        moveCalendarMonth(1);
    });
    renderLeaveCalendar();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>