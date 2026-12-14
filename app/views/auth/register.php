<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#CBE7FF">

    <title>Register | LevelUp</title>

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
            <form class="login-form" id="register-form" action="index.php?page=register" method="POST">
                <div class="brand">
                    <div class="eyebrow">CREATE ACCOUNT</div>
                    <h2>Start your LevelUp journey.</h2>
                </div>

                <?php if (!empty($error)): ?>
                    <div
                        class="notice error"
                        role="alert"
                        style="display: block; margin-bottom: 15px;"
                    >
                        <?= htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="field">
                    <label for="name">Full Name</label>
                    <input
                        type="text"
                        id="name"
                        name="name"
                        placeholder="Enter your full name"
                        autocomplete="name"
                        required
                    >
                </div>

                <div class="field">
                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="name@email.com"
                        autocomplete="email"
                        required
                    >
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Minimum 6 characters"
                        minlength="6"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Repeat your password"
                        minlength="6"
                        autocomplete="new-password"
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
                    id="register-submit"
                >
                    Create Account <span>↗</span>
                </button>

                <p style="margin-top: 18px; text-align: center; font-size: 0.92rem; color: #64748b;">
                    Already have an account?
                    <a
                        href="index.php?page=login"
                        style="color: #1e293b; font-weight: 600; text-decoration: underline;"
                    >
                        Sign in here
                    </a>
                </p>
            </form>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const showPasswordCheckbox = document.getElementById('show-password');
            const passwordInput = document.getElementById('password');
            const confirmInput = document.getElementById('confirm_password');

            if (showPasswordCheckbox && passwordInput && confirmInput) {
                showPasswordCheckbox.addEventListener('change', function () {
                    const type = this.checked ? 'text' : 'password';
                    passwordInput.type = type;
                    confirmInput.type = type;
                });
            }
        });
    </script>
</body>
</html>