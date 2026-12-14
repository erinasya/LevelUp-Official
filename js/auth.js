(function () {
    function rootPrefix() {
        return location.pathname.includes('/admin/') ? '../' : '';
    }

    function syncPhpSession() {
        if (!window.PHP_USER || !window.PHP_USER.userId) {
            return null;
        }

        const existing = LS.get('session', null);
        const session = {
            userId: window.PHP_USER.userId,
            name: window.PHP_USER.name || 'Adventurer',
            email: window.PHP_USER.email || '',
            role: window.PHP_USER.role || 'user',
            loginAt: existing?.loginAt || new Date().toISOString()
        };

        LS.set('session', session);

        if (session.role === 'user') {
            LS.set(
                'profile',
                Object.assign({}, LS.get('profile', {}), {
                    name: session.name,
                    email: session.email
                })
            );
        }

        return session;
    }

    function currentSession() {
        const phpSession = syncPhpSession();
        if (phpSession) {
            return phpSession;
        }
        return LS.get('session', null);
    }

    function login(email, password) {
        const account = LevelUpData.getUsers().find(
            u =>
                u.email.toLowerCase() === email.trim().toLowerCase() &&
                u.password === password
        );

        if (!account) {
            return {
                ok: false,
                message: 'Email or password does not match.'
            };
        }

        const session = {
            userId: account.id,
            name: account.name,
            email: account.email,
            role: account.role,
            loginAt: new Date().toISOString()
        };

        LS.set('session', session);

        if (account.role === 'user') {
            LS.set(
                'profile',
                Object.assign({}, LS.get('profile', {}), {
                    name: account.name,
                    email: account.email,
                    goal: account.goal || ''
                })
            );
        }

        return {
            ok: true,
            session
        };
    }

    function logout() {
        LS.remove('session');
        location.href = rootPrefix() + 'index.php?page=logout';
    }

    function guard() {
        const body = document.body;

        if (!body.dataset.requireRole) {
            return;
        }

        const session = currentSession();
        const expected = body.dataset.requireRole;

        if (!session) {
            location.replace(rootPrefix() + 'index.php?page=login');
            return;
        }

        if (session.role !== expected) {
            location.replace(
                rootPrefix() +
                (session.role === 'admin'
                    ? 'admin/dashboard.html'
                    : 'index.php?page=home')
            );
            return;
        }
    }

    window.LevelUpAuth = {
        login,
        logout,
        currentSession,
        guard,
        rootPrefix
    };

    // Sinkronkan sesi PHP segera saat halaman dimuat
    syncPhpSession();

    if (document.body.dataset.requireRole) {
        guard();
    }
})();