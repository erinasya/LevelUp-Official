(function () {
    function rootPrefix() {
        return location.pathname.includes('/admin/') ? '../' : '';
    }

    function currentSession() {
        const session = LS.get('session', null);

        if (!session || typeof session !== 'object') {
            return null;
        }

        return {
            userId: session.userId,
            name: session.name,
            email: session.email,
            role: session.role,
            loginAt: session.loginAt
        };
    }

    function setSession(user) {
        const session = {
            userId: user.id,
            name: user.name,
            email: user.email,
            role: user.role,
            loginAt: new Date().toISOString()
        };

        LS.set('session', session);

        if (user.role === 'user') {
            LS.set(
                'profile',
                Object.assign(
                    {},
                    LS.get('profile', {}),
                    {
                        name: user.name,
                        email: user.email
                    }
                )
            );
        }

        return session;
    }

    async function logout() {
        try {
            const response = await fetch(
                rootPrefix() + 'api/auth/logout.php',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                }
            );

            if (!response.ok) {
                throw new Error(`Logout API returned HTTP ${response.status}.`);
            }
        } catch (error) {
            console.error('Could not end the server session:', error);
        } finally {
            LS.remove('session');
            location.href = rootPrefix() + 'index.html';
        }
    }

    async function guard() {
        const body = document.body;

        if (!body.dataset.requireRole) {
            return;
        }

        const expected = body.dataset.requireRole;
        const loginUrl = rootPrefix() + 'index.html?next=' +
            encodeURIComponent(location.pathname.split('/').pop());

        try {
            const response = await fetch(
                rootPrefix() + 'api/auth/session.php',
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                }
            );
            const result = await response.json();

            if (
                !response.ok ||
                result.ok !== true ||
                result.authenticated !== true ||
                !result.user ||
                !['user', 'admin'].includes(result.user.role)
            ) {
                LS.remove('session');
                location.replace(loginUrl);
                return;
            }

            const session = setSession(result.user);

            if (session.role === expected) {
                return;
            }

            location.replace(
                rootPrefix() +
                (session.role === 'admin'
                    ? 'admin/dashboard.html'
                    : 'dashboard.html')
            );
        } catch (error) {
            console.error('Could not verify the PHP session:', error);
            LS.remove('session');
            location.replace(loginUrl);
            return;
        }
    }

    window.LevelUpAuth = {
        setSession,
        logout,
        currentSession,
        guard,
        rootPrefix
    };

    if (document.body.dataset.requireRole) {
        guard();
    }
})();