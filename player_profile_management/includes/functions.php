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
                user_type VARCHAR(10) NOT NULL DEFAULT '2',
                sports_type VARCHAR(100) DEFAULT NULL,
                full_name VARCHAR(150) DEFAULT NULL,
                status ENUM('active','inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $columns = $GLOBALS['pdo']->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_ASSOC);
        $columnNames = array_column($columns, 'Field');
        $userTypeColumn = null;
        foreach ($columns as $column) {
            if ($column['Field'] === 'user_type') {
                $userTypeColumn = $column;
                break;
            }
        }

        if (
            $userTypeColumn !== null
            && (
                stripos((string)$userTypeColumn['Type'], 'varchar') !== 0
                || (string)($userTypeColumn['Default'] ?? '') !== '2'
            )
        ) {
            $GLOBALS['pdo']->exec(
                "ALTER TABLE users MODIFY user_type VARCHAR(10) NOT NULL DEFAULT '2'"
            );
        }

        if (!in_array('sports_type', $columnNames, true)) {
            $GLOBALS['pdo']->exec(
                "ALTER TABLE users ADD sports_type VARCHAR(100) DEFAULT NULL AFTER user_type"
            );
        } else {
            $sportsTypeColumn = null;
            foreach ($columns as $column) {
                if ($column['Field'] === 'sports_type') {
                    $sportsTypeColumn = $column;
                    break;
                }
            }

            if ($sportsTypeColumn !== null && strtoupper((string)$sportsTypeColumn['Null']) !== 'YES') {
                $sportsTypeType = (string)$sportsTypeColumn['Type'];
                if (
                    !preg_match('/\A(?:tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?(?: unsigned)?\z/i', $sportsTypeType)
                    && !preg_match('/\Avarchar\(\d+\)\z/i', $sportsTypeType)
                ) {
                    throw new RuntimeException('Unsupported users.sports_type column type.');
                }

                $GLOBALS['pdo']->exec(
                    "ALTER TABLE users MODIFY sports_type {$sportsTypeType} NULL DEFAULT NULL"
                );
            }
        }

        if (!in_array('status', $columnNames, true)) {
            $GLOBALS['pdo']->exec(
                "ALTER TABLE users ADD status ENUM('active','inactive') NOT NULL DEFAULT 'active'"
            );
        }

        $GLOBALS['pdo']->exec("
            UPDATE users
            SET user_type = CASE user_type
                WHEN 'admin' THEN '1'
                WHEN 'user' THEN '2'
                ELSE user_type
            END
            WHERE user_type IN ('admin', 'user')
        ");

        $seed = [
            ['admin', password_hash('admin123', PASSWORD_DEFAULT), '1', 'Administrator'],
            ['user', password_hash('user123', PASSWORD_DEFAULT), '2', 'Standard User']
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

    if ($user['user_type'] === 'admin') {
        $user['user_type'] = '1';
    } elseif ($user['user_type'] === 'user') {
        $user['user_type'] = '2';
    }
    $_SESSION['user'] = $user;

    return $user;
}

function isLoggedIn() {
    return currentUser() !== null;
}

function isAdmin() {
    return isLoggedIn() && currentUser()['user_type'] === '1';
}

function isUserManager() {
    return isLoggedIn() && in_array((string)currentUser()['user_type'], ['1', '2'], true);
}

function requireUserManagementAccess($redirect = 'login.php') {
    requireLogin($redirect);

    if (!isUserManager()) {
        setAppToast('User management access is required for that section.', 'error');
        header('Location: ' . (str_contains($redirect, '/') ? '../index.php' : 'index.php'));
        exit;
    }
}

function canManageUserAccount($targetUser) {
    $current = currentUser();
    if ($current === null || !is_array($targetUser)) {
        return false;
    }

    if ((string)$current['user_type'] === '1') {
        return true;
    }

    return (string)$current['user_type'] === '2'
        && (string)($targetUser['user_type'] ?? '') === '3';
}

function loginUser($username, $password) {
    $username = strtolower(trim((string)$username));

    if (!isset($GLOBALS['pdo'])) {
        throw new RuntimeException('Database connection is required to authenticate users.');
    }

    ensureDefaultUsersTable();
    $pdo = $GLOBALS['pdo'];
    $stmt = $pdo->prepare("SELECT id, username, password, user_type, sports_type, full_name, status FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || ($user['status'] ?? 'active') !== 'active') {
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

function registerUser($username, $password, $userType, $name = '', $sportsType = null) {
    $username = strtolower(trim((string)$username));
    $password = trim((string)$password);
    $userType = (string)$userType;
    $name = trim((string)$name);

    if (
        $username === ''
        || strlen($username) > 100
        || preg_match('/\s/', $username)
        || strlen($password) < 8
        || !ctype_digit($userType)
        || (int)$userType < 1
    ) {
        return false;
    }

    $userType = (string)(int)$userType;

    if ($userType === '3' && (
        !is_scalar($sportsType)
        || !ctype_digit(trim((string)$sportsType))
        || (int)$sportsType < 1
    )) {
        return false;
    }

    if (isset($GLOBALS['pdo'])) {
        $pdo = $GLOBALS['pdo'];
        try {
            if (!ensureDefaultUsersTable()) {
                throw new RuntimeException('Unable to prepare the user accounts table.');
            }
            $userTypeCheck = $pdo->prepare("
                SELECT user_type
                FROM def_usertype
                WHERE id = ? AND is_active = 'Y'
                LIMIT 1
            ");
            $userTypeCheck->execute([(int)$userType]);
            $userTypeName = $userTypeCheck->fetchColumn();
            if ($userTypeName === false) {
                return false;
            }
            if ($userType === '3') {
                $sportCheck = $pdo->prepare("SELECT COUNT(*) FROM tbl_sports WHERE id = ? AND status = 1");
                $sportCheck->execute([(int)$sportsType]);
                if (!(int)$sportCheck->fetchColumn()) {
                    return false;
                }
            }
            ensureUserActionLogsTable($pdo);
            $stmt = $pdo->prepare(
                "SELECT id FROM users WHERE username = ?"
            );
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                return false;
            }

            $fullName = $name !== ''
                ? $name
                : ucwords(str_replace('_', ' ', (string)$userTypeName));
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT INTO users (username, password, user_type, sports_type, full_name, status) VALUES (?, ?, ?, ?, ?, 'active')"
            );
            $insert->execute([
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $userType,
                $userType === '3' ? (int)$sportsType : null,
                $fullName
            ]);
            $userId = (int)$pdo->lastInsertId();
            logUserAction('create', 'user', $userId, null, [
                'username' => $username,
                'user_type' => $userType,
                'sports_type' => $userType === '3' ? (int)$sportsType : null,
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

function canAccessSport($sport) {
    $user = currentUser();
    if ($user === null) {
        return false;
    }

    $userType = (string)$user['user_type'];
    if (in_array($userType, ['1', '2'], true)) {
        return true;
    }

    if ($userType !== '3') {
        return false;
    }

    $sportsType = $user['sports_type'] ?? null;
    if (!is_scalar($sportsType) || trim((string)$sportsType) === '') {
        return false;
    }

    $sportsType = trim((string)$sportsType);
    return $sportsType === (string)($sport['id'] ?? '')
        || $sportsType === (string)($sport['slug'] ?? '')
        || $sportsType === (string)($sport['name'] ?? '');
}

function canManagePerson(PDO $pdo, $personId) {
    $user = currentUser();
    if ($user === null) {
        return false;
    }

    $userType = (string)$user['user_type'];
    if (in_array($userType, ['1', '2'], true)) {
        return true;
    }

    if ($userType !== '3') {
        return false;
    }

    $sportsType = $user['sports_type'] ?? null;
    if (!is_scalar($sportsType) || !ctype_digit(trim((string)$sportsType))) {
        return false;
    }

    $sportId = (int)$sportsType;
    $personId = (int)$personId;
    if ($sportId < 1 || $personId < 1) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT 1
        FROM person_sports
        WHERE person_id = ? AND sport_id = ?
        LIMIT 1
    ");
    $stmt->execute([$personId, $sportId]);
    return (bool)$stmt->fetchColumn();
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
