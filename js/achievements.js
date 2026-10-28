document.addEventListener('DOMContentLoaded', async () => {
    const catalog = LevelUpData.getAchievements();
    let mode = 'all';

    const grid = document.getElementById('achievement-grid');
    const earnedCount = document.getElementById('achievement-count');
    let earned = [];
    let earnedIds = [];

    function render() {
        const list = catalog.filter(
            a =>
                mode === 'all' ||
                (mode === 'earned'
                    ? earnedIds.includes(a.id)
                    : !earnedIds.includes(a.id))
        );

        grid.innerHTML = list
            .map(a => {
                const own = earned.find(e => e.achievementId === a.id);

                return `<article class="card achievement-card ${own ? '' : 'locked'}"><div class="achievement-art"><img src="${a.art}" alt="" onerror="this.style.display='none'"><span>${a.icon}</span></div><h3>${a.title}</h3><p>${a.description}</p>${own ? `<span class="badge green">Earned ${LevelUpUI.formatDate(own.earnedAt)}</span>` : `<span class="badge gray">Locked</span>`}<details style="width:100%;text-align:left;margin-top:8px"><summary class="link">${own ? 'Achievement details' : 'How to unlock'}</summary><p style="margin-top:9px">${a.criteria}</p>${a.unlock ? `<p class="small">Unlocks: ${LevelUpData.challengeById(a.unlock)?.title || 'advanced challenge'}</p>` : ''}</details></article>`;
            })
            .join('');
    }

    document.querySelectorAll('[data-achievement-filter]').forEach(b => {
        b.addEventListener('click', () => {
            mode = b.dataset.achievementFilter;

            document.querySelectorAll('[data-achievement-filter]').forEach(x => {
                x.classList.toggle('active', x === b);
            });

            render();
        });
    });

    grid.innerHTML = LevelUpUI.emptyState(
        'Loading achievements',
        'Retrieving your saved rewards.'
    );

    try {
        const response = await fetch('api/user/progression.php', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (
            !response.ok ||
            result.ok !== true ||
            !Array.isArray(result.earnedAchievements) ||
            !Number.isFinite(Number(result.totalXp))
        ) {
            throw new Error(result.message || 'Could not load your rewards.');
        }

        earned = result.earnedAchievements;
        earnedIds = earned.map(item => item.achievementId);
        const xp = Number(result.totalXp);
        earnedCount.textContent = `${earned.length} earned`;
        document.getElementById('achievement-xp').textContent = `${xp} XP`;
        document.getElementById('achievement-level').textContent =
            `Level ${Math.floor(xp / 250) + 1}`;
        document.getElementById('achievement-xp-bar').style.width =
            `${xp % 250 / 250 * 100}%`;

        const unlocks = catalog
            .filter(achievement => earnedIds.includes(achievement.id) && achievement.unlock)
            .map(achievement => LevelUpData.challengeById(achievement.unlock))
            .filter(Boolean);
        document.getElementById('achievement-unlocks').innerHTML =
            unlocks.length
                ? unlocks.map(LevelUpUI.challengeCard).join('')
                : LevelUpUI.emptyState(
                    'The next step is waiting',
                    'Complete the right milestone to unlock the next challenge.',
                    '<a class="btn btn-primary" href="challenges.html">Explore Challenges</a>'
                );
        render();
    } catch (error) {
        console.error('Could not load achievements and XP:', error);
        earnedCount.textContent = '—';
        document.getElementById('achievement-xp').textContent = '—';
        document.getElementById('achievement-level').textContent = '—';
        grid.innerHTML = LevelUpUI.emptyState(
            'Rewards unavailable',
            error.message || 'Could not retrieve your achievements and XP.'
        );
        document.getElementById('achievement-unlocks').innerHTML = '';
    }
});