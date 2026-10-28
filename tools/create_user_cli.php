<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/../api/config/db.php';

$name = trim((string) readline('Full name: '));
$email = strtolower(trim((string) readline('Email: ')));
$password = (string) readline('Password (minimum 8 characters): ');
$role = strtolower(trim((string) readline('Role (user/admin): ')));

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid name or email. No account was created.\n");
    exit(1);
}
if (strlen($password) < 8) {
    fwrite(STDERR, "Password must have at least 8 characters. No account was created.\n");
    exit(1);
}
if (!in_array($role, ['user', 'admin'], true)) {
    fwrite(STDERR, "Role must be user or admin. No account was created.\n");
    exit(1);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
    $userId = (int) $pdo->lastInsertId();

    $profile = $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)');
    $profile->execute([$userId]);

    $pdo->commit();
    echo "Account created. User ID: {$userId}; role: {$role}\n";
    echo "This creates a database account only; the current LevelUp login UI must be connected to the PHP login API before it can use this account.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string) $e->getCode() === '23000') {
        fwrite(STDERR, "That email may already exist. No account was created.\n");
    } else {
        error_log('Could not create LevelUp user: ' . $e->getMessage());
        fwrite(STDERR, "Account creation failed. Check PHP/MySQL configuration and error logs.\n");
    }
    exit(1);
} finally {
    $password = '';
}
