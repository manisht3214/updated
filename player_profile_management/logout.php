<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$user = currentUser();
if ($user !== null) {
    try {
        ensureUserActionLogsTable($pdo);
        $pdo->beginTransaction();
        logUserAction('logout', 'user_session', $user['id'] ?? $user['username'], [
            'username' => $user['username'] ?? '',
            'user_type' => $user['user_type'] ?? 'user'
        ], null);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        setAppToast('Signed out, but the action could not be recorded.', 'warning');
    }
}

logoutUser();
if (!isset($_SESSION['app_toast'])) {
    setAppToast('Signed out successfully.');
}
header('Location: login.php');
exit;
