(function () {
    const root = () => LevelUpAuth.rootPrefix();

    const mvcPages = new Set([
        'dashboard',
        'progress',
        'challenges',
        'challenge-detail',
        'challenge-session',
        'achievements',
        'benefit-hub',
        'growth-insights',
        'growth-plan',
        'growth-path',
        'proof-submission',
        'submission-status',
        'profile',
        'onboarding'
    ]);

    const userNav = [
        ['index.php?page=home', 'Dashboard', '⌂', 'home'],
        ['index.php?page=growth-plan', 'My Growth Plan', '↗', 'growth-plan'],
        ['index.php?page=challenges', 'Explore', '✳', 'challenges'],
        ['index.php?page=progress', 'My Progress', '▥', 'progress'],
        ['index.php?page=achievements', 'Achievements', '✦', 'achievements'],
        ['index.php?page=growth-insights', 'Insights', '⌁', 'growth-insights'],
        ['index.php?page=profile', 'Profile', '◉', 'profile']
    ];

    const adminNav = [
        ['admin/dashboard.html', 'Overview', '⌂', 'dashboard'],
        ['admin/challenges.html', 'Challenges', '✳', 'challenges'],
        ['admin/growth-paths.html', 'Growth Paths', '↗', 'growth-paths'],
        ['admin/submissions.html', 'Submission Review', '▥', 'submissions'],
        ['admin/rewards.html', 'Reward Rules', '✦', 'rewards'],
        ['admin/review-history.html', 'Review History', '⌁', 'review-history']
    ];

    function navHref(page) {
        return root() + page;
    }

    function toMvcHref(rawHref) {
        if (!rawHref) return null;
        const match = rawHref.trim().match(/^([a-z0-9-]+)\.html(?:\?(.*))?$/i);
        if (!match) return null;

        const pageName = match[1].toLowerCase();
        if (!mvcPages.has(pageName)) return null;

        const targetPage = pageName === 'dashboard' ? 'home' : pageName;
        const extraQuery = match[2] ? '&' + match[2] : '';
        return root() + 'index.php?page=' + encodeURIComponent(targetPage) + extraQuery;
    }

    function renderShell() {
        const header = document.getElementById('site-header');
        const side = document.getElementById('app-sidebar');

        if (!header || !side) return;

        const session = LevelUpAuth.currentSession();
        const role = document.body.dataset.requireRole || session?.role || 'user';
        const nav = role === 'admin' ? adminNav : userNav;

        const params = new URLSearchParams(location.search);
        const pageParam = params.get('page');

        const currentPage = pageParam
            ? pageParam.toLowerCase()
            : (document.body.dataset.page ||
                location.pathname.split('/').pop().replace('.html', ''));

        const activePage = ({
            'dashboard': role === 'admin' ? 'dashboard' : 'home',
            'challenge-detail': 'challenges',
            'challenge-session': 'progress',
            'proof-submission': 'progress',
            'submission-status': 'progress',
            'growth-path': 'growth-plan',
            'benefit-hub': 'achievements',
            'challenge-form': 'challenges',
            'growth-path-builder': 'growth-paths',
            'submission-detail': 'submissions',
            'onboarding': 'home'
        })[currentPage] || currentPage;

        header.innerHTML = `
            <div class="brand">
                <a
                    href="${navHref(role === 'admin' ? 'admin/dashboard.html' : 'index.php?page=home')}"
                    aria-label="LevelUp dashboard"
                    class="brand-link"
                    style="
                        display: inline-flex;
                        align-items: center;
                        gap: 9px;
                        flex-shrink: 0;
                        text-decoration: none;
                    "
                >
                    <img
                        class="brand-icon"
                        src="${root()}assets/images/logo/levelup-mark.png"
                        alt=""
                        style="
                            width: 38px;
                            height: 38px;
                            object-fit: contain;
                            display: block;
                            flex-shrink: 0;
                        "
                    >

                    <span
                        class="brand-wordmark"
                        style="
                            color: #244B37;
                            font-family: Georgia, 'Times New Roman', serif;
                            font-size: 22px;
                            font-weight: 800;
                            letter-spacing: -1px;
                            line-height: 1;
                            white-space: nowrap;
                        "
                    >LevelUp</span>
                </a>
            </div>

            <button
                class="icon-button mobile-menu"
                id="mobile-menu"
                aria-label="Open navigation"
                type="button"
            >☰</button>

            <nav
                class="topnav"
                id="topnav"
                aria-label="Main navigation"
            >
                ${nav.map(([href, label, , key]) => `
                    <a
                        href="${navHref(href)}"
                        class="${activePage === key ? 'active' : ''}"
                    >${label}</a>
                `).join('')}
            </nav>

            <div class="top-actions">
                <span class="role-pill">
                    ${role === 'admin' ? 'ADMIN MODE' : 'GROWTH SPACE'}
                </span>

                <button
                    class="icon-button"
                    id="top-search"
                    title="Search challenges"
                    aria-label="Search challenges"
                    type="button"
                >⌕</button>

                <div
                    class="avatar"
                    title="${escapeHTML(session?.name || 'User')}"
                >
                    <img
                        src="${root()}assets/images/avatars/karina.jpg"
                        alt="${escapeHTML(session?.name || 'User')} profile photo"
                    >
                </div>

                <button
                    class="icon-button"
                    data-logout
                    aria-label="Sign out"
                    title="Sign out"
                    type="button"
                >↪</button>
            </div>
        `;

        side.innerHTML = '';
        side.classList.add('hidden');

        const menu = document.getElementById('mobile-menu');

        menu?.addEventListener('click', () => {
            document.getElementById('topnav')?.classList.toggle('open');
        });

        document.getElementById('top-search')?.addEventListener('click', () => {
            location.href = navHref(
                role === 'admin'
                    ? 'admin/challenges.html'
                    : 'index.php?page=challenges'
            );
        });

        document.querySelectorAll('[data-logout]').forEach(button => {
            button.addEventListener('click', () => {
                LevelUpAuth.logout();
            });
        });

        const footer = document.querySelector('.app-footer');

        if (footer) {
            footer.innerHTML = `
                <span>
                    © ${new Date().getFullYear()} LevelUp · Grow with Purpose. Progress with Proof.
                </span>
            `;
        }
    }

    function toast(message, type = 'success') {
        const rootEl = document.getElementById('toast-root') || (() => {
            const element = document.createElement('div');

            element.id = 'toast-root';
            element.className = 'toast-root';

            document.body.appendChild(element);

            return element;
        })();

        const item = document.createElement('div');

        item.className = `toast ${type}`;
        item.textContent = message;

        rootEl.appendChild(item);

        setTimeout(() => {
            item.remove();
        }, 3500);
    }

    function challengeCard(challenge) {
        const prerequisite = challenge.prerequisite
            ? LevelUpData.challengeById(challenge.prerequisite)
            : null;

        const session = LevelUpAuth.currentSession();

        const enrollment = LevelUpData.enrollmentFor(
            session?.userId,
            challenge.id
        );

        const locked = !!prerequisite && !(
            LevelUpData.getSubmissions().some(submission =>
                submission.userId === session?.userId &&
                submission.challengeId === prerequisite.id &&
                submission.status === 'approved'
            ) ||
            LevelUpData.getEnrollments().some(item =>
                item.userId === session?.userId &&
                item.challengeId === prerequisite.id &&
                item.status === 'completed'
            )
        );

        const categoryClass = challenge.categoryKey === 'learning'
            ? 'card-lavender'
            : challenge.categoryKey === 'creative'
                ? 'card-peach'
                : 'card-green';

        const artClass = categoryClass.replace('card-', '');

        const artBackground = challenge.categoryKey === 'learning'
            ? '#F0E6F6'
            : challenge.categoryKey === 'creative'
                ? '#FFF0E6'
                : '#E7F2E7';

        const badgeClass = challenge.categoryKey === 'learning'
            ? 'lavender'
            : challenge.categoryKey === 'creative'
                ? 'peach'
                : 'green';

        const actionLabel = locked
            ? 'View Requirements'
            : enrollment
                ? 'Continue'
                : 'View Details';

        return `
            <article class="card challenge-card">
                <div
                    class="challenge-art ${artClass}"
                    style="background: ${artBackground}"
                >
                    <img
                        src="${root()}${escapeHTML(challenge.art || '')}"
                        alt=""
                        onerror="this.style.display='none'"
                    >

                    <span class="art-emoji">
                        ${escapeHTML(challenge.icon || '✦')}
                    </span>
                </div>

                <div class="card-body">
                    <div class="between">
                        <span class="badge ${badgeClass}">
                            ${escapeHTML(challenge.category || '')}
                        </span>

                        <span class="badge gray">
                            ${escapeHTML(challenge.difficulty || '')}
                        </span>
                    </div>

                    <h3>${escapeHTML(challenge.title || '')}</h3>

                    <p>${escapeHTML(challenge.description || '')}</p>

                    <div class="challenge-meta">
                        <span class="small muted">
                            ◷ ${escapeHTML(challenge.duration || '—')}
                        </span>

                        <span class="small muted">
                            ✦ ${Number(challenge.xp) || 0} XP
                        </span>
                    </div>

                    ${locked ? `
                        <div class="notice warning">
                            Complete the prerequisite to unlock this challenge.
                        </div>
                    ` : ''}

                    <div class="card-actions">
                        <a
                            class="btn btn-primary btn-sm"
                            href="${navHref('index.php?page=challenge-detail')}&id=${encodeURIComponent(challenge.id)}"
                        >
                            ${actionLabel}
                        </a>
                    </div>
                </div>
            </article>
        `;
    }

    function escapeHTML(value = '') {
        return String(value).replace(/[&<>"']/g, character => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[character]);
    }

    function formatDate(date) {
        if (!date) return '—';

        try {
            return new Intl.DateTimeFormat('en-US', {
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            }).format(new Date(date));
        } catch (error) {
            return date;
        }
    }

    function statusBadge(status) {
        const statuses = {
            'pending': ['Pending', 'yellow'],
            'needs-review': ['Needs Review', 'peach'],
            'approved': ['Approved', 'green'],
            'rejected': ['Rejected', 'red'],
            'in-progress': ['In Progress', 'teal'],
            'completed': ['Completed', 'green'],
            'locked': ['Locked', 'gray'],
            'active': ['Active', 'teal'],
            'draft': ['Draft', 'yellow'],
            'archived': ['Archived', 'gray']
        };

        const result = statuses[status] || [status || '—', 'gray'];

        return `
            <span class="badge ${result[1]}">
                ${escapeHTML(result[0])}
            </span>
        `;
    }

    function emptyState(title, description, action = '') {
        return `
            <div class="empty-state">
                <div class="empty-art">☁</div>
                <h3>${escapeHTML(title)}</h3>
                <p>${escapeHTML(description)}</p>
                ${action}
            </div>
        `;
    }

    // Belokkan klik pada link .html dinamis (dari JS halaman lain) ke router MVC
    document.addEventListener('click', function (event) {
        const anchor = event.target.closest('a[href]');
        if (!anchor) return;

        const mvcUrl = toMvcHref(anchor.getAttribute('href'));
        if (mvcUrl) {
            event.preventDefault();
            location.href = mvcUrl;
        }
    });

    window.LevelUpUI = {
        renderShell,
        toast,
        challengeCard,
        escapeHTML,
        formatDate,
        statusBadge,
        emptyState,
        rootPrefix: root,
        navHref,
        toMvcHref
    };

    document.addEventListener('DOMContentLoaded', renderShell);
})();