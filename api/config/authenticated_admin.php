<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

function adminApiRespond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user']['id'])) {
    adminApiRespond(401, ['ok' => false, 'message' => 'Please sign in as an admin.']);
}

require_once __DIR__ . '/db.php';

try {
    $statement = $pdo->prepare(
        "SELECT id, name, email, role
         FROM users
         WHERE id = :user_id AND is_active = 1 AND role = 'admin'
         LIMIT 1"
    );
    $statement->execute(['user_id' => $_SESSION['user']['id']]);
    $authenticatedAdmin = $statement->fetch();
} catch (Throwable $e) {
    error_log('LevelUp admin authentication failed.');
    adminApiRespond(500, ['ok' => false, 'message' => 'Could not verify admin access.']);
}

if (!$authenticatedAdmin) {
    adminApiRespond(403, ['ok' => false, 'message' => 'Admin access is required.']);
}

$authenticatedAdmin['id'] = (int) $authenticatedAdmin['id'];
$_SESSION['user'] = $authenticatedAdmin;
