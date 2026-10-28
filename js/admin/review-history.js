document.addEventListener('DOMContentLoaded', async () => {
    const search = document.getElementById('history-search');
    const decisionFilter = document.getElementById('history-decision');
    const tbody = document.getElementById('history-table');
    const empty = document.getElementById('history-empty');
    let history = [];

    function render() {
        let list = history.filter(item =>
            `${item.submissionId} ${item.userName} ${item.challengeTitle} ${item.reviewerName} ${item.reason}`
                .toLowerCase()
                .includes(search.value.trim().toLowerCase())
        );
        if (decisionFilter.value !== 'all') {
            list = list.filter(item => item.decision === decisionFilter.value);
        }

        document.getElementById('history-total').textContent = history.length;
        document.getElementById('history-approved').textContent =
            history.filter(item => item.decision === 'approved').length;
        document.getElementById('history-rejected').textContent =
            history.filter(item => item.decision === 'rejected').length;

        tbody.innerHTML = list.map(item => `
            <tr>
                <td>${LevelUpUI.formatDate(item.at)}</td>
                <td>
                    <a class="link" href="submission-detail.html?id=${encodeURIComponent(item.submissionId)}">
                        ${LevelUpUI.escapeHTML(item.submissionId.slice(-8))}
                    </a>
                </td>
                <td>${LevelUpUI.escapeHTML(item.userName)}</td>
                <td>${LevelUpUI.escapeHTML(item.challengeTitle)}</td>
                <td>${LevelUpUI.escapeHTML(item.reviewerName)}</td>
                <td>${LevelUpUI.statusBadge(item.decision)}</td>
                <td>${LevelUpUI.escapeHTML(item.reason)}</td>
            </tr>
        `).join('');

        empty.classList.toggle('hidden', list.length > 0);
        if (!list.length) {
            empty.innerHTML = LevelUpUI.emptyState(
                'No history found',
                'No decisions match these filters.'
            );
        }
    }

    [search, decisionFilter].forEach(element =>
        element.addEventListener('input', render)
    );
    empty.innerHTML = LevelUpUI.emptyState(
        'Loading review history',
        'Retrieving decisions from MySQL.'
    );
    empty.classList.remove('hidden');

    try {
        const response = await fetch('../api/admin/reviews.php?view=history', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || result.ok !== true || !Array.isArray(result.history)) {
            throw new Error(result.message || 'Could not load review history.');
        }
        history = result.history;
        render();
    } catch (error) {
        console.error('Could not load review history:', error);
        tbody.innerHTML = '';
        empty.innerHTML = LevelUpUI.emptyState(
            'Review history unavailable',
            error.message || 'Could not retrieve review history.'
        );
        empty.classList.remove('hidden');
    }
});
