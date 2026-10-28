<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_admin.php';

function submissionSelectSql(): string
{
    return 'SELECT s.id, s.user_id, u.name AS user_name, u.email AS user_email,
                   s.challenge_id, c.title AS challenge_title,
                   c.category AS challenge_category,
                   c.category_key AS challenge_category_key,
                   c.criteria AS challenge_criteria,
                   c.proof_type, c.verification_method,
                   c.xp_reward, s.attempt_number, s.original_filename,
                   s.stored_path, s.reflection, s.extra_text, s.status,
                   s.risk, s.submitted_at, s.reviewed_at, s.reviewer_id,
                   s.review_reason
            FROM submissions s
            INNER JOIN users u ON u.id = s.user_id
            INNER JOIN challenges c ON c.id = s.challenge_id';
}

function formatAdminSubmission(array $submission): array
{
    return [
        'id' => (string) $submission['id'],
        'userId' => (int) $submission['user_id'],
        'userName' => $submission['user_name'],
        'userEmail' => $submission['user_email'],
        'challengeId' => $submission['challenge_id'],
        'challengeTitle' => $submission['challenge_title'],
        'challengeCategory' => $submission['challenge_category'],
        'challengeCategoryKey' => $submission['challenge_category_key'],
        'criteria' => $submission['challenge_criteria'],
        'proofType' => $submission['proof_type'],
        'verificationMethod' => $submission['verification_method'],
        'xpReward' => (int) $submission['xp_reward'],
        'attemptNumber' => (int) $submission['attempt_number'],
        'filename' => $submission['original_filename'],
        'fileUploaded' => $submission['stored_path'] !== null,
        'reflection' => $submission['reflection'],
        'extra' => $submission['extra_text'],
        'status' => $submission['status'],
        'risk' => $submission['risk'],
        'submittedAt' => $submission['submitted_at'],
        'reviewedAt' => $submission['reviewed_at'],
        'reviewerId' => $submission['reviewer_id'] === null
            ? null
            : (int) $submission['reviewer_id'],
        'reviewReason' => $submission['review_reason'],
    ];
}

