<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireAdmin('../login.php');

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
    $personStmt = $pdo->prepare("SELECT * FROM tbl_player WHERE id = ?");
    $personStmt->execute([$id]);
    $oldPerson = $personStmt->fetch();
    if (!$oldPerson) {
        http_response_code(404);
        exit('Person not found.');
    }

    $engagementStmt = $pdo->prepare("
        SELECT id, sport_id, category_id, position, designation, qualification,
               jersey_number, team_id, def_team_id
        FROM person_sports
        WHERE person_id = ?
    ");
    $engagementStmt->execute([$id]);
    $oldPerson['sport_engagements'] = $engagementStmt->fetchAll();

    ensureUserActionLogsTable($pdo);
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("DELETE FROM tbl_player WHERE id = ?");
    $stmt->execute([$id]);

    logUserAction('delete', 'person', $id, $oldPerson, null);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    redirectWithToast('../index.php', 'Unable to delete the person. Please try again.', 'error');
}

redirectWithToast('../index.php', 'Person deleted successfully.');
