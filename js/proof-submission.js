document.addEventListener('DOMContentLoaded', async () => {
    const s = LevelUpAuth.currentSession();
    const user = s?.userId;
    const params = new URLSearchParams(location.search);
    const title = document.getElementById('submission-challenge-title');
    const description = document.getElementById('submission-challenge-desc');
    const checklist = document.getElementById('submission-checklist');
    const form = document.getElementById('proof-form');
    const eligibilityMessage = document.getElementById('submission-eligibility-message');
    const fileInput = document.getElementById('proof-file');
    const filePreview = document.getElementById('file-preview');

    title.textContent = 'Loading challenge...';
    description.textContent = 'Checking your saved challenge progress.';
    form.querySelector('button[type="submit"]').disabled = true;

    if (!user) {
        description.textContent = 'Sign in to submit challenge proof.';
        return;
    }

    let challengeId = params.get('id');
    let enrollmentData;

    try {
        const url = challengeId
            ? `api/enrollments/index.php?challenge_id=${encodeURIComponent(challengeId)}`
            : 'api/enrollments/index.php';
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();

        if (!response.ok || result.ok !== true) {
            throw new Error(result.message || 'Could not load challenge progress.');
        }

        if (challengeId) {
            enrollmentData = result.challenge;
        } else {
            const completedEnrollment = result.enrollments.find(
                enrollment =>
                    enrollment.status === 'in-progress' &&
                    enrollment.progress === 100
            );
            challengeId = completedEnrollment?.challengeId;
            enrollmentData = completedEnrollment
                ? { enrollment: completedEnrollment, tasks: [] }
                : null;
        }
    } catch (error) {
        console.error('Could not load challenge progress for submission:', error);
        title.textContent = 'Submission unavailable';
        description.textContent = error.message || 'Could not load challenge progress.';
        checklist.textContent = '';
        return;
    }

    const challenge = LevelUpData.challengeById(challengeId);
    const enrollment = enrollmentData?.enrollment;

    if (!challenge || !enrollment) {
        title.textContent = 'Submission unavailable';
        description.textContent =
            'Join the challenge and complete its checklist before submitting proof.';
        eligibilityMessage.textContent =
            'An active challenge enrollment is required before submitting proof.';
        checklist.textContent = '';
        return;
    }

    title.textContent = challenge.title;
    description.textContent = challenge.description;

    const tasks = enrollmentData.tasks?.length
        ? enrollmentData.tasks
        : challenge.tasks.map((text, index) => ({ id: index, text }));
    const completedTaskIds = new Set(enrollment.completedTaskIds || []);
    checklist.innerHTML = tasks
        .map(task =>
            `<div class="submission-requirement"><span class="state-icon">${completedTaskIds.has(task.id) ? '✓' : '○'}</span><span>${LevelUpUI.escapeHTML(task.text)}</span></div>`
        )
        .join('');

    const note = LS.get('sessionNotes', {})[`${user}:${challenge.id}`];

    if (note) {
        document.getElementById('proof-reflection').value = note;
    }

    fileInput.addEventListener('change', () => {
        const file = fileInput.files?.[0];
        filePreview.classList.toggle('hidden', !file);
        filePreview.innerHTML = file
            ? `<div class="file-preview"><span>📎</span><span class="file-name">${LevelUpUI.escapeHTML(file.name)} (name only; file not uploaded)</span><span class="badge">${Math.round(file.size / 1024)} KB</span></div>`
            : '';
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();

        const reflection = document
            .getElementById('proof-reflection')
            .value.trim();

        if (reflection.length < 10) {
            LevelUpUI.toast('Add a reflection of at least 10 characters.', 'error');
            return;
        }

        const submitButton = form.querySelector('button[type="submit"]');
        submitButton.disabled = true;

        try {
            const response = await fetch('api/submissions/index.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json'
                },
                body: JSON.stringify({
                    challenge_id: challenge.id,
                    reflection,
                    extra_text: document.getElementById('proof-pages').value.trim(),
                    original_filename: fileInput.files?.[0]?.name || null
                })
            });
            const result = await response.json();

            if (!response.ok || result.ok !== true || !result.submission) {
                throw new Error(result.message || 'Could not submit proof.');
            }

            LevelUpUI.toast('Submission sent successfully.');
            setTimeout(() => {
                location.href =
                    `submission-status.html?id=${encodeURIComponent(result.submission.id)}`;
            }, 450);
        } catch (error) {
            console.error('Could not submit challenge proof:', error);
            LevelUpUI.toast(error.message || 'Could not submit proof.', 'error');
            submitButton.disabled = false;
        }
    });

    const checklistComplete = enrollment.progress === 100;
    form.querySelector('button[type="submit"]').disabled = !checklistComplete;
    eligibilityMessage.textContent = checklistComplete
        ? ''
        : 'Complete the entire challenge checklist before submitting proof.';
});