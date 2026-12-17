<?php
require_once __DIR__ . '/../config/Database.php';

class SubmissionModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db =$database->getConnection();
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
    public function getByUser(int $userId, ?string $submissionId = null): array {$sql = 'SELECT s.id, s.challenge_id, c.title AS challenge_title,
                       s.attempt_number, s.original_filename, s.stored_path,
                       s.reflection, s.extra_text, s.status, s.submitted_at,
                       s.review_reason, s.reviewed_at
                FROM submissions s
                INNER JOIN challenges c ON c.id = s.challenge_id
                WHERE s.user_id = :user_id';
        $params = [':user_id' =>$userId];

        if ($submissionId !== null) {$sql .= ' AND s.id = :submission_id';
            $params[':submission_id'] =$submissionId;
        }

        $sql .= ' ORDER BY s.submitted_at DESC, s.id DESC';$stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'format'],$stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Info file untuk pengecekan kepemilikan saat file diunduh. */
    public function getFileInfo(string $submissionId): ?array {
        $stmt =$this->db->prepare(
            'SELECT user_id, original_filename, stored_path
             FROM submissions WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' =>$submissionId]);
        $row =$stmt->fetch(PDO::FETCH_ASSOC);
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
            $stmt = $this->db->prepare( 'SELECT id, progress, status FROM enrollments WHERE user_id = :user_id AND challenge_id = :challenge_id FOR UPDATE' );$stmt->execute([':user_id' => $userId, ':challenge_id' =>$challengeId]);
            $enrollment =$stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$enrollment || $enrollment['status'] !== 'in-progress' ||
                (int) $enrollment['progress'] !== 100 ) {$this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => (isset($enrollment) && is_array($enrollment) && ($enrollment['status'] ?? '') === 'completed')
                    ? 'Challenge ini sudah selesai dan disetujui, tidak bisa dikirim lagi.'
                    : 'Selesaikan seluruh checklist challenge sebelum mengirim bukti.'
                ];
            }

            // Submission terakhir hanya boleh diganti kalau statusnya rejected
            $stmt = $this->db->prepare( 'SELECT attempt_number, status FROM submissions WHERE user_id = :user_id AND challenge_id = :challenge_id ORDER BY attempt_number DESC LIMIT 1 FOR UPDATE' );$stmt->execute([':user_id' => $userId, ':challenge_id' =>$challengeId]);
            $latest =$stmt->fetch(PDO::FETCH_ASSOC);

            if ($latest && $latest['status'] !== 'rejected') {$this->db->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'Challenge ini sudah punya submission yang sedang atau sudah direview.'
                ];
            }

            $attempt = $latest ? ((int) $latest['attempt_number'] + 1) : 1;
            if ($attempt > 65535) {$this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'Batas percobaan submission tercapai.'];
            }

            $stmt =$this->db->prepare(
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

            $newId = (string) $this->db->lastInsertId();$this->db->commit();

            $rows =$this->getByUser($userId,$newId);
            return ['ok' => true, 'data' => $rows[0] ?? null];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {$this->db->rollBack();
            }
            // 23000 = pelanggaran unique key (percobaan yang sama sudah ada)
            if ((string) $e->getCode() === '23000') {
                return ['ok' => false, 'status' => 409, 'message' => 'Submission untuk percobaan ini sudah ada.'];
            }
            throw $e;
        }
    }

    // ==================== BAGIAN ADMIN ====================

    /** Cek role admin langsung ke database (bukan hanya dari session). */
    public function isAdmin(int $userId): bool {
        $stmt =$this->db->prepare(
            "SELECT 1 FROM users WHERE id = :id AND role = 'admin' AND is_active = 1 LIMIT 1"
        );
        $stmt->execute([':id' =>$userId]);
        return (bool) $stmt->fetchColumn();
    }

    private function formatAdmin(array $r): array {
        return [
            'id'                => (string) $r['id'],
            'userId'            => (string) $r['user_id'],
            'userName'          => $r['user_name'],
            'userEmail'         => $r['user_email'] ?? null,
            'challengeId'       => $r['challenge_id'],
            'challengeTitle'    => $r['challenge_title'],
            'challengeCategory' => $r['challenge_category'],
            'attemptNumber'     => (int) $r['attempt_number'],
            'filename'          => $r['original_filename'],
            'reflection'        => $r['reflection'] ?? null,
            'extra'             => $r['extra_text'] ?? null,
            'status'            => $r['status'],
            'risk'              => $r['risk'],
            'submittedAt'       => $r['submitted_at'],
            'reviewReason'      => $r['review_reason'] ?? null,
            'reviewedAt'        => $r['reviewed_at'] ?? null,
            'fileUploaded'      => ($r['stored_path'] ?? null) !== null,
        ];
    }

    /** Daftar semua submission untuk antrean admin. */
    public function listForAdmin(): array {
        $stmt =$this->db->query(
            'SELECT s.id, s.user_id, u.name AS user_name,
                    s.challenge_id, c.title AS challenge_title, c.category AS challenge_category,
                    s.attempt_number, s.original_filename, s.stored_path,
                    s.status, s.risk, s.submitted_at
             FROM submissions s
             INNER JOIN users u ON u.id = s.user_id
             INNER JOIN challenges c ON c.id = s.challenge_id
             ORDER BY s.submitted_at DESC, s.id DESC
             LIMIT 500'
        );
        return array_map([$this, 'formatAdmin'],$stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Detail satu submission beserta riwayat keputusan. */
    public function getForAdmin(string $submissionId): ?array {
        $stmt =$this->db->prepare(
            'SELECT s.id, s.user_id, u.name AS user_name, u.email AS user_email,
                    s.challenge_id, c.title AS challenge_title, c.category AS challenge_category,
                    s.attempt_number, s.original_filename, s.stored_path,
                    s.reflection, s.extra_text, s.status, s.risk,
                    s.submitted_at, s.reviewed_at, s.review_reason
             FROM submissions s
             INNER JOIN users u ON u.id = s.user_id
             INNER JOIN challenges c ON c.id = s.challenge_id
             WHERE s.id = :id LIMIT 1'
        );
        $stmt->execute([':id' =>$submissionId]);
        $row =$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $data = $this->formatAdmin($row);

        $h =$this->db->prepare(
            'SELECT h.decision, h.reason, h.created_at, r.name AS reviewer_name
             FROM review_history h
             LEFT JOIN users r ON r.id = h.reviewer_id
             WHERE h.submission_id = :id
             ORDER BY h.created_at DESC, h.id DESC'
        );
        $h->execute([':id' =>$submissionId]);
        $data['history'] = array_map(function ($x) {
            return [
                'decision'     => $x['decision'],
                'reason'       => $x['reason'],
                'at'           => $x['created_at'],
                'reviewerName' => $x['reviewer_name'],
            ];
        }, $h->fetchAll(PDO::FETCH_ASSOC));

        return $data;
    }

    /**
     * Admin menyetujui atau menolak submission. Semua langkah dalam satu transaksi.
     * Return ['ok' => true, 'data' => [...]] atau ['ok' => false, 'status' => 404|409, 'message' => '...'].
     */
    public function review(int $submissionId, int$reviewerId, string $decision, string$reason): array {
        try {
            $this->db->beginTransaction();

            // Kunci baris submission supaya dua admin tidak memutuskan bersamaan
            $stmt =$this->db->prepare(
                'SELECT id, user_id, challenge_id, status FROM submissions WHERE id = :id FOR UPDATE'
            );
            $stmt->execute([':id' =>$submissionId]);
            $sub =$stmt->fetch(PDO::FETCH_ASSOC);

            if (!$sub) {$this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Submission tidak ditemukan.'];
            }

            if (in_array($sub['status'], ['approved', 'rejected'], true)) {$this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'Submission ini sudah memiliki keputusan final.'];
            }

            $userId = (int)$sub['user_id'];
            $challengeId =$sub['challenge_id'];

            $upd = $this->db->prepare( 'UPDATE submissions SET status = :status, reviewed_at = NOW(), reviewer_id = :reviewer, review_reason = :reason WHERE id = :id' );$upd->execute([
                ':status'   => $decision,
                ':reviewer' => $reviewerId,
                ':reason'   => $reason,
                ':id'       => $submissionId,
            ]);

            $hist = $this->db->prepare( 'INSERT INTO review_history (submission_id, reviewer_id, decision, reason) VALUES (:sid, :rid, :decision, :reason)' );$hist->execute([
                ':sid'      => $submissionId,
                ':rid'      => $reviewerId,
                ':decision' => $decision,
                ':reason'   => $reason,
            ]);

            $xpAwarded = 0;
            $earned = [];

            if ($decision === 'approved') {
                // Enrollment selesai
                $enr =$this->db->prepare(
                    "UPDATE enrollments SET status = 'completed', progress = 100
                     WHERE user_id = :uid AND challenge_id = :cid"
                );
                $enr->execute([':uid' => $userId, ':cid' =>$challengeId]);

                // XP challenge: sekali per user per challenge (dijaga unique key)
                $ch =$this->db->prepare('SELECT title, xp_reward FROM challenges WHERE id = :cid');
                $ch->execute([':cid' =>$challengeId]);
                $challenge =$ch->fetch(PDO::FETCH_ASSOC);
                $xp = (int) ($challenge['xp_reward'] ?? 0);

                if ($xp > 0) {
                    $ins =$this->db->prepare(
                        "INSERT INTO xp_transactions (user_id, points, source_type, source_id, description)
                         VALUES (:uid, :points, 'challenge', :sid, :descr)
                         ON DUPLICATE KEY UPDATE points = points"
                    );
                    $ins->execute([
                        ':uid'    => $userId,
                        ':points' => $xp,
                        ':sid'    => $challengeId,
                        ':descr'  => 'Challenge approved: ' . ($challenge['title'] ?? $challengeId),
                    ]);
                    if ($ins->rowCount() === 1) {
                        $xpAwarded +=$xp;
                    }
                }

                // Achievement: yang terbuka setelah challenge ini selesai (lewat prasyarat)
                $cand =$this->db->prepare(
                    "SELECT a.id, a.title, a.xp_reward
                     FROM achievements a
                     INNER JOIN challenges c ON c.id = a.unlock_challenge_id
                     WHERE a.status = 'active' AND c.prerequisite_challenge_id = :cid"
                );
                $cand->execute([':cid' =>$challengeId]);
                $candidates =$cand->fetchAll(PDO::FETCH_ASSOC);

                // first-step: approval pertama milik user ini
                $cnt =$this->db->prepare(
                    "SELECT COUNT(*) FROM submissions WHERE user_id = :uid AND status = 'approved'"
                );
                $cnt->execute([':uid' =>$userId]);
                if ((int) $cnt->fetchColumn() === 1) {
                    $fs =$this->db->prepare(
                        "SELECT id, title, xp_reward FROM achievements WHERE id = 'first-step' AND status = 'active'"
                    );
                    $fs->execute();
                    $first =$fs->fetch(PDO::FETCH_ASSOC);
                    if ($first) {
                        $candidates[] =$first;
                    }
                }

                // deep-thinker: challenge reading-03 disetujui
                if ($challengeId === 'reading-03') {
                    $dt =$this->db->prepare(
                        "SELECT id, title, xp_reward FROM achievements WHERE id = 'deep-thinker' AND status = 'active'"
                    );
                    $dt->execute();
                    $deepThinker =$dt->fetch(PDO::FETCH_ASSOC);
                    if ($deepThinker) {
                        $candidates[] =$deepThinker;
                    }
                }

                // steady-steps: user memiliki minimal 3 catatan sesi di database
                $sn =$this->db->prepare(
                    "SELECT COUNT(*) FROM session_notes WHERE user_id = :uid"
                );
                $sn->execute([':uid' =>$userId]);
                if ((int) $sn->fetchColumn() >= 3) {
                    $ss =$this->db->prepare(
                        "SELECT id, title, xp_reward FROM achievements WHERE id = 'steady-steps' AND status = 'active'"
                    );
                    $ss->execute();
                    $steadySteps =$ss->fetch(PDO::FETCH_ASSOC);
                    if ($steadySteps) {
                        $candidates[] =$steadySteps;
                    }
                }

                $seen = [];
                foreach ($candidates as$a) {
                    if (isset($seen[$a['id']])) {
                        continue;
                    }
                    $seen[$a['id']] = true;

                    $ua =$this->db->prepare(
                        'INSERT INTO user_achievements (user_id, achievement_id, challenge_id)
                         VALUES (:uid, :aid, :cid)
                         ON DUPLICATE KEY UPDATE id = id'
                    );
                    $ua->execute([':uid' =>$userId, ':aid' => $a['id'], ':cid' =>$challengeId]);

                    if ($ua->rowCount() === 1) {
                        $bonus = (int)$a['xp_reward'];
                        if ($bonus > 0) {
                            $bx =$this->db->prepare(
                                "INSERT INTO xp_transactions (user_id, points, source_type, source_id, description)
                                 VALUES (:uid, :points, 'achievement', :sid, :descr)
                                 ON DUPLICATE KEY UPDATE points = points"
                            );
                            $bx->execute([
                                ':uid'    => $userId,
                                ':points' => $bonus,
                                ':sid'    => $a['id'],
                                ':descr'  => 'Achievement: ' . $a['title'],
                            ]);
                            if ($bx->rowCount() === 1) {
                                $xpAwarded +=$bonus;
                            }
                        }
                        $earned[] = ['id' => $a['id'], 'title' =>$a['title']];
                    }
                }
            }

            $tot =$this->db->prepare(
                'SELECT COALESCE(SUM(points), 0) FROM xp_transactions WHERE user_id = :uid'
            );
            $tot->execute([':uid' =>$userId]);
            $totalXp = (int)$tot->fetchColumn();

            $this->db->commit();

            return [
                'ok' => true,
                'data' => [
                    'submission'   => $this->getForAdmin((string)$submissionId),
                    'xpAwarded'    => $xpAwarded,
                    'totalXp'      => $totalXp,
                    'level'        => intdiv($totalXp, 250) + 1, 'achievements' =>$earned,
                ],
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {$this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Daftar seluruh riwayat review admin dari tabel review_history. */
    public function listReviewHistory(): array {
        $stmt =$this->db->query(
            'SELECT h.id, h.submission_id, h.decision, h.reason, h.created_at,
                    s.challenge_id, s.attempt_number, s.original_filename,
                    c.title AS challenge_title, c.category AS challenge_category,
                    u.id AS user_id, u.name AS user_name,
                    r.name AS reviewer_name
             FROM review_history h
             INNER JOIN submissions s ON s.id = h.submission_id
             INNER JOIN challenges c ON c.id = s.challenge_id
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN users r ON r.id = h.reviewer_id
             ORDER BY h.created_at DESC, h.id DESC
             LIMIT 500'
        );

        return array_map(function ($x) {
            return [
                'id'                => (string) $x['id'],
                'submissionId'      => (string) $x['submission_id'],
                'userId'            => (string) $x['user_id'],
                'userName'          => $x['user_name'],
                'challengeId'       => $x['challenge_id'],
                'challengeTitle'    => $x['challenge_title'],
                'challengeCategory' => $x['challenge_category'],
                'attemptNumber'     => (int) $x['attempt_number'],
                'filename'          => $x['original_filename'],
                'decision'          => $x['decision'],
                'reason'            => $x['reason'],
                'reviewerName'      => $x['reviewer_name'] ?? 'Admin',
                'reviewedAt'        => $x['created_at'],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}