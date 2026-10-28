document.addEventListener('DOMContentLoaded', async () => {
    const search = document.getElementById('submission-search');
    const filter = document.getElementById('submission-filter');
    const priority = document.getElementById('submission-priority');
    const tbody = document.getElementById('submission-queue-table');
    const empty = document.getElementById('submission-queue-empty');
    let submissions = [];

    function render() {
        let list = submissions.filter(submission =>
            `${submission.id} ${submission.userName} ${submission.userEmail} ${submission.challengeTitle}`
                .toLowerCase()
                .includes(search.value.trim().toLowerCase())
        );

        if (filter.value !== 'all') {
            list = list.filter(submission => submission.status === filter.value);
        }
        if (priority.value !== 'all') {
            list = list.filter(submission => submission.risk === priority.value);
        }

        list.sort((a, b) =>
            ({
                'needs-review': 0,
                pending: 1,
                approved: 2,
                rejected: 3
            }[a.status] ?? 4) -
            ({
                'needs-review': 0,
                pending: 1,
                approved: 2,
                rejected: 3
            }[b.status] ?? 4)
        );

        tbody.innerHTML = list.map(submission => `
            <tr>
                <td>
                    <div class="table-title">${LevelUpUI.escapeHTML(submission.id.slice(-8))}</div>
                    <div class="table-sub">${LevelUpUI.escapeHTML(submission.userName)}</div>
                </td>
                <td>
                    <div class="table-title">${LevelUpUI.escapeHTML(submission.challengeTitle)}</div>
                    <div class="table-sub">${LevelUpUI.escapeHTML(submission.challengeCategory || '')}</div>
                </td>
                <td>${LevelUpUI.escapeHTML(submission.proofType || '—')}</td>
                <td>${LevelUpUI.formatDate(submission.submittedAt)}</td>
                <td>${LevelUpUI.statusBadge(submission.status)}</td>
                <td>
                    <span class="priority-label">${submission.risk === 'attention' ? '⚠ Needs Attention' : 'Normal'}</span>
                </td>
                <td>
                    <a class="btn btn-primary btn-sm" href="submission-detail.html?id=${encodeURIComponent(submission.id)}">Review ↗</a>
                </td>
            </tr>
        `).join('');

        empty.classList.toggle('hidden', list.length > 0);
        if (!list.length) {
            empty.innerHTML = LevelUpUI.emptyState(
                'No submissions found',
                'No records match these filters.',
                '<button class="btn btn-secondary" id="reset-queue">Reset Filters</button>'
            );
        }
    }

    [search, filter, priority].forEach(element =>
        element.addEventListener('input', render)
    );
    empty.addEventListener('click', event => {
        if (!event.target.closest('#reset-queue')) return;
        search.value = '';
        filter.value = 'all';
        priority.value = 'all';
        render();
    });

    empty.innerHTML = LevelUpUI.emptyState(
        'Loading submissions',
        'Retrieving the review queue from MySQL.'
    );
    empty.classList.remove('hidden');

    try {
        const response = await fetch('../api/admin/reviews.php?view=queue', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || result.ok !== true || !Array.isArray(result.submissions)) {
            throw new Error(result.message || 'Could not load the review queue.');
        }

        submissions = result.submissions;
        for (const [id, status] of [
            ['queue-pending', 'pending'],
            ['queue-needs-review', 'needs-review'],
            ['queue-approved', 'approved'],
            ['queue-rejected', 'rejected']
        ]) {
            document.getElementById(id).textContent = result.counts[status] ?? 0;
        }
        render();
    } catch (error) {
        console.error('Could not load admin submissions:', error);
        tbody.innerHTML = '';
        empty.innerHTML = LevelUpUI.emptyState(
            'Review queue unavailable',
            error.message || 'Could not retrieve submissions from the API.',
            '<button type="button" class="btn btn-primary" id="retry-queue">Try again</button>'
        );
        empty.classList.remove('hidden');
        empty.addEventListener('click', event => {
            if (event.target.closest('#retry-queue')) {
                location.reload();
            }
        });
    }
});
