document.addEventListener('DOMContentLoaded', async () => {
    const root = LevelUpAuth.rootPrefix();
    const API = root + 'index.php?page=api-admin-submissions';
    const FILE_API = root + 'index.php?page=api-submissions&action=file&id=';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));

    const notice = document.getElementById('admin-review-notice');
    const form = document.getElementById('admin-review-form');

    function showEmpty(title, text) {
        notice.innerHTML = LevelUpUI.emptyState(
            title,
            text,
            '<a href="submissions.html" class="btn btn-secondary">Back to Queue</a>'
        );
        form.classList.add('hidden');
    }

    async function getJSON(url) {
        const res = await fetch(url, {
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
        return { res, json };
    }

    function renderProofPreview(submission) {
        if (!submission.fileUploaded || !submission.filename) {
            return '📝 Reflection / notes only (no file attached)';
        }

        const fileUrl = FILE_API + encodeURIComponent(submission.id);
        const inlineUrl = fileUrl + '&inline=1';
        const ext = String(submission.filename).split('.').pop().toLowerCase();
        const safeName = esc(submission.filename);

        if (['jpg', 'jpeg', 'png'].includes(ext)) {
            return `
                <div style="width: 100%; display: flex; flex-direction: column; gap: 10px;">
                    <div style="width: 100%; background: #f8fbff; border: 1px solid #d7e3f4; border-radius: 12px; padding: 10px; text-align: center;">
                        <img
                            src="${esc(inlineUrl)}"
                            alt="Proof: ${safeName}"
                            style="max-width: 100%; max-height: 440px; border-radius: 8px; object-fit: contain; display: inline-block;"
                        >
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <span class="small muted">📎 ${safeName}</span>
                        <a class="btn btn-secondary btn-sm" href="${esc(inlineUrl)}" target="_blank" rel="noopener">
                            Open Full Image ↗
                        </a>
                    </div>
                </div>
            `;
        }

        if (ext === 'pdf') {
            return `
                <div style="width: 100%; display: flex; flex-direction: column; gap: 10px;">
                    <iframe
                        src="${esc(inlineUrl)}"
                        title="PDF Proof: ${safeName}"
                        style="width: 100%; height: 480px; border: 1px solid #d7e3f4; border-radius: 12px; background: #ffffff;"
                    ></iframe>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <span class="small muted">📄 ${safeName}</span>
                        <div style="display: flex; gap: 8px;">
                            <a class="btn btn-secondary btn-sm" href="${esc(inlineUrl)}" target="_blank" rel="noopener">
                                Open in New Tab ↗
                            </a>
                            <a class="btn btn-ghost btn-sm" href="${esc(fileUrl)}">
                                Download PDF
                            </a>
                        </div>
                    </div>
                </div>
            `;
        }

        return `<a href="${esc(fileUrl)}" target="_blank" rel="noopener">📎 ${safeName}</a>`;
    }

    let id = new URLSearchParams(location.search).get('id');

    if (id !== null && !/^[1-9][0-9]{0,19}$/.test(id)) {
        showEmpty('Submission not found', 'This submission link is not valid.');
        return;
    }

    let sub = null;

    try {
        // Tanpa id: ambil submission yang menunggu review paling atas
        if (!id) {
            const { res, json } = await getJSON(API);
            if (res.status === 401 || res.status === 403) {
                showEmpty('Admin access required', 'Please sign in with an admin account.');
                return;
            }
            if (!res.ok || !json?.success || !Array.isArray(json.data)) {
                throw new Error(json?.message || `HTTP ${res.status}`);
            }
            const first =
                json.data.find(s => s.status === 'pending' || s.status === 'needs-review') ||
                json.data[0];
            if (!first) {
                showEmpty('No submissions found', 'Submissions will appear here after users submit proof.');
                return;
            }
            id = first.id;
        }

        const { res, json } = await getJSON(`${API}&id=${encodeURIComponent(id)}`);

        if (res.status === 401 || res.status === 403) {
            showEmpty('Admin access required', 'Please sign in with an admin account.');
            return;
        }
        if (res.status === 404) {
            showEmpty('Submission not found', 'We could not find this submission.');
            return;
        }
        if (!res.ok || !json?.success || !json.data) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }

        sub = json.data;
    } catch (err) {
        console.warn('[admin/submission-detail] gagal memuat submission:', err);
        showEmpty('Could not load submission', 'Something went wrong while loading this submission. Please refresh the page.');
        return;
    }

    // Detail challenge (kriteria, tugas) masih dari data statis
    const c = LevelUpData.challengeById(sub.challengeId);
    const submittedAt = String(sub.submittedAt || '').replace(' ', 'T');

    document.getElementById('review-challenge-title').textContent =
        sub.challengeTitle || c?.title || 'Challenge';

    document.getElementById('review-user-meta').textContent =
        `${sub.userName || 'User'} · ${sub.userEmail || ''} · ${LevelUpUI.formatDate(submittedAt)}`;

    document.getElementById('review-status-badge').outerHTML =
        LevelUpUI.statusBadge(sub.status);

    document.getElementById('review-proof-preview').innerHTML = renderProofPreview(sub);

    document.getElementById('review-proof-meta').textContent =
        `Proof type: ${c?.proofType || '—'} · Verification: ${c?.verification || '—'}`;

    document.getElementById('review-reflection').textContent =
        sub.reflection || 'No reflection provided';

    document.getElementById('review-extra').textContent = sub.extra || '—';

    document.getElementById('review-criteria').innerHTML = `
        <div class="criteria-row">
            <span class="check">✓</span>
            <span>${esc(c?.criteria || 'No criteria provided')}</span>
        </div>
        ${(c?.tasks || []).map(t => `
            <div class="criteria-row">
                <span class="check">✓</span>
                <span>${esc(t)}</span>
            </div>
        `).join('')}
    `;

    document.getElementById('review-method').innerHTML = `
        <span class="badge lavender">${esc(c?.verification || 'Not set')}</span>
        <p class="small" style="margin-top:9px">
            Review proof against the criteria. Automated indicators are not a final violation decision.
        </p>
    `;

    document.getElementById('review-reason').value = sub.reviewReason || '';

    document.getElementById('review-detail-history').innerHTML =
        (sub.history || [])
            .map(h => `
                <div class="activity-row">
                    <div class="activity-icon">${h.decision === 'approved' ? '✓' : '↻'}</div>
                    <div>
                        <strong>${esc(h.decision)}</strong>
                        <p>${esc(h.reason)}</p>
                        <p>${esc(LevelUpUI.formatDate(String(h.at || '').replace(' ', 'T')))}${h.reviewerName ? ' · ' + esc(h.reviewerName) : ''}</p>
                    </div>
                </div>
            `)
            .join('') || '<p class="small muted">No previous decisions.</p>';

    if (sub.status === 'approved' || sub.status === 'rejected') {
        form.innerHTML = `
            <span class="eyebrow">FINAL DECISION</span>
            <h2>Decision already recorded</h2>
            <p>This submission already has a final decision. For corrections, follow the product's appeal or resubmission process.</p>
            <div class="notice">${esc(sub.reviewReason || 'No additional notes.')}</div>
            <a href="submissions.html" class="btn btn-secondary" style="margin-top:14px">Back to Queue</a>
        `;
        return;
    }

    let saving = false;
    const submitBtn = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (saving) return;

        const decision = document.getElementById('review-decision').value,
            reason = document.getElementById('review-reason').value.trim();

        if (decision === 'rejected' && !reason) {
            LevelUpUI.toast('A reason is required when rejecting a submission.', 'error');
            return;
        }

        saving = true;
        if (submitBtn) submitBtn.disabled = true;

        try {
            const res = await fetch(API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    submission_id: sub.id,
                    decision,
                    reason
                })
            });

            let json = null;
            try {
                json = await res.json();
            } catch (err) {
                json = null;
            }

            if (!res.ok || !json?.success) {
                throw new Error(json?.message || `The decision could not be saved (HTTP ${res.status}).`);
            }

            const d = json.data || {};
            let msg = 'Decision saved.';
            if (decision === 'approved') {
                msg += ` +${d.xpAwarded || 0} XP`;
                if (Array.isArray(d.achievements) && d.achievements.length) {
                    msg += ` · New: ${d.achievements.map(a => a.title).join(', ')}`;
                }
            }

            LevelUpUI.toast(msg);
            setTimeout(() => location.href = LevelUpUI.rootPrefix() + 'index.php?page=admin-submissions', 900);
        } catch (err) {
            LevelUpUI.toast(err.message || 'The decision could not be saved.', 'error');
            saving = false;
            if (submitBtn) submitBtn.disabled = false;
        }
    });
});