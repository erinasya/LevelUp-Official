<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#CBE7FF">

    <title>Sign in | LevelUp</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/login.css">
</head>

<body class="login-page">
    <div class="login-frame">
        <section class="login-visual">
            <a class="brand" href="index.php?page=login">
                <img src="assets/images/logo/levelup-logo-full.png" alt="LevelUp">
            </a>

            <div>
                <span class="eyebrow">YOUR PERSONAL GROWTH SPACE</span>
                <h1>
                    Grow with<br>
                    purpose.<br>
                    <em>Progress with proof.</em>
                </h1>
                <p>
                    Every small step you take today helps shape the person you're becoming.
                </p>
            </div>
        </section>

        <section class="login-side">
            <!-- Form diarahkan ke router index.php dengan method POST -->
            <form class="login-form" id="login-form" action="index.php?page=login" method="POST">
                <input type="hidden" name="action" value="login">

                <div class="brand">
                    <div class="eyebrow">WELCOME TO LEVELUP</div>
                    <h2>Your journey starts here.</h2>
                </div>

                <!-- Notifikasi pesan error PHP dinamis jika login gagal -->
                <?php if (!empty($error)): ?>
                    <div
                        id="login-message"
                        class="notice error"
                        role="alert"
                        style="display: block; margin-bottom: 15px;"
                    >
                        <?= htmlspecialchars($error); ?>
                    </div>
                <?php else: ?>
                    <div
                        id="login-message"
                        class="notice error hidden"
                        role="alert"
                    ></div>
                <?php endif; ?>

                <!-- Notifikasi pesan sukses setelah pendaftaran akun -->
                <?php if (!empty($success)): ?>
                    <div
                        class="notice"
                        role="status"
                        style="display: block; background:#dcfce7; color:#166534; padding:12px 14px; border-radius:10px; margin-bottom:16px; font-size:0.9rem;"
                    >
                        <?= htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>

                <div class="field">
                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="name@email.com"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <div class="between" style="margin:8px 0 20px">
                    <label class="checkbox-row">
                        <input type="checkbox" id="show-password">
                        Show password
                    </label>
                </div>

                <button
                    class="btn btn-dark btn-block"
                    type="submit"
                    id="login-submit"
                >
                    Sign in to LevelUp <span>↗</span>
                </button>

                <p style="margin-top: 18px; text-align: center; font-size: 0.92rem; color: #64748b;">
                    Don't have an account yet?
                    <a
                        href="index.php?page=register"
                        style="color: #1e293b; font-weight: 600; text-decoration: underline;"
                    >
                        register here
                    </a>
                </p>
            </form>
        </section>
    </div>

    <!-- Script sederhana untuk fitur toggle show/hide password -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const showPasswordCheckbox = document.getElementById('show-password');
            const passwordInput = document.getElementById('password');

            if (showPasswordCheckbox && passwordInput) {
                showPasswordCheckbox.addEventListener('change', function () {
                    passwordInput.type = this.checked ? 'text' : 'password';
                });
            }
        });
    </script>
</body>
</html>