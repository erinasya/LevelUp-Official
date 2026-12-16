document.addEventListener('DOMContentLoaded', async () => {
    try { const rp = await fetch('index.php?page=api-profile', { credentials: 'same-origin' }); const jp = await rp.json(); if (jp && jp.success && jp.profile) { LevelUpData.setProfile(Object.assign({}, LevelUpData.getProfile(), jp.profile)); LS.set('preferences', { publicAchievements: !!jp.profile.publicAchievements, reminders: jp.profile.reminders !== false }); if (typeof jp.profile.xp === 'number') LS.set('xp', jp.profile.xp); } } catch (e) { console.warn(e); }
    const session = LevelUpAuth.currentSession();
    const user = LevelUpProgression.currentUser();
    const p = LevelUpData.getProfile();

    const set = (id, v) => {
        const e = document.getElementById(id);

        if (e) {
            e.value = v || '';
        }
    };

    document.getElementById('profile-heading').textContent =
        user?.name || session.name;

   const avatar = document.getElementById('profile-avatar');

    avatar.textContent = '';
    avatar.style.backgroundImage = "url('assets/images/avatars/karina.jpg')";
    avatar.style.backgroundSize = 'cover';
    avatar.style.backgroundPosition = 'center';
    avatar.style.backgroundRepeat = 'no-repeat';

    document.getElementById('profile-summary').textContent =
        session.email;

    document.getElementById('profile-level').textContent =
        'Level ' + (Math.floor(LevelUpData.getXP() / 250) + 1);

    set('profile-name', p.name || session.name);
    set('profile-email', session.email);
    set('profile-bio', p.bio || '');
    set('profile-goal', p.goal || '');
    set('profile-time', p.availableTime || '20–30 minutes per day');

    const prefs = LS.get('preferences', {});

    document.getElementById('profile-public').checked =
        !!prefs.publicAchievements;

    document.getElementById('profile-reminders').checked =
        prefs.reminders !== false;

    document.getElementById('profile-form').addEventListener('submit', e => {
        e.preventDefault();

        const next = Object.assign({}, LevelUpData.getProfile(), {
            name: document.getElementById('profile-name').value.trim(),
            bio: document.getElementById('profile-bio').value.trim(),
            goal: document.getElementById('profile-goal').value.trim(),
            availableTime: document.getElementById('profile-time').value
        });

        LevelUpData.setProfile(next);

        const users = LevelUpData.getUsers().map(u =>
            u.id === session.userId
                ? Object.assign({}, u, { name: next.name })
                : u
        );

        LS.set('users', users);

        const updated = Object.assign({}, session, {
            name: next.name
        });

        LS.set('session', updated);

        document.getElementById('profile-heading').textContent =
            next.name;

       const avatar = document.getElementById('profile-avatar');

        avatar.textContent = '';
        avatar.style.backgroundImage = "url('assets/images/avatars/karina.jpg')";
        avatar.style.backgroundSize = 'cover';
        avatar.style.backgroundPosition = 'center';
        avatar.style.backgroundRepeat = 'no-repeat';

        fetch('index.php?page=api-profile',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(next)}).catch(()=>{}); LevelUpUI.toast('Profile saved successfully.');
    });

    document.getElementById('save-preferences').addEventListener('click', () => {
        LS.set('preferences', {
            publicAchievements: document.getElementById('profile-public').checked,
            reminders: document.getElementById('profile-reminders').checked
        });

        fetch('index.php?page=api-profile',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({publicAchievements:document.getElementById('profile-public').checked,reminders:document.getElementById('profile-reminders').checked})}).catch(()=>{}); LevelUpUI.toast('Preferences saved.');
    });
});