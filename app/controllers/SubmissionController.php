<?php
require_once __DIR__ . '/../models/SubmissionModel.php';

class SubmissionController {
    private const MAX_BYTES = 5242880; // 5 MB (kesepakatan kelompok)

    // ekstensi => [mime yang diizinkan, content-type saat diunduh]
    private const ALLOWED = [
        'jpg'  => ['image/jpeg', 'image/jpeg'],
        'jpeg' => ['image/jpeg', 'image/jpeg'],
        'png'  => ['image/png', 'image/png'],
        'pdf'  => ['application/pdf', 'application/pdf'],
    ];

    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function respond(int $code, array $payload): void {
        http_response_code($code);
        echo json_encode($payload);
    }

    private function strLen(string $s): int {
        return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
    }

    private function uploadDir(): string {
        return dirname(__DIR__, 2) . '/uploads';
    }

    public function handleRequest(): void {
        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            header('Content-Type: application/json; charset=utf-8');
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }
        $userId = (int) $userId;
        $method = $_SERVER['REQUEST_METHOD'];

        try {
            if ($method === 'GET' && ($_GET['action'] ?? '') === 'file') {
                $this->serveFile($userId);
                return;
            }

            header('Content-Type: application/json; charset=utf-8');

            if ($method === 'GET') {
                $this->index($userId);
            } elseif ($method === 'POST') {
                $this->store($userId);
            } else {
                header('Allow: GET, POST');
                $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
            }
        } catch (Throwable $e) {
            error_log('LevelUp submission error: ' . $e->getMessage());
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }

    private function validId($id): bool {
        return is_string($id) && preg_match('/^[1-9][0-9]{0,19}$/', $id) === 1;
    }

    private function index(int $userId): void {
        $id = $_GET['id'] ?? null;
        if ($id !== null && !$this->validId($id)) {
            $this->respond(400, ['success' => false, 'message' => 'ID submission tidak valid.']);
            return;
        }

        $model = new SubmissionModel();
        $rows = $model->getByUser($userId, $id);

        if ($id !== null && !$rows) {
            $this->respond(404, ['success' => false, 'message' => 'Submission tidak ditemukan.']);
            return;
        }

        $this->respond(200, ['success' => true, 'data' => $rows]);
    }

    private function store(int $userId): void {
        // Kalau ukuran request melebihi post_max_size, PHP mengosongkan $_POST dan $_FILES tanpa error
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->respond(413, ['success' => false, 'message' => 'Ukuran file melebihi batas server (maksimal 5 MB).']);
            return;
        }

        $challengeId = $_POST['challenge_id'] ?? null;
        $reflectionRaw = $_POST['reflection'] ?? null;
        $extraRaw = $_POST['extra_text'] ?? '';

