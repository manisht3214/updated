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

$pageTitle = 'Injured Sportsman';
$navActive = 'injured_sportsmen';
$injuryCondition = "
    m.is_active = 'Y'
    AND m.health_status = 'Injured'
    AND (m.recovered_date IS NULL OR m.recovered_date = '0000-00-00')
";
$injuryScope = '';
$injuryParams = [];
$newerSportScope = '';
if ($assignedSportId !== null) {
    $injuryScope = "
        AND m.sport_id = ?
        AND EXISTS (
            SELECT 1 FROM person_sports scoped_ps
            WHERE scoped_ps.person_id = m.player_id AND scoped_ps.sport_id = ?
        )
    ";
    $injuryParams = [$assignedSportId, $assignedSportId];
    $newerSportScope = 'AND newer.sport_id = m.sport_id';
}
$whereClause = "WHERE {$injuryCondition} {$injuryScope}";

$injuredCountStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT m.player_id)
    FROM player_medical_records m
    INNER JOIN tbl_player p ON p.id = m.player_id
    {$whereClause}
");
$injuredCountStmt->execute($injuryParams);
$injuredSportsmanCount = (int)$injuredCountStmt->fetchColumn();

$injuredStmt = $pdo->prepare("
    SELECT m.id AS medical_record_id, p.id AS person_id, p.full_name, p.photo,
           s.name AS sport_name, m.injury_type, m.injured_body_part,
           m.injured_date, m.expected_return_date
    FROM player_medical_records m
    INNER JOIN tbl_player p ON p.id = m.player_id
    LEFT JOIN tbl_sports s ON s.id = m.sport_id
    {$whereClause}
      AND NOT EXISTS (
          SELECT 1
          FROM player_medical_records newer
          WHERE newer.player_id = m.player_id
            AND newer.is_active = 'Y'
            AND newer.health_status = 'Injured'
            AND (newer.recovered_date IS NULL OR newer.recovered_date = '0000-00-00')
            {$newerSportScope}
            AND (
                newer.injured_date > m.injured_date
                OR (newer.injured_date = m.injured_date AND newer.id > m.id)
            )
      )
    ORDER BY m.injured_date DESC, m.id DESC
");
$injuredStmt->execute($injuryParams);
$injuredSportsmen = $injuredStmt->fetchAll();

$displayInjuryDate = static function ($value) {
    $value = (string)($value ?? '');
    if ($value === '' || $value === '0000-00-00') {
        return '-';
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $date->format('M j, Y') : '-';
};

require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h2 class="fw-bold mb-1">Injured Sportsman</h2>
        <p class="text-secondary mb-0">Players with an unresolved active injury record.</p>
    </div>
    <span class="badge text-bg-danger fs-6"><?= $injuredSportsmanCount ?> injured</span>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Sportsman</th>
                    <th scope="col">Sport</th>
                    <th scope="col">Injury</th>
                    <th scope="col">Body Part</th>
                    <th scope="col">Injured Date</th>
                    <th scope="col">Expected Return</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($injuredSportsmen as $sportsman): ?>
                    <tr>
                        <th scope="row">
                            <div class="d-flex align-items-center gap-2">
                                <img src="<?= e(profilePhoto($sportsman['photo'])) ?>"
                                     class="table-avatar" alt="" loading="lazy" decoding="async">
                                <a class="fw-semibold text-dark text-decoration-none"
                                   href="individual_player.php?id=<?= (int)$sportsman['person_id'] ?>">
                                    <?= e($sportsman['full_name']) ?>
                                </a>
                            </div>
                        </th>
                        <td><?= e($sportsman['sport_name'] ?: '-') ?></td>
                        <td><?= e($sportsman['injury_type'] ?: '-') ?></td>
                        <td><?= e($sportsman['injured_body_part'] ?: '-') ?></td>
                        <td><?= e($displayInjuryDate($sportsman['injured_date'])) ?></td>
                        <td><?= e($displayInjuryDate($sportsman['expected_return_date'])) ?></td>
                        <td><span class="badge text-bg-danger">Injured</span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$injuredSportsmen): ?>
                    <tr>
                        <td colspan="7" class="text-center text-secondary py-5">
                            No currently injured sportsmen found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
