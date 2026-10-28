<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/db.php';

try {
    $dbCheck = $pdo->query('SELECT DATABASE() AS database_name')->fetch();
    $counts = $pdo->query(
        'SELECT
            (SELECT COUNT(*) FROM growth_paths) AS growth_paths,
            (SELECT COUNT(*) FROM challenges) AS challenges,
            (SELECT COUNT(*) FROM challenge_tasks) AS challenge_tasks,
            (SELECT COUNT(*) FROM achievements) AS achievements'
    )->fetch();

    echo json_encode([
        'ok' => true,
        'message' => 'LevelUp PHP is connected to MySQL.',
        'database' => $dbCheck['database_name'] ?? null,
        'catalog' => $counts,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    error_log('LevelUp health check failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Database check failed. Verify that levelup_schema.sql was imported.'
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
