<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

try {
    $input = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    respond(400, ['ok' => false, 'message' => 'Enter a valid email and password.']);
}

$email = is_array($input) && is_string($input['email'] ?? null)
    ? trim($input['email'])
    : '';
$submittedPassword = is_array($input) && is_string($input['password'] ?? null)
    ? $input['password']
    : '';

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $submittedPassword === '' ||
    strlen($submittedPassword) > 4096
) {
    respond(400, ['ok' => false, 'message' => 'Enter a valid email and password.']);
}

require_once __DIR__ . '/../config/db.php';

try {
    $statement = $pdo->prepare(
        'SELECT id, name, email, password_hash, role, is_active
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $account = $statement->fetch();

    if (
        !$account ||
        !password_verify($submittedPassword, $account['password_hash']) ||
        !(bool) $account['is_active']
    ) {
        respond(401, ['ok' => false, 'message' => 'Email or password does not match.']);
    }

    if (!in_array($account['role'], ['user', 'admin'], true)) {
        throw new RuntimeException('Unexpected user role in account record.');
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $account['id'],
        'name' => $account['name'],
        'email' => $account['email'],
        'role' => $account['role'],
    ];

    respond(200, [
        'ok' => true,
        'user' => $_SESSION['user'],
    ]);
} catch (Throwable $e) {
    error_log('LevelUp login failed: ' . $e->getMessage());
    respond(500, ['ok' => false, 'message' => 'Sign in is temporarily unavailable. Please try again later.']);
}
