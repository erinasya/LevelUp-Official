document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('login-form');
    const message = document.getElementById('login-message');
    const email = document.getElementById('email');
    const password = document.getElementById('password');

    function showMessage(text) {
        message.textContent = text;
        message.classList.remove('hidden');
    }

    async function doLogin(e) {
        e?.preventDefault();

        message.classList.add('hidden');

        if (!email.value.trim() || !password.value) {
            showMessage('Enter your email and password first.');
            return;
        }

        const submitButton = document.getElementById('login-submit');
        submitButton.disabled = true;

        try {
            const response = await fetch('api/auth/login.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    email: email.value.trim(),
                    password: password.value
                })
            });

            let result;

            try {
                result = await response.json();
            } catch (error) {
                throw new Error('The server returned an invalid response.');
            }

            if (response.status === 401) {
                showMessage('Email or password does not match.');
                return;
            }

            if (!response.ok) {
                showMessage(
                    response.status >= 500
                        ? 'Sign in is temporarily unavailable. Please try again later.'
                        : result.message || 'Unable to sign in. Please check your details.'
                );
                return;
            }

            if (
                result.ok !== true ||
                !result.user ||
                !['user', 'admin'].includes(result.user.role)
            ) {
                showMessage('The server returned an invalid response.');
                return;
            }

            const session = LevelUpAuth.setSession(result.user);

            const target =
                session.role === 'admin'
                    ? 'admin/dashboard.html'
                    : (
                        LS.get('onboardingDone', false)
                            ? 'dashboard.html'
                            : 'onboarding.html'
                    );

            location.href = target;
        } catch (error) {
            console.error('LevelUp login request failed:', error);
            showMessage(
                error instanceof TypeError
                    ? 'Unable to connect to the server. Check your connection and try again.'
                    : error.message
            );
        } finally {
            submitButton.disabled = false;
        }
    }

    form.addEventListener('submit', doLogin);

    document.getElementById('show-password')?.addEventListener(
        'change',
        e => {
            password.type = e.target.checked ? 'text' : 'password';
        }
    );
});