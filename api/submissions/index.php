<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_user.php';

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    apiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

function formatSubmission(array $submission): array
{
    return [
        'id' => (string) $submission['id'],
        'challengeId' => $submission['challenge_id'],
        'challengeTitle' => $submission['challenge_title'],
        'attemptNumber' => (int) $submission['attempt_number'],
        'filename' => $submission['original_filename'],
        'reflection' => $submission['reflection'],
        'extra' => $submission['extra_text'],
        'status' => $submission['status'],
        'submittedAt' => $submission['submitted_at'],
        'reviewReason' => $submission['review_reason'],
        'reviewedAt' => $submission['reviewed_at'],
        'fileUploaded' => $submission['stored_path'] !== null,
    ];
}

if ($method === 'GET') {
    $submissionId = $_GET['id'] ?? null;

    if (
        $submissionId !== null &&
        (
            !is_string($submissionId) ||
            !preg_match('/^[1-9][0-9]{0,19}$/', $submissionId)
        )
    ) {
        apiRespond(400, ['ok' => false, 'message' => 'Submission ID is invalid.']);
    }

    try {
        $sql = 'SELECT s.id, s.challenge_id, c.title AS challenge_title,
                       s.attempt_number, s.original_filename, s.stored_path,
                       s.reflection, s.extra_text, s.status, s.submitted_at,
                       s.review_reason, s.reviewed_at
                FROM submissions s
                INNER JOIN challenges c ON c.id = s.challenge_id
                WHERE s.user_id = :user_id';
        $parameters = ['user_id' => $authenticatedUser['id']];

        if ($submissionId !== null) {
            $sql .= ' AND s.id = :submission_id';
            $parameters['submission_id'] = $submissionId;
        }

        $sql .= ' ORDER BY s.submitted_at DESC, s.id DESC';
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        $submissions = array_map('formatSubmission', $statement->fetchAll());

        if ($submissionId !== null && !$submissions) {
            apiRespond(404, ['ok' => false, 'message' => 'Submission not found.']);
        }

        apiRespond(200, ['ok' => true, 'submissions' => $submissions]);
    } catch (Throwable $e) {
        error_log('LevelUp submission read failed.');
        apiRespond(500, ['ok' => false, 'message' => 'Could not load submissions.']);
    }
}

try {
    $rawInput = (string) file_get_contents('php://input');
    if (strlen($rawInput) > 16384) {
        apiRespond(413, ['ok' => false, 'message' => 'Submission request is too large.']);
    }

    $input = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    apiRespond(400, ['ok' => false, 'message' => 'Submission data is invalid.']);
}

if (
    !is_array($input) ||
    array_is_list($input) ||
    array_diff(
        array_keys($input),
        ['challenge_id', 'reflection', 'extra_text', 'original_filename']
    ) ||
    !is_string($input['challenge_id'] ?? null) ||
    !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $input['challenge_id']) ||
    !is_string($input['reflection'] ?? null) ||
    (
        array_key_exists('extra_text', $input) &&
        !is_string($input['extra_text'])
    ) ||
    (
        array_key_exists('original_filename', $input) &&
        $input['original_filename'] !== null &&
        !is_string($input['original_filename'])
    )
) {
    apiRespond(400, ['ok' => false, 'message' => 'Submission data is invalid.']);
}

$reflection = trim($input['reflection']);
$extraText = trim($input['extra_text'] ?? '');
$filename = $input['original_filename'] ?? null;

if (
    strlen($reflection) < 10 ||
    strlen($reflection) > 10000 ||
    strlen($extraText) > 2000 ||
    ($filename !== null && (
        trim($filename) === '' ||
        strlen($filename) > 255 ||
        preg_match('/[\x00-\x1F\x7F]/', $filename)
    ))
) {
    apiRespond(400, ['ok' => false, 'message' => 'Submission fields are invalid.']);
}

if ($filename !== null) {
    $filename = trim(str_replace('\\', '/', $filename));
    $filename = basename($filename);

    if ($filename === '' || strlen($filename) > 255) {
        apiRespond(400, ['ok' => false, 'message' => 'Selected filename is invalid.']);
    }
}

try {
    $pdo->beginTransaction();

    $enrollmentStatement = $pdo->prepare(
        "SELECT id, progress, status
         FROM enrollments
         WHERE user_id = :user_id AND challenge_id = :challenge_id
         FOR UPDATE"
    );
    $enrollmentStatement->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $input['challenge_id'],
    ]);
    $enrollment = $enrollmentStatement->fetch();

    if (
        !$enrollment ||
        $enrollment['status'] !== 'in-progress' ||
        (int) $enrollment['progress'] !== 100
    ) {
        $pdo->rollBack();
        apiRespond(409, [
            'ok' => false,
            'message' => 'Complete the challenge checklist before submitting proof.',
        ]);
    }

    $latestStatement = $pdo->prepare(
        'SELECT id, attempt_number, status
         FROM submissions
         WHERE user_id = :user_id AND challenge_id = :challenge_id
         ORDER BY attempt_number DESC
         LIMIT 1
         FOR UPDATE'
    );
    $latestStatement->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $input['challenge_id'],
    ]);
    $latest = $latestStatement->fetch();

    if ($latest && $latest['status'] !== 'rejected') {
        $pdo->rollBack();
        apiRespond(409, [
            'ok' => false,
            'message' => 'This challenge already has a submission awaiting or completing review.',
        ]);
    }

    $attemptNumber = $latest ? (int) $latest['attempt_number'] + 1 : 1;
    if ($attemptNumber > 65535) {
        $pdo->rollBack();
        apiRespond(409, [
            'ok' => false,
            'message' => 'No further submission attempts are available.',
        ]);
    }

    $insert = $pdo->prepare(
        "INSERT INTO submissions (
            user_id, challenge_id, attempt_number, original_filename,
            stored_filename, stored_path, reflection, extra_text, status, risk
         ) VALUES (
            :user_id, :challenge_id, :attempt_number, :original_filename,
            NULL, NULL, :reflection, :extra_text, 'pending', 'normal'
         )"
    );
    $insert->execute([
        'user_id' => $authenticatedUser['id'],
        'challenge_id' => $input['challenge_id'],
        'attempt_number' => $attemptNumber,
        'original_filename' => $filename,
        'reflection' => $reflection,
        'extra_text' => $extraText,
    ]);

    $submissionId = (string) $pdo->lastInsertId();
    $pdo->commit();

    apiRespond(201, [
        'ok' => true,
        'submission' => [
            'id' => $submissionId,
            'challengeId' => $input['challenge_id'],
            'attemptNumber' => $attemptNumber,
            'filename' => $filename,
            'reflection' => $reflection,
            'extra' => $extraText,
            'status' => 'pending',
        ],
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ((string) $e->getCode() === '23000') {
        apiRespond(409, [
            'ok' => false,
            'message' => 'A submission for this attempt already exists.',
        ]);
    }

    error_log('LevelUp submission creation failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not save your submission.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('LevelUp submission creation failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not save your submission.']);
}
