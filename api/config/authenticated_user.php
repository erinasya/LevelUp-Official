<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

function apiRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user']['id'])) {
    apiRespond(401, ['ok' => false, 'message' => 'Please sign in to continue.']);
}

require_once __DIR__ . '/db.php';

try {
    $statement = $pdo->prepare(
        "SELECT id, name, email, role
         FROM users
         WHERE id = :user_id AND is_active = 1 AND role = 'user'
         LIMIT 1"
    );
    $statement->execute(['user_id' => $_SESSION['user']['id']]);
    $authenticatedUser = $statement->fetch();
} catch (Throwable $e) {
    error_log('LevelUp enrollment authentication failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not verify your account.']);
}

if (!$authenticatedUser) {
    apiRespond(401, ['ok' => false, 'message' => 'Please sign in to continue.']);
}

$authenticatedUser['id'] = (int) $authenticatedUser['id'];
$_SESSION['user'] = $authenticatedUser;
