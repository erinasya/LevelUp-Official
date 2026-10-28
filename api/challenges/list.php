<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';

try {
    $sql = "SELECT
                c.id, c.title, c.category, c.category_key, c.difficulty,
                c.duration_label, c.duration_days, c.estimated_minutes,
                c.description, c.objective, c.criteria, c.proof_type,
                c.verification_method, c.xp_reward, c.path_id, c.stage_number,
                c.prerequisite_challenge_id, c.status, c.icon, c.art_path,
                c.is_featured, gp.title AS path_title
            FROM challenges c
            LEFT JOIN growth_paths gp ON gp.id = c.path_id
            WHERE c.status = 'active'
            ORDER BY c.path_id, c.stage_number, c.title";

    $challenges = $pdo->query($sql)->fetchAll();

    $taskRows = $pdo->query(
        'SELECT id, challenge_id, task_order, task_text FROM challenge_tasks ORDER BY challenge_id, task_order'
    )->fetchAll();

    $tasksByChallenge = [];
    foreach ($taskRows as $task) {
        $key = $task['challenge_id'];
        $tasksByChallenge[$key] ??= [];
        $tasksByChallenge[$key][] = [
            'id' => (int) $task['id'],
            'order' => (int) $task['task_order'],
            'text' => $task['task_text'],
        ];
    }

    foreach ($challenges as &$challenge) {
        $challenge['duration_days'] = $challenge['duration_days'] === null ? null : (int) $challenge['duration_days'];
        $challenge['estimated_minutes'] = $challenge['estimated_minutes'] === null ? null : (int) $challenge['estimated_minutes'];
        $challenge['xp_reward'] = (int) $challenge['xp_reward'];
        $challenge['stage_number'] = $challenge['stage_number'] === null ? null : (int) $challenge['stage_number'];
        $challenge['is_featured'] = (bool) $challenge['is_featured'];
        $challenge['tasks'] = $tasksByChallenge[$challenge['id']] ?? [];
    }
    unset($challenge);

    echo json_encode([
        'ok' => true,
        'count' => count($challenges),
        'data' => $challenges,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    error_log('LevelUp challenge API failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Could not load challenges from the database.'
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
