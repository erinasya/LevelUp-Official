<?php
// File: app/controllers/GrowthPathController.php
require_once __DIR__ . '/../models/GrowthPathModel.php';

class GrowthPathController
{
    private GrowthPathModel $model;

    public function __construct()
    {
        $this->model = new GrowthPathModel();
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
                        'success' => (bool)$item,
                        'path'    => $item,
                    ]);
                    return;
                }

                $items = $this->model->getAll(
                    $_GET['status'] ?? null,
                    $_GET['q'] ?? null
                );
                echo json_encode([
                    'success' => true,
                    'paths'   => $items,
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

            $saved = $this->model->save($input);
            echo json_encode([
                'success' => true,
                'path'    => $saved,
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