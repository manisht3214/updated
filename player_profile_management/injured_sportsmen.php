<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Injured Sportsman';
$navActive = 'injured_sportsmen';
$injuryCondition = "
    m.is_active = 'Y'
    AND m.health_status = 'Injured'
    AND (m.recovered_date IS NULL OR m.recovered_date = '0000-00-00')
";

$injuredCountStmt = $pdo->query("
    SELECT COUNT(DISTINCT m.player_id)
    FROM player_medical_records m
    INNER JOIN tbl_player p ON p.id = m.player_id
    WHERE $injuryCondition
");
$injuredSportsmanCount = (int)$injuredCountStmt->fetchColumn();

$injuredSportsmen = $pdo->query("
    SELECT m.id AS medical_record_id, p.id AS person_id, p.full_name, p.photo,
           s.name AS sport_name, m.injury_type, m.injured_body_part,
           m.injured_date, m.expected_return_date
    FROM player_medical_records m
    INNER JOIN tbl_player p ON p.id = m.player_id
    LEFT JOIN tbl_sports s ON s.id = m.sport_id
    WHERE $injuryCondition
      AND NOT EXISTS (
          SELECT 1
          FROM player_medical_records newer
          WHERE newer.player_id = m.player_id
            AND newer.is_active = 'Y'
            AND newer.health_status = 'Injured'
            AND (newer.recovered_date IS NULL OR newer.recovered_date = '0000-00-00')
            AND (
                newer.injured_date > m.injured_date
                OR (newer.injured_date = m.injured_date AND newer.id > m.id)
            )
      )
    ORDER BY m.injured_date DESC, m.id DESC
")->fetchAll();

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
