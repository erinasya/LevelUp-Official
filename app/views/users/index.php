<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#CBE7FF">
    <title>Profile & Settings | LevelUp</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/profile.css">
</head>

<body data-page="profile">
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
                <div class="page-heading">
                    <div>
                        <span class="eyebrow">YOUR PERSONAL SPACE</span>
                        <h1>Profile & Settings</h1>
                        <p>
                            Manage preferences and information that support your journey.
                        </p>
                    </div>
                </div>

                <section class="profile-hero card">
                    <div
                        class="profile-avatar"
                        id="profile-avatar"
                        role="img"
                        aria-label="Profile photo"
                    ></div>

                    <div>
                        <span class="badge teal">LEVELUP MEMBER</span>
                        <!-- Menampilkan Nama Lengkap Dinamis dari Database -->
                        <h2 id="profile-heading"><?= htmlspecialchars($user['name'] ?? 'User'); ?></h2>
                        <p id="profile-summary">
                            LevelUp member · Growth at your own pace.
                        </p>
                    </div>

                    <div style="margin-left:auto">
                        <span class="badge lavender" id="profile-level">Level 1</span>
                    </div>
                </section>

                <section class="section grid grid-2">
                    <!-- Form terhubung ke Router index.php rute update-profile -->
                    <form id="profile-form" class="card" action="index.php?page=update-profile" method="POST">
                        <div class="section-head">
                            <div>
                                <span class="eyebrow">PERSONAL INFORMATION</span>
                                <h2>Profile information</h2>
                            </div>
                        </div>

                        <div class="form-grid">
                            <div class="field field-full">
                                <label for="profile-name">Name</label>
                                <!-- Nilai Name terisi otomatis dari Database -->
                                <input 
                                    id="profile-name" 
                                    name="name" 
                                    type="text" 
                                    value="<?= htmlspecialchars($user['name'] ?? ''); ?>" 
                                    required
                                >
                            </div>

                            <div class="field field-full">
                                <label for="profile-email">Email Address</label>
                                <!-- Nilai Email terisi otomatis dari Database -->
                                <input 
                                    id="profile-email" 
                                    name="email" 
                                    type="email" 
                                    value="<?= htmlspecialchars($user['email'] ?? ''); ?>" 
                                    readonly
                                >
                                <span class="hint">
                                    Email address cannot be changed.
                                </span>
                            </div>

                            <div class="field field-full">
                                <label for="profile-bio">Short bio</label>
                                <textarea
                                    id="profile-bio"
                                    placeholder="Tell us about your goals or interests"
                                ></textarea>
                            </div>

                            <div class="field field-full">
                                <label for="profile-goal">Main goal</label>
                                <input
                                    id="profile-goal"
                                    placeholder="Personal development goal"
                                >
                            </div>

                            <div class="field field-full">
                                <label for="profile-time">Available time</label>
                                <select id="profile-time">
                                    <option>10–15 minutes per day</option>
                                    <option>20–30 minutes per day</option>
                                    <option>Several sessions per week</option>
                                </select>
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary"
                            style="margin-top:17px"
                        >
                            Save Changes
                        </button>
                    </form>

                    <aside class="flow">
                        <article class="card">
                            <span class="eyebrow">PREFERENCES</span>
                            <h2>Privacy and preferences</h2>

                            <label class="checkbox-row" style="margin:15px 0">
                                <input type="checkbox" id="profile-public">
                                Show achievements on public profile
                            </label>

                            <label class="checkbox-row" style="margin:15px 0">
                                <input type="checkbox" id="profile-reminders" checked>
                                Enable Reminders
                            </label>

                            <p class="small">
                                Submission and reflection data remain private by default.
                            </p>

                            <button class="btn btn-secondary" id="save-preferences">
                                Save Preferences
                            </button>
                        </article>

                        <article class="card card-yellow">
                            <h3>Account</h3>
                            <p class="small">
                                You are signed in to LevelUp.
                            </p>
                            <a href="index.php?page=logout" class="btn btn-dark">
                                Sign out of LevelUp ↗
                            </a>
                        </article>
                    </aside>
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
    <!-- Dimatikan sementara agar form tidak dicegat LocalStorage dan data PHP dari database tidak tertimpa -->
    <!-- <script defer src="js/profile.js"></script> -->
</body>
</html>