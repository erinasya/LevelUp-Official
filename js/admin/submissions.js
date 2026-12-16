document.addEventListener('DOMContentLoaded', async () => {
    const API = LevelUpAuth.rootPrefix() + 'index.php?page=api-admin-submissions';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));

    const search = document.getElementById('submission-search'),
        filter = document.getElementById('submission-filter'),
        priority = document.getElementById('submission-priority'),
        tbody = document.getElementById('submission-queue-table'),
        empty = document.getElementById('submission-queue-empty');

    let all = [];

    function showEmpty(title, text, actionHTML) {
        tbody.innerHTML = '';
        empty.classList.remove('hidden');
        empty.innerHTML = LevelUpUI.emptyState(title, text, actionHTML || '');
    }

    function render() {
        for (const [id, status] of [
            ['queue-pending', 'pending'],
            ['queue-needs-review', 'needs-review'],
            ['queue-approved', 'approved'],
            ['queue-rejected', 'rejected']
        ]) {
            document.getElementById(id).textContent =
                all.filter(s => s.status === status).length;
        }

        const q = search.value.toLowerCase();

        let list = all.filter(s =>
            (`${s.id} ${s.userName || ''} ${s.challengeTitle || ''}`)
                .toLowerCase()
                .includes(q)
        );

        if (filter.value !== 'all') {
            list = list.filter(s => s.status === filter.value);
        }

        if (priority.value !== 'all') {
            list = list.filter(s => (s.risk || 'normal') === priority.value);
        }

        const order = { 'needs-review': 0, pending: 1, approved: 2, rejected: 3 };
        list.sort((a, b) => (order[a.status] ?? 4) - (order[b.status] ?? 4));

        tbody.innerHTML = list.map(s => {
            const c = LevelUpData.challengeById(s.challengeId);

            return `
                <tr>
                    <td>
                        <div class="table-title">#${esc(s.id)}</div>
                        <div class="table-sub">${esc(s.userName || 'User')}</div>
                    </td>
                    <td>
                        <div class="table-title">${esc(s.challengeTitle || 'Challenge')}</div>
                        <div class="table-sub">${esc(s.challengeCategory || '')}</div>
                    </td>
                    <td>${esc(c?.proofType || '—')}</td>
                    <td>${esc(LevelUpUI.formatDate(String(s.submittedAt || '').replace(' ', 'T')))}</td>
                    <td>${LevelUpUI.statusBadge(s.status)}</td>
                    <td>
                        <span class="priority-label">${s.risk === 'attention' ? '⚠ Needs Attention' : 'Normal'}</span>
                    </td>
                    <td>
                        <a class="btn btn-primary btn-sm" href="submission-detail.html?id=${encodeURIComponent(s.id)}">Review ↗</a>
                    </td>
                </tr>
            `;
        }).join('');

        empty.classList.toggle('hidden', list.length > 0);

        if (!list.length) {
            empty.innerHTML = LevelUpUI.emptyState(
                'No submissions found',
                'No records match these filters.',
                '<button class="btn btn-secondary" id="reset-queue">Reset Filters</button>'
            );
        }

        document.getElementById('reset-queue')?.addEventListener('click', () => {
            search.value = '';
            filter.value = 'all';
            priority.value = 'all';
            render();
        });
    }

    [search, filter, priority].forEach(e => e.addEventListener('input', render));

    // Muat antrean dari MySQL
    try {
        const res = await fetch(API, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });

        let json = null;
        try {
            json = await res.json();
        } catch (err) {
            json = null;
        }

        if (res.status === 401 || res.status === 403) {
            showEmpty('Admin access required', 'Please sign in with an admin account to view this queue.');
            return;
        }

        if (!res.ok || !json || !json.success || !Array.isArray(json.data)) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }

        all = json.data;
    } catch (err) {
        console.warn('[admin/submissions] gagal memuat antrean:', err);
        showEmpty('Could not load submissions', 'Something went wrong while loading the queue. Please refresh the page.');
        return;
    }

    render();
});
