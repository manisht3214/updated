<?php

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/'
    ]);
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function ensureDefTeamsSchema(PDO $pdo) {
    // Live schema: def_teams is already restructured and owned by the database dump.
    // Validate required columns only; do not create or alter legacy variants at runtime.
    $requiredTables = ['tbl_sports', 'def_organizations', 'def_teams', 'person_sports'];
    foreach ($requiredTables as $table) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $stmt->execute([$table]);
        if (!(int)$stmt->fetchColumn()) {
            throw new RuntimeException("Required database table missing: {$table}");
        }
    }
}

function ensureUserActionLogsTable(?PDO $pdo = null) {
    $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Database connection is required to record user actions.');
    }

    static $tableReady = false;
    if ($tableReady) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_action_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            actor_user_id INT NULL,
            actor_username VARCHAR(100) NULL,
            actor_name VARCHAR(150) NULL,
            action VARCHAR(32) NOT NULL,
            entity_type VARCHAR(50) NOT NULL,
            entity_id VARCHAR(100) NULL,
            old_data JSON NULL,
            new_data JSON NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_action_logs_actor (actor_user_id),
            KEY idx_user_action_logs_entity (entity_type, entity_id),
            KEY idx_user_action_logs_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $tableReady = true;
}

function sanitizeActionLogData($data) {
    if (!is_array($data)) {
        return $data;
    }

    $safeData = [];
    foreach ($data as $key => $value) {
        if (is_string($key) && preg_match('/password|token|secret|credential/i', $key)) {
            continue;
        }

        $safeData[$key] = sanitizeActionLogData($value);
    }

    return $safeData;
}

