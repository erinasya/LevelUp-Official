document.addEventListener('DOMContentLoaded', () => {
    const search = document.getElementById('admin-path-search'),
        status = document.getElementById('admin-path-status'),
        root = document.getElementById('admin-path-list');

    let allPaths = [];

    async function loadPaths() {
        try {
            const res = await fetch('../index.php?page=api-growth-paths');
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Failed to load Growth Paths.');
            allPaths = data.paths || [];
            render();
        } catch (err) {
            LevelUpUI.toast(err.message, 'error');
        }
    }

    function render() {
        const paths = allPaths;

        document.getElementById('admin-path-active').textContent =
            paths.filter(p => p.status !== 'draft').length;

        document.getElementById('admin-path-stages').textContent =
            paths.reduce((n, p) => n + (p.challengeIds?.length || 0), 0);

        document.getElementById('admin-path-challenges').textContent =
            new Set(paths.flatMap(p => p.challengeIds || [])).size;

        const list = paths
            .filter(p =>
                (p.title + ' ' + p.description)
                    .toLowerCase()
                    .includes(search.value.toLowerCase())
            )
            .filter(p =>
                status.value === 'all' ||
                (p.status || 'active') === status.value
            );

        root.innerHTML = list
            .map(p => `
                <article class="card path-card">
                    <div class="between">
                        <span class="badge">${LevelUpUI.escapeHTML(p.category)}</span>
                        ${LevelUpUI.statusBadge(p.status || 'active')}
                    </div>

                    <div class="path-art" style="background:#EAF5FF">
                        ${(p.art && p.art.indexOf('/') !== -1) ? '<img src="' + LevelUpUI.rootPrefix() + p.art + '" alt="">' : '<span style="font-size:2rem;color:#3B6E8C;font-weight:700">↗</span>'}
                    </div>

                    <h3>${LevelUpUI.escapeHTML(p.title)}</h3>
                    <p>${LevelUpUI.escapeHTML(p.description)}</p>

                    <div class="quick-stats">
                        <span class="badge">${(p.challengeIds || []).length} stages/challenges</span>
                        <span class="badge yellow">${LevelUpUI.escapeHTML(p.duration)}</span>
                    </div>

                    <div class="card-actions">
                        <a class="btn btn-secondary" href="growth-path-builder.html?id=${encodeURIComponent(p.id)}">Edit Path</a>
                        <a class="btn btn-primary" href="../growth-path.html?id=${encodeURIComponent(p.id)}" target="_blank" rel="noopener">Preview ↗</a>
                    </div>
                </article>
            `)
            .join('') || LevelUpUI.emptyState(
                'No Growth Paths yet',
                'Create your first development journey.',
                '<a class="btn btn-primary" href="growth-path-builder.html">Create Growth Path</a>'
            );
    }

    [search, status].forEach(e => e.addEventListener('input', render));

    loadPaths();
});