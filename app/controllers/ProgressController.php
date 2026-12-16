<?php
require_once __DIR__ . '/../models/ProgressModel.php';

class ProgressController {
    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function respond(int $code, array $payload): void {
        http_response_code($code);
        echo json_encode($payload);
    }

    /** GET: total XP, level, dan achievement milik user yang sedang login. */
    public function handleRequest(): void {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            header('Allow: GET');
            $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
            return;
        }

        try {
            $model = new ProgressModel();
            $this->respond(200, ['success' => true, 'data' => $model->getSummary((int) $userId)]);
        } catch (Throwable $e) {
            error_log('LevelUp progress error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }
}
