<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireLogin('../login.php');
if (!isUserManager()) {
    http_response_code(403);
    exit('Access denied.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('POST request required.');
}

$csrfToken = $_SESSION['sports_csrf_token'] ?? '';
if (
    $csrfToken === ''
    || !isset($_POST['csrf_token'])
    || !is_string($_POST['csrf_token'])
    || !hash_equals($csrfToken, $_POST['csrf_token'])
) {
    redirectWithToast('../sports.php', 'The request could not be verified. Please try again.', 'error');
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid sport ID.');
}

$teamCount = $pdo->prepare("SELECT COUNT(*) FROM teams WHERE sport_id = ?");
$teamCount->execute([$id]);

if ((int)$teamCount->fetchColumn() > 0) {
    redirectWithToast(
        '../sports.php',
        'This sport cannot be deleted while teams are linked to it.',
        'warning'
    );
}

try {
    $sportStmt = $pdo->prepare("SELECT * FROM tbl_sports WHERE id = ?");
    $sportStmt->execute([$id]);
    $oldSport = $sportStmt->fetch();
    if (!$oldSport) {
        http_response_code(404);
        exit('Sport not found.');
    }

    $engagementStmt = $pdo->prepare("
        SELECT ps.id, ps.person_id, ps.category_id, ps.position, ps.designation,
               ps.qualification, ps.team_id
        FROM person_sports ps
        WHERE ps.sport_id = ?
    ");
    $engagementStmt->execute([$id]);
    $oldSport['person_sports'] = $engagementStmt->fetchAll();

    ensureUserActionLogsTable($pdo);
    $pdo->beginTransaction();
    $delete = $pdo->prepare("DELETE FROM tbl_sports WHERE id = ?");
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        http_response_code(404);
        exit('Sport not found.');
    }
    logUserAction('delete', 'sport', $id, $oldSport, null);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    redirectWithToast('../sports.php', 'Unable to delete the sport. Please try again.', 'error');
}

redirectWithToast('../sports.php', 'Sport deleted successfully.');
