<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function fetchProfile(PDO $pdo, array $user): array
{
    $statement = $pdo->prepare(
        'SELECT u.name, u.email, p.bio, p.goal, p.skill_level,
                p.available_time, p.public_achievements,
                p.reminders_enabled, p.onboarding_completed
         FROM users u
         LEFT JOIN profiles p ON p.user_id = u.id
         WHERE u.id = :user_id'
    );
    $statement->execute(['user_id' => $user['id']]);
    $profile = $statement->fetch();

    if (!$profile) {
        throw new RuntimeException('Authenticated account disappeared.');
    }

    $interestStatement = $pdo->prepare(
        'SELECT interest_key
         FROM user_interests
         WHERE user_id = :user_id
         ORDER BY interest_key'
    );
    $interestStatement->execute(['user_id' => $user['id']]);

    return [
        'name' => $profile['name'],
        'email' => $profile['email'],
        'bio' => $profile['bio'] ?? '',
        'goal' => $profile['goal'] ?? '',
        'skillLevel' => $profile['skill_level'] ?? '',
        'availableTime' => $profile['available_time'] ?? '',
        'interests' => $interestStatement->fetchAll(PDO::FETCH_COLUMN),
        'publicAchievements' => (bool) ($profile['public_achievements'] ?? false),
        'remindersEnabled' => (bool) ($profile['reminders_enabled'] ?? true),
        'onboardingCompleted' => (bool) ($profile['onboarding_completed'] ?? false),
    ];
}

function validateString(array $input, string $key, int $maxLength, bool $required = false): ?string
{
    if (!array_key_exists($key, $input)) {
        return null;
    }

    if (!is_string($input[$key])) {
        respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
    }

    $value = trim($input[$key]);

    if (($required && $value === '') || strlen($value) > $maxLength) {
        respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
    }

    return $value;
}

function clearSession(): void
{
    $_SESSION = [];
    session_destroy();

    if (ini_get('session.use_cookies')) {
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'PUT'], true)) {
    header('Allow: GET, PUT');
    respond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if (!isset($_SESSION['user']['id'])) {
    respond(401, ['ok' => false, 'message' => 'Please sign in to access your profile.']);
}

require_once __DIR__ . '/../config/db.php';

try {
    $userStatement = $pdo->prepare(
        "SELECT id, name, email, role
         FROM users
         WHERE id = :user_id AND is_active = 1 AND role = 'user'
         LIMIT 1"
    );
    $userStatement->execute(['user_id' => $_SESSION['user']['id']]);
    $user = $userStatement->fetch();

    if (!$user) {
        clearSession();
        respond(401, ['ok' => false, 'message' => 'Please sign in to access your profile.']);
    }

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];

    if ($method === 'GET') {
        respond(200, ['ok' => true, 'profile' => fetchProfile($pdo, $user)]);
    }

    try {
        $input = json_decode(
            (string) file_get_contents('php://input'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $e) {
        respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
    }

    $allowedKeys = [
        'name', 'bio', 'goal', 'skillLevel', 'availableTime', 'interests',
        'publicAchievements', 'remindersEnabled', 'onboardingCompleted',
    ];

    if (
        !is_array($input) ||
        array_is_list($input) ||
        array_diff(array_keys($input), $allowedKeys)
    ) {
        respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
    }

    $updates = [];
    $profileColumns = [
        'bio' => ['bio', 5000],
        'goal' => ['goal', 255],
        'skillLevel' => ['skill_level', 40],
        'availableTime' => ['available_time', 100],
    ];

    if (array_key_exists('name', $input)) {
        $name = validateString($input, 'name', 120, true);
    }

    foreach ($profileColumns as $key => [$column, $maxLength]) {
        if (array_key_exists($key, $input)) {
            $updates[$column] = validateString($input, $key, $maxLength);
        }
    }

    if (
        isset($updates['skill_level']) &&
        !in_array($updates['skill_level'], ['Beginner', 'Intermediate', 'Advanced'], true)
    ) {
        respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
    }

    $booleanColumns = [
        'publicAchievements' => 'public_achievements',
        'remindersEnabled' => 'reminders_enabled',
        'onboardingCompleted' => 'onboarding_completed',
    ];

    foreach ($booleanColumns as $key => $column) {
        if (array_key_exists($key, $input)) {
            if (!is_bool($input[$key])) {
                respond(400, ['ok' => false, 'message' => 'Profile data is invalid.']);
            }

            $updates[$column] = (int) $input[$key];
        }
    }

    $interests = null;
    if (array_key_exists('interests', $input)) {
        $validInterests = ['learning', 'creative', 'healthy'];

        if (
            !is_array($input['interests']) ||
            count($input['interests']) > count($validInterests) ||
            array_filter(
                $input['interests'],
                fn ($interest) => !is_string($interest) ||
                    !in_array($interest, $validInterests, true)
            )
        ) {
            respond(400, ['ok' => false, 'message' => 'Profile interests are invalid.']);
        }

        $interests = array_values(array_unique($input['interests']));
    }

    $pdo->beginTransaction();

    if (isset($name)) {
        $nameStatement = $pdo->prepare('UPDATE users SET name = :name WHERE id = :user_id');
        $nameStatement->execute(['name' => $name, 'user_id' => $user['id']]);
    }

    if ($updates) {
        $pdo->prepare('INSERT IGNORE INTO profiles (user_id) VALUES (:user_id)')
            ->execute(['user_id' => $user['id']]);

        $assignments = [];
        $parameters = ['user_id' => $user['id']];
        foreach ($updates as $column => $value) {
            $assignments[] = "{$column} = :{$column}";
            $parameters[$column] = $value;
        }

        $updateStatement = $pdo->prepare(
            'UPDATE profiles SET ' . implode(', ', $assignments) . ' WHERE user_id = :user_id'
        );
        $updateStatement->execute($parameters);
    }

    if ($interests !== null) {
        $pdo->prepare('DELETE FROM user_interests WHERE user_id = :user_id')
            ->execute(['user_id' => $user['id']]);

        $interestInsert = $pdo->prepare(
            'INSERT INTO user_interests (user_id, interest_key)
             VALUES (:user_id, :interest_key)'
        );
        foreach ($interests as $interest) {
            $interestInsert->execute([
                'user_id' => $user['id'],
                'interest_key' => $interest,
            ]);
        }
    }

    $pdo->commit();

    if (isset($name)) {
        $user['name'] = $name;
        $_SESSION['user']['name'] = $name;
    }

    respond(200, ['ok' => true, 'profile' => fetchProfile($pdo, $user)]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('LevelUp profile API request failed.');
    respond(500, ['ok' => false, 'message' => 'Could not save your profile. Please try again.']);
}
