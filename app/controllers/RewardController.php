<?php
require_once __DIR__ . '/../models/RewardModel.php';

class RewardController {
    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function respond(int $code, array $payload): void {
        http_response_code($code);
        echo json_encode($payload);
    }

    public function handleRequest(): void {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }
        $userId = (int) $userId;

        try {
            $model = new RewardModel();
            $method = $_SERVER['REQUEST_METHOD'];

            if ($method === 'GET') {
                $this->respond(200, ['success' => true, 'data' => $model->listForUser($userId)]);
            } elseif ($method === 'POST') {
                $input = json_decode((string) file_get_contents('php://input'), true);
                if (!is_array($input)) {
                    $this->respond(400, ['success' => false, 'message' => 'Data permintaan tidak valid.']);
                    return;
                }

                $rewardId = $input['reward_id'] ?? null;
                if (!is_string($rewardId) || !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $rewardId)) {
                    $this->respond(400, ['success' => false, 'message' => 'ID reward tidak valid.']);
                    return;
                }

                $result = $model->claim($userId, $rewardId);
                if (!$result['ok']) {
                    $this->respond($result['status'], ['success' => false, 'message' => $result['message']]);
                    return;
                }

                $this->respond(200, [
                    'success' => true,
                    'message' => 'Reward berhasil diklaim!',
                    'data'    => $result['data'],
                ]);
            } else {
                header('Allow: GET, POST');
                $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
            }
        } catch (Throwable $e) {
            error_log('LevelUp rewards error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }

    public function handleAdminRequest(): void {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }
        $userId = (int) $userId;

        try {
            $model = new RewardModel();
            if (!$model->isAdmin($userId)) {
                $this->respond(403, ['success' => false, 'message' => 'Akses ditolak. Khusus admin.']);
                return;
            }

            $method = $_SERVER['REQUEST_METHOD'];
            if ($method === 'GET') {
                $this->respond(200, ['success' => true, 'data' => $model->listForAdmin()]);
                return;
            }

            if ($method !== 'POST') {
                header('Allow: GET, POST');
                $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
                return;
            }

            $input = json_decode((string) file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $this->respond(400, ['success' => false, 'message' => 'Data permintaan tidak valid.']);
                return;
            }

            $action = $input['action'] ?? '';
            if ($action === 'save_xp_rules') {
                $saved = $model->saveXpRules(
                    (int) ($input['task'] ?? 5),
                    (int) ($input['challenge'] ?? 80),
                    (int) ($input['stage'] ?? 25)
                );
                $this->respond(200, [
                    'success' => true,
                    'message' => 'Aturan XP berhasil disimpan ke database.',
                    'data'    => $saved,
                ]);
            } elseif ($action === 'save_reward') {
                $result = $model->saveReward($input);
                if (!$result['ok']) {
                    $this->respond($result['status'], ['success' => false, 'message' => $result['message']]);
                    return;
                }
                $this->respond(200, [
                    'success' => true,
                    'message' => 'Aturan reward berhasil disimpan.',
                    'data'    => $result['data'],
                ]);
            } elseif ($action === 'toggle_status') {
                $rid = (string) ($input['id'] ?? '');
                if (!preg_match('/^[A-Za-z0-9_-]{1,60}$/', $rid)) {
                    $this->respond(400, ['success' => false, 'message' => 'ID reward tidak valid.']);
                    return;
                }
                $result = $model->toggleRewardStatus($rid);
                if (!$result['ok']) {
                    $this->respond($result['status'], ['success' => false, 'message' => $result['message']]);
                    return;
                }
                $this->respond(200, [
                    'success' => true,
                    'message' => 'Status reward diperbarui.',
                    'data'    => $result['data'],
                ]);
            } else {
                $this->respond(400, ['success' => false, 'message' => 'Aksi tidak dikenali.']);
            }
        } catch (Throwable $e) {
            error_log('LevelUp admin rewards error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }
}