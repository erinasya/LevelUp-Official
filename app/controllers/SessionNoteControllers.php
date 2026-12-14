<?php
require_once __DIR__ . '/../models/SessionNoteModel.php';

class SessionNoteController {
    private $model;

    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $this->model = new SessionNoteModel();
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

        if ($method === 'GET') {
            $this->index($userId);
        } elseif ($method === 'POST') {
            $this->store($userId);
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
            $challengeId = $_GET['challenge_id'] ?? null;
            $notes = $this->model->getByUser($userId, $challengeId);

            http_response_code(200);
            echo json_encode([
                'success' => true,
                'data' => $notes
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal mengambil catatan sesi: ' . $e->getMessage()
            ]);
        }
    }

    private function store($userId) {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $challengeId = $input['challenge_id'] ?? null;
            $noteText = trim($input['note'] ?? ($input['content'] ?? ''));
            $sessionDay = $input['session_day'] ?? 1;

            if ($noteText === '') {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Isi catatan tidak boleh kosong.'
                ]);
                return;
            }

            $saved = $this->model->create($userId, $challengeId, $noteText, $sessionDay);

            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => 'Catatan berhasil disimpan ke database.',
                'data' => $saved
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal menyimpan catatan: ' . $e->getMessage()
            ]);
        }
    }
}