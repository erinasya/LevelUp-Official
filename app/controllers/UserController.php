<?php
// File: app/controllers/UserController.php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/UserModel.php';

class UserController {
    private $userModel;

    public function __construct() {
        $database = new Database();
        $db = $database->getConnection();
        $this->userModel = new UserModel($db);
    }

    // Helper: memastikan session aktif
    private function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    // Helper: wajib login untuk halaman terproteksi
    private function requireLogin() {
        $this->startSession();
        if (empty($_SESSION['user_id'])) {
            header("Location: index.php?page=login");
            exit;
        }
    }

    // Helper: jika sudah login, tidak perlu buka halaman login/register lagi
    private function redirectIfLoggedIn() {
        $this->startSession();
        if (!empty($_SESSION['user_id'])) {
            header("Location: index.php?page=home");
            exit;
        }
    }

    // Menampilkan halaman profil user
    public function index() {
        $this->requireLogin();

        $userId = $_SESSION['user_id'];
        $user = $this->userModel->getUserProfile($userId);

        $viewPath = __DIR__ . '/../views/users/index.php';
        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            echo "Error: File view tidak ditemukan.";
        }
    }

    // Menambah akun baru (tetap dipertahankan untuk kompatibilitas)
    public function store() {
        $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name     = trim($_POST['name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (!empty($name) && !empty($email) && !empty($password)) {
                $this->userModel->createUser($name, $email, $password);
            }
        }
        header("Location: index.php?page=users");
        exit;
    }

    // Memperbarui nama profil pengguna
    public function update() {
        $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userId = $_SESSION['user_id'];
            $name   = trim($_POST['name'] ?? '');

            if (!empty($name)) {
                $this->userModel->updateProfile($userId, $name);
                $_SESSION['user_name'] = $name;
            }
        }
        header("Location: index.php?page=users");
        exit;
    }

    // Menampilkan halaman formulir login
    public function showLogin() {
        $this->redirectIfLoggedIn();

        $error = $_SESSION['login_error'] ?? '';
        $success = $_SESSION['register_success'] ?? '';
        unset($_SESSION['login_error'], $_SESSION['register_success']);

        $viewPath = __DIR__ . '/../views/auth/login.php';
        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            echo "Error: File view app/views/auth/login.php belum dibuat.";
        }
    }

    // Memproses data login dari form dan memvalidasi ke database
    public function processLogin() {
        $this->startSession();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email    = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            $user = $this->userModel->findByEmail($email);

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']    = $user['id'];
                $_SESSION['user_name']  = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role']  = $user['role'] ?? 'user';

                header("Location: index.php?page=home");
                exit;
            } else {
                $_SESSION['login_error'] = "Email atau password tidak cocok.";
                header("Location: index.php?page=login");
                exit;
            }
        }

        header("Location: index.php?page=login");
        exit;
    }

    // Menampilkan halaman pendaftaran akun baru
    public function showRegister() {
        $this->redirectIfLoggedIn();

        $error = $_SESSION['register_error'] ?? '';
        unset($_SESSION['register_error']);

        $viewPath = __DIR__ . '/../views/auth/register.php';
        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            echo "Error: File view app/views/auth/register.php belum dibuat.";
        }
    }

    // Memproses pendaftaran akun baru ke database
    public function processRegister() {
        $this->startSession();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name            = trim($_POST['name'] ?? '');
            $email           = trim($_POST['email'] ?? '');
            $password        = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($name) || empty($email) || empty($password)) {
                $_SESSION['register_error'] = "Semua kolom wajib diisi.";
                header("Location: index.php?page=register");
                exit;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['register_error'] = "Format email tidak valid.";
                header("Location: index.php?page=register");
                exit;
            }

            if (strlen($password) < 6) {
                $_SESSION['register_error'] = "Password minimal 6 karakter.";
                header("Location: index.php?page=register");
                exit;
            }

            if ($password !== $confirmPassword) {
                $_SESSION['register_error'] = "Konfirmasi password tidak cocok.";
                header("Location: index.php?page=register");
                exit;
            }

            if ($this->userModel->findByEmail($email)) {
                $_SESSION['register_error'] = "Email sudah terdaftar. Silakan login.";
                header("Location: index.php?page=register");
                exit;
            }

            $created = $this->userModel->createUser($name, $email, $password);

            if ($created) {
                $_SESSION['register_success'] = "Akun berhasil dibuat! Silakan login.";
                header("Location: index.php?page=login");
                exit;
            } else {
                $_SESSION['register_error'] = "Gagal mendaftarkan akun. Coba lagi.";
                header("Location: index.php?page=register");
                exit;
            }
        }

        header("Location: index.php?page=register");
        exit;
    }

    // Mengakhiri sesi (logout)
    public function logout() {
        $this->startSession();
        session_unset();
        session_destroy();

        header("Location: index.php?page=login");
        exit;
    }

    // Menampilkan halaman beranda/dashboard
    public function home() {
        $this->requireLogin();

        $viewPath = __DIR__ . '/../views/home/index.php';
        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            echo "File view app/views/home/index.php belum ditemukan.";
        }
    }
}