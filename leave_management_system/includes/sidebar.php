<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<aside class="dashboard-sidebar" aria-label="Main navigation">
    <p class="sidebar-label">MENU</p>
    <nav class="sidebar-nav">
        <a class="sidebar-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php" <?= $currentPage === 'dashboard.php' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-link-icon" aria-hidden="true"><i class="bi bi-speedometer2"></i></span>
            <span>Dashboard</span>
        </a>
        <a class="sidebar-link <?= $currentPage === 'employee.php' ? 'active' : '' ?>" href="employee.php" <?= $currentPage === 'employee.php' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-link-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
            <span>Employee</span>
        </a>
        <a class="sidebar-link <?= $currentPage === 'leave.php' ? 'active' : '' ?>" href="leave.php" <?= $currentPage === 'leave.php' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-link-icon" aria-hidden="true"><i class="bi bi-calendar-plus"></i></span>
            <span>Leave</span>
        </a>
        <a class="sidebar-link <?= $currentPage === 'leave_calender.php' ? 'active' : '' ?>" href="leave_calender.php" <?= $currentPage === 'leave_calender.php' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-link-icon" aria-hidden="true"><i class="bi bi-calendar3"></i></span>
            <span>Leave Calendar</span>
        </a>
        <a class="sidebar-link <?= $currentPage === 'report.php' ? 'active' : '' ?>" href="report.php" <?= $currentPage === 'report.php' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-link-icon" aria-hidden="true"><i class="bi bi-bar-chart-line"></i></span>
            <span>Report</span>
        </a>
    </nav>
</aside>