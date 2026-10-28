document.addEventListener('DOMContentLoaded', async () => {
    const params = new URLSearchParams(location.search);
    const id = params.get('id');
    const notice = document.getElementById('admin-review-notice');
    const form = document.getElementById('admin-review-form');

    if (!id || !/^[1-9][0-9]{0,19}$/.test(id)) {
        notice.innerHTML = LevelUpUI.emptyState(
            'Submission unavailable',
            'A valid submission ID is required.',
            '<a href="submissions.html" class="btn btn-secondary">Back to Queue</a>'
        );
        form.classList.add('hidden');
        return;
    }

    notice.innerHTML = LevelUpUI.emptyState(
        'Loading submission',
        'Retrieving submission details and review history.'
    );

    try {
        const response = await fetch(
            `../api/admin/reviews.php?view=detail&id=${encodeURIComponent(id)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }
        );
        const result = await response.json();
        if (!response.ok || result.ok !== true || !result.submission) {
            throw new Error(result.message || 'Could not load the submission.');
        }

        const submission = result.submission;
        notice.textContent = '';
        const title = document.getElementById('review-challenge-title');
        title.textContent = submission.challengeTitle || 'Challenge';
        document.getElementById('review-user-meta').textContent =
            `${submission.userName} · ${submission.userEmail} · ${LevelUpUI.formatDate(submission.submittedAt)} · Attempt ${submission.attemptNumber}`;

        const statusBadge = document.getElementById('review-status-badge');
        statusBadge.outerHTML = LevelUpUI.statusBadge(submission.status);
        const evidence = document.getElementById('review-proof-preview');
        evidence.textContent = submission.filename
            ? `📎 ${submission.filename}${submission.fileUploaded ? '' : ' (filename only; no file uploaded)'}`
            : '📝 Reflection / notes';
        document.getElementById('review-proof-meta').textContent =
            `Proof type: ${submission.proofType || '—'} · Verification: ${submission.verificationMethod || '—'} · XP on approval: ${submission.xpReward}`;
        document.getElementById('review-reflection').textContent =
            submission.reflection || 'No reflection provided.';
        document.getElementById('review-extra').textContent =
            submission.extra || '—';

        document.getElementById('review-criteria').innerHTML = `
            <div class="criteria-row">
                <span class="check">✓</span>
                <span>${LevelUpUI.escapeHTML(submission.criteria || 'No criteria provided')}</span>
            </div>
            ${(result.tasks || []).map(task => `
                <div class="criteria-row">
                    <span class="check">✓</span>
                    <span>${LevelUpUI.escapeHTML(task)}</span>
                </div>
            `).join('')}
        `;
        document.getElementById('review-method').innerHTML = `
            <span class="badge lavender">${LevelUpUI.escapeHTML(submission.verificationMethod || 'Not set')}</span>
            <p class="small" style="margin-top:9px">
                Review proof against the criteria. Automated indicators are not a final violation decision.
            </p>
        `;
        document.getElementById('review-reason').value =
            submission.reviewReason || '';
        document.getElementById('review-detail-history').innerHTML =
            result.history.length
                ? result.history.map(item => `
                    <div class="activity-row">
                        <div class="activity-icon">${item.decision === 'approved' ? '✓' : '↻'}</div>
                        <div>
                            <strong>${LevelUpUI.escapeHTML(item.decision)} · ${LevelUpUI.escapeHTML(item.reviewerName)}</strong>
                            <p>${LevelUpUI.escapeHTML(item.reason || '')}</p>
                            <p>${LevelUpUI.formatDate(item.at)}</p>
                        </div>
                    </div>
                `).join('')
                : '<p class="small muted">No previous decisions.</p>';

        if (submission.status === 'approved' || submission.status === 'rejected') {
            form.innerHTML = `
                <span class="eyebrow">FINAL DECISION</span>
                <h2>Decision already recorded</h2>
                <p>This submission already has a final decision. Corrections require a separate appeal process.</p>
                <div class="notice">${LevelUpUI.escapeHTML(submission.reviewReason || 'No additional notes.')}</div>
                <a href="submissions.html" class="btn btn-secondary" style="margin-top:14px">Back to Queue</a>
            `;
            return;
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            const decision = document.getElementById('review-decision').value;
            const reason = document.getElementById('review-reason').value.trim();
            if (decision === 'rejected' && !reason) {
                LevelUpUI.toast('A reason is required when rejecting a submission.', 'error');
                return;
            }

            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            try {
                const reviewResponse = await fetch('../api/admin/reviews.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json'
                    },
                    body: JSON.stringify({
                        submission_id: submission.id,
                        decision,
                        reason
                    })
                });
                const reviewResult = await reviewResponse.json();
                if (!reviewResponse.ok || reviewResult.ok !== true) {
                    throw new Error(reviewResult.message || 'Could not save this decision.');
                }

                LevelUpUI.toast(
                    decision === 'approved'
                        ? `Approved. ${reviewResult.xpAwarded} XP awarded.`
                        : 'Submission rejected. No XP was awarded.'
                );
                location.href = 'submissions.html';
            } catch (error) {
                console.error('Could not save review decision:', error);
                LevelUpUI.toast(error.message || 'Could not save this decision.', 'error');
                button.disabled = false;
            }
        });
    } catch (error) {
        console.error('Could not load submission detail:', error);
        notice.innerHTML = LevelUpUI.emptyState(
            'Submission unavailable',
            error.message || 'Could not load this submission.',
            '<a href="submissions.html" class="btn btn-secondary">Back to Queue</a>'
        );
        form.classList.add('hidden');
    }
});
