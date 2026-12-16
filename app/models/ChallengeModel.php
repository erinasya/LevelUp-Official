<?php
// File: app/models/ChallengeModel.php

class ChallengeModel
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? $this->createConnection();
    }

    private function createConnection(): PDO
    {
        $configPaths = [
            __DIR__ . '/../../config/database.php',
            __DIR__ . '/../../app/config/database.php',
            __DIR__ . '/../../config/db.php',
        ];

        foreach ($configPaths as $path) {
            if (file_exists($path)) {
                require_once $path;
                if (isset($pdo) && $pdo instanceof PDO) {
                    return $pdo;
                }
                if (isset($conn) && $conn instanceof PDO) {
                    return $conn;
                }
                if (class_exists('Database')) {
                    $instance = new Database();
                    if (method_exists($instance, 'getConnection')) {
                        $db = $instance->getConnection();
                        if ($db instanceof PDO) {
                            return $db;
                        }
                    }
                    if (method_exists($instance, 'connect')) {
                        $db = $instance->connect();
                        if ($db instanceof PDO) {
                            return $db;
                        }
                    }
                }
            }
        }

        return new PDO(
            'mysql:host=127.0.0.1;dbname=levelup_db;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }

    public function getAll(?string $status = null, ?string $categoryKey = null, ?string $search = null): array
    {
        $sql = "SELECT * FROM challenges WHERE 1=1";
        $params = [];

        if ($status && $status !== 'all') {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }

        if ($categoryKey && $categoryKey !== 'all') {
            $sql .= " AND category_key = :category_key";
            $params[':category_key'] = $categoryKey;
        }

        if ($search !== null && trim($search) !== '') {
            $sql .= " AND (title LIKE :q1 OR description LIKE :q2)";
            $kw = '%' . trim($search) . '%';
            $params[':q1'] = $kw;
            $params[':q2'] = $kw;
        }

        $sql .= " ORDER BY created_at DESC, title ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            return [];
        }

        $taskStmt = $this->pdo->query(
            "SELECT challenge_id, task_text FROM challenge_tasks ORDER BY challenge_id ASC, task_order ASC"
        );
        $tasksByChallenge = [];
        while ($t = $taskStmt->fetch(PDO::FETCH_ASSOC)) {
            $tasksByChallenge[$t['challenge_id']][] = $t['task_text'];
        }

        return array_map(
            fn($row) => $this->formatRow($row, $tasksByChallenge[$row['id']] ?? []),
            $rows
        );
    }

    public function getById(string $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM challenges WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $taskStmt = $this->pdo->prepare(
            "SELECT task_text FROM challenge_tasks WHERE challenge_id = :id ORDER BY task_order ASC"
        );
        $taskStmt->execute([':id' => $id]);
        $tasks = $taskStmt->fetchAll(PDO::FETCH_COLUMN);

        return $this->formatRow($row, $tasks ?: []);
    }

    public function save(array $data): array
    {
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $criteria = trim((string)($data['criteria'] ?? ''));

        if ($title === '' || $description === '' || $criteria === '') {
            throw new InvalidArgumentException('Title, description, and completion criteria are required.');
        }

        $status = in_array($data['status'] ?? 'active', ['active', 'draft', 'archived'], true)
            ? $data['status']
            : 'active';

        $tasks = array_values(array_filter(
            array_map(fn($t) => trim((string)$t), $data['tasks'] ?? []),
            fn($t) => $t !== ''
        ));

        if ($status === 'active' && count($tasks) === 0) {
            throw new InvalidArgumentException('An active challenge must have at least one task.');
        }

        $categoryKey = trim((string)($data['categoryKey'] ?? 'learning'));
        $categoryMap = [
            'learning' => 'Learning & Focus',
            'creative' => 'Creative & Digital Skills',
            'healthy'  => 'Healthy Habits',
        ];
        $category = trim((string)($data['category'] ?? ($categoryMap[$categoryKey] ?? 'Learning & Focus')));

        $id = trim((string)($data['id'] ?? ''));
        if ($id === '') {
            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-'));
            $slug = substr($slug ?: 'challenge', 0, 45);
            $id = $slug . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }

        $durationLabel = trim((string)($data['duration'] ?? '5 days')) ?: '5 days';
        $durationDays = isset($data['durationDays']) && (int)$data['durationDays'] > 0
            ? (int)$data['durationDays']
            : (max(1, (int)preg_replace('/\D+/', '', $durationLabel)) ?: 5);

        $difficulty = in_array($data['difficulty'] ?? 'Beginner', ['Beginner', 'Intermediate', 'Advanced'], true)
            ? $data['difficulty']
            : 'Beginner';

        $pathId = trim((string)($data['pathId'] ?? ''));
        if ($pathId !== '') {
            $checkPath = $this->pdo->prepare("SELECT COUNT(*) FROM growth_paths WHERE id = :pid");
            $checkPath->execute([':pid' => $pathId]);
            if ((int)$checkPath->fetchColumn() === 0) {
                $pathId = null;
            }
        } else {
            $pathId = null;
        }

        $stageNumber = $pathId !== null ? max(1, (int)($data['stage'] ?? 1)) : null;

        $prereqId = trim((string)($data['prerequisite'] ?? ''));
        if ($prereqId === '' || $prereqId === $id) {
            $prereqId = null;
        }

        $icon = $data['icon'] ?? ($categoryKey === 'learning' ? '📚' : ($categoryKey === 'creative' ? '🎨' : '🌱'));
        $artPath = $data['art'] ?? (
            $categoryKey === 'learning' ? 'assets/images/illustrations/reading.svg' :
            ($categoryKey === 'creative' ? 'assets/images/illustrations/creative.svg' : 'assets/images/illustrations/healthy.svg')
        );

        $this->pdo->beginTransaction();
        try {
            $existsStmt = $this->pdo->prepare("SELECT COUNT(*) FROM challenges WHERE id = :id");
            $existsStmt->execute([':id' => $id]);
            $exists = (int)$existsStmt->fetchColumn() > 0;

            $params = [
                ':id'                        => $id,
                ':title'                     => $title,
                ':category'                  => $category,
                ':category_key'              => $categoryKey,
                ':difficulty'                => $difficulty,
                ':duration_label'            => $durationLabel,
                ':duration_days'             => $durationDays,
                ':estimated_minutes'         => isset($data['estimatedMinutes']) ? (int)$data['estimatedMinutes'] : null,
                ':description'               => $description,
                ':objective'                 => trim((string)($data['objective'] ?? '')) ?: $description,
                ':criteria'                  => $criteria,
                ':proof_type'                => trim((string)($data['proofType'] ?? '')) ?: null,
                ':verification_method'       => trim((string)($data['verification'] ?? '')) ?: null,
                ':xp_reward'                 => max(0, (int)($data['xp'] ?? 0)),
                ':path_id'                   => $pathId,
                ':stage_number'              => $stageNumber,
                ':prerequisite_challenge_id' => $prereqId,
                ':status'                    => $status,
                ':icon'                      => $icon,
                ':art_path'                  => $artPath,
                ':is_featured'               => !empty($data['featured']) ? 1 : 0,
            ];

            if ($exists) {
                $sql = "UPDATE challenges SET
                            title = :title,
                            category = :category,
                            category_key = :category_key,
                            difficulty = :difficulty,
                            duration_label = :duration_label,
                            duration_days = :duration_days,
                            estimated_minutes = :estimated_minutes,
                            description = :description,
                            objective = :objective,
                            criteria = :criteria,
                            proof_type = :proof_type,
                            verification_method = :verification_method,
                            xp_reward = :xp_reward,
                            path_id = :path_id,
                            stage_number = :stage_number,
                            prerequisite_challenge_id = :prerequisite_challenge_id,
                            status = :status,
                            icon = :icon,
                            art_path = :art_path,
                            is_featured = :is_featured
                        WHERE id = :id";
            } else {
                $sql = "INSERT INTO challenges (
                            id, title, category, category_key, difficulty, duration_label, duration_days,
                            estimated_minutes, description, objective, criteria, proof_type, verification_method,
                            xp_reward, path_id, stage_number, prerequisite_challenge_id, status, icon, art_path, is_featured
                        ) VALUES (
                            :id, :title, :category, :category_key, :difficulty, :duration_label, :duration_days,
                            :estimated_minutes, :description, :objective, :criteria, :proof_type, :verification_method,
                            :xp_reward, :path_id, :stage_number, :prerequisite_challenge_id, :status, :icon, :art_path, :is_featured
                        )";
            }

            $this->pdo->prepare($sql)->execute($params);

            $this->pdo->prepare("DELETE FROM challenge_tasks WHERE challenge_id = :id")->execute([':id' => $id]);

            $insertTask = $this->pdo->prepare(
                "INSERT INTO challenge_tasks (challenge_id, task_order, task_text) VALUES (:cid, :ord, :txt)"
            );
            foreach ($tasks as $idx => $taskText) {
                $insertTask->execute([
                    ':cid' => $id,
                    ':ord' => $idx + 1,
                    ':txt' => $taskText,
                ]);
            }

            $this->pdo->commit();
            return $this->getById($id);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleStatus(string $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "UPDATE challenges
             SET status = CASE WHEN status = 'archived' THEN 'active' ELSE 'archived' END
             WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);

        return $this->getById($id);
    }

    private function formatRow(array $row, array $tasks): array
    {
        return [
            'id'               => $row['id'],
            'title'            => $row['title'],
            'category'         => $row['category'],
            'categoryKey'      => $row['category_key'],
            'difficulty'       => $row['difficulty'],
            'duration'         => $row['duration_label'] ?? '5 days',
            'durationDays'     => $row['duration_days'] !== null ? (int)$row['duration_days'] : 5,
            'estimatedMinutes' => $row['estimated_minutes'] !== null ? (int)$row['estimated_minutes'] : null,
            'description'      => $row['description'],
            'objective'        => $row['objective'] ?? '',
            'criteria'         => $row['criteria'],
            'proofType'        => $row['proof_type'] ?? '',
            'verification'     => $row['verification_method'] ?? '',
            'xp'               => (int)$row['xp_reward'],
            'pathId'           => $row['path_id'] ?? '',
            'stage'            => $row['stage_number'] !== null ? (int)$row['stage_number'] : 1,
            'prerequisite'     => $row['prerequisite_challenge_id'] ?? '',
            'status'           => $row['status'],
            'icon'             => $row['icon'] ?: '✦',
            'art'              => $row['art_path'] ?: 'assets/images/illustrations/reading.svg',
            'featured'         => (bool)$row['is_featured'],
            'tasks'            => $tasks,
        ];
    }
}