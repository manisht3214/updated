<?php
require_once 'config/database.php';
require_once 'includes/functions.php';


requireLogin();

$currentUser = currentUser() ?? [];
$userType = (string)($currentUser['user_type'] ?? '');
if (!in_array($userType, ['1', '2', '3'], true)) {
    http_response_code(403);
    exit('Access denied.');
}
$assignedSportId = null;
if ($userType === '3') {
    $sportsType = $currentUser['sports_type'] ?? '';
    if (!is_scalar($sportsType) || !ctype_digit(trim((string)$sportsType))) {
        http_response_code(403);
        exit('Access denied.');
    }
    $assignedSportId = (int)$sportsType;
    $sportCheck = $pdo->prepare("SELECT COUNT(*) FROM tbl_sports WHERE id = ? AND status = 1");
    $sportCheck->execute([$assignedSportId]);
    if ($assignedSportId < 1 || !(int)$sportCheck->fetchColumn()) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$pageTitle = "Dashboard";
$navActive = 'index';

ensureDefTeamsSchema($pdo);
if ($assignedSportId !== null) {
    $totalSports = 1;
    $sportCountStmt = $pdo->prepare("
        SELECT COUNT(DISTINCT ps.person_id)
        FROM person_sports ps
        INNER JOIN tbl_player p ON p.id = ps.person_id
        WHERE ps.sport_id = ? AND p.status = 'active'
    ");
    $sportCountStmt->execute([$assignedSportId]);
    $totalPeople = (int)$sportCountStmt->fetchColumn();

    $teamCountStmt = $pdo->prepare("
        SELECT COUNT(*) FROM def_teams WHERE is_active = 'Y' AND sports_id = ?
    ");
    $teamCountStmt->execute([$assignedSportId]);
    $totalTeams = (int)$teamCountStmt->fetchColumn();

    $profileCountStmt = $pdo->prepare("SELECT COUNT(*) FROM person_sports WHERE sport_id = ?");
    $profileCountStmt->execute([$assignedSportId]);
    $totalProfiles = (int)$profileCountStmt->fetchColumn();

    $injuryCountSql = "
        SELECT COUNT(DISTINCT m.player_id)
        FROM player_medical_records m
        INNER JOIN tbl_player p ON p.id = m.player_id
        WHERE m.sport_id = ?
          AND m.is_active = 'Y'
          AND m.health_status = 'Injured'
          AND (m.recovered_date IS NULL OR m.recovered_date = '0000-00-00')
    ";
    $injuryCountStmt = $pdo->prepare($injuryCountSql);
    $injuryCountStmt->execute([$assignedSportId]);
    $totalInjuredSportsmen = (int)$injuryCountStmt->fetchColumn();

    $activeInjuryCountStmt = $pdo->prepare($injuryCountSql . " AND p.status = 'active'");
    $activeInjuryCountStmt->execute([$assignedSportId]);
    $activeInjuredSportsmen = (int)$activeInjuryCountStmt->fetchColumn();
} else {
    $totalSports = (int)$pdo->query(
        isAdmin() ? "SELECT COUNT(*) FROM tbl_sports" : "SELECT COUNT(*) FROM tbl_sports WHERE status = 1"
    )->fetchColumn();
    $totalPeople = (int)$pdo->query(
        "SELECT COUNT(*) FROM tbl_player WHERE status = 'active'"
    )->fetchColumn();
    $totalTeams = (int)$pdo->query("SELECT COUNT(*) FROM def_teams WHERE is_active = 'Y'")->fetchColumn();
    $totalProfiles = (int)$pdo->query("SELECT COUNT(*) FROM person_sports")->fetchColumn();
    $totalInjuredSportsmen = (int)$pdo->query("
        SELECT COUNT(DISTINCT m.player_id)
        FROM player_medical_records m
        INNER JOIN tbl_player p ON p.id = m.player_id
        WHERE m.is_active = 'Y'
          AND m.health_status = 'Injured'
          AND (m.recovered_date IS NULL OR m.recovered_date = '0000-00-00')
    ")->fetchColumn();
    $activeInjuredSportsmen = (int)$pdo->query("
        SELECT COUNT(DISTINCT m.player_id)
        FROM player_medical_records m
        INNER JOIN tbl_player p ON p.id = m.player_id
        WHERE p.status = 'active'
          AND m.is_active = 'Y'
          AND m.health_status = 'Injured'
          AND (m.recovered_date IS NULL OR m.recovered_date = '0000-00-00')
    ")->fetchColumn();
}

require_once 'includes/header.php';
?>

<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 dashboard-stat-grid">
    <div class="col">
        
        <div class="small-box bg-primary">
            <div class="inner">
                <h3><?= (int)$totalSports ?></h3>
                <p>Total Sports</p>
            </div>
            <div class="icon"><i class="bi bi-trophy"></i></div>
            <a href="sports.php" class="small-box-footer">View sports <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
    <div class="col">
        <div class="small-box bg-success">
            <div class="inner">
                <h3><?= (int)$totalPeople ?></h3>
                <p>Active Sportsmen</p>
            </div>
            <div class="icon"><i class="bi bi-people"></i></div>
            <a href="players.php" class="small-box-footer">View sportsmen <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
    <div class="col">
        <div class="small-box bg-info">
            <div class="inner">
                <h3><?= (int)$totalTeams ?></h3>
                <p>Teams &amp; Clubs</p>
            </div>
            <div class="icon"><i class="bi bi-building"></i></div>
            <a href="teams.php" class="small-box-footer">View teams <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
    <div class="col">
        <div class="small-box bg-warning">
            <div class="inner">
                <h3><?= (int)$totalProfiles ?></h3>
                <p>Sport Profiles</p>
            </div>
            <div class="icon"><i class="bi bi-person-badge"></i></div>
            <a href="profile_lists.php" class="small-box-footer">View profiles <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
    <div class="col">
        <div class="small-box bg-danger">
            <div class="inner">
                <h3><?= $totalInjuredSportsmen ?></h3>
                <p>Injured Sportsman</p>
            </div>
            <div class="icon"><i class="bi bi-heart-pulse"></i></div>
            <a href="injured_sportsmen.php" class="small-box-footer">
                View injured sportsmen <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>
</div>
<div class="card p-4">
    </b><h5 class="mb-3">Overview</h5>

    <div style="max-width: 350px; height: 300px; margin: auto;">
        <canvas id="healthChart"
                data-total-sports="<?= $totalSports ?>"
                data-active-sportsmen="<?= $totalPeople ?>"
                data-teams="<?= $totalTeams ?>"
                data-profiles="<?= $totalProfiles ?>"
                data-injured-sportsmen="<?= $totalInjuredSportsmen ?>"
                role="img"
                aria-label="Doughnut chart showing total sports, active sportsmen, teams and clubs, sport profiles, and injured sportsmen"></canvas>
    </div>
</div>
<?php require_once 'includes/footer.php'; ?>
