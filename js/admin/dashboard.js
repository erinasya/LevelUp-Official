document.addEventListener('DOMContentLoaded', async () => {
    const setElementText = (id, value) => {
        const element = document.getElementById(id);
        if (element) element.textContent = value;
    };
    const queue = document.getElementById('admin-dashboard-queue');
    const stats = document.getElementById('admin-content-stats');
    const recent = document.getElementById('admin-recent-history');

    try {
        const response = await fetch('../api/admin/reviews.php?view=dashboard', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || result.ok !== true) {
            throw new Error(result.message || 'Could not load admin dashboard data.');
        }

        setElementText('admin-active-challenges', result.content.activeChallenges);
        setElementText('admin-path-count', result.content.paths);
        setElementText('admin-pending-count', result.counts.pending);
        setElementText('admin-review-count', result.counts.needsReview);

        queue.innerHTML = result.queue.length
            ? result.queue.map(submission => `
                <tr>
                    <td>
                        <div class="table-title">${LevelUpUI.escapeHTML(submission.userName)}</div>
                        <div class="table-sub">${LevelUpUI.escapeHTML(submission.userEmail)}</div>
                    </td>
                    <td>${LevelUpUI.escapeHTML(submission.challengeTitle)}</td>
                    <td>${LevelUpUI.statusBadge(submission.status)}</td>
                    <td><a class="link" href="submission-detail.html?id=${encodeURIComponent(submission.id)}">Review ↗</a></td>
                </tr>
            `).join('')
            : '<tr><td colspan="4" style="text-align:center;padding:20px">No submissions are waiting for review.</td></tr>';

        const content = result.content;
        const total = Math.max(
            1,
            content.activeChallenges + content.draftChallenges + content.archivedChallenges
        );
        stats.innerHTML = [
            ['Active', content.activeChallenges, '#47B5A8'],
            ['Draft', content.draftChallenges, '#F7E289'],
            ['Archived', content.archivedChallenges, '#A3C1E2']
        ].map(([label, count, color]) => `
            <div class="progress-list-item" style="margin-bottom:12px">
                <div class="progress-meta" style="display:flex;justify-content:space-between;margin-bottom:4px;font-size:13px">
                    <span>${label}</span><strong>${count}</strong>
                </div>
                <div class="progress-track" style="background:#e2e8f0;border-radius:99px;height:8px;overflow:hidden">
                    <div class="progress-fill" style="width:${count / total * 100}%;background:${color};height:100%;border-radius:99px"></div>
                </div>
            </div>
        `).join('');

        recent.innerHTML = result.history.length
            ? result.history.map(item => {
                const approved = item.decision === 'approved';
                return `
                    <div class="activity-row" style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid rgba(0,0,0,0.04)">
                        <div class="activity-icon" style="width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:${approved ? '#dcfce7' : '#fee2e2'};color:${approved ? '#15803d' : '#b91c1c'};font-weight:bold">${approved ? '✓' : '↻'}</div>
                        <div style="flex:1">
                            <strong style="font-size:14px;color:#1e293b">${LevelUpUI.escapeHTML(item.challengeTitle)}</strong>
                            <p style="margin:0;font-size:12px;color:#64748b">${LevelUpUI.escapeHTML(item.reason || 'No additional notes provided.')}</p>
                        </div>
                        ${LevelUpUI.statusBadge(item.decision)}
                    </div>
                `;
            }).join('')
            : '<p class="muted small" style="padding:10px 0">No review decisions have been recorded yet.</p>';
    } catch (error) {
        console.error('Could not load admin dashboard:', error);
        for (const id of [
            'admin-active-challenges', 'admin-path-count',
            'admin-pending-count', 'admin-review-count'
        ]) {
            setElementText(id, '—');
        }
        const message = LevelUpUI.escapeHTML(
            error.message || 'Could not retrieve admin data.'
        );
        queue.innerHTML = `<tr><td colspan="4">${message}</td></tr>`;
        stats.innerHTML = `<p class="notice error">${message}</p>`;
        recent.innerHTML = `<p class="notice error">${message}</p>`;
    }
});