        if (
            !is_string($challengeId) || !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $challengeId) ||
            !is_string($reflectionRaw) || !is_string($extraRaw)
        ) {
            $this->respond(400, ['success' => false, 'message' => 'Data submission tidak valid.']);
            return;
        }

        $reflection = trim($reflectionRaw);
        $extra = trim($extraRaw);

        if ($this->strLen($reflection) < 10 || $this->strLen($reflection) > 10000 || $this->strLen($extra) > 2000) {
            $this->respond(400, ['success' => false, 'message' => 'Refleksi minimal 10 karakter dan catatan tambahan maksimal 2000 karakter.']);
            return;
        }

        // ---- Validasi file ----
        $file = $_FILES['proof_file'] ?? null;
        if (!is_array($file) || is_array($file['error'] ?? null)) {
            $this->respond(400, ['success' => false, 'message' => 'File bukti wajib diunggah.']);
            return;
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                $this->respond(400, ['success' => false, 'message' => 'File bukti wajib diunggah.']);
                return;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $this->respond(413, ['success' => false, 'message' => 'Ukuran file melebihi batas (maksimal 5 MB).']);
                return;
            default:
                $this->respond(400, ['success' => false, 'message' => 'Upload file gagal. Coba lagi.']);
                return;
        }

        if ((int) $file['size'] <= 0) {
            $this->respond(400, ['success' => false, 'message' => 'File kosong tidak bisa dikirim.']);
            return;
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            $this->respond(413, ['success' => false, 'message' => 'Ukuran file melebihi batas (maksimal 5 MB).']);
            return;
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            $this->respond(400, ['success' => false, 'message' => 'Upload file tidak valid.']);
            return;
        }

        $originalName = basename(str_replace('\\', '/', (string) $file['name']));
        $originalName = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $originalName));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!isset(self::ALLOWED[$ext])) {
            $this->respond(415, ['success' => false, 'message' => 'Format file tidak diizinkan. Gunakan JPG, PNG, atau PDF.']);
            return;
        }

        if (!class_exists('finfo')) {
            error_log('LevelUp: ekstensi PHP fileinfo tidak aktif.');
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
            return;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if ($mime !== self::ALLOWED[$ext][0]) {
            $this->respond(415, ['success' => false, 'message' => 'Isi file tidak sesuai dengan format yang diizinkan.']);
            return;
        }

        if (function_exists('mb_substr')) {
            $originalName = mb_substr($originalName, 0, 200, 'UTF-8');
        } else {
            $originalName = substr($originalName, 0, 200);
        }

        // ---- Simpan file fisik dengan nama acak ----
        $dir = $this->uploadDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            error_log('LevelUp: folder uploads tidak bisa dibuat.');
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
            return;
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $target = $dir . '/' . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            error_log('LevelUp: move_uploaded_file gagal.');
            $this->respond(500, ['success' => false, 'message' => 'File gagal disimpan.']);
            return;
        }
        @chmod($target, 0644);

        // ---- Simpan ke database; kalau gagal, hapus file fisiknya ----
        try {
            $model = new SubmissionModel();
            $result = $model->create(
                $userId, $challengeId, $reflection, $extra,
                $originalName, $storedName, 'uploads/' . $storedName
            );
        } catch (Throwable $e) {
            @unlink($target);
            throw $e;
        }

        if (!$result['ok']) {
            @unlink($target);
            $this->respond($result['status'], ['success' => false, 'message' => $result['message']]);
            return;
        }

        $this->respond(201, [
            'success' => true,
            'message' => 'Bukti berhasil dikirim.',
            'data' => $result['data'],
        ]);
    }

    /** Unduh/lihat file bukti. Hanya pemilik atau admin. */
    private function serveFile(int $userId): void {
        $id = $_GET['id'] ?? null;
        if (!$this->validId($id)) {
            header('Content-Type: application/json; charset=utf-8');
            $this->respond(400, ['success' => false, 'message' => 'ID submission tidak valid.']);
            return;
        }

        $model = new SubmissionModel();
        $info = $model->getFileInfo($id);
        $isAdmin = $model->isAdmin($userId);

        $allowed = $info && $info['stored_path'] !== null &&
                   ((int) $info['user_id'] === $userId || $isAdmin);

        $path = false;
        if ($allowed) {
            $root = realpath($this->uploadDir());
            $path = realpath(dirname(__DIR__, 2) . '/' . $info['stored_path']);
            if (!$root || !$path || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
                $path = false;
            }
        }

        if (!$path) {
            // 404 untuk semua kasus agar keberadaan file orang lain tidak bocor
            header('Content-Type: application/json; charset=utf-8');
            $this->respond(404, ['success' => false, 'message' => 'File tidak ditemukan.']);
            return;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $contentType = self::ALLOWED[$ext][1] ?? 'application/octet-stream';
        $forceInline = ($_GET['inline'] ?? '') === '1';
        $inline = in_array($ext, ['jpg', 'jpeg', 'png'], true) || ($forceInline && $ext === 'pdf');
        $downloadName = $info['original_filename'] ?: basename($path);

        session_write_close();
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        if ($ext !== 'pdf') {
            header("Content-Security-Policy: default-src 'none'");
        }
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($downloadName));
        readfile($path);
    }

    // ==================== BAGIAN ADMIN ====================

    /** Endpoint admin: GET daftar/detail, POST keputusan approve/reject. */
    public function handleAdminRequest(): void {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }
        $userId = (int) $userId;

        try {
            $model = new SubmissionModel();

            // Role dicek ke database, bukan hanya dari session atau JavaScript
            if (!$model->isAdmin($userId)) {
                $this->respond(403, ['success' => false, 'message' => 'Akses ditolak. Khusus admin.']);
                return;
            }

            $method = $_SERVER['REQUEST_METHOD'];
            if ($method === 'GET') {
                $this->adminIndex($model);
            } elseif ($method === 'POST') {
                $this->adminReview($model, $userId);
            } else {
                header('Allow: GET, POST');
                $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
            }
        } catch (Throwable $e) {
            error_log('LevelUp admin submission error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }

    private function adminIndex(SubmissionModel $model): void {
        $id = $_GET['id'] ?? null;

        if ($id === null) {
            $this->respond(200, ['success' => true, 'data' => $model->listForAdmin()]);
            return;
        }

        if (!$this->validId($id)) {
            $this->respond(400, ['success' => false, 'message' => 'ID submission tidak valid.']);
            return;
        }

        $row = $model->getForAdmin($id);
        if (!$row) {
            $this->respond(404, ['success' => false, 'message' => 'Submission tidak ditemukan.']);
            return;
        }

        $this->respond(200, ['success' => true, 'data' => $row]);
    }

    private function adminReview(SubmissionModel $model, int $adminId): void {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > 8192) {
            $this->respond(413, ['success' => false, 'message' => 'Permintaan terlalu besar.']);
            return;
        }

        $input = json_decode($raw, true);
        if (!is_array($input)) {
            $this->respond(400, ['success' => false, 'message' => 'Data keputusan tidak valid.']);
            return;
        }

        $sid = $input['submission_id'] ?? null;
        if (is_int($sid)) {
            $sid = (string) $sid;
        }
        $decision = $input['decision'] ?? null;
        $reasonRaw = $input['reason'] ?? '';

        if (!$this->validId($sid) || !in_array($decision, ['approved', 'rejected'], true) || !is_string($reasonRaw)) {
            $this->respond(400, ['success' => false, 'message' => 'Data keputusan tidak valid.']);
            return;
        }

        $reason = trim($reasonRaw);
        if ($this->strLen($reason) > 2000) {
            $this->respond(400, ['success' => false, 'message' => 'Alasan maksimal 2000 karakter.']);
            return;
        }
        if ($decision === 'rejected' && $reason === '') {
            $this->respond(400, ['success' => false, 'message' => 'Alasan wajib diisi saat menolak submission.']);
            return;
        }
        if ($decision === 'approved' && $reason === '') {
            $reason = 'Submission meets the criteria.';
        }

        $result = $model->review((int) $sid, $adminId, $decision, $reason);

        if (!$result['ok']) {
            $this->respond($result['status'], ['success' => false, 'message' => $result['message']]);
            return;
        }

        $this->respond(200, [
            'success' => true,
            'message' => $decision === 'approved' ? 'Submission disetujui.' : 'Submission ditolak.',
            'data' => $result['data'],
        ]);
    }

    /** Endpoint admin: GET daftar riwayat keputusan dari tabel review_history. */
    public function handleReviewHistoryRequest(): void {
        header('Content-Type: application/json; charset=utf-8');

        $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
        if (!$userId) {
            $this->respond(401, ['success' => false, 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
            return;
        }

        try {
            $model = new SubmissionModel();
            if (!$model->isAdmin((int) $userId)) {
                $this->respond(403, ['success' => false, 'message' => 'Akses ditolak. Khusus admin.']);
                return;
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                header('Allow: GET');
                $this->respond(405, ['success' => false, 'message' => 'Method not allowed']);
                return;
            }

            $this->respond(200, ['success' => true, 'data' => $model->listReviewHistory()]);
        } catch (Throwable $e) {
            error_log('LevelUp review history error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
        }
    }
}