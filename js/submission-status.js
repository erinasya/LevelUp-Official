document.addEventListener('DOMContentLoaded', async () => {
    const specific = new URLSearchParams(location.search).get('id');
    const root = document.getElementById('submission-status-list');
    const empty = document.getElementById('submission-status-empty');

    empty.classList.remove('hidden');
    empty.innerHTML = LevelUpUI.emptyState(
        'Loading submissions',
        'Retrieving your submission status.'
    );

    try {
        const url = specific
            ? `api/submissions/index.php?id=${encodeURIComponent(specific)}`
            : 'api/submissions/index.php';
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();

        if (!response.ok || result.ok !== true || !Array.isArray(result.submissions)) {
            throw new Error(result.message || 'Could not load submission status.');
        }

        const list = result.submissions;
        if (!list.length) {
            root.innerHTML = '';
            empty.classList.remove('hidden');
            empty.innerHTML = LevelUpUI.emptyState(
                'No submissions yet',
                'Submit proof after meeting the challenge criteria.',
                '<a class="btn btn-primary" href="progress.html">My Progress</a>'
            );
            return;
        }

        empty.classList.add('hidden');
        root.innerHTML = list
            .map(submission => {
                const statusText = {
                    pending: [
                        'Awaiting review',
                        'Your submission has been saved. It is still waiting for review.',
                        '◷',
                        'warning'
                    ],
                    'needs-review': [
                        'Needs review',
                        'This submission needs additional review. This is not a final rule violation decision.',
                        '⌕',
                        'warning'
                    ],
                    approved: [
                        'Submission approved',
                        'The submission criteria have been met. Check your achievement or next step.',
                        '✓',
                        'success'
                    ],
                    rejected: [
                        'Submission needs revision',
                        submission.reviewReason || 'Review the challenge criteria again before resubmitting.',
                        '↻',
                        'error'
                    ]
                }[submission.status] || ['Status unknown', '', '•', ''];
                const fileLabel = submission.fileUploaded
                    ? 'Uploaded file'
                    : 'Selected file (not uploaded)';
                const fileValue = submission.filename || 'No file selected';

                return `<article class="card"><div class="submission-status-hero"><div class="submission-status-icon">${statusText[2]}</div><div style="flex:1"><div class="between"><h2>${LevelUpUI.escapeHTML(submission.challengeTitle || 'Challenge')}</h2>${LevelUpUI.statusBadge(submission.status)}</div><p>${statusText[0]} · Submitted ${LevelUpUI.formatDate(submission.submittedAt)} · Attempt ${submission.attemptNumber}</p><p class="small mb-0">${LevelUpUI.escapeHTML(statusText[1])}</p></div></div><div class="grid grid-2 section"><div><span class="eyebrow">${fileLabel}</span><p>${LevelUpUI.escapeHTML(fileValue)}</p><span class="eyebrow">REFLECTION</span><p>${LevelUpUI.escapeHTML(submission.reflection || '—')}</p>${submission.extra ? `<span class="eyebrow">ADDITIONAL NOTES</span><p>${LevelUpUI.escapeHTML(submission.extra)}</p>` : ''}</div><div><span class="eyebrow">REVIEW FEEDBACK</span><p>${LevelUpUI.escapeHTML(submission.reviewReason || 'No review notes yet.')}</p>${submission.status === 'approved' ? '<a href="achievements.html" class="btn btn-primary">View Achievement ↗</a>' : ''}${submission.status === 'rejected' ? `<a href="proof-submission.html?id=${encodeURIComponent(submission.challengeId)}" class="btn btn-secondary">Revise Submission ↗</a>` : ''}</div></div></article>`;
            })
            .join('');
    } catch (error) {
        console.error('Could not load submissions:', error);
        root.innerHTML = '';
        empty.classList.remove('hidden');
        empty.innerHTML = LevelUpUI.emptyState(
            'Submissions unavailable',
            error.message || 'Could not load submission status.',
            '<button type="button" class="btn btn-primary" id="retry-submissions">Try again</button>'
        );
        empty.addEventListener('click', event => {
            if (event.target.closest('#retry-submissions')) {
                location.reload();
            }
        }, { once: true });
    }
});