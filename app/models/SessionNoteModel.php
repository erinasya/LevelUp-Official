<?php
require_once __DIR__ . '/../config/Database.php';

class SessionNoteModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        $this->ensureTableExists();
    }

    /**
     * Buat tabel session_notes otomatis jika belum ada di database
     */
    private function ensureTableExists() {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS session_notes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id VARCHAR(64) NOT NULL,
                challenge_id VARCHAR(100) NULL,
                session_day INT DEFAULT 1,
                note TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
    }

    private function getTableColumns() {
        $stmt = $this->db->query("SHOW COLUMNS FROM session_notes");
        $columns = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $columns[$col['Field']] = $col;
        }
        return $columns;
    }

    private function detectTextColumn($cols) {
        foreach (['note_text', 'note', 'content', 'notes', 'body', 'reflection', 'text'] as $candidate) {
            if (isset($cols[$candidate])) {
                return $candidate;
            }
        }
        return 'note';
    }

    private function normalizeRow($row, $textCol) {
        $noteValue = $row[$textCol] ?? ($row['note'] ?? ($row['content'] ?? ''));
        $createdAt = $row['created_at'] ?? ($row['updated_at'] ?? date('Y-m-d H:i:s'));

        return [
            'id'          => (string) ($row['id'] ?? ''),
            'userId'      => $row['user_id'] ?? null,
            'challengeId' => $row['challenge_id'] ?? null,
            'sessionDay'  => $row['session_day'] ?? ($row['session_number'] ?? 1),
            'note'        => $noteValue,
            'content'     => $noteValue,
            'createdAt'   => $createdAt,
            'updatedAt'   => $row['updated_at'] ?? $createdAt
        ];
    }

    /**
     * Ambil catatan terbaru milik user (urutan terbaru di atas)
     */
    public function getByUser($userId, $challengeId = null) {
        $cols = $this->getTableColumns();
        $textCol = $this->detectTextColumn($cols);

        $orderCol = isset($cols['updated_at']) ? 'updated_at' : (isset($cols['created_at']) ? 'created_at' : 'id');
        $sql = "SELECT * FROM session_notes WHERE user_id = :user_id";
        $params = [':user_id' => $userId];

        if ($challengeId && isset($cols['challenge_id'])) {
            $sql .= " AND challenge_id = :challenge_id";
            $params[':challenge_id'] = $challengeId;
        }

        $sql .= isset($cols['id']) ? " ORDER BY {$orderCol} DESC, id DESC" : " ORDER BY {$orderCol} DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(fn($row) => $this->normalizeRow($row, $textCol), $rows);
    }

    /**
     * Simpan catatan baru ke tabel session_notes
     */
    public function create($userId, $challengeId, $noteText, $sessionDay = 1) {
        $cols = $this->getTableColumns();
        $textCol = $this->detectTextColumn($cols);

        $fields = ['user_id', $textCol];
        $placeholders = [':user_id', ':note_text'];
        $params = [
            ':user_id'   => $userId,
            ':note_text' => trim($noteText)
        ];

        $generatedId = null;
        if (isset($cols['id']) && stripos($cols['id']['Extra'] ?? '', 'auto_increment') === false) {
            $generatedId = 'note_' . bin2hex(random_bytes(6));
            $fields[] = 'id';
            $placeholders[] = ':id';
            $params[':id'] = $generatedId;
        }

        if (isset($cols['challenge_id']) && ($challengeId === null || trim((string) $challengeId) === '') && ($cols['challenge_id']['Null'] ?? 'YES') === 'NO') {
            $challengeId = 'general';
        }

        if (isset($cols['challenge_id']) && $challengeId !== null) {
            $fields[] = 'challenge_id';
            $placeholders[] = ':challenge_id';
            $params[':challenge_id'] = $challengeId;
        }

        if (isset($cols['session_day'])) {
            $fields[] = 'session_day';
            $placeholders[] = ':session_day';
            $params[':session_day'] = (int) $sessionDay;
        } elseif (isset($cols['session_number'])) {
            $fields[] = 'session_number';
            $placeholders[] = ':session_number';
            $params[':session_number'] = (int) $sessionDay;
        }

        if (isset($cols['created_at'])) {
            $fields[] = 'created_at';
            $placeholders[] = 'NOW()';
        }

        if (isset($cols['updated_at'])) {
            $fields[] = 'updated_at';
            $placeholders[] = 'NOW()';
        }

        $sql = sprintf(
            "INSERT INTO session_notes (%s) VALUES (%s)",
            implode(', ', $fields),
            implode(', ', $placeholders)
        );
        if (!isset($cols['id'])) {
            $updateParts = ["{$textCol} = :note_text_update"];
            $params[':note_text_update'] = trim($noteText);
            if (isset($cols['updated_at'])) {
                $updateParts[] = "updated_at = NOW()";
            }
            $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updateParts);
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        if (isset($cols['id'])) {
            $insertId = $generatedId ?: $this->db->lastInsertId();
            $stmtGet = $this->db->prepare("SELECT * FROM session_notes WHERE id = :id LIMIT 1");
            $stmtGet->execute([':id' => $insertId]);
            $saved = $stmtGet->fetch(PDO::FETCH_ASSOC);
            if ($saved) {
                return $this->normalizeRow($saved, $textCol);
            }
        }

        return [
            'userId'      => $userId,
            'challengeId' => $challengeId,
            'sessionDay'  => (int) $sessionDay,
            'note'        => trim($noteText),
            'content'     => trim($noteText),
            'createdAt'   => date('Y-m-d H:i:s')
        ];
    }
}