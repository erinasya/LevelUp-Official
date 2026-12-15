document.addEventListener('DOMContentLoaded', async () => {
    const SUBMISSIONS_API = 'index.php?page=api-submissions';
    const MAX_BYTES = 5 * 1024 * 1024; // 5 MB (kesepakatan kelompok)
    const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'pdf', 'txt'];

    const s = LevelUpAuth.currentSession();
    const user = s.userId;
    const params = new URLSearchParams(location.search);

    // Pastikan data enrollment terbaru dari MySQL sudah termuat sebelum halaman dirender
    if (window.LevelUpProgression) {
        try {
            await window.LevelUpProgression.syncEnrollmentsFromDB();
        } catch (err) {
            console.warn('[proof-submission] sync enrollments gagal:', err);
        }
    }

    let c = LevelUpData.challengeById(params.get('id'));

    const ens = LevelUpData.getEnrollments().filter(
        e => String(e.userId) === String(user)
    );

    if (!c) {
        const en =
            ens.find(e => e.status === 'in-progress' && e.progress >= 100) ||
            ens.find(e => e.status === 'in-progress');

        c = LevelUpData.challengeById(en?.challengeId) ||
            LevelUpData.getChallenges()[0];
    }

    const enroll = LevelUpData.enrollmentFor(user, c.id);

    document.getElementById('submission-challenge-title').textContent =
        c.title;

    document.getElementById('submission-challenge-desc').textContent =
        c.description;

    document.getElementById('submission-checklist').innerHTML =
        c.tasks
            .map(
                (t, i) =>
                    `<div class="submission-requirement"><span class="state-icon">${enroll?.completedTasks?.includes(i) ? '✓' : '○'}</span><span>${LevelUpUI.escapeHTML(t)}</span></div>`
            )
            .join('');

    // Isi refleksi dari Quick Note (tersimpan di session_notes MySQL)
    if (window.LevelUpProgression) {
        try {
            await window.LevelUpProgression.syncSessionNotesFromDB(c.id);
        } catch (err) {
            console.warn('[proof-submission] sync catatan gagal:', err);
        }
    }

    const note = LS.get('sessionNotes', {})[`${user}:${c.id}`];

    if (note) {
        document.getElementById('proof-reflection').value = note;
    }

    const fileInput = document.getElementById('proof-file');
    const filePreview = document.getElementById('file-preview');
    const form = document.getElementById('proof-form');
    const submitBtn = form.querySelector('button[type="submit"]');
    const submitLabel = submitBtn ? submitBtn.innerHTML : '';

    // Validasi sisi browser hanya untuk kenyamanan; server tetap menjadi penentu akhir
    function fileProblem(f) {
        if (!f) return 'Select a proof file before submitting.';
        const ext = (f.name.split('.').pop() || '').toLowerCase();
        if (!ALLOWED_EXT.includes(ext)) return 'File type not allowed. Use JPG, PNG, PDF, or TXT.';
        if (f.size <= 0) return 'The selected file is empty.';
        if (f.size > MAX_BYTES) return 'File is too large. Maximum size is 5 MB.';
        return '';
    }

    function resetFile() {
        fileInput.value = '';
        filePreview.classList.add('hidden');
        filePreview.innerHTML = '';
    }

    fileInput.addEventListener('change', () => {
        const f = fileInput.files?.[0];

        if (!f) {
            resetFile();
            return;
        }

        const problem = fileProblem(f);
        if (problem) {
            LevelUpUI.toast(problem, 'error');
            resetFile();
            return;
        }

        filePreview.classList.remove('hidden');
        filePreview.innerHTML = `<div class="file-preview"><span>📎</span><span class="file-name">${LevelUpUI.escapeHTML(f.name)}</span><span class="badge">${Math.max(1, Math.round(f.size / 1024))} KB</span></div>`;
    });

    // Sementara: salin hasil submit ke cache lokal agar halaman lain yang masih
    // membaca localStorage (progress, admin) tetap konsisten. Hapus saat halaman itu dimigrasi.
    function mirrorToLocal(sub) {
        try {
            const rest = LevelUpData.getSubmissions().filter(
                x => !(String(x.userId) === String(user) && x.challengeId === sub.challengeId)
            );
            rest.unshift({
                id: String(sub.id),
                userId: user,
                challengeId: sub.challengeId,
                filename: sub.filename,
                reflection: sub.reflection,
                extra: sub.extra || '',
                status: sub.status,
                submittedAt: sub.submittedAt,
                reviewReason: '',
                risk: 'normal'
            });
            LevelUpData.setSubmissions(rest);
        } catch (err) {
            console.warn('[proof-submission] gagal menyalin ke cache lokal:', err);
        }
    }

    let submitting = false;

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (submitting) return;

        const latest = LevelUpData.enrollmentFor(user, c.id);

        if (!latest || latest.progress < 100) {
            LevelUpUI.toast(
                'Complete all tasks in the challenge session before submitting.',
                'error'
            );
            return;
        }

        const reflection = document
            .getElementById('proof-reflection')
            .value.trim();

        if (reflection.length < 10) {
            LevelUpUI.toast(
                'Add a reflection of at least 10 characters.',
                'error'
            );
            return;
        }

        const file = fileInput.files?.[0];
        const problem = fileProblem(file);
        if (problem) {
            LevelUpUI.toast(problem, 'error');
            return;
        }

        const body = new FormData();
        body.append('challenge_id', c.id);
        body.append('reflection', reflection);
        body.append('extra_text', document.getElementById('proof-pages').value.trim());
        body.append('proof_file', file);

        submitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Uploading...';
        }

        try {
            // Jangan set Content-Type manual: browser mengisinya (beserta boundary) untuk FormData
            const res = await fetch(SUBMISSIONS_API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                body
            });

            let json = null;
            try {
                json = await res.json();
            } catch (err) {
                json = null;
            }

            if (!res.ok || !json || !json.success || !json.data) {
                throw new Error(json?.message || `Upload failed (HTTP ${res.status}). Please try again.`);
            }

            mirrorToLocal(json.data);
            LevelUpUI.toast('Submission sent successfully.');

            setTimeout(
                () => location.href = `index.php?page=submission-status&id=${encodeURIComponent(json.data.id)}`,
                450
            );
        } catch (err) {
            LevelUpUI.toast(err.message || 'Could not send your submission.', 'error');
            submitting = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = submitLabel;
            }
        }
    });
});
