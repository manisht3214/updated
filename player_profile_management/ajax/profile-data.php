<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

function profileJsonResponse($status, array $response) {
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function profileInteger($value, $allowZero = false) {
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $value = (string)$value;
    if (!ctype_digit($value)) {
        return null;
    }

    $integer = (int)$value;
    return ($allowZero ? $integer >= 0 : $integer > 0) ? $integer : null;
}

function profileDate($value) {
    if (!is_string($value) || $value === '') {
        return null;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function profileText(array $fields, $name, $maxLength = null) {
    $value = $fields[$name] ?? '';
    if (!is_string($value)) {
        throw new InvalidArgumentException('Invalid profile row data.');
    }

    $value = trim($value);
    if ($maxLength !== null && strlen($value) > $maxLength) {
        throw new InvalidArgumentException('One or more values are too long.');
    }

    return $value;
}

function profileRecordId(PDO $pdo, $table) {
    $allowedTables = ['player_achievements', 'player_medical_records'];
    if (!in_array($table, $allowedTables, true)) {
        throw new LogicException('Invalid profile data table.');
    }

    $stmt = $pdo->query("SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $lastId = $stmt->fetchColumn();
    return $lastId === false ? 1 : (int)$lastId + 1;
}

$user = currentUser();
if ($user === null) {
    profileJsonResponse(401, ['success' => false, 'message' => 'Please sign in again.']);
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $personId = profileInteger($method === 'GET' ? ($_GET['person_id'] ?? null) : ($_POST['person_id'] ?? null));
    if ($personId === null) {
        profileJsonResponse(400, ['success' => false, 'message' => 'Invalid profile.']);
    }

    $personStmt = $pdo->prepare("SELECT id FROM tbl_player WHERE id = ?");
    $personStmt->execute([$personId]);
    if (!$personStmt->fetchColumn()) {
        profileJsonResponse(404, ['success' => false, 'message' => 'Profile not found.']);
    }
    if (!canManagePerson($pdo, $personId)) {
        profileJsonResponse(403, ['success' => false, 'message' => 'Access denied.']);
    }

    $userType = (string)$user['user_type'];
    $assignedSportId = null;
    if ($userType === '3') {
        $sportsType = $user['sports_type'] ?? '';
        if (!is_scalar($sportsType) || !ctype_digit(trim((string)$sportsType))) {
            profileJsonResponse(403, ['success' => false, 'message' => 'Access denied.']);
        }
        $assignedSportId = (int)$sportsType;
    }

    if ($method === 'GET') {
        $careerSql = "
            SELECT ps.id, ps.sport_id, ps.category_id, s.name AS sport_name, c.name AS category_name,
                   ps.position, ps.designation, ps.qualification, ps.jersey_number, ps.club_join_date,
                   COALESCE(dt.team_name, t.name) AS team_name,
                   COALESCE(o.name, do.name) AS organization_name,
                   ps.is_active, ps.statistics, ps.start_date, ps.end_date
            FROM person_sports ps
            LEFT JOIN tbl_sports s ON s.id = ps.sport_id
            LEFT JOIN tbl_categories c ON c.id = ps.category_id
            LEFT JOIN teams t ON t.id = ps.team_id
            LEFT JOIN def_teams dt ON dt.id = ps.def_team_id
            LEFT JOIN def_organizations o ON o.id = ps.organization_id
            LEFT JOIN def_organizations do ON do.id = dt.organization_id
            WHERE ps.person_id = ?
        ";
        $careerParams = [$personId];
        if ($assignedSportId !== null) {
            $careerSql .= " AND ps.sport_id = ?";
            $careerParams[] = $assignedSportId;
        }
        $careerSql .= "
            ORDER BY ps.id
        ";
        $careerStmt = $pdo->prepare($careerSql);
        $careerStmt->execute($careerParams);

        $achievementSql = "
            SELECT a.id, a.sport_id, s.name AS sport_name, a.achievement_type, a.title,
                   a.description, a.rank_or_position, a.event_name, a.category_or_division,
                   a.achieved_date
            FROM player_achievements a
            LEFT JOIN tbl_sports s ON s.id = a.sport_id
            WHERE a.player_id = ?
        ";
        $achievementParams = [$personId];
        if ($assignedSportId !== null) {
            $achievementSql .= " AND a.sport_id = ?";
            $achievementParams[] = $assignedSportId;
        }
        $achievementSql .= "
            ORDER BY a.achieved_date DESC, a.id DESC
        ";
        $achievementStmt = $pdo->prepare($achievementSql);
        $achievementStmt->execute($achievementParams);

        $medical = [];
        if ($assignedSportId === null) {
            $medicalStmt = $pdo->prepare("
                SELECT id, player_status, health_status, injury_type, injured_date,
                       injured_body_part, expected_return_date, recovered_date,
                       attachment_url, doctor_notes
                FROM player_medical_records
                WHERE player_id = ?
                ORDER BY injured_date DESC, id DESC
            ");
            $medicalStmt->execute([$personId]);
            $medical = $medicalStmt->fetchAll();
        }

        if ($assignedSportId === null) {
            $sports = $pdo->query("
                SELECT id, name FROM tbl_sports WHERE status = 1 ORDER BY name
            ")->fetchAll();
            $categories = $pdo->query("
            SELECT sc.sport_id, c.id, c.name
            FROM sport_categories sc
            INNER JOIN tbl_categories c ON c.id = sc.category_id
            WHERE c.entity_type = 'person'
            ORDER BY c.name
            ")->fetchAll();
            $teams = $pdo->query("
            SELECT CONCAT('team:', id) AS value, name
            FROM teams
            UNION ALL
            SELECT CONCAT('directory:', id) AS value, team_name AS name
            FROM def_teams
            WHERE is_active = 'Y'
            ORDER BY name
            ")->fetchAll();
        } else {
            $sportsStmt = $pdo->prepare("
                SELECT id, name FROM tbl_sports WHERE id = ? AND status = 1
            ");
            $sportsStmt->execute([$assignedSportId]);
            $sports = $sportsStmt->fetchAll();
            $categoriesStmt = $pdo->prepare("
                SELECT sc.sport_id, c.id, c.name
                FROM sport_categories sc
                INNER JOIN tbl_categories c ON c.id = sc.category_id
                WHERE c.entity_type = 'person' AND sc.sport_id = ?
                ORDER BY c.name
            ");
            $categoriesStmt->execute([$assignedSportId]);
            $categories = $categoriesStmt->fetchAll();
            $teamsStmt = $pdo->prepare("
                SELECT CONCAT('team:', id) AS value, name
                FROM teams
                WHERE sport_id = ?
                UNION ALL
                SELECT CONCAT('directory:', id) AS value, team_name AS name
                FROM def_teams
                WHERE is_active = 'Y' AND sports_id = ?
                ORDER BY name
            ");
            $teamsStmt->execute([$assignedSportId, $assignedSportId]);
            $teams = $teamsStmt->fetchAll();
        }
        $organizations = $pdo->query("SELECT id, name FROM def_organizations ORDER BY name")->fetchAll();

        profileJsonResponse(200, [
            'success' => true,
            'data' => [
                'career' => $careerStmt->fetchAll(),
                'achievements' => $achievementStmt->fetchAll(),
                'medical' => $medical,
                'options' => [
                    'sports' => $sports,
                    'categories' => $categories,
                    'teams' => $teams,
                    'organizations' => $organizations
                ]
            ]
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        profileJsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
    }

    if (!isUserManager()) {
        profileJsonResponse(403, ['success' => false, 'message' => 'User management access is required.']);
    }

    $csrfToken = $_SESSION['profile_data_csrf_token'] ?? '';
    if (
        !is_string($csrfToken)
        || $csrfToken === ''
        || !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        profileJsonResponse(403, ['success' => false, 'message' => 'The request could not be verified. Reload the page and try again.']);
    }

    $action = $_POST['action'] ?? '';
    $section = $_POST['section'] ?? '';
    if (!is_string($action) || !is_string($section) || !in_array($section, ['career', 'achievements', 'medical'], true)) {
        profileJsonResponse(400, ['success' => false, 'message' => 'Invalid profile row request.']);
    }

    ensureUserActionLogsTable($pdo);
    $pdo->beginTransaction();
    $successMessage = 'Profile row added.';

    if ($action === 'toggle_status') {
        if ($section !== 'career') {
            throw new InvalidArgumentException('Status can only be changed for career rows.');
        }

        $status = $_POST['status'] ?? '';
        if (!is_string($status) || !in_array($status, ['Y', 'N'], true)) {
            throw new InvalidArgumentException('Choose a valid career status.');
        }

        $lockPerson = $pdo->prepare("SELECT id FROM tbl_player WHERE id = ? FOR UPDATE");
        $lockPerson->execute([$personId]);

        $rowId = profileInteger($_POST['row_id'] ?? null, true);
        if ($rowId === null) {
            throw new InvalidArgumentException('Invalid career row.');
        }
        $rowStmt = $pdo->prepare("
            SELECT * FROM person_sports
            WHERE id = ? AND person_id = ?
            LIMIT 1 FOR UPDATE
        ");
        $rowStmt->execute([$rowId, $personId]);
        $oldData = $rowStmt->fetch();
        if (!$oldData) {
            throw new InvalidArgumentException('That career row no longer exists.');
        }

        if ($status === 'Y') {
            $activeStmt = $pdo->prepare("
                SELECT COUNT(*) FROM person_sports
                WHERE person_id = ? AND is_active = 'Y' AND id <> ?
            ");
            $activeStmt->execute([$personId, $rowId]);
            if ((int)$activeStmt->fetchColumn()) {
                throw new InvalidArgumentException(
                    'Deactivate or remove the current active row before activating another career row.'
                );
            }
        }

        if ($oldData['is_active'] !== $status) {
            $updateStmt = $pdo->prepare("
                UPDATE person_sports SET is_active = ?
                WHERE id = ? AND person_id = ?
            ");
            $updateStmt->execute([$status, $rowId, $personId]);
            logUserAction('update', 'profile_career_status', $rowId, [
                'is_active' => $oldData['is_active']
            ], [
                'is_active' => $status
            ]);
        }
        $successMessage = 'Career status updated.';
    } elseif ($action === 'delete') {
        $successMessage = 'Profile row removed.';
        $rowId = profileInteger($_POST['row_id'] ?? null, true);
        if ($rowId === null) {
            throw new InvalidArgumentException('Invalid profile row.');
        }

        $tables = [
            'career' => ['person_sports', 'person_id'],
            'achievements' => ['player_achievements', 'player_id'],
            'medical' => ['player_medical_records', 'player_id']
        ];
        [$table, $ownerColumn] = $tables[$section];
        $rowStmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? AND {$ownerColumn} = ? LIMIT 1");
        $rowStmt->execute([$rowId, $personId]);
        $oldData = $rowStmt->fetch();
        if (!$oldData) {
            throw new InvalidArgumentException('That profile row no longer exists.');
        }

        $deleteStmt = $pdo->prepare("DELETE FROM {$table} WHERE id = ? AND {$ownerColumn} = ?");
        $deleteStmt->execute([$rowId, $personId]);
        logUserAction('delete', 'profile_' . $section, $rowId, $oldData, null);
    } elseif ($action === 'add') {
        $fields = $_POST['fields'] ?? null;
        if (!is_array($fields)) {
            throw new InvalidArgumentException('Enter the row details before saving.');
        }

        if ($section === 'career') {
            $lockPerson = $pdo->prepare("SELECT id FROM tbl_player WHERE id = ? FOR UPDATE");
            $lockPerson->execute([$personId]);

            $activeStmt = $pdo->prepare("
                SELECT COUNT(*) FROM person_sports
                WHERE person_id = ? AND is_active = 'Y'
            ");
            $activeStmt->execute([$personId]);
            if ((int)$activeStmt->fetchColumn()) {
                throw new InvalidArgumentException(
                    'Deactivate or remove the current active row before adding another sport and category.'
                );
            }

            $sportId = profileInteger($fields['sport_id'] ?? null);
            $categoryId = profileInteger($fields['category_id'] ?? null);
            $role = profileText($fields, 'designation', 150);
            $position = profileText($fields, 'position', 100);
            $qualification = profileText($fields, 'qualification', 180);
            $jerseyNumber = profileText($fields, 'jersey_number', 20);
            $clubJoiningDate = profileText($fields, 'club_joining_date', 10);
            $organizationId = profileInteger($fields['organization_id'] ?? '', true);
            $teamRef = profileText($fields, 'team_ref', 30);

            if ($sportId === null || $categoryId === null) {
                throw new InvalidArgumentException('Choose a sport and category.');
            }

            $categoryCheck = $pdo->prepare("
                SELECT COUNT(*)
                FROM sport_categories sc
                INNER JOIN tbl_categories c ON c.id = sc.category_id
                WHERE sc.sport_id = ? AND sc.category_id = ? AND c.entity_type = 'person'
            ");
            $categoryCheck->execute([$sportId, $categoryId]);
            if (!(int)$categoryCheck->fetchColumn()) {
                throw new InvalidArgumentException('Choose a category available for that sport.');
            }

            if ($organizationId !== null) {
                $organizationCheck = $pdo->prepare("SELECT COUNT(*) FROM def_organizations WHERE id = ?");
                $organizationCheck->execute([$organizationId]);
                if (!(int)$organizationCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Choose a valid organization.');
                }
            }

            $teamId = null;
            $defTeamId = null;
            if ($teamRef !== '') {
                if (preg_match('/^team:([1-9][0-9]*)$/', $teamRef, $match)) {
                    $teamId = (int)$match[1];
                    $teamCheck = $pdo->prepare("SELECT COUNT(*) FROM teams WHERE id = ?");
                } elseif (preg_match('/^directory:([1-9][0-9]*)$/', $teamRef, $match)) {
                    $defTeamId = (int)$match[1];
                    $teamCheck = $pdo->prepare("SELECT COUNT(*) FROM def_teams WHERE id = ? AND is_active = 'Y'");
                } else {
                    throw new InvalidArgumentException('Choose a valid team or club.');
                }
                $teamCheck->execute([$teamId ?? $defTeamId]);
                if (!(int)$teamCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Choose a valid team or club.');
                }
            }

            $insertStmt = $pdo->prepare("
                INSERT INTO person_sports
                    (person_id, sport_id, category_id, organization_id, team_id, def_team_id,
                     designation, position, jersey_number, club_join_date, qualification, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Y')
            ");
            $insertStmt->execute([
                $personId, $sportId, $categoryId, $organizationId, $teamId, $defTeamId,
                $role !== '' ? $role : null, $position !== '' ? $position : null,
                $jerseyNumber !== '' ? $jerseyNumber : null,
                $clubJoiningDate !== '' ? $clubJoiningDate : null,
                $qualification !== '' ? $qualification : null
            ]);
            $rowId = (int)$pdo->lastInsertId();
            logUserAction('create', 'profile_career', $rowId, null, $fields);
        } elseif ($section === 'achievements') {
            $sportId = profileInteger($fields['sport_id'] ?? null);
            $type = profileText($fields, 'achievement_type', 50);
            $title = profileText($fields, 'title', 255);
            $rank = profileText($fields, 'rank_or_position', 50);
            $event = profileText($fields, 'event_name', 255);
            $category = profileText($fields, 'category_or_division', 100);
            $description = profileText($fields, 'description');
            $achievedDate = profileDate($fields['achieved_date'] ?? '');

            if ($sportId === null || $type === '' || $title === '' || $achievedDate === null) {
                throw new InvalidArgumentException('Sport, achievement type, title, and date are required.');
            }
            $sportCheck = $pdo->prepare("SELECT COUNT(*) FROM tbl_sports WHERE id = ?");
            $sportCheck->execute([$sportId]);
            if (!(int)$sportCheck->fetchColumn()) {
                throw new InvalidArgumentException('Choose a valid sport.');
            }

            $rowId = profileRecordId($pdo, 'player_achievements');
            $insertStmt = $pdo->prepare("
                INSERT INTO player_achievements
                    (id, player_id, sport_id, achievement_type, title, description,
                     rank_or_position, event_name, category_or_division, achieved_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->execute([
                $rowId, $personId, $sportId, $type, $title,
                $description !== '' ? $description : null, $rank !== '' ? $rank : null,
                $event !== '' ? $event : null, $category !== '' ? $category : null, $achievedDate
            ]);
            logUserAction('create', 'profile_achievements', $rowId, null, $fields);
        } else {
            $playerStatus = profileText($fields, 'player_status', 20);
            $healthStatus = profileText($fields, 'health_status', 20);
            $injuryType = profileText($fields, 'injury_type', 20);
            $injuredDate = profileDate($fields['injured_date'] ?? '');
            $expectedDate = profileText($fields, 'expected_return_date', 10);
            $recoveredDate = profileText($fields, 'recovered_date', 10);
            $bodyPart = profileText($fields, 'injured_body_part', 100);
            $attachment = profileText($fields, 'attachment_url', 500);
            $notes = profileText($fields, 'doctor_notes');

            if (
                !in_array($playerStatus, ['Available', 'Unavailable', 'Other'], true)
                || !in_array($healthStatus, ['Active', 'Injured', 'Other'], true)
                || ($injuryType !== '' && !in_array($injuryType, ['Minor', 'Major', 'Surgical', 'Other'], true))
                || $injuredDate === null
            ) {
                throw new InvalidArgumentException('Choose valid medical statuses and enter the injured date.');
            }
            $expectedDate = $expectedDate === '' ? null : profileDate($expectedDate);
            $recoveredDate = $recoveredDate === '' ? null : profileDate($recoveredDate);
            if (($fields['expected_return_date'] ?? '') !== '' && $expectedDate === null) {
                throw new InvalidArgumentException('Enter a valid possible return date.');
            }
            if (($fields['recovered_date'] ?? '') !== '' && $recoveredDate === null) {
                throw new InvalidArgumentException('Enter a valid recovered date.');
            }

            $rowId = profileRecordId($pdo, 'player_medical_records');
            $insertStmt = $pdo->prepare("
                INSERT INTO player_medical_records
                    (id, player_id, player_status, health_status, injury_type, injured_date,
                     expected_return_date, recovered_date, injured_body_part, attachment_url, doctor_notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->execute([
                $rowId, $personId, $playerStatus, $healthStatus,
                $injuryType !== '' ? $injuryType : null, $injuredDate,
                $expectedDate, $recoveredDate,
                $bodyPart !== '' ? $bodyPart : null, $attachment !== '' ? $attachment : null,
                $notes !== '' ? $notes : null
            ]);
            logUserAction('create', 'profile_medical', $rowId, null, $fields);
        }
    } else {
        throw new InvalidArgumentException('Invalid profile row action.');
    }

    $pdo->commit();
    profileJsonResponse(200, ['success' => true, 'message' => $successMessage]);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    profileJsonResponse(422, ['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    profileJsonResponse(500, ['success' => false, 'message' => 'Unable to update profile data. Please try again.']);
}
