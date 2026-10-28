<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_user.php';

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    apiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

function loadEnrollments(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT e.id, e.challenge_id, e.status, e.progress,
                e.joined_at, e.last_activity
         FROM enrollments e
         WHERE e.user_id = :user_id
         ORDER BY e.last_activity DESC, e.id DESC'
    );
    $statement->execute(['user_id' => $userId]);
    $enrollments = $statement->fetchAll();

    if (!$enrollments) {
        return [];
    }

    $completions = $pdo->prepare(
        'SELECT etc.enrollment_id, etc.task_id
         FROM enrollment_task_completions etc
         INNER JOIN enrollments e ON e.id = etc.enrollment_id
         WHERE e.user_id = :user_id'
    );
    $completions->execute(['user_id' => $userId]);
    $completedByEnrollment = [];
    foreach ($completions->fetchAll() as $completion) {
        $completedByEnrollment[(int) $completion['enrollment_id']][] =
            (int) $completion['task_id'];
    }

    return array_map(
        static fn (array $enrollment): array => [
            'id' => (int) $enrollment['id'],
            'challengeId' => $enrollment['challenge_id'],
            'status' => $enrollment['status'],
            'progress' => (int) $enrollment['progress'],
            'completedTaskIds' => $completedByEnrollment[(int) $enrollment['id']] ?? [],
            'joinedAt' => $enrollment['joined_at'],
            'lastActivity' => $enrollment['last_activity'],
        ],
        $enrollments
    );
}

if ($method === 'GET') {
    $challengeId = $_GET['challenge_id'] ?? null;

    if ($challengeId !== null && (
        !is_string($challengeId) ||
        !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $challengeId)
    )) {
        apiRespond(400, ['ok' => false, 'message' => 'Challenge ID is invalid.']);
    }

    try {
        $enrollments = loadEnrollments($pdo, $authenticatedUser['id']);
        $response = ['ok' => true, 'enrollments' => $enrollments];

        if ($challengeId !== null) {
            $challengeStatement = $pdo->prepare(
                "SELECT id, status, prerequisite_challenge_id
                 FROM challenges
                 WHERE id = :challenge_id
                 LIMIT 1"
            );
            $challengeStatement->execute(['challenge_id' => $challengeId]);
            $challenge = $challengeStatement->fetch();

            if (!$challenge || $challenge['status'] !== 'active') {
                apiRespond(404, ['ok' => false, 'message' => 'Challenge is unavailable.']);
            }

            $tasksStatement = $pdo->prepare(
                'SELECT id, task_order, task_text
                 FROM challenge_tasks
                 WHERE challenge_id = :challenge_id
                 ORDER BY task_order'
            );
            $tasksStatement->execute(['challenge_id' => $challengeId]);
            $tasks = array_map(
                static fn (array $task): array => [
                    'id' => (int) $task['id'],
                    'order' => (int) $task['task_order'],
                    'text' => $task['task_text'],
                ],
                $tasksStatement->fetchAll()
            );

            $enrollment = null;
            foreach ($enrollments as $item) {
                if ($item['challengeId'] === $challengeId) {
                    $enrollment = $item;
                    break;
                }
            }

            $prerequisiteUnlocked = true;
            if ($challenge['prerequisite_challenge_id'] !== null) {
                $prerequisiteStatement = $pdo->prepare(
                    "SELECT 1
                     WHERE EXISTS (
                         SELECT 1 FROM enrollments
                         WHERE user_id = :enrollment_user_id
                           AND challenge_id = :prerequisite_id
                           AND status = 'completed'
                     )
                     OR EXISTS (
                         SELECT 1 FROM submissions
                         WHERE user_id = :submission_user_id
                           AND challenge_id = :submission_prerequisite_id
                           AND status = 'approved'
                     )"
                );
                $prerequisiteStatement->execute([
                    'enrollment_user_id' => $authenticatedUser['id'],
                    'submission_user_id' => $authenticatedUser['id'],
                    'prerequisite_id' => $challenge['prerequisite_challenge_id'],
                    'submission_prerequisite_id' => $challenge['prerequisite_challenge_id'],
                ]);
                $prerequisiteUnlocked = (bool) $prerequisiteStatement->fetchColumn();
            }

            $response['challenge'] = [
                'id' => $challenge['id'],
                'prerequisiteChallengeId' => $challenge['prerequisite_challenge_id'],
                'prerequisiteUnlocked' => $prerequisiteUnlocked,
                'tasks' => $tasks,
                'enrollment' => $enrollment,
            ];
        }

        apiRespond(200, $response);
    } catch (Throwable $e) {
        error_log('LevelUp enrollment read failed.');
        apiRespond(500, ['ok' => false, 'message' => 'Could not load your progress.']);
    }
}

try {
    $input = json_decode(
        (string) file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $e) {
    apiRespond(400, ['ok' => false, 'message' => 'Enrollment request is invalid.']);
}

if (
    !is_array($input) ||
    array_is_list($input) ||
    array_diff(array_keys($input), ['challenge_id']) ||
    !is_string($input['challenge_id'] ?? null) ||
    !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $input['challenge_id'])
) {
    apiRespond(400, ['ok' => false, 'message' => 'Challenge ID is invalid.']);
}

$challengeId = $input['challenge_id'];

try {
    $pdo->beginTransaction();

    $challengeStatement = $pdo->prepare(
        "SELECT id, prerequisite_challenge_id
         FROM challenges
         WHERE id = :challenge_id AND status = 'active'
         FOR UPDATE"
    );
    $challengeStatement->execute(['challenge_id' => $challengeId]);
    $challenge = $challengeStatement->fetch();

    if (!$challenge) {
        $pdo->rollBack();
        apiRespond(404, ['ok' => false, 'message' => 'Challenge is unavailable.']);
    }

    $existingStatement = $pdo->prepare(
        'SELECT id, status, progress, joined_at, last_activity
         FROM enrollments
         WHERE user_id = :user_id AND challenge_id = :challenge_id
         LIMIT 1'
    );
    $existingStatement->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $challengeId,
    ]);
    $existing = $existingStatement->fetch();

    if ($existing) {
        $pdo->commit();
        apiRespond(200, [
            'ok' => true,
            'created' => false,
            'enrollment' => [
                'id' => (int) $existing['id'],
                'challengeId' => $challengeId,
                'status' => $existing['status'],
                'progress' => (int) $existing['progress'],
                'completedTaskIds' => [],
                'joinedAt' => $existing['joined_at'],
                'lastActivity' => $existing['last_activity'],
            ],
        ]);
    }

    if ($challenge['prerequisite_challenge_id'] !== null) {
        $prerequisiteStatement = $pdo->prepare(
            "SELECT 1
             WHERE EXISTS (
                 SELECT 1 FROM enrollments
                 WHERE user_id = :enrollment_user_id
                   AND challenge_id = :prerequisite_id
                   AND status = 'completed'
             )
             OR EXISTS (
                 SELECT 1 FROM submissions
                 WHERE user_id = :submission_user_id
                   AND challenge_id = :submission_prerequisite_id
                   AND status = 'approved'
             )"
        );
        $prerequisiteStatement->execute([
            'enrollment_user_id' => $authenticatedUser['id'],
            'submission_user_id' => $authenticatedUser['id'],
            'prerequisite_id' => $challenge['prerequisite_challenge_id'],
            'submission_prerequisite_id' => $challenge['prerequisite_challenge_id'],
        ]);

        if (!$prerequisiteStatement->fetchColumn()) {
            $pdo->rollBack();
            apiRespond(403, [
                'ok' => false,
                'message' => 'Complete the prerequisite before joining this challenge.',
            ]);
        }
    }

    $insert = $pdo->prepare(
        "INSERT INTO enrollments (user_id, challenge_id, status, progress)
         VALUES (:user_id, :challenge_id, 'in-progress', 0)"
    );
    $insert->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $challengeId,
    ]);
    $enrollmentId = (int) $pdo->lastInsertId();
    $pdo->commit();

    apiRespond(201, [
        'ok' => true,
        'created' => true,
        'enrollment' => [
            'id' => $enrollmentId,
            'challengeId' => $challengeId,
            'status' => 'in-progress',
            'progress' => 0,
            'completedTaskIds' => [],
        ],
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ((string) $e->getCode() === '23000') {
        $existingStatement = $pdo->prepare(
            'SELECT id, status, progress, joined_at, last_activity
             FROM enrollments
             WHERE user_id = :user_id AND challenge_id = :challenge_id
             LIMIT 1'
        );
        $existingStatement->execute([
            'user_id' => $authenticatedUser['id'],
            'challenge_id' => $challengeId,
        ]);
        $existing = $existingStatement->fetch();

        if ($existing) {
            apiRespond(200, [
                'ok' => true,
                'created' => false,
                'enrollment' => [
                    'id' => (int) $existing['id'],
                    'challengeId' => $challengeId,
                    'status' => $existing['status'],
                    'progress' => (int) $existing['progress'],
                    'completedTaskIds' => [],
                    'joinedAt' => $existing['joined_at'],
                    'lastActivity' => $existing['last_activity'],
                ],
            ]);
        }
    }

    error_log('LevelUp enrollment creation failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not join this challenge.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('LevelUp enrollment creation failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not join this challenge.']);
}
