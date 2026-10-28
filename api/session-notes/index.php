<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_user.php';

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'PUT'], true)) {
    header('Allow: GET, PUT');
    apiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if ($method === 'GET') {
    $challengeId = $_GET['challenge_id'] ?? null;
    $input = null;
} else {
    try {
        $rawInput = (string) file_get_contents('php://input');
        if (strlen($rawInput) > 62000) {
            apiRespond(413, ['ok' => false, 'message' => 'Quick note is too large.']);
        }
        $input = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        apiRespond(400, ['ok' => false, 'message' => 'Quick note data is invalid.']);
    }

    $challengeId = is_array($input) ? ($input['challenge_id'] ?? null) : null;
}

if (
    !is_string($challengeId) ||
    !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $challengeId)
) {
    apiRespond(400, ['ok' => false, 'message' => 'Challenge ID is invalid.']);
}

if ($method === 'GET') {
    try {
        $enrollment = $pdo->prepare(
            "SELECT id
             FROM enrollments
             WHERE user_id = :user_id AND challenge_id = :challenge_id
               AND status = 'in-progress'
             LIMIT 1"
        );
        $enrollment->execute([
            'user_id' => $authenticatedUser['id'],
            'challenge_id' => $challengeId,
        ]);
        if (!$enrollment->fetchColumn()) {
            apiRespond(404, [
                'ok' => false,
                'message' => 'An active enrollment for this challenge was not found.',
            ]);
        }

        $statement = $pdo->prepare(
            'SELECT note_text, updated_at
             FROM session_notes
             WHERE user_id = :user_id AND challenge_id = :challenge_id
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $authenticatedUser['id'],
            'challenge_id' => $challengeId,
        ]);
        $note = $statement->fetch();

        apiRespond(200, [
            'ok' => true,
            'challengeId' => $challengeId,
            'note' => $note ? ($note['note_text'] ?? '') : '',
            'updatedAt' => $note['updated_at'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('LevelUp session note read failed.');
        apiRespond(500, ['ok' => false, 'message' => 'Could not load your quick note.']);
    }
}

if (
    !is_array($input) ||
    array_is_list($input) ||
    array_diff(array_keys($input), ['challenge_id', 'note']) ||
    !is_string($input['challenge_id'] ?? null) ||
    !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $input['challenge_id']) ||
    $input['challenge_id'] !== $challengeId ||
    !is_string($input['note'] ?? null) ||
    strlen($input['note']) > 60000
) {
    apiRespond(400, ['ok' => false, 'message' => 'Quick note data is invalid.']);
}

try {
    $pdo->beginTransaction();

    $enrollment = $pdo->prepare(
        "SELECT id
         FROM enrollments
         WHERE user_id = :user_id AND challenge_id = :challenge_id
           AND status = 'in-progress'
         FOR UPDATE"
    );
    $enrollment->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $challengeId,
    ]);
    if (!$enrollment->fetchColumn()) {
        $pdo->rollBack();
        apiRespond(404, [
            'ok' => false,
            'message' => 'An active enrollment for this challenge was not found.',
        ]);
    }

    $statement = $pdo->prepare(
        'INSERT INTO session_notes (user_id, challenge_id, note_text)
         VALUES (:user_id, :challenge_id, :note_text)
         ON DUPLICATE KEY UPDATE note_text = VALUES(note_text)'
    );
    $statement->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $challengeId,
        'note_text' => $input['note'],
    ]);

    $pdo->commit();
    apiRespond(200, [
        'ok' => true,
        'challengeId' => $challengeId,
        'note' => $input['note'],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('LevelUp session note save failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not save your quick note.']);
}