function loadReviewHistory(PDO $pdo, ?string $submissionId = null, ?int $limit = null): array
{
    $sql = 'SELECT rh.id, rh.submission_id, rh.reviewer_id,
                   reviewer.name AS reviewer_name, rh.decision, rh.reason,
                   rh.created_at, s.user_id, submitter.name AS user_name,
                   s.challenge_id, c.title AS challenge_title
            FROM review_history rh
            INNER JOIN submissions s ON s.id = rh.submission_id
            INNER JOIN challenges c ON c.id = s.challenge_id
            INNER JOIN users submitter ON submitter.id = s.user_id
            LEFT JOIN users reviewer ON reviewer.id = rh.reviewer_id';
    $parameters = [];

    if ($submissionId !== null) {
        $sql .= ' WHERE rh.submission_id = :submission_id';
        $parameters['submission_id'] = $submissionId;
    }

    $sql .= ' ORDER BY rh.created_at DESC, rh.id DESC';
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, min($limit, 100));
    }

    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);

    return array_map(
        static fn (array $row): array => [
            'id' => (string) $row['id'],
            'submissionId' => (string) $row['submission_id'],
            'userId' => (int) $row['user_id'],
            'userName' => $row['user_name'],
            'challengeId' => $row['challenge_id'],
            'challengeTitle' => $row['challenge_title'],
            'reviewerId' => $row['reviewer_id'] === null ? null : (int) $row['reviewer_id'],
            'reviewerName' => $row['reviewer_name'] ?? 'Admin',
            'decision' => $row['decision'],
            'reason' => $row['reason'] ?? '',
            'at' => $row['created_at'],
        ],
        $statement->fetchAll()
    );
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $view = $_GET['view'] ?? 'queue';

    if (!is_string($view) || !in_array($view, ['queue', 'detail', 'history', 'dashboard'], true)) {
        adminApiRespond(400, ['ok' => false, 'message' => 'Review view is invalid.']);
    }

    try {
        if ($view === 'detail') {
            $id = $_GET['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,19}$/', $id)) {
                adminApiRespond(400, ['ok' => false, 'message' => 'Submission ID is invalid.']);
            }

            $statement = $pdo->prepare(submissionSelectSql() . ' WHERE s.id = :id LIMIT 1');
            $statement->execute(['id' => $id]);
            $submission = $statement->fetch();
            if (!$submission) {
                adminApiRespond(404, ['ok' => false, 'message' => 'Submission not found.']);
            }

            $tasks = $pdo->prepare(
                'SELECT task_text
                 FROM challenge_tasks
                 WHERE challenge_id = :challenge_id
                 ORDER BY task_order'
            );
            $tasks->execute(['challenge_id' => $submission['challenge_id']]);

            adminApiRespond(200, [
                'ok' => true,
                'submission' => formatAdminSubmission($submission),
                'tasks' => $tasks->fetchAll(PDO::FETCH_COLUMN),
                'history' => loadReviewHistory($pdo, $id),
            ]);
        }

        if ($view === 'history') {
            adminApiRespond(200, [
                'ok' => true,
                'history' => loadReviewHistory($pdo),
            ]);
        }

        if ($view === 'dashboard') {
            $counts = $pdo->query(
                "SELECT
                    SUM(status = 'pending') AS pending,
                    SUM(status = 'needs-review') AS needs_review
                 FROM submissions"
            )->fetch();
            $contentCounts = $pdo->query(
                "SELECT
                    (SELECT COUNT(*) FROM challenges WHERE status = 'active') AS active_challenges,
                    (SELECT COUNT(*) FROM challenges WHERE status = 'draft') AS draft_challenges,
                    (SELECT COUNT(*) FROM challenges WHERE status = 'archived') AS archived_challenges,
                    (SELECT COUNT(*) FROM growth_paths WHERE status = 'active') AS paths"
            )->fetch();

            $queue = $pdo->query(
                submissionSelectSql() .
                " WHERE s.status IN ('pending', 'needs-review')
                  ORDER BY CASE s.status WHEN 'needs-review' THEN 0 ELSE 1 END,
                           s.submitted_at ASC
                  LIMIT 5"
            )->fetchAll();

            adminApiRespond(200, [
                'ok' => true,
                'counts' => [
                    'pending' => (int) ($counts['pending'] ?? 0),
                    'needsReview' => (int) ($counts['needs_review'] ?? 0),
                ],
                'content' => [
                    'activeChallenges' => (int) $contentCounts['active_challenges'],
                    'draftChallenges' => (int) $contentCounts['draft_challenges'],
                    'archivedChallenges' => (int) $contentCounts['archived_challenges'],
                    'paths' => (int) $contentCounts['paths'],
                ],
                'queue' => array_map('formatAdminSubmission', $queue),
                'history' => loadReviewHistory($pdo, null, 4),
            ]);
        }

        $statement = $pdo->query(
            submissionSelectSql() . ' ORDER BY s.submitted_at DESC, s.id DESC'
        );
        $submissions = array_map('formatAdminSubmission', $statement->fetchAll());
        $counts = array_fill_keys(['pending', 'needs-review', 'approved', 'rejected'], 0);
        foreach ($submissions as $submission) {
            $counts[$submission['status']]++;
        }

        adminApiRespond(200, [
            'ok' => true,
            'counts' => $counts,
            'submissions' => $submissions,
        ]);
    } catch (Throwable $e) {
        error_log('LevelUp admin review read failed.');
        adminApiRespond(500, ['ok' => false, 'message' => 'Could not load review data.']);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    adminApiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

try {
    $rawInput = (string) file_get_contents('php://input');
    if (strlen($rawInput) > 8192) {
        adminApiRespond(413, ['ok' => false, 'message' => 'Review request is too large.']);
    }
    $input = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    adminApiRespond(400, ['ok' => false, 'message' => 'Review decision is invalid.']);
}

if (
    !is_array($input) ||
    array_is_list($input) ||
    array_diff(array_keys($input), ['submission_id', 'decision', 'reason']) ||
    !(
        (is_int($input['submission_id'] ?? null) && $input['submission_id'] > 0) ||
        (
            is_string($input['submission_id'] ?? null) &&
            preg_match('/^[1-9][0-9]{0,19}$/', $input['submission_id'])
        )
    ) ||
    !in_array($input['decision'] ?? null, ['approved', 'rejected'], true) ||
    !is_string($input['reason'] ?? '') ||
    strlen(trim($input['reason'] ?? '')) > 3000
) {
    adminApiRespond(400, ['ok' => false, 'message' => 'Review decision is invalid.']);
}

$submissionId = (string) $input['submission_id'];
$decision = $input['decision'];
$reason = trim($input['reason'] ?? '');

if ($decision === 'rejected' && $reason === '') {
    adminApiRespond(400, ['ok' => false, 'message' => 'A reason is required when rejecting.']);
}
if ($decision === 'approved' && $reason === '') {
    $reason = 'Submission meets the challenge criteria.';
}

try {
    $pdo->beginTransaction();

    $targetStatement = $pdo->prepare(
        'SELECT user_id, challenge_id
         FROM submissions
         WHERE id = :submission_id'
    );
    $targetStatement->execute(['submission_id' => $submissionId]);
    $target = $targetStatement->fetch();

    if (!$target) {
        $pdo->rollBack();
        adminApiRespond(404, ['ok' => false, 'message' => 'Submission not found.']);
    }

    $enrollmentLock = $pdo->prepare(
        'SELECT id
         FROM enrollments
         WHERE user_id = :user_id AND challenge_id = :challenge_id
         FOR UPDATE'
    );
    $enrollmentLock->execute([
        'user_id' => $target['user_id'],
        'challenge_id' => $target['challenge_id'],
    ]);
    $enrollmentLock->fetchColumn();

    $submissionStatement = $pdo->prepare(
        'SELECT s.id, s.user_id, s.challenge_id, s.status,
                c.xp_reward, c.category_key
         FROM submissions s
         INNER JOIN challenges c ON c.id = s.challenge_id
         WHERE s.id = :submission_id
         FOR UPDATE'
    );
    $submissionStatement->execute(['submission_id' => $submissionId]);
    $submission = $submissionStatement->fetch();

    if (!$submission) {
        $pdo->rollBack();
        adminApiRespond(404, ['ok' => false, 'message' => 'Submission not found.']);
    }
    if (!in_array($submission['status'], ['pending', 'needs-review'], true)) {
        $pdo->rollBack();
        adminApiRespond(409, [
            'ok' => false,
            'message' => 'A final decision has already been recorded for this submission.',
        ]);
    }

    $update = $pdo->prepare(
        'UPDATE submissions
         SET status = :status, reviewer_id = :reviewer_id,
             review_reason = :review_reason, reviewed_at = CURRENT_TIMESTAMP
         WHERE id = :submission_id'
    );
    $update->execute([
        'status' => $decision,
        'reviewer_id' => $authenticatedAdmin['id'],
        'review_reason' => $reason,
        'submission_id' => $submissionId,
    ]);

    $historyInsert = $pdo->prepare(
        'INSERT INTO review_history (submission_id, reviewer_id, decision, reason)
         VALUES (:submission_id, :reviewer_id, :decision, :reason)'
    );
    $historyInsert->execute([
        'submission_id' => $submissionId,
        'reviewer_id' => $authenticatedAdmin['id'],
        'decision' => $decision,
        'reason' => $reason,
    ]);

    $xpAwarded = 0;
    $achievementIds = [];
    if ($decision === 'approved') {
        $xpAwarded = (int) $submission['xp_reward'];
        $xpInsert = $pdo->prepare(
            "INSERT IGNORE INTO xp_transactions (
                user_id, points, source_type, source_id, description
             ) VALUES (
                :user_id, :points, 'challenge', :source_id, :description
             )"
        );
        $xpInsert->execute([
            'user_id' => $submission['user_id'],
            'points' => $xpAwarded,
            'source_id' => 'submission:' . $submissionId,
            'description' => 'Approved challenge submission',
        ]);
        if ($xpInsert->rowCount() === 0) {
            $xpAwarded = 0;
        }

        $enrollmentUpdate = $pdo->prepare(
            "UPDATE enrollments
             SET status = 'completed', progress = 100
             WHERE user_id = :user_id AND challenge_id = :challenge_id"
        );
        $enrollmentUpdate->execute([
            'user_id' => $submission['user_id'],
            'challenge_id' => $submission['challenge_id'],
        ]);

        $achievementId = $submission['challenge_id'] === 'reading-01'
            ? 'book-explorer'
            : ($submission['category_key'] === 'creative'
                ? 'creative-mind'
                : 'first-step');
        $achievementInsert = $pdo->prepare(
            "INSERT IGNORE INTO user_achievements (user_id, achievement_id, challenge_id)
             SELECT :user_id, id, :challenge_id
             FROM achievements
             WHERE id = :achievement_id AND status = 'active'"
        );
        $achievementInsert->execute([
            'user_id' => $submission['user_id'],
            'challenge_id' => $submission['challenge_id'],
            'achievement_id' => $achievementId,
        ]);
        if ($achievementInsert->rowCount() > 0) {
            $achievementIds[] = $achievementId;
        }
    }

    $pdo->commit();
    adminApiRespond(200, [
        'ok' => true,
        'decision' => $decision,
        'xpAwarded' => $xpAwarded,
        'achievementsAwarded' => $achievementIds,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('LevelUp admin review decision failed.');
    adminApiRespond(500, ['ok' => false, 'message' => 'Could not save this review decision.']);
}
