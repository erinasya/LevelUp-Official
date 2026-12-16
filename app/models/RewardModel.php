<?php
require_once __DIR__ . '/../config/Database.php';

class RewardModel {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        if (!$this->db) {
            throw new RuntimeException('Koneksi database tidak tersedia.');
        }
    }

    public function isAdmin(int $userId): bool {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM users WHERE id = :id AND role = 'admin' AND is_active = 1 LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Hitung Total XP (untuk Level) dan Saldo XP (setelah dikurangi penukaran reward). */
    public function getUserXpSummary(int $userId): array {
        $tot = $this->db->prepare(
            'SELECT COALESCE(SUM(points), 0) FROM xp_transactions WHERE user_id = :uid'
        );
        $tot->execute([':uid' => $userId]);
        $totalXp = (int) $tot->fetchColumn();

        $spent = $this->db->prepare(
            'SELECT COALESCE(SUM(xp_spent), 0) FROM reward_redemptions WHERE user_id = :uid'
        );
        $spent->execute([':uid' => $userId]);
        $spentXp = (int) $spent->fetchColumn();

        $xpBalance = max(0, $totalXp - $spentXp);
        $level = intdiv($totalXp, 250) + 1;

        return [
            'totalXp'   => $totalXp,
            'spentXp'   => $spentXp,
            'xpBalance' => $xpBalance,
            'level'     => $level,
        ];
    }

    private function getUserContext(int $userId): array {
        $summary = $this->getUserXpSummary($userId);

        $achStmt = $this->db->prepare(
            'SELECT achievement_id FROM user_achievements WHERE user_id = :uid'
        );
        $achStmt->execute([':uid' => $userId]);
        $achievements = array_flip($achStmt->fetchAll(PDO::FETCH_COLUMN));

        $chStmt = $this->db->prepare(
            "SELECT challenge_id FROM enrollments WHERE user_id = :uid AND status = 'completed'
             UNION
             SELECT challenge_id FROM submissions WHERE user_id = :uid AND status = 'approved'"
        );
        $chStmt->execute([':uid' => $userId]);
        $challenges = array_flip($chStmt->fetchAll(PDO::FETCH_COLUMN));

        $redStmt = $this->db->prepare(
            'SELECT reward_id, COUNT(*) AS cnt, MAX(redeemed_at) AS last_claimed
             FROM reward_redemptions
             WHERE user_id = :uid
             GROUP BY reward_id'
        );
        $redStmt->execute([':uid' => $userId]);
        $redemptions = [];
        foreach ($redStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $redemptions[$r['reward_id']] = [
                'count'       => (int) $r['cnt'],
                'lastClaimed' => $r['last_claimed'],
            ];
        }

        return [
            'summary'      => $summary,
            'achievements' => $achievements,
            'challenges'   => $challenges,
            'redemptions'  => $redemptions,
        ];
    }

    private function getRequirementsMap(): array {
        $stmt = $this->db->query(
            'SELECT id, reward_id, req_type, req_value, label FROM reward_requirements ORDER BY id ASC'
        );
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[$row['reward_id']][] = $row;
        }
        return $map;
    }

    private function evaluateRequirement(array $req, array $ctx): array {
        $type = $req['req_type'];
        $val = (string) $req['req_value'];
        $met = false;
        $defaultLabel = '';

        if ($type === 'min_level') {
            $target = max(1, (int) $val);
            $met = $ctx['summary']['level'] >= $target;
            $defaultLabel = 'Reach Level ' . $target;
        } elseif ($type === 'achievement') {
            $met = isset($ctx['achievements'][$val]);
            $defaultLabel = 'Unlock achievement: ' . $val;
        } elseif ($type === 'challenge') {
            $met = isset($ctx['challenges'][$val]);
            $defaultLabel = 'Complete challenge: ' . $val;
        }

        return [
            'type'  => $type,
            'value' => $val,
            'label' => $req['label'] ?: $defaultLabel,
            'met'   => $met,
        ];
    }

    /** Daftar seluruh reward aktif beserta status syarat & kelayakan klaim user. */
    public function listForUser(int $userId): array {
        $ctx = $this->getUserContext($userId);
        $reqMap = $this->getRequirementsMap();

        $stmt = $this->db->query(
            "SELECT id, title, category, description, icon, xp_cost, stock, max_claims_per_user, link_url, status
             FROM rewards
             WHERE status = 'active'
             ORDER BY xp_cost ASC, created_at ASC"
        );

        $rewards = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rid = $r['id'];
            $xpCost = (int) $r['xp_cost'];
            $stock = $r['stock'] !== null ? (int) $r['stock'] : null;
            $maxClaims = max(1, (int) $r['max_claims_per_user']);

            $userClaimInfo = $ctx['redemptions'][$rid] ?? ['count' => 0, 'lastClaimed' => null];
            $claimCount = $userClaimInfo['count'];
            $alreadyClaimed = $claimCount >= $maxClaims;

            $rawReqs = $reqMap[$rid] ?? [];
            $evaluatedReqs = [];
            $requirementsMet = true;
            foreach ($rawReqs as $rq) {
                $ev = $this->evaluateRequirement($rq, $ctx);
                if (!$ev['met']) {
                    $requirementsMet = false;
                }
                $evaluatedReqs[] = $ev;
            }

            $inStock = ($stock === null || $stock > 0);
            $enoughXp = $ctx['summary']['xpBalance'] >= $xpCost;
            $canClaim = $requirementsMet && !$alreadyClaimed && $inStock && $enoughXp;

            $lockReason = null;
            if ($alreadyClaimed) {
                $lockReason = 'Already claimed';
            } elseif (!$requirementsMet) {
                $unmet = array_values(array_filter($evaluatedReqs, fn($x) => !$x['met']));
                $lockReason = $unmet[0]['label'] ?? 'Requirements not met';
            } elseif (!$inStock) {
                $lockReason = 'Out of stock';
            } elseif (!$enoughXp) {
                $need = $xpCost - $ctx['summary']['xpBalance'];
                $lockReason = "Need {$need} more XP";
            }

            $rewards[] = [
                'id'               => $rid,
                'title'            => $r['title'],
                'category'         => $r['category'],
                'description'      => $r['description'],
                'icon'             => $r['icon'] ?: '🎁',
                'xpCost'           => $xpCost,
                'stock'            => $stock,
                'maxClaimsPerUser' => $maxClaims,
                'userClaimCount'   => $claimCount,
                'alreadyClaimed'   => $alreadyClaimed,
                'claimedAt'        => $userClaimInfo['lastClaimed'],
                'requirements'     => $evaluatedReqs,
                'requirementsMet'  => $requirementsMet,
                'inStock'          => $inStock,
                'enoughXp'         => $enoughXp,
                'canClaim'         => $canClaim,
                'lockReason'       => $lockReason,
                // Link hanya dibuka setelah user berhasil mengklaim reward
                'linkUrl'          => $claimCount > 0 ? $r['link_url'] : null,
            ];
        }

        return [
            'totalXp'   => $ctx['summary']['totalXp'],
            'spentXp'   => $ctx['summary']['spentXp'],
            'xpBalance' => $ctx['summary']['xpBalance'],
            'level'     => $ctx['summary']['level'],
            'rewards'   => $rewards,
        ];
    }

    /** Proses klaim reward dalam satu transaksi atomik. */
    public function claim(int $userId, string $rewardId): array {
        try {
            $this->db->beginTransaction();

            // Kunci baris user agar tidak terjadi double-spend XP bersamaan
            $uLock = $this->db->prepare('SELECT id FROM users WHERE id = :uid FOR UPDATE');
            $uLock->execute([':uid' => $userId]);
            if (!$uLock->fetchColumn()) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'User tidak ditemukan.'];
            }

            // Kunci baris reward agar stok aman
            $rLock = $this->db->prepare(
                'SELECT id, title, xp_cost, stock, max_claims_per_user, link_url, status
                 FROM rewards WHERE id = :rid FOR UPDATE'
            );
            $rLock->execute([':rid' => $rewardId]);
            $reward = $rLock->fetch(PDO::FETCH_ASSOC);

            if (!$reward || $reward['status'] !== 'active') {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Reward tidak ditemukan atau tidak aktif.'];
            }

            $xpCost = (int) $reward['xp_cost'];
            $stock = $reward['stock'] !== null ? (int) $reward['stock'] : null;
            $maxClaims = max(1, (int) $reward['max_claims_per_user']);

            if ($stock !== null && $stock <= 0) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'Stok reward ini sudah habis.'];
            }

            $cStmt = $this->db->prepare(
                'SELECT COUNT(*) FROM reward_redemptions WHERE user_id = :uid AND reward_id = :rid'
            );
            $cStmt->execute([':uid' => $userId, ':rid' => $rewardId]);
            if ((int) $cStmt->fetchColumn() >= $maxClaims) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'Kamu sudah mencapai batas klaim untuk reward ini.'];
            }

            // Cek prasyarat reward
            $ctx = $this->getUserContext($userId);
            $reqStmt = $this->db->prepare(
                'SELECT req_type, req_value, label FROM reward_requirements WHERE reward_id = :rid'
            );
            $reqStmt->execute([':rid' => $rewardId]);
            foreach ($reqStmt->fetchAll(PDO::FETCH_ASSOC) as $rq) {
                $ev = $this->evaluateRequirement($rq, $ctx);
                if (!$ev['met']) {
                    $this->db->rollBack();
                    return [
                        'ok'      => false,
                        'status'  => 409,
                        'message' => 'Syarat belum terpenuhi: ' . $ev['label'],
                    ];
                }
            }

            // Cek saldo XP
            if ($ctx['summary']['xpBalance'] < $xpCost) {
                $this->db->rollBack();
                return [
                    'ok'      => false,
                    'status'  => 409,
                    'message' => 'Saldo XP tidak mencukupi untuk menukar reward ini.',
                ];
            }

            $ins = $this->db->prepare(
                "INSERT INTO reward_redemptions (user_id, reward_id, xp_spent, status)
                 VALUES (:uid, :rid, :spent, 'claimed')"
            );
            $ins->execute([
                ':uid'   => $userId,
                ':rid'   => $rewardId,
                ':spent' => $xpCost,
            ]);

            if ($stock !== null) {
                $upd = $this->db->prepare(
                    'UPDATE rewards SET stock = stock - 1 WHERE id = :rid AND stock > 0'
                );
                $upd->execute([':rid' => $rewardId]);
            }

            $this->db->commit();

            return [
                'ok'   => true,
                'data' => [
                    'claimedRewardId' => $rewardId,
                    'claimedTitle'    => $reward['title'],
                    'linkUrl'         => $reward['link_url'],
                    'state'           => $this->listForUser($userId),
                ],
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ==================== BAGIAN ADMIN ====================

    public function listForAdmin(): array {
        $reqMap = $this->getRequirementsMap();

        $rStmt = $this->db->query(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM reward_redemptions rr WHERE rr.reward_id = r.id) AS total_claimed
             FROM rewards r
             ORDER BY r.created_at DESC, r.id ASC'
        );
        $rewards = [];
        foreach ($rStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rid = $r['id'];
            $reqs = $reqMap[$rid] ?? [];
            $primaryReq = $reqs[0] ?? null;

            $rewards[] = [
                'id'               => $rid,
                'title'            => $r['title'],
                'category'         => $r['category'],
                'description'      => $r['description'],
                'icon'             => $r['icon'] ?: '🎁',
                'xpCost'           => (int) $r['xp_cost'],
                'stock'            => $r['stock'] !== null ? (int) $r['stock'] : null,
                'maxClaimsPerUser' => (int) $r['max_claims_per_user'],
                'linkUrl'          => $r['link_url'] ?? '',
                'status'           => $r['status'],
                'totalClaimed'     => (int) $r['total_claimed'],
                'reqType'          => $primaryReq['req_type'] ?? '',
                'reqValue'         => $primaryReq['req_value'] ?? '',
                'reqLabel'         => $primaryReq['label'] ?? '',
            ];
        }

        // Ambil XP Rules dari app_settings
        $xpRules = ['task' => 5, 'challenge' => 80, 'stage' => 25];
        $sStmt = $this->db->query(
            "SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('xp_task', 'xp_challenge', 'xp_stage')"
        );
        foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            if ($s['setting_key'] === 'xp_task') $xpRules['task'] = (int) $s['setting_value'];
            if ($s['setting_key'] === 'xp_challenge') $xpRules['challenge'] = (int) $s['setting_value'];
            if ($s['setting_key'] === 'xp_stage') $xpRules['stage'] = (int) $s['setting_value'];
        }

        // Ambil katalog achievements & challenges untuk opsi syarat di form admin
        $aStmt = $this->db->query(
            'SELECT a.id, a.title, a.icon, a.criteria, a.xp_reward, a.unlock_challenge_id, a.status,
                    c.title AS unlock_challenge_title
             FROM achievements a
             LEFT JOIN challenges c ON c.id = a.unlock_challenge_id
             ORDER BY a.id ASC'
        );
        $achievements = array_map(function ($a) {
            return [
                'id'          => $a['id'],
                'title'       => $a['title'],
                'icon'        => $a['icon'] ?: '🏅',
                'criteria'    => $a['criteria'],
                'xp'          => (int) $a['xp_reward'],
                'unlock'      => $a['unlock_challenge_id'],
                'unlockTitle' => $a['unlock_challenge_title'],
                'status'      => $a['status'],
            ];
        }, $aStmt->fetchAll(PDO::FETCH_ASSOC));

        $cStmt = $this->db->query(
            "SELECT id, title FROM challenges WHERE status = 'active' ORDER BY path_id ASC, stage_number ASC, title ASC"
        );
        $challenges = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'rewards'      => $rewards,
            'xpRules'      => $xpRules,
            'achievements' => $achievements,
            'challenges'   => $challenges,
        ];
    }

    public function saveXpRules(int $task, int $challenge, int $stage): array {
        $stmt = $this->db->prepare(
            'INSERT INTO app_settings (setting_key, setting_value)
             VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ([
            'xp_task'      => (string) max(0, $task),
            'xp_challenge' => (string) max(0, $challenge),
            'xp_stage'     => (string) max(0, $stage),
        ] as $k => $v) {
            $stmt->execute([':k' => $k, ':v' => $v]);
        }

        return ['task' => max(0, $task), 'challenge' => max(0, $challenge), 'stage' => max(0, $stage)];
    }

    public function saveReward(array $input): array {
        $rawId = trim((string) ($input['id'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $category = trim((string) ($input['category'] ?? 'Learning Resource')) ?: 'Learning Resource';
        $description = trim((string) ($input['description'] ?? ''));
        $icon = trim((string) ($input['icon'] ?? '🎁')) ?: '🎁';
        $xpCost = max(0, (int) ($input['xp_cost'] ?? 0));
        $stockRaw = $input['stock'] ?? '';
        $stock = ($stockRaw === '' || $stockRaw === null) ? null : max(0, (int) $stockRaw);
        $maxClaims = max(1, (int) ($input['max_claims_per_user'] ?? 1));
        $linkUrl = trim((string) ($input['link_url'] ?? ''));
        $status = in_array(($input['status'] ?? 'active'), ['active', 'inactive'], true) ? $input['status'] : 'active';

        if ($title === '' || $description === '') {
            return ['ok' => false, 'status' => 400, 'message' => 'Judul dan deskripsi reward wajib diisi.'];
        }

        if ($rawId !== '') {
            if (!preg_match('/^[A-Za-z0-9_-]{1,60}$/', $rawId)) {
                return ['ok' => false, 'status' => 400, 'message' => 'ID reward hanya boleh huruf, angka, tanda hubung, atau underscore.'];
            }
            $id = $rawId;
        } else {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-'));
            $slug = substr($slug ?: 'reward', 0, 44);
            $id = $slug . '-' . bin2hex(random_bytes(3));
        }

        $reqType = trim((string) ($input['req_type'] ?? ''));
        $reqValue = trim((string) ($input['req_value'] ?? ''));
        $reqLabel = trim((string) ($input['req_label'] ?? ''));

        if ($reqType !== '' && !in_array($reqType, ['min_level', 'achievement', 'challenge'], true)) {
            return ['ok' => false, 'status' => 400, 'message' => 'Tipe syarat reward tidak valid.'];
        }
        if ($reqType !== '' && $reqValue === '') {
            return ['ok' => false, 'status' => 400, 'message' => 'Nilai syarat reward wajib diisi jika syarat dipilih.'];
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO rewards (id, title, category, description, icon, xp_cost, stock, max_claims_per_user, link_url, status)
                 VALUES (:id, :title, :category, :description, :icon, :xp_cost, :stock, :max_claims, :link_url, :status)
                 ON DUPLICATE KEY UPDATE
                   title = VALUES(title),
                   category = VALUES(category),
                   description = VALUES(description),
                   icon = VALUES(icon),
                   xp_cost = VALUES(xp_cost),
                   stock = VALUES(stock),
                   max_claims_per_user = VALUES(max_claims_per_user),
                   link_url = VALUES(link_url),
                   status = VALUES(status)'
            );
            $stmt->execute([
                ':id'          => $id,
                ':title'       => $title,
                ':category'    => $category,
                ':description' => $description,
                ':icon'        => $icon,
                ':xp_cost'     => $xpCost,
                ':stock'       => $stock,
                ':max_claims'  => $maxClaims,
                ':link_url'    => $linkUrl !== '' ? $linkUrl : null,
                ':status'      => $status,
            ]);

            $del = $this->db->prepare('DELETE FROM reward_requirements WHERE reward_id = :rid');
            $del->execute([':rid' => $id]);

            if ($reqType !== '') {
                $insReq = $this->db->prepare(
                    'INSERT INTO reward_requirements (reward_id, req_type, req_value, label)
                     VALUES (:rid, :rtype, :rval, :rlabel)'
                );
                $insReq->execute([
                    ':rid'    => $id,
                    ':rtype'  => $reqType,
                    ':rval'   => $reqValue,
                    ':rlabel' => $reqLabel !== '' ? $reqLabel : null,
                ]);
            }

            $this->db->commit();
            return ['ok' => true, 'data' => $this->listForAdmin()];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function toggleRewardStatus(string $rewardId): array {
        $stmt = $this->db->prepare(
            "UPDATE rewards
             SET status = IF(status = 'active', 'inactive', 'active')
             WHERE id = :id"
        );
        $stmt->execute([':id' => $rewardId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'status' => 404, 'message' => 'Reward tidak ditemukan.'];
        }
        return ['ok' => true, 'data' => $this->listForAdmin()];
    }
}