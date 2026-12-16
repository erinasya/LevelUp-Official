<?php
require_once __DIR__ . '/../models/EnrollmentModel.php';

class EnrollmentController {
    private $model;

    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $this->model = new EnrollmentModel();
    }

    public function handleRequest() {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Unauthorized. Silakan login terlebih dahulu.'
            ]);
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'];
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

        if ($method === 'GET') {
            $this->index($userId);
        } elseif ($method === 'PUT' || $method === 'PATCH' || ($method === 'POST' && ($input['action'] ?? '') === 'update')) {
            $this->update($userId, $input);
        } elseif ($method === 'POST') {
            $this->store($userId, $input);
        } else {
            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }
    }

    private function index($userId) {
        try {
            $enrollments = $this->model->getByUserId($userId);
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'data' => $enrollments
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal mengambil data enrollments: ' . $e->getMessage()
            ]);
        }
    }

    private function store($userId, $input) {
        try {
            $challengeId = $input['challenge_id'] ?? null;
            if (!$challengeId) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'challenge_id wajib diisi.'
                ]);
                return;
            }

            $result = $this->model->create($userId, $challengeId);

            http_response_code($result['already_exists'] ? 200 : 201);
            echo json_encode([
                'success' => true,
                'already_exists' => $result['already_exists'],
                'message' => $result['already_exists']
                    ? 'Kamu sudah terdaftar di challenge ini.'
                    : 'Berhasil bergabung ke challenge.',
                'data' => $result['data']
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal menyimpan enrollment: ' . $e->getMessage()
            ]);
        }
    }

    private function update($userId, $input) {
        try {
            $challengeId = $input['challenge_id'] ?? null;
            if (!$challengeId) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'challenge_id wajib diisi.'
                ]);
                return;
            }

            $updated = $this->model->updateProgress($userId, $challengeId, $input);

            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Progress checklist berhasil diperbarui.',
                'data' => $updated
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal memperbarui progress: ' . $e->getMessage()
            ]);
        }
    }
}