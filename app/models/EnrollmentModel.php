<?php
require_once __DIR__ . '/../config/Database.php';

class EnrollmentModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
    }

    private function getTableColumns() {
        $stmt = $this->db->query("SHOW COLUMNS FROM enrollments");
        $columns = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $columns[$col['Field']] = $col;
        }
        return $columns;
    }

    public function getByUserId($userId) {
        $sql = "SELECT * FROM enrollments WHERE user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByUserAndChallenge($userId, $challengeId) {
        $sql = "SELECT * FROM enrollments WHERE user_id = :user_id AND challenge_id = :challenge_id LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':challenge_id' => $challengeId
        ]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($userId, $challengeId) {
        $existing = $this->findByUserAndChallenge($userId, $challengeId);
        if ($existing) {
            return [
                'already_exists' => true,
                'data' => $existing
            ];
        }

        $cols = $this->getTableColumns();
        $fields = ['user_id', 'challenge_id'];
        $placeholders = [':user_id', ':challenge_id'];
        $params = [
            ':user_id' => $userId,
            ':challenge_id' => $challengeId
        ];

        if (isset($cols['id']) && stripos($cols['id']['Extra'] ?? '', 'auto_increment') === false) {
            $fields[] = 'id';
            $placeholders[] = ':id';
            $params[':id'] = 'enr_' . bin2hex(random_bytes(6));
        }

        if (isset($cols['status'])) {
            $type = strtolower($cols['status']['Type'] ?? '');
            $default = $cols['status']['Default'] ?? null;

            if ($default === null) {
                $fields[] = 'status';
                $placeholders[] = ':status';
                $params[':status'] = (strpos($type, 'in-progress') !== false) ? 'in-progress' : 'active';
            }
        }

        if (isset($cols['progress'])) {
            $fields[] = 'progress';
            $placeholders[] = ':progress';
            $params[':progress'] = 0;
        }

        if (isset($cols['completed_tasks'])) {
            $fields[] = 'completed_tasks';
            $placeholders[] = ':completed_tasks';
            $params[':completed_tasks'] = '[]';
        }

        if (isset($cols['joined_at'])) {
            $fields[] = 'joined_at';
            $placeholders[] = 'NOW()';
        } elseif (isset($cols['created_at'])) {
            $fields[] = 'created_at';
            $placeholders[] = 'NOW()';
        }

        if (isset($cols['last_activity'])) {
            $fields[] = 'last_activity';
            $placeholders[] = 'NOW()';
        }

        $sql = sprintf(
            "INSERT INTO enrollments (%s) VALUES (%s)",
            implode(', ', $fields),
            implode(', ', $placeholders)
        );

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return [
            'already_exists' => false,
            'data' => $this->findByUserAndChallenge($userId, $challengeId)
        ];
    }

    /**
     * Update progress checklist, status, dan last_activity pada tabel enrollments
     */
    public function updateProgress($userId, $challengeId, $patch) {
        $existing = $this->findByUserAndChallenge($userId, $challengeId);
        if (!$existing) {
            $created = $this->create($userId, $challengeId);
            $existing = $created['data'];
        }

        $cols = $this->getTableColumns();
        $sets = [];
        $params = [
            ':user_id' => $userId,
            ':challenge_id' => $challengeId
        ];

        // Enrollment yang sudah completed (hasil approve admin) tidak boleh diturunkan
        $isCompleted = false;
        if (isset($cols['status'])) {
            $cur = $this->db->prepare(
                'SELECT status FROM enrollments WHERE user_id = :user_id AND challenge_id = :challenge_id'
            );
            $cur->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);
            $isCompleted = $cur->fetchColumn() === 'completed';
        }

        if (!$isCompleted && isset($cols['progress']) && array_key_exists('progress', $patch)) {
            $sets[] = 'progress = :progress';
            $params[':progress'] = max(0, min(100, (int) $patch['progress']));
        }

        if (isset($cols['completed_tasks']) && array_key_exists('completedTasks', $patch)) {
            $tasks = is_array($patch['completedTasks']) ? $patch['completedTasks'] : [];
            $sets[] = 'completed_tasks = :completed_tasks';
            $params[':completed_tasks'] = json_encode(array_values($tasks));
        }

        if (!$isCompleted && isset($cols['status']) && !empty($patch['status'])) {
            $type = strtolower($cols['status']['Type'] ?? '');
            $statusVal = $patch['status'];
            if ($statusVal === 'in-progress' && strpos($type, 'in-progress') === false && strpos($type, 'active') !== false) {
                $statusVal = 'active';
            }
            $sets[] = 'status = :status';
            $params[':status'] = $statusVal;
        }

        if (isset($cols['last_activity'])) {
            $sets[] = 'last_activity = NOW()';
        } elseif (isset($cols['updated_at'])) {
            $sets[] = 'updated_at = NOW()';
        }

        if (!empty($sets)) {
            $sql = sprintf(
                "UPDATE enrollments SET %s WHERE user_id = :user_id AND challenge_id = :challenge_id",
                implode(', ', $sets)
            );
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
        }

        return $this->findByUserAndChallenge($userId, $challengeId);
    }
}