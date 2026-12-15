<?php
require_once __DIR__ . '/../config/Database.php';

class SubmissionModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        if (!$this->db) {
            throw new RuntimeException('Koneksi database tidak tersedia.');
        }
    }

    private function format(array $r): array {
        return [
            'id'             => (string) $r['id'],
            'challengeId'    => $r['challenge_id'],
            'challengeTitle' => $r['challenge_title'] ?? null,
            'attemptNumber'  => (int) $r['attempt_number'],
            'filename'       => $r['original_filename'],
            'reflection'     => $r['reflection'],
            'extra'          => $r['extra_text'],
            'status'         => $r['status'],
            'submittedAt'    => $r['submitted_at'],
            'reviewReason'   => $r['review_reason'],
            'reviewedAt'     => $r['reviewed_at'],
            'fileUploaded'   => $r['stored_path'] !== null,
        ];
    }

    /** Ambil submission milik satu user (semua, atau satu id saja). */
    public function getByUser(int $userId, ?string $submissionId = null): array {
        $sql = 'SELECT s.id, s.challenge_id, c.title AS challenge_title,
                       s.attempt_number, s.original_filename, s.stored_path,
                       s.reflection, s.extra_text, s.status, s.submitted_at,
                       s.review_reason, s.reviewed_at
                FROM submissions s
                INNER JOIN challenges c ON c.id = s.challenge_id
                WHERE s.user_id = :user_id';
        $params = [':user_id' => $userId];

        if ($submissionId !== null) {
            $sql .= ' AND s.id = :submission_id';
            $params[':submission_id'] = $submissionId;
        }

        $sql .= ' ORDER BY s.submitted_at DESC, s.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'format'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Info file untuk pengecekan kepemilikan saat file diunduh. */
    public function getFileInfo(string $submissionId): ?array {
        $stmt = $this->db->prepare(
            'SELECT user_id, original_filename, stored_path
             FROM submissions WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $submissionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Buat submission baru. Semua pengecekan dan insert dalam satu transaksi.
     * Return ['ok' => true, 'data' => [...]] atau ['ok' => false, 'status' => 409, 'message' => '...'].
     */
    public function create(
        int $userId,
        string $challengeId,
        string $reflection,
        string $extraText,
        string $originalName,
        string $storedName,
        string $storedPath
    ): array {
        try {
            $this->db->beginTransaction();

            // Enrollment harus ada, masih in-progress, dan checklist 100%
            $stmt = $this->db->prepare(
                'SELECT id, progress, status FROM enrollments
                 WHERE user_id = :user_id AND challenge_id = :challenge_id
                 FOR UPDATE'
            );
            $stmt->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);
            $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$enrollment ||
                $enrollment['status'] !== 'in-progress' ||
                (int) $enrollment['progress'] !== 100
            ) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'Selesaikan seluruh checklist challenge sebelum mengirim bukti.'
                ];
            }

            // Submission terakhir hanya boleh diganti kalau statusnya rejected
            $stmt = $this->db->prepare(
                'SELECT attempt_number, status FROM submissions
                 WHERE user_id = :user_id AND challenge_id = :challenge_id
                 ORDER BY attempt_number DESC LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);
            $latest = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($latest && $latest['status'] !== 'rejected') {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'Challenge ini sudah punya submission yang sedang atau sudah direview.'
                ];
            }

            $attempt = $latest ? ((int) $latest['attempt_number'] + 1) : 1;
            if ($attempt > 65535) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'Batas percobaan submission tercapai.'];
            }

            $stmt = $this->db->prepare(
                "INSERT INTO submissions (
                    user_id, challenge_id, attempt_number, original_filename,
                    stored_filename, stored_path, reflection, extra_text, status, risk
                 ) VALUES (
                    :user_id, :challenge_id, :attempt_number, :original_filename,
                    :stored_filename, :stored_path, :reflection, :extra_text, 'pending', 'normal'
                 )"
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':challenge_id' => $challengeId,
                ':attempt_number' => $attempt,
                ':original_filename' => $originalName,
                ':stored_filename' => $storedName,
                ':stored_path' => $storedPath,
                ':reflection' => $reflection,
                ':extra_text' => $extraText,
            ]);

            $newId = (string) $this->db->lastInsertId();
            $this->db->commit();

            $rows = $this->getByUser($userId, $newId);
            return ['ok' => true, 'data' => $rows[0] ?? null];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // 23000 = pelanggaran unique key (percobaan yang sama sudah ada)
            if ((string) $e->getCode() === '23000') {
                return ['ok' => false, 'status' => 409, 'message' => 'Submission untuk percobaan ini sudah ada.'];
            }
            throw $e;
        }
    }
}