function logUserAction($action, $entityType, $entityId = null, $oldData = null, $newData = null) {
    $pdo = $GLOBALS['pdo'] ?? null;
    ensureUserActionLogsTable($pdo);

    $actor = currentUser() ?? [];
    $oldJson = $oldData === null
        ? null
        : json_encode(
            sanitizeActionLogData($oldData),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    $newJson = $newData === null
        ? null
        : json_encode(
            sanitizeActionLogData($newData),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    $stmt = $pdo->prepare("
        INSERT INTO user_action_logs
            (actor_user_id, actor_username, actor_name, action, entity_type, entity_id, old_data, new_data)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        isset($actor['id']) ? (int)$actor['id'] : null,
        isset($actor['username']) ? (string)$actor['username'] : null,
        isset($actor['name']) ? (string)$actor['name'] : null,
        (string)$action,
        (string)$entityType,
        $entityId === null ? null : (string)$entityId,
        $oldJson,
        $newJson
    ]);
}

function setAppToast($message, $type = 'success') {
    $allowedTypes = ['success', 'error', 'warning', 'info'];
    $_SESSION['app_toast'] = [
        'message' => (string)$message,
        'type' => in_array($type, $allowedTypes, true) ? $type : 'info'
    ];
}

function redirectWithToast($location, $message, $type = 'success') {
    setAppToast($message, $type);
    header('Location: ' . $location);
    exit;
}

function consumeAppToast() {
    $toast = $_SESSION['app_toast'] ?? null;
    unset($_SESSION['app_toast']);

    if (
        !is_array($toast)
        || !isset($toast['message'], $toast['type'])
        || !is_string($toast['message'])
        || !is_string($toast['type'])
    ) {
        return null;
    }

    return $toast;
}

function ensureDefaultUsersTable() {
    if (!isset($GLOBALS['pdo'])) {
        return false;
    }

    try {
        $GLOBALS['pdo']->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(100) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                user_type ENUM('admin','user') NOT NULL DEFAULT 'user',
                full_name VARCHAR(150) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $seed = [
            ['admin', password_hash('admin123', PASSWORD_DEFAULT), 'admin', 'Administrator'],
            ['user', password_hash('user123', PASSWORD_DEFAULT), 'user', 'Standard User']
        ];

        foreach ($seed as $row) {
            $stmt = $GLOBALS['pdo']->prepare(
                "INSERT IGNORE INTO users (username, password, user_type, full_name) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute($row);
        }

        return true;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        throw new RuntimeException('Unable to prepare user authentication.', 0, $e);
    }
}

function currentUser() {
    $user = $_SESSION['user'] ?? null;
    if (
        !is_array($user)
        || !isset($user['id'], $user['username'], $user['user_type'])
    ) {
        return null;
    }

    return $user;
}

function isLoggedIn() {
    return currentUser() !== null;
}

function isAdmin() {
    return isLoggedIn() && currentUser()['user_type'] === 'admin';
}

function loginUser($username, $password) {
    $username = strtolower(trim((string)$username));

    if (!isset($GLOBALS['pdo'])) {
        throw new RuntimeException('Database connection is required to authenticate users.');
    }

    ensureDefaultUsersTable();
    $pdo = $GLOBALS['pdo'];
    $stmt = $pdo->prepare("SELECT id, username, password, user_type, sports_type, full_name FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user) {
        return false;
    }

    $storedPassword = (string)$user['password'];
    $passwordInfo = password_get_info($storedPassword);
    $passwordIsHashed = $passwordInfo['algo'] !== null && $passwordInfo['algo'] !== 0;
    $passwordMatches = $passwordIsHashed
        ? password_verify((string)$password, $storedPassword)
        : hash_equals($storedPassword, (string)$password);

    if (!$passwordMatches) {
        return false;
    }

    if (!$passwordIsHashed || password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
        $updatePassword = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $updatePassword->execute([password_hash((string)$password, PASSWORD_DEFAULT), (int)$user['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'username' => (string)$user['username'],
        'name' => (string)($user['full_name'] ?? ucfirst($user['user_type'] ?? 'user')),
        'user_type' => (string)($user['user_type'] ?? 'user'),
        'sports_type' => (string)($user['sports_type'] ?? '')
    ];

    return true;
}

function registerUser($username, $password, $userType, $name = '') {
    $username = strtolower(trim((string)$username));
    $password = trim((string)$password);
    $userType = in_array($userType, ['admin', 'user'], true) ? $userType : 'user';

    if ($username === '' || $password === '') {
        return false;
    }

    if (isset($GLOBALS['pdo'])) {
        $pdo = $GLOBALS['pdo'];
        try {
            if (!ensureDefaultUsersTable()) {
                throw new RuntimeException('Unable to prepare the user accounts table.');
            }
            ensureUserActionLogsTable($pdo);
            $stmt = $pdo->prepare(
                "SELECT id FROM users WHERE username = ?"
            );
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                return false;
            }

            $fullName = $name !== '' ? $name : ucfirst($userType);
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT INTO users (username, password, user_type, full_name) VALUES (?, ?, ?, ?)"
            );
            $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $userType, $fullName]);
            $userId = (int)$pdo->lastInsertId();
            logUserAction('create', 'user', $userId, null, [
                'username' => $username,
                'user_type' => $userType,
                'full_name' => $fullName
            ]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            throw new RuntimeException('Unable to register and audit the user account.', 0, $e);
        }
    }

    throw new RuntimeException('Database connection is required to create user accounts.');
}

function logoutUser() {
    unset($_SESSION['user']);
    session_regenerate_id(true);
}

function requireLogin($redirect = 'login.php') {
    if (!isLoggedIn()) {
        header('Location: ' . $redirect);
        exit;
    }
}

function requireAdmin($redirect = 'login.php') {
    requireLogin($redirect);

    if (!isAdmin()) {
        setAppToast('Administrator access is required for that action.', 'error');
        header('Location: ' . (str_contains($redirect, '/') ? '../index.php' : 'index.php'));
        exit;
    }
}

function getSports($pdo) {
    return $pdo->query(
        "SELECT * FROM tbl_sports WHERE status = 1 ORDER BY name"
    )->fetchAll();
}

function getSport($pdo, $slug) {
    $stmt = $pdo->prepare(
        "SELECT * FROM tbl_sports WHERE slug = ? AND status = 1"
    );
    $stmt->execute([$slug]);
    return $stmt->fetch();
}

function getCategories($pdo, $sportId) {
    $stmt = $pdo->prepare("
        SELECT c.*, sc.sport_id
        FROM tbl_categories c
        JOIN sport_categories sc ON sc.category_id = c.id
        WHERE sc.sport_id = ?
        ORDER BY c.id
    ");
    $stmt->execute([$sportId]);
    return $stmt->fetchAll();
}

function getCategory($pdo, $sportId, $slug) {
    $stmt = $pdo->prepare("
        SELECT c.*
        FROM tbl_categories c
        JOIN sport_categories sc ON sc.category_id = c.id
        WHERE sc.sport_id = ? AND c.slug = ?
    ");
    $stmt->execute([$sportId, $slug]);
    return $stmt->fetch();
}

function profilePhoto($photo) {
    if (!is_string($photo) || trim($photo) === '') {
        return 'assets/uploads/default-avatar.png';
    }

    $normalizedPath = str_replace('\\', '/', $photo);
    $filename = basename($normalizedPath);
    foreach (['assets/images/', 'assets/uploads/'] as $directory) {
        if (strpos($normalizedPath, $directory) === 0) {
            $relativePath = $directory . rawurlencode($filename);
            return is_file(__DIR__ . '/../' . $directory . $filename)
                ? $relativePath
                : 'assets/uploads/default-avatar.png';
        }
    }

    foreach (['assets/images/', 'assets/uploads/'] as $directory) {
        $relativePath = $directory . rawurlencode($filename);
        if (is_file(__DIR__ . '/../' . $directory . $filename)) {
            return $relativePath;
        }
    }

    return 'assets/uploads/default-avatar.png';
}

function countCategory($pdo, $sportId, $categoryId) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM person_sports
        WHERE sport_id = ? AND category_id = ?
    ");
    $stmt->execute([$sportId, $categoryId]);
    return (int)$stmt->fetchColumn();
}
