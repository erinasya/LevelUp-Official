<?php
// Pastikan session menyala
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Jika belum login, lempar ke halaman login router
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php?page=login");
    exit();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#CBE7FF">
    <title>Dashboard | LevelUp</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/dashboard.css">

    <!-- Kirim data sesi PHP ke JS agar auth.js & ui.js sinkron -->
    <script>
        window.PHP_USER = <?= json_encode([
            'userId' => $_SESSION['user_id'] ?? null,
            'name'   => $_SESSION['user_name'] ?? 'Adventurer',
            'email'  => $_SESSION['user_email'] ?? '',
            'role'   => $_SESSION['user_role'] ?? 'user'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
</head>

<body data-page="dashboard" data-require-role="user">
    <div class="app-frame">
        <div class="app-surface">
            <header
                class="topbar"
                id="site-header"
                aria-label="LevelUp navigation"
            ></header>

            <aside
                id="app-sidebar"
                class="hidden"
                aria-hidden="true"
            ></aside>

            <main class="page-content" id="page-content">
                <section class="welcome-banner card">
                    <div>
                        <span class="eyebrow">YOUR GROWTH SPACE</span>
                        <h1>Hello, <span data-user-name><?= htmlspecialchars($_SESSION['user_name'] ?? 'Adventurer'); ?></span>! <span>✦</span></h1>
                        <p>
                            Every small step is progress. Keep building on the good things you've started.
                        </p>
                        <a class="btn btn-dark" href="index.php?page=progress">
                            Continue your progress
                        </a>
                    </div>
                </section>

                <section class="section grid grid-4" id="dashboard-stats">
                    <article class="card stat-card card-yellow">
                        <div class="stat-top">
                            <span class="stat-label">CHALLENGES COMPLETED</span>
                            <span class="stat-icon">✦</span>
                        </div>
                        <div class="stat-value" data-stat="completed">0</div>
                        <span class="small muted">Achievements unlocked</span>
                    </article>

                    <article class="card stat-card card-blue">
                        <div class="stat-top">
                            <span class="stat-label">CURRENTLY ACTIVE</span>
                            <span class="stat-icon">◷</span>
                        </div>
                        <div class="stat-value" data-stat="active">0</div>
                        <span class="small muted">Challenges in progress</span>
                    </article>

                    <article class="card stat-card card-lavender">
                        <div class="stat-top">
                            <span class="stat-label">ACHIEVEMENT</span>
                            <span class="stat-icon">🏅</span>
                        </div>
                        <div class="stat-value" data-stat="achievements">0</div>
                        <span class="small muted">Milestones earned</span>
                    </article>

                    <article class="card stat-card card-green">
                        <div class="stat-top">
                            <span class="stat-label">TOTAL XP</span>
                            <span class="stat-icon">↗</span>
                        </div>
                        <div class="stat-value" data-stat="xp">0</div>
                        <span class="small muted">Growth Points</span>
                    </article>
                </section>

                <section class="section hero-row">
                    <article class="card">
                        <div class="section-head">
                            <div>
                                <span class="eyebrow">YOUR CURRENT PATH</span>
                                <h2>The journey you're building</h2>
                                <p>Focus on the next small step.</p>
                            </div>
                            <a class="link" href="index.php?page=growth-plan">View all ↗</a>
                        </div>

                        <div id="dashboard-path"></div>
                    </article>

                    <article class="card card-dark">
                        <span class="eyebrow">NEXT SMALL STEP</span>
                        <h2 style="margin-top:10px">
                            Progress matters more than perfection.
                        </h2>
                        <p>
                            Small, consistent sessions are easier to sustain than unrealistic big changes.
                        </p>
                        <div style="margin-top:22px">
                            <a class="btn btn-yellow" href="index.php?page=challenges">
                                Find a challenge ↗
                            </a>
                        </div>
                    </article>
                </section>

                <section class="section">
                    <div class="section-head">
                        <div>
                            <span class="eyebrow">PICK UP WHERE YOU LEFT OFF</span>
                            <h2>Continue your challenge</h2>
                            <p>Challenges you've already started.</p>
                        </div>
                        <a class="link" href="index.php?page=progress">All progress ↗</a>
                    </div>

                    <div class="challenge-grid" id="dashboard-active"></div>
                </section>

                <section class="section">
                    <div class="section-head">
                        <div>
                            <span class="eyebrow">A GOOD NEXT STEP</span>
                            <h2>Recommendations for you</h2>
                            <p>Chosen based on your goals and Growth Path.</p>
                        </div>
                        <a class="link" href="index.php?page=challenges">Explore all ↗</a>
                    </div>

                    <div class="challenge-grid" id="dashboard-recommended"></div>
                </section>

                <section class="section dashboard-lower">
                    <article class="card">
                        <div class="section-head">
                            <div>
                                <span class="eyebrow">RECENT MILESTONES</span>
                                <h2>Latest achievements</h2>
                            </div>
                            <a class="link" href="index.php?page=achievements">View all</a>
                        </div>

                        <div id="dashboard-achievements"></div>
                    </article>

                    <article class="card card-lavender">
                        <span class="eyebrow">A NOTE FOR YOU</span>
                        <p class="dashboard-quote">
                            “You don't have to sprint every day. What matters is knowing where you're headed.”
                        </p>
                        <a href="index.php?page=growth-insights" class="btn btn-dark">
                            View Growth Insights ↗
                        </a>
                    </article>
                </section>
            </main>

            <footer class="app-footer"></footer>
        </div>

        <div class="app-main-footer">
            LevelUp · Growth at your own pace.
        </div>
    </div>

    <div
        class="toast-root"
        id="toast-root"
        aria-live="polite"
    ></div>

    <script defer src="js/storage.js"></script>
    <script defer src="js/data.js"></script>
    <script defer src="js/auth.js"></script>
    <script defer src="js/ui.js"></script>
    <script defer src="js/progression.js"></script>
    <script defer src="js/dashboard.js"></script>
</body>
</html>