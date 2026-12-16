<?php
// File: index.php
require_once __DIR__ . '/app/controllers/UserController.php';

$controller = new UserController();

/**
 * Helper MVC untuk render halaman fitur dengan proteksi sesi PHP,
 * sinkronisasi data user ke JS, dan pengalihan link .html ke router MVC.
 */
function renderFeaturePage($page) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['user_id'])) {
        header("Location: index.php?page=login");
        exit();
    }

    // kalau udah dipindah ke app/views/pages/{page}.php, otomatis pakai file PHP tersebut
    $phpView = __DIR__ . "/app/views/pages/{$page}.php";
    if (file_exists($phpView)) {
        require $phpView;
        return;
    }

    // Ambil template halaman fitur yang sudah ada
    $htmlFile = __DIR__ . "/{$page}.html";
    if (!file_exists($htmlFile)) {
        http_response_code(404);
        echo "<h2>404 - Halaman tidak ditemukan</h2><a href='index.php?page=home'>Kembali ke Beranda</a>";
        return;
    }

    $html = file_get_contents($htmlFile);

    // Kirim data sesi PHP ke JS sebelum script defer dijalanin
    $phpUserData = json_encode([
        'userId' => $_SESSION['user_id'],
        'name'   => $_SESSION['user_name'] ?? 'Adventurer',
        'email'  => $_SESSION['user_email'] ?? '',
        'role'   => $_SESSION['user_role'] ?? 'user',
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

    $bridgeScript = "<script>window.PHP_USER = {$phpUserData};</script>\n</head>";
    $html = str_replace('</head>', $bridgeScript, $html);

    // Ubah link statis href="nama.html" menjadi href="index.php?page=nama"
    $html = preg_replace_callback(
        '/href=(["\'])([a-z0-9-]+)\.html(?:\?([^"\']*))?\1/i',
        function ($matches) {
            $quote = $matches[1];
            $target = strtolower($matches[2]);
            if ($target === 'dashboard') {
                $target = 'home';
            }
            $query = !empty($matches[3]) ? '&' . $matches[3] : '';
            return "href={$quote}index.php?page={$target}{$query}{$quote}";
        },
        $html
    );

    echo $html;
}

// Ambil nilai '?page=' dari URL, default ke 'home'
$page = $_GET['page'] ?? 'home';

switch ($page) {
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $controller->processLogin();
        } else {
            $controller->showLogin();
        }
        break;

    case 'register':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $controller->processRegister();
        } else {
            $controller->showRegister();
        }
        break;

    case 'logout':
        $controller->logout();
        break;

    case 'users':
        $controller->index();
        break;

    case 'update-profile':
        $controller->update();
        break;

    case 'dashboard':
    case 'home':
        $controller->home();
        break;

    case 'progress':
    case 'challenges':
    case 'challenge-detail':
    case 'challenge-session':
    case 'achievements':
    case 'benefit-hub':
    case 'growth-insights':
    case 'growth-plan':
    case 'growth-path':
    case 'proof-submission':
    case 'submission-status':
    case 'profile':
    case 'onboarding':
        renderFeaturePage($page);
        break;

    // --- API Endpoints MVC ---
    case 'api-enrollments':
        require_once __DIR__ . '/app/controllers/EnrollmentController.php';
        $enrollmentController = new EnrollmentController();
        $enrollmentController->handleRequest();
        exit;

    case 'api-session-notes':
        require_once __DIR__ . '/app/controllers/SessionNoteController.php';
        $noteController = new SessionNoteController();
        $noteController->handleRequest();
        exit;
    
        case 'api-submissions':
        require_once __DIR__ . '/app/controllers/SubmissionController.php';
        $submissionController = new SubmissionController();
        $submissionController->handleRequest();
        exit;

    case 'api-admin-submissions':
        require_once __DIR__ . '/app/controllers/SubmissionController.php';
        $adminSubmissionController = new SubmissionController();
        $adminSubmissionController->handleAdminRequest();
        exit;
    
    case 'api-progress':
        require_once __DIR__ . '/app/controllers/ProgressController.php';
        $progressController = new ProgressController();
        $progressController->handleRequest();
        exit;

    case 'api-challenges':
        require_once __DIR__ . '/app/controllers/ChallengeController.php';
        $challengeController = new ChallengeController();
        $challengeController->handleRequest();
        exit;

    case 'api-growth-paths':
        require_once __DIR__ . '/app/controllers/GrowthPathController.php';
        $growthPathController = new GrowthPathController();
        $growthPathController->handleRequest();
        exit;

    case 'api-rewards':
        require_once __DIR__ . '/app/controllers/RewardController.php';
        $rewardController = new RewardController();
        $rewardController->handleRequest();
        exit;

    case 'api-admin-rewards':
        require_once __DIR__ . '/app/controllers/RewardController.php';
        $adminRewardController = new RewardController();
        $adminRewardController->handleAdminRequest();
        exit;

    case 'api-profile':
        require_once __DIR__ . '/app/controllers/ProfileController.php';
        (new ProfileController())->handleRequest();
        exit;

    case 'api-review-history':
        require_once __DIR__ . '/app/controllers/SubmissionController.php';
        $reviewHistoryController = new SubmissionController();
        $reviewHistoryController->handleReviewHistoryRequest();
        exit;

    default:
        http_response_code(404);
        echo "<h2>404 - Halaman tidak ditemukan</h2><a href='index.php?page=home'>Kembali ke Beranda</a>";
        break;
}