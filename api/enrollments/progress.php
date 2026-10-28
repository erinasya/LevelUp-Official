<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');
    apiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

try {
    $input = json_decode(
        (string) file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $e) {
    apiRespond(400, ['ok' => false, 'message' => 'Progress request is invalid.']);
}

if (
    !is_array($input) ||
    array_is_list($input) ||
    array_diff(array_keys($input), ['challenge_id', 'completed_task_ids']) ||
    !is_string($input['challenge_id'] ?? null) ||
    !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $input['challenge_id']) ||
    !is_array($input['completed_task_ids'] ?? null) ||
    !array_is_list($input['completed_task_ids']) ||
    count($input['completed_task_ids']) > 100
) {
    apiRespond(400, ['ok' => false, 'message' => 'Progress request is invalid.']);
}

$completedTaskIds = $input['completed_task_ids'];
foreach ($completedTaskIds as $taskId) {
    if (!is_int($taskId) || $taskId < 1) {
        apiRespond(400, ['ok' => false, 'message' => 'Task IDs are invalid.']);
    }
}

if (count(array_unique($completedTaskIds)) !== count($completedTaskIds)) {
    apiRespond(400, ['ok' => false, 'message' => 'Task IDs are invalid.']);
}

try {
    $pdo->beginTransaction();

    $enrollmentStatement = $pdo->prepare(
        "SELECT id, status
         FROM enrollments
         WHERE user_id = :user_id AND challenge_id = :challenge_id
         FOR UPDATE"
    );
    $enrollmentStatement->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $input['challenge_id'],
    ]);
    $enrollment = $enrollmentStatement->fetch();

    if (!$enrollment || $enrollment['status'] !== 'in-progress') {
        $pdo->rollBack();
        apiRespond(404, [
            'ok' => false,
            'message' => 'An active enrollment for this challenge was not found.',
        ]);
    }

    $tasksStatement = $pdo->prepare(
        'SELECT id
         FROM challenge_tasks
         WHERE challenge_id = :challenge_id'
    );
    $tasksStatement->execute(['challenge_id' => $input['challenge_id']]);
    $validTaskIds = array_map('intval', $tasksStatement->fetchAll(PDO::FETCH_COLUMN));
    $unknownTaskIds = array_diff($completedTaskIds, $validTaskIds);

    if ($unknownTaskIds) {
        $pdo->rollBack();
        apiRespond(400, ['ok' => false, 'message' => 'A task does not belong to this challenge.']);
    }

    $delete = $pdo->prepare(
        'DELETE FROM enrollment_task_completions WHERE enrollment_id = :enrollment_id'
    );
    $delete->execute(['enrollment_id' => $enrollment['id']]);

    $insert = $pdo->prepare(
        'INSERT INTO enrollment_task_completions (enrollment_id, task_id)
         VALUES (:enrollment_id, :task_id)'
    );
    foreach ($completedTaskIds as $taskId) {
        $insert->execute([
            'enrollment_id' => $enrollment['id'],
            'task_id' => $taskId,
        ]);
    }

    $progress = count($validTaskIds) === 0
        ? 0
        : (int) round(count($completedTaskIds) / count($validTaskIds) * 100);
    $update = $pdo->prepare(
        'UPDATE enrollments SET progress = :progress WHERE id = :enrollment_id'
    );
    $update->execute([
        'progress' => $progress,
        'enrollment_id' => $enrollment['id'],
    ]);

    $pdo->commit();

    apiRespond(200, [
        'ok' => true,
        'progress' => $progress,
        'completedTaskIds' => $completedTaskIds,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('LevelUp progress update failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not save your progress.']);
}
