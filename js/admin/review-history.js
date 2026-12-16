document.addEventListener('DOMContentLoaded', async () => {
    const API = LevelUpAuth.rootPrefix() + 'index.php?page=api-review-history';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));

    const q = document.getElementById('history-search'),
        decision = document.getElementById('history-decision'),
        tbody = document.getElementById('history-table'),
        empty = document.getElementById('history-empty');

    let all = [];

    function showEmpty(title, text) {
        tbody.innerHTML = '';
        empty.classList.remove('hidden');
        empty.innerHTML = LevelUpUI.emptyState(title, text);
    }

    function render() {
        document.getElementById('history-total').textContent = all.length;

        document.getElementById('history-approved').textContent =
            all.filter(h => h.decision === 'approved').length;

        document.getElementById('history-rejected').textContent =
            all.filter(h => h.decision === 'rejected').length;

        const keyword = q.value.toLowerCase();

        let list = all.filter(h =>
            (`${h.submissionId} ${h.userName || ''} ${h.challengeTitle || ''} ${h.reviewerName || ''} ${h.reason || ''}`)
                .toLowerCase()
                .includes(keyword)
        );

        if (decision.value !== 'all') {
            list = list.filter(h => h.decision === decision.value);
        }

        tbody.innerHTML = list.map(h => `
            <tr>
                <td>${esc(LevelUpUI.formatDate(String(h.reviewedAt || '').replace(' ', 'T')))}</td>
                <td>
                    <a class="link" href="submission-detail.html?id=${encodeURIComponent(h.submissionId)}">
                        #${esc(h.submissionId)}
                    </a>
                </td>
                <td>${esc(h.userName || 'User')}</td>
                <td>${esc(h.challengeTitle || 'Challenge')}</td>
                <td>${esc(h.reviewerName || 'Admin')}</td>
                <td>${LevelUpUI.statusBadge(h.decision)}</td>
                <td>${esc(h.reason || '—')}</td>
            </tr>
        `).join('');

        empty.classList.toggle('hidden', list.length > 0);

        if (!list.length) {
            empty.innerHTML = LevelUpUI.emptyState(
                'No history yet',
                'Decisions made during submission reviews will appear here.'
            );
        }
    }

    [q, decision].forEach(e => e.addEventListener('input', render));

    // Muat riwayat keputusan dari MySQL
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
            showEmpty('Admin access required', 'Please sign in with an admin account to view review history.');
            return;
        }

        if (!res.ok || !json || !json.success || !Array.isArray(json.data)) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }

        all = json.data;
    } catch (err) {
        console.warn('[admin/review-history] gagal memuat riwayat:', err);
        showEmpty('Could not load review history', 'Something went wrong while loading the history. Please refresh the page.');
        return;
    }

    render();
});