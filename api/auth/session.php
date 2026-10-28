<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if (!isset($_SESSION['user']['id'])) {
    respond(200, ['ok' => true, 'authenticated' => false, 'user' => null]);
}

require_once __DIR__ . '/../config/db.php';

try {
    $statement = $pdo->prepare(
        'SELECT id, name, email, role
         FROM users
         WHERE id = :id AND is_active = 1
         LIMIT 1'
    );
    $statement->execute(['id' => $_SESSION['user']['id']]);
    $account = $statement->fetch();

    if (!$account || !in_array($account['role'], ['user', 'admin'], true)) {
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        respond(200, ['ok' => true, 'authenticated' => false, 'user' => null]);
    }

    $_SESSION['user'] = [
        'id' => (int) $account['id'],
        'name' => $account['name'],
        'email' => $account['email'],
        'role' => $account['role'],
    ];

    respond(200, [
        'ok' => true,
        'authenticated' => true,
        'user' => $_SESSION['user'],
    ]);
} catch (Throwable $e) {
    error_log('LevelUp session check failed: ' . $e->getMessage());
    respond(500, ['ok' => false, 'message' => 'Could not verify the current session.']);
}
