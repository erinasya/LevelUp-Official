document.addEventListener('DOMContentLoaded', () => {
    const q = document.getElementById('admin-challenge-search'),
        status = document.getElementById('admin-challenge-status'),
        cat = document.getElementById('admin-challenge-category'),
        tbody = document.getElementById('admin-challenge-table'),
        empty = document.getElementById('admin-challenge-empty');

    let allChallenges = [];

    async function loadChallenges() {
        try {
            const res = await fetch('../index.php?page=api-challenges', {
                credentials: 'same-origin'
            });
            const data = await res.json();

            if (!data.success) {
                throw new Error(data.message || 'Failed to load challenges.');
            }

            allChallenges = data.challenges || [];
            render();
        } catch (err) {
            LevelUpUI.toast(err.message, 'error');
        }
    }

    function render() {
        const all = allChallenges;

        document.getElementById('challenge-active-count').textContent =
            all.filter(c => c.status === 'active').length;

        document.getElementById('challenge-draft-count').textContent =
            all.filter(c => c.status === 'draft').length;

        document.getElementById('challenge-archived-count').textContent =
            all.filter(c => c.status === 'archived').length;

        let list = all.filter(c =>
            (c.title + ' ' + c.description).toLowerCase().includes(q.value.toLowerCase())
        );

        if (status.value !== 'all') {
            list = list.filter(c => c.status === status.value);
        }

        if (cat.value !== 'all') {
            list = list.filter(c => c.categoryKey === cat.value);
        }

        tbody.innerHTML = list.map(c => `
            <tr>
                <td>
                    <div class="row">
                        <div class="icon-tile">${c.icon || '✦'}</div>
                        <div>
                            <div class="table-title">${LevelUpUI.escapeHTML(c.title)}</div>
                            <div class="table-sub">${LevelUpUI.escapeHTML(c.duration)} · ${c.xp} XP</div>
                        </div>
                    </div>
                </td>
                <td>${LevelUpUI.escapeHTML(c.category)}</td>
                <td>${LevelUpUI.escapeHTML(c.difficulty)}</td>
                <td><span class="small">${LevelUpUI.escapeHTML(c.verification || '-')}</span></td>
                <td>${LevelUpUI.statusBadge(c.status)}</td>
                <td>
                    <div class="admin-table-actions">
                        <a class="btn btn-secondary btn-sm" href="challenge-form.html?id=${encodeURIComponent(c.id)}">Edit</a>
                        <button class="btn btn-ghost btn-sm" data-archive-challenge="${LevelUpUI.escapeHTML(c.id)}">${c.status === 'archived' ? 'Activate' : 'Archive'}</button>
                    </div>
                </td>
            </tr>
        `).join('');

        empty.classList.toggle('hidden', list.length > 0);

        if (!list.length) {
            empty.innerHTML = LevelUpUI.emptyState(
                'No challenges found',
                'Try changing the filters or create a new challenge.',
                '<a href="challenge-form.html" class="btn btn-primary">Create Challenge</a>'
            );
        }

        tbody.querySelectorAll('[data-archive-challenge]').forEach(b =>
            b.addEventListener('click', async () => {
                const targetId = b.dataset.archiveChallenge;
                b.disabled = true;

                try {
                    const res = await fetch('../index.php?page=api-challenges', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'toggle-status',
                            id: targetId
                        })
                    });
                    const data = await res.json();

                    if (!data.success || !data.challenge) {
                        throw new Error(data.message || 'Failed to update challenge status.');
                    }

                    const ix = allChallenges.findIndex(x => x.id === targetId);
                    if (ix >= 0) {
                        allChallenges[ix] = data.challenge;
                    }

                    LevelUpUI.toast(
                        data.challenge.status === 'archived'
                            ? 'Challenge archived.'
                            : 'Challenge activated.'
                    );

                    render();
                } catch (err) {
                    b.disabled = false;
                    LevelUpUI.toast(err.message, 'error');
                }
            })
        );
    }

    [q, status, cat].forEach(e => e.addEventListener('input', render));

    loadChallenges();
});