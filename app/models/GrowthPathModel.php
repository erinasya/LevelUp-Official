<?php
// File: app/models/GrowthPathModel.php

class GrowthPathModel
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

    public function getAll(?string $status = null, ?string $search = null): array
    {
        $sql = "SELECT * FROM growth_paths WHERE 1=1";
        $params = [];

        if ($status && $status !== 'all') {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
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

        $chalStmt = $this->pdo->query(
            "SELECT id, title, path_id, stage_number
             FROM challenges
             WHERE path_id IS NOT NULL
             ORDER BY stage_number ASC, title ASC"
        );
        $challengesByPath = [];
        while ($c = $chalStmt->fetch(PDO::FETCH_ASSOC)) {
            $challengesByPath[$c['path_id']][] = $c;
        }

        return array_map(
            fn($row) => $this->formatRow($row, $challengesByPath[$row['id']] ?? []),
            $rows
        );
    }

    public function getById(string $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM growth_paths WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $chalStmt = $this->pdo->prepare(
            "SELECT id, title, path_id, stage_number
             FROM challenges
             WHERE path_id = :id
             ORDER BY stage_number ASC, title ASC"
        );
        $chalStmt->execute([':id' => $id]);
        $linked = $chalStmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->formatRow($row, $linked ?: []);
    }

    public function save(array $data): array
    {
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));

        if ($title === '' || $description === '') {
            throw new InvalidArgumentException('Growth Path title and description are required.');
        }

        $stages = $data['stages'] ?? [];
        $challengeIds = [];
        foreach ($stages as $s) {
            $cid = trim((string)($s['challengeId'] ?? ''));
            if ($cid !== '') {
                $challengeIds[] = $cid;
            }
        }

        if (count($challengeIds) === 0) {
            throw new InvalidArgumentException('A Growth Path requires at least one stage challenge.');
        }

        if (count(array_unique($challengeIds)) !== count($challengeIds)) {
            throw new InvalidArgumentException('A challenge cannot be used in two stages of the same path.');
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
            $slug = substr($slug ?: 'path', 0, 45);
            $id = $slug . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }

        $status = in_array($data['status'] ?? 'active', ['active', 'draft', 'archived'], true)
            ? $data['status']
            : 'active';

        $icon = $data['icon'] ?? ($categoryKey === 'learning' ? '📚' : ($categoryKey === 'creative' ? '🎨' : '🌱'));
        $artPath = $data['art'] ?? (
            $categoryKey === 'learning' ? 'assets/images/illustrations/reading.svg' :
            ($categoryKey === 'creative' ? 'assets/images/illustrations/creative.svg' : 'assets/images/illustrations/healthy.svg')
        );

        $this->pdo->beginTransaction();
        try {
            $existsStmt = $this->pdo->prepare("SELECT COUNT(*) FROM growth_paths WHERE id = :id");
            $existsStmt->execute([':id' => $id]);
            $exists = (int)$existsStmt->fetchColumn() > 0;

            $params = [
                ':id'             => $id,
                ':title'          => $title,
                ':category'       => $category,
                ':category_key'   => $categoryKey,
                ':description'    => $description,
                ':goal'           => trim((string)($data['goal'] ?? '')) ?: null,
                ':duration_label' => trim((string)($data['duration'] ?? '14 days')) ?: '14 days',
                ':level_label'    => trim((string)($data['levelLabel'] ?? '')) ?: null,
                ':icon'           => $icon,
                ':art_path'       => $artPath,
                ':status'         => $status,
            ];

            if ($exists) {
                $sql = "UPDATE growth_paths SET
                            title = :title,
                            category = :category,
                            category_key = :category_key,
                            description = :description,
                            goal = :goal,
                            duration_label = :duration_label,
                            level_label = :level_label,
                            icon = :icon,
                            art_path = :art_path,
                            status = :status
                        WHERE id = :id";
            } else {
                $sql = "INSERT INTO growth_paths (
                            id, title, category, category_key, description, goal,
                            duration_label, level_label, icon, art_path, status
                        ) VALUES (
                            :id, :title, :category, :category_key, :description, :goal,
                            :duration_label, :level_label, :icon, :art_path, :status
                        )";
            }

            $this->pdo->prepare($sql)->execute($params);

            $this->pdo->prepare("UPDATE challenges SET path_id = NULL, stage_number = NULL WHERE path_id = :path_id")
                ->execute([':path_id' => $id]);

            $assignStmt = $this->pdo->prepare(
                "UPDATE challenges SET path_id = :path_id, stage_number = :stage_num WHERE id = :cid"
            );
            foreach ($challengeIds as $idx => $cid) {
                $assignStmt->execute([
                    ':path_id'   => $id,
                    ':stage_num' => $idx + 1,
                    ':cid'       => $cid,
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

    private function formatRow(array $row, array $linkedChallenges): array
    {
        $challengeIds = [];
        $stages = [];

        foreach ($linkedChallenges as $idx => $c) {
            $challengeIds[] = $c['id'];
            $stages[] = [
                'name'        => 'Stage ' . ($idx + 1),
                'challengeId' => $c['id'],
            ];
        }

        return [
            'id'           => $row['id'],
            'title'        => $row['title'],
            'category'     => $row['category'],
            'categoryKey'  => $row['category_key'],
            'description'  => $row['description'],
            'goal'         => $row['goal'] ?? '',
            'duration'     => $row['duration_label'] ?? '14 days',
            'levelLabel'   => $row['level_label'] ?? '',
            'icon'         => $row['icon'] ?: '📚',
            'art'          => $row['art_path'] ?: 'assets/images/illustrations/reading.svg',
            'status'       => $row['status'],
            'challengeIds' => $challengeIds,
            'stages'       => $stages,
        ];
    }
}