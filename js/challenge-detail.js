document.addEventListener('DOMContentLoaded', async () => {
    const id = new URLSearchParams(location.search).get('id') || 'reading-01';
    const challenge = LevelUpData.challengeById(id);
    const root = document.getElementById('challenge-detail-root');
    const bottomLink = document.getElementById('detail-bottom-cta');

    function showError(message) {
        root.innerHTML = LevelUpUI.emptyState(
            'Challenge unavailable',
            message || 'Could not load challenge enrollment status. Please try again.'
        );
        bottomLink.classList.add('hidden');
    }

    if (!challenge) {
        showError('This challenge could not be found.');
        return;
    }

    root.innerHTML = LevelUpUI.emptyState(
        'Loading challenge',
        'Checking enrollment and prerequisite status.'
    );
    bottomLink.classList.add('hidden');

    try {
        const response = await fetch(
            `api/enrollments/index.php?challenge_id=${encodeURIComponent(id)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }
        );
        const result = await response.json();

        if (!response.ok || result.ok !== true || !result.challenge) {
            throw new Error(result.message || 'Could not load challenge status.');
        }

        const enrollment = result.challenge.enrollment;
        const session = LevelUpAuth.currentSession();
        const approvedSubmission = LevelUpData.getSubmissions().some(
            submission =>
                submission.userId === session?.userId &&
                submission.challengeId === challenge.id &&
                submission.status === 'approved'
        );
        const isDone =
            enrollment?.status === 'completed' || approvedSubmission;
        const cancelled = enrollment?.status === 'cancelled';
        const locked = !result.challenge.prerequisiteUnlocked;
        const categoryClass = challenge.categoryKey === 'learning'
            ? 'lavender'
            : challenge.categoryKey === 'creative'
                ? 'peach'
                : 'green';

        root.innerHTML = `
            <section class="challenge-detail-hero card">
                <div>
                    <div class="quick-stats">
                        <span class="badge ${categoryClass}">
                            ${LevelUpUI.escapeHTML(challenge.category || '')}
                        </span>
                        ${LevelUpUI.statusBadge(
                            isDone ? 'completed' : locked ? 'locked' : enrollment ? 'in-progress' : 'active'
                        )}
                    </div>
                    <h1 style="margin-top:15px">${LevelUpUI.escapeHTML(challenge.title)}</h1>
                    <p>${LevelUpUI.escapeHTML(challenge.description)}</p>
                    <div class="quick-stats">
                        <span class="badge">◷ ${LevelUpUI.escapeHTML(challenge.duration || '—')}</span>
                        <span class="badge">${LevelUpUI.escapeHTML(challenge.difficulty || '')}</span>
                        <span class="badge yellow">✦ ${Number(challenge.xp) || 0} XP</span>
                    </div>
                    <button
                        class="btn ${isDone || cancelled ? 'btn-secondary' : 'btn-primary'}"
                        id="join-challenge-btn"
                        style="margin-top:16px"
                        ${locked || isDone || cancelled ? 'disabled' : ''}
                    >
                        ${isDone ? 'Challenge Completed' : cancelled ? 'Enrollment Cancelled' : locked ? '🔒 Prerequisite Not Met' : enrollment ? 'Continue Challenge' : 'Join Challenge'} ↗
                    </button>
                </div>
                <img src="${LevelUpUI.escapeHTML(challenge.art || '')}" alt="">
            </section>
        `;

        document.getElementById('detail-about').innerHTML =
            `<p>${LevelUpUI.escapeHTML(challenge.objective || challenge.description)}</p><p>${LevelUpUI.escapeHTML(challenge.description)}</p>`;

        document.getElementById('detail-tasks').innerHTML = challenge.tasks
            .map(task =>
                `<div class="criteria-row"><span class="check">✓</span><span>${LevelUpUI.escapeHTML(task)}</span></div>`
            )
            .join('');

        document.getElementById('detail-criteria').innerHTML =
            `<p>${LevelUpUI.escapeHTML(challenge.criteria || '')}</p>`;

        document.getElementById('detail-proof').innerHTML =
            `<span class="badge lavender">${LevelUpUI.escapeHTML(challenge.proofType || '')}</span><p class="small" style="margin-top:10px">Verification: ${LevelUpUI.escapeHTML(challenge.verification || '')}. Proof is checked against challenge criteria; uploading a file alone is not automatic proof that the activity was completed.</p>`;

        const prerequisite = result.challenge.prerequisiteChallengeId;
        document.getElementById('detail-reward').innerHTML =
            `<div class="row"><div class="icon-tile">✦</div><div><strong>${Number(challenge.xp) || 0} XP</strong><p class="small">XP is awarded when a submission is approved.</p></div></div>${prerequisite ? `<div class="notice ${locked ? 'warning' : 'success'}" style="margin-top:12px">${locked ? 'Complete the prerequisite before joining.' : 'Prerequisite completed.'}</div>` : '<div class="notice success" style="margin-top:12px">No prerequisite required.</div>'}`;

        bottomLink.href = `challenge-session.html?id=${encodeURIComponent(challenge.id)}`;
        bottomLink.textContent = enrollment
            ? 'Continue Session ↗'
            : 'Start Challenge ↗';
        bottomLink.classList.toggle('hidden', locked || isDone || cancelled);

        if (isDone) {
            bottomLink.textContent = 'View Progress ↗';
            bottomLink.href = 'progress.html';
            bottomLink.classList.remove('hidden');
        }

        async function joinAndContinue(button) {
            button.disabled = true;

            try {
                const joinResponse = await fetch('api/enrollments/index.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json'
                    },
                    body: JSON.stringify({ challenge_id: challenge.id })
                });
                const joined = await joinResponse.json();

                if (!joinResponse.ok || joined.ok !== true || !joined.enrollment) {
                    throw new Error(joined.message || 'Could not join this challenge.');
                }

                LevelUpUI.toast(
                    joined.created
                        ? 'Successfully joined the challenge.'
                        : 'You are already enrolled in this challenge.'
                );
                location.href =
                    `challenge-session.html?id=${encodeURIComponent(challenge.id)}`;
            } catch (error) {
                console.error('Could not join challenge:', error);
                LevelUpUI.toast(error.message, 'error');
                button.disabled = false;
            }
        }

        document.getElementById('join-challenge-btn')?.addEventListener(
            'click',
            event => joinAndContinue(event.currentTarget)
        );

        if (!enrollment && !locked && !isDone) {
            bottomLink.addEventListener('click', event => {
                event.preventDefault();
                joinAndContinue(bottomLink);
            });
        }
    } catch (error) {
        console.error('Could not load challenge enrollment:', error);
        showError(error.message);
    }
});
