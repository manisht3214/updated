<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('POST request required.');
}

$csrfToken = $_SESSION['person_delete_csrf_token'] ?? '';
if (
    $csrfToken === ''
    || !isset($_POST['csrf_token'])
    || !is_string($_POST['csrf_token'])
    || !hash_equals($csrfToken, $_POST['csrf_token'])
) {
    redirectWithToast('../index.php', 'The request could not be verified. Please try again.', 'error');
}

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid person ID.');
}

try {
    $currentUser = currentUser() ?? [];
    $userType = (string)($currentUser['user_type'] ?? '');
    $sportId = null;
    if ($userType === '3') {
        $sportsType = $currentUser['sports_type'] ?? '';
        if (!is_scalar($sportsType) || !ctype_digit(trim((string)$sportsType))) {
            http_response_code(403);
            exit('Access denied.');
        }
        $sportId = (int)$sportsType;
        if ($sportId < 1) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    ensureUserActionLogsTable($pdo);
    $pdo->beginTransaction();
    $personStmt = $pdo->prepare("SELECT * FROM tbl_player WHERE id = ? FOR UPDATE");
    $personStmt->execute([$id]);
    $oldPerson = $personStmt->fetch(PDO::FETCH_ASSOC);
    if (!$oldPerson) {
        $pdo->rollBack();
        http_response_code(404);
        exit('Person not found.');
    }
    if (!canManagePerson($pdo, $id)) {
        $pdo->rollBack();
        http_response_code(403);
        exit('Access denied.');
    }

    $engagementSql = "
        SELECT id, sport_id, category_id, position, designation, qualification,
               jersey_number, team_id, def_team_id
        FROM person_sports
        WHERE person_id = ?
    ";
    $engagementParams = [$id];
    if ($sportId !== null) {
        $engagementSql .= " AND sport_id = ?";
        $engagementParams[] = $sportId;
    }
    $engagementSql .= " FOR UPDATE";
    $engagementStmt = $pdo->prepare($engagementSql);
    $engagementStmt->execute($engagementParams);
    $engagements = $engagementStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($sportId !== null) {
        if (!$engagements) {
            $pdo->rollBack();
            http_response_code(403);
            exit('Access denied.');
        }

        $achievementStmt = $pdo->prepare("
            SELECT * FROM player_achievements
            WHERE player_id = ? AND sport_id = ?
            FOR UPDATE
        ");
        $achievementStmt->execute([$id, $sportId]);
        $oldAchievements = $achievementStmt->fetchAll(PDO::FETCH_ASSOC);
        $medicalStmt = $pdo->prepare("
            SELECT * FROM player_medical_records
            WHERE player_id = ? AND sport_id = ?
            FOR UPDATE
        ");
        $medicalStmt->execute([$id, $sportId]);
        $oldMedicalRecords = $medicalStmt->fetchAll(PDO::FETCH_ASSOC);

        $deleteAchievements = $pdo->prepare("
            DELETE FROM player_achievements WHERE player_id = ? AND sport_id = ?
        ");
        $deleteAchievements->execute([$id, $sportId]);
        $deleteMedical = $pdo->prepare("
            DELETE FROM player_medical_records WHERE player_id = ? AND sport_id = ?
        ");
        $deleteMedical->execute([$id, $sportId]);
        $deleteEngagements = $pdo->prepare("
            DELETE FROM person_sports WHERE person_id = ? AND sport_id = ?
        ");
        $deleteEngagements->execute([$id, $sportId]);

        $remainingStmt = $pdo->prepare("SELECT COUNT(*) FROM person_sports WHERE person_id = ?");
        $remainingStmt->execute([$id]);
        $personDeleted = (int)$remainingStmt->fetchColumn() === 0;
        if ($personDeleted) {
            $deletePerson = $pdo->prepare("DELETE FROM tbl_player WHERE id = ?");
            $deletePerson->execute([$id]);
        }

        logUserAction('delete', 'person_sport', $id, [
            'person' => $oldPerson,
            'sport_engagements' => $engagements,
            'achievements' => $oldAchievements,
            'medical_records' => $oldMedicalRecords
        ], [
            'sport_id' => $sportId,
            'person_deleted' => $personDeleted
        ]);
        $pdo->commit();
        $successMessage = $personDeleted
            ? 'Player deleted successfully.'
            : 'Player removed from your sport successfully.';
    } else {
        $oldPerson['sport_engagements'] = $engagements;
        $stmt = $pdo->prepare("DELETE FROM tbl_player WHERE id = ?");
        $stmt->execute([$id]);
        logUserAction('delete', 'person', $id, $oldPerson, null);
        $pdo->commit();
        $successMessage = 'Person deleted successfully.';
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    redirectWithToast('../index.php', 'Unable to delete the person. Please try again.', 'error');
}

redirectWithToast('../index.php', $successMessage);
