<?php
// File: app/controllers/ChallengeController.php
require_once __DIR__ . '/../models/ChallengeModel.php';

class ChallengeController
{
    private ChallengeModel $model;

    public function __construct()
    {
        $this->model = new ChallengeModel();
    }

    public function handleRequest(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                if (!empty($_GET['id'])) {
                    $item = $this->model->getById((string)$_GET['id']);
                    echo json_encode([
                        'success'   => (bool)$item,
                        'challenge' => $item,
                    ]);
                    return;
                }

                $items = $this->model->getAll(
                    $_GET['status'] ?? null,
                    $_GET['category'] ?? null,
                    $_GET['q'] ?? null
                );
                echo json_encode([
                    'success'    => true,
                    'challenges' => $items,
                ]);
                return;
            }

            $role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';
            if ($role !== 'admin') {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Admin access required.',
                ]);
                return;
            }

            $raw = file_get_contents('php://input');
            $input = json_decode($raw, true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            if (($input['action'] ?? '') === 'toggle-status') {
                $updated = $this->model->toggleStatus((string)($input['id'] ?? ''));
                echo json_encode([
                    'success'   => (bool)$updated,
                    'challenge' => $updated,
                ]);
                return;
            }

            $saved = $this->model->save($input);
            echo json_encode([
                'success'   => true,
                'challenge' => $saved,
            ]);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }
}