document.addEventListener('DOMContentLoaded', async () => {
    const s = LevelUpAuth.currentSession();
    const user = LevelUpProgression.currentUser();

    if (!s) return;

    document.querySelectorAll('[data-user-name]').forEach(n => {
        n.textContent = (user?.name || s.name).split(' ')[0];
    });

    let enrollmentResult;
    let submissionResult;
    let progressionResult;
    try {
        const responses = await Promise.all([
            fetch('api/enrollments/index.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }),
            fetch('api/submissions/index.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }),
            fetch('api/user/progression.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            })
        ]);
        [enrollmentResult, submissionResult, progressionResult] =
            await Promise.all(responses.map(response => response.json()));
        if (
            responses.some(response => !response.ok) ||
            enrollmentResult.ok !== true ||
            !Array.isArray(enrollmentResult.enrollments) ||
            submissionResult.ok !== true ||
            !Array.isArray(submissionResult.submissions) ||
            progressionResult.ok !== true ||
            !Array.isArray(progressionResult.earnedAchievements) ||
            !Number.isFinite(Number(progressionResult.totalXp))
        ) {
            throw new Error(
                enrollmentResult.message ||
                submissionResult.message ||
                progressionResult.message ||
                'Could not load your dashboard data.'
            );
        }
    } catch (error) {
        console.error('Could not load dashboard data from the API:', error);
        document.getElementById('dashboard-path').innerHTML =
            LevelUpUI.emptyState(
                'Dashboard data unavailable',
                error.message || 'Could not retrieve your saved progress.'
            );
        document.getElementById('dashboard-active').innerHTML = '';
        document.getElementById('dashboard-recommended').innerHTML = '';
        document.getElementById('dashboard-achievements').innerHTML = '';
        document.querySelectorAll('[data-stat]').forEach(element => {
            element.textContent = '—';
        });
        return;
    }

    const en = enrollmentResult.enrollments
        .filter(enrollment => enrollment.status !== 'cancelled')
        .map(enrollment => ({ ...enrollment, userId: s.userId }));
    const subs = submissionResult.submissions.map(submission => ({
        ...submission,
        userId: s.userId
    }));
    const earned = progressionResult.earnedAchievements;

    const completed =
        en.filter(e => e.status === 'completed').length +
        subs.filter(
            x =>
                x.status === 'approved' &&
                !en.some(
                    e =>
                        e.challengeId === x.challengeId &&
                        e.status === 'completed'
                )
        ).length;

    document.querySelector('[data-stat="completed"]').textContent = completed;

    document.querySelector('[data-stat="active"]').textContent =
        en.filter(e => e.status === 'in-progress').length;

    document.querySelector('[data-stat="achievements"]').textContent =
        earned.length;

    document.querySelector('[data-stat="xp"]').textContent =
        Number(progressionResult.totalXp);

    const paths = LevelUpData.getPaths();

    const path =
        paths.find(
            p => p.categoryKey === (user?.interests?.[0] || 'learning')
        ) || paths[0];

    const relevant = path.challengeIds
        .map(id => LevelUpData.challengeById(id))
        .filter(Boolean);

    const done = relevant.filter(
        c =>
            en.some(
                e =>
                    e.challengeId === c.id &&
                    e.status === 'completed'
            ) ||
            subs.some(
                x =>
                    x.challengeId === c.id &&
                    x.status === 'approved'
            )
    ).length;

    document.getElementById('dashboard-path').innerHTML =
        `<div class="dashboard-path-mini"><img src="${path.art}" alt=""><div style="flex:1"><div class="between"><strong>${LevelUpUI.escapeHTML(path.title)}</strong><span class="badge lavender">${done}/${relevant.length} stages</span></div><p class="small">${LevelUpUI.escapeHTML(path.description)}</p><div class="progress-track"><div class="progress-fill" style="width:${relevant.length ? done / relevant.length * 100 : 0}%"></div></div><a class="link" href="growth-path.html?id=${path.id}">Continue the journey ↗</a></div></div>`;

    const activeIds = en
        .filter(e => e.status === 'in-progress')
        .map(e => e.challengeId);


const active = activeIds
    .map(id => LevelUpData.challengeById(id))
    .filter(Boolean);

document.getElementById('dashboard-active').innerHTML =
    active.length
        ? active.slice(0, 3)
            .map(challenge => LevelUpUI.challengeCard(challenge))
            .join('')
        : LevelUpUI.emptyState(
            'No active challenges yet',
            'Choose your first challenge to get started.',
            '<a class="btn btn-primary" href="challenges.html">Explore Challenges</a>'
        );

    

const recommendation = LevelUpData.getChallenges()
    .filter(c => c.status === 'active' && !activeIds.includes(c.id))
    .filter(
        c =>
            !c.prerequisite ||
            subs.some(
                x =>
                    x.challengeId === c.prerequisite &&
                    x.status === 'approved'
            ) ||
            en.some(
                e =>
                    e.challengeId === c.prerequisite &&
                    e.status === 'completed'
            )
    )
    .slice(0, 4);

document.getElementById('dashboard-recommended').innerHTML =
    recommendation.length
        ? recommendation
            .map(challenge => LevelUpUI.challengeCard(challenge))
            .join('')
        : LevelUpUI.emptyState(
            'Everything is covered',
            'Try exploring another development path.',
            '<a class="btn btn-primary" href="challenges.html">View Challenges</a>'
        );



    const catalog = LevelUpData.getAchievements();
    const chosen = earned.slice(-2).reverse();

    document.getElementById('dashboard-achievements').innerHTML =
        chosen.length
            ? chosen
                .map(a => {
                    const c = catalog.find(
                        x => x.id === a.achievementId
                    );

                    return `<div class="activity-row"><div class="activity-icon">${c?.icon || '✦'}</div><div><strong>${c?.title || 'Achievement'}</strong><p>${c?.description || ''}</p></div><span class="badge yellow">Earned</span></div>`;
                })
                .join('')
            : LevelUpUI.emptyState(
                'Your first achievement is waiting',
                'Complete a challenge and meet its criteria to earn an achievement.'
            );
});