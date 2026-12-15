document.addEventListener('DOMContentLoaded', async () => {
    const API = 'index.php?page=api-submissions';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));
 
    const specific = new URLSearchParams(location.search).get('id');
    const root = document.getElementById('submission-status-list');
    const empty = document.getElementById('submission-status-empty');
 
    function showEmpty(title, text, actionHTML) {
        root.innerHTML = '';
        empty.classList.remove('hidden');
        empty.innerHTML = LevelUpUI.emptyState(title, text, actionHTML || '');
    }
 
    const backLink = '<a class="btn btn-primary" href="index.php?page=progress">My Progress</a>';
 
    // ID di URL harus berupa angka; selain itu dianggap tidak ditemukan
    if (specific !== null && !/^[1-9][0-9]{0,19}$/.test(specific)) {
        showEmpty('Submission not found', 'This submission link is not valid.', backLink);
        return;
    }
 
    root.innerHTML = '<p class="small muted">Loading submissions...</p>';
 
    let list = [];
 
    try {
        const url = specific ? `${API}&id=${encodeURIComponent(specific)}` : API;
        const res = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
 
        if (res.status === 404) {
            showEmpty('Submission not found', 'We could not find this submission in your account.', backLink);
            return;
        }
 
        let json = null;
        try {
            json = await res.json();
        } catch (err) {
            json = null;
        }
 
        if (!res.ok || !json || !json.success || !Array.isArray(json.data)) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }
 
        list = json.data;
    } catch (err) {
        console.warn('[submission-status] gagal memuat submission:', err);
        showEmpty('Could not load submissions', 'Something went wrong while loading your submissions. Please refresh the page.', backLink);
        return;
    }
 
    if (!list.length) {
        showEmpty('No submissions yet', 'Submit proof after meeting the challenge criteria.', backLink);
        return;
    }
 
    empty.classList.add('hidden');
 
    root.innerHTML = list
        .map(s => {
            const statusText = {
                pending: [
                    'Awaiting review',
                    'Your submission has been saved. It is still waiting for review.',
                    '◷'
                ],
                'needs-review': [
                    'Needs review',
                    'This submission needs additional review. This is not a final rule violation decision.',
                    '⌕'
                ],
                approved: [
                    'Submission approved',
                    'The submission criteria have been met. Check your achievement or next step.',
                    '✓'
                ],
                rejected: [
                    'Submission needs revision',
                    s.reviewReason || 'Review the challenge criteria again before resubmitting.',
                    '↻'
                ]
            }[s.status] || ['Status unknown', '', '•'];
 
            const submittedAt = s.submittedAt ? String(s.submittedAt).replace(' ', 'T') : '';
            const fileUrl = `${API}&action=file&id=${encodeURIComponent(s.id)}`;
 
            const fileHTML = s.fileUploaded && s.filename
                ? `<a href="${esc(fileUrl)}" target="_blank" rel="noopener">${esc(s.filename)}</a>`
                : esc(s.filename || 'No file attached');
 
            const approvedBtn = s.status === 'approved'
                ? '<a href="index.php?page=achievements" class="btn btn-primary">View Achievement ↗</a>'
                : '';
 
            const rejectedBtn = s.status === 'rejected'
                ? `<a href="index.php?page=proof-submission&amp;id=${esc(encodeURIComponent(s.challengeId))}" class="btn btn-secondary">Revise Submission ↗</a>`
                : '';
 
            return `<article class="card"><div class="submission-status-hero"><div class="submission-status-icon">${statusText[2]}</div><div style="flex:1"><div class="between"><h2>${esc(s.challengeTitle || 'Challenge')}</h2>${LevelUpUI.statusBadge(s.status)}</div><p>${esc(statusText[0])} · Submitted ${esc(LevelUpUI.formatDate(submittedAt))} · Attempt ${esc(s.attemptNumber)}</p><p class="small mb-0">${esc(statusText[1])}</p></div></div><div class="grid grid-2 section"><div><span class="eyebrow">SUBMITTED FILE</span><p>${fileHTML}</p><span class="eyebrow">REFLECTION</span><p>${esc(s.reflection || '—')}</p></div><div><span class="eyebrow">REVIEW FEEDBACK</span><p>${esc(s.reviewReason || 'No review notes yet.')}</p>${approvedBtn}${rejectedBtn}</div></div></article>`;
        })
        .join('');
});
 
