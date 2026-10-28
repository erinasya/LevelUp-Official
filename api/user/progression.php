<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/authenticated_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    apiRespond(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

try {
    $xpStatement = $pdo->prepare(
        'SELECT COALESCE(SUM(points), 0)
         FROM xp_transactions
         WHERE user_id = :user_id'
    );
    $xpStatement->execute(['user_id' => $authenticatedUser['id']]);
    $achievementsStatement = $pdo->prepare(
        'SELECT ua.achievement_id, ua.challenge_id, ua.earned_at
         FROM user_achievements ua
         WHERE ua.user_id = :user_id
         ORDER BY ua.earned_at, ua.id'
    );
    $achievementsStatement->execute(['user_id' => $authenticatedUser['id']]);

    $earned = array_map(
        static fn (array $achievement): array => [
            'achievementId' => $achievement['achievement_id'],
            'challengeId' => $achievement['challenge_id'],
            'earnedAt' => $achievement['earned_at'],
        ],
        $achievementsStatement->fetchAll()
    );

    apiRespond(200, [
        'ok' => true,
        'totalXp' => (int) $xpStatement->fetchColumn(),
        'earnedAchievements' => $earned,
    ]);
} catch (Throwable $e) {
    error_log('LevelUp progression summary failed.');
    apiRespond(500, ['ok' => false, 'message' => 'Could not load your rewards.']);
}
