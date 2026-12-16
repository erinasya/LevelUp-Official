<?php
require_once __DIR__ . '/../config/Database.php';

class ProgressModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        if (!$this->db) {
            throw new RuntimeException('Koneksi database tidak tersedia.');
        }
    }

    /** Ringkasan XP, level, dan achievement milik satu user (hanya membaca). */
    public function getSummary(int $userId): array {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(points), 0) FROM xp_transactions WHERE user_id = :uid'
        );
        $stmt->execute([':uid' => $userId]);
        $totalXp = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT achievement_id, challenge_id, earned_at
             FROM user_achievements
             WHERE user_id = :uid
             ORDER BY earned_at ASC, id ASC'
        );
        $stmt->execute([':uid' => $userId]);

        $achievements = array_map(function ($r) {
            return [
                'achievementId' => $r['achievement_id'],
                'challengeId'   => $r['challenge_id'],
                'earnedAt'      => $r['earned_at'],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'totalXp'      => $totalXp,
            'level'        => intdiv(max(0, $totalXp), 250) + 1,
            'achievements' => $achievements,
        ];
    }
}
