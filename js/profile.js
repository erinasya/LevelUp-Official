document.addEventListener('DOMContentLoaded', () => {
    const session = LevelUpAuth.currentSession();
    const user = LevelUpProgression.currentUser();
    const profileForm = document.getElementById('profile-form');
    const preferencesButton = document.getElementById('save-preferences');

    function mergeProfile(localProfile, serverProfile) {
        const merged = Object.assign({}, localProfile, serverProfile);

        ['bio', 'goal', 'skillLevel', 'availableTime'].forEach(field => {
            if (!serverProfile[field] && localProfile[field]) {
                merged[field] = localProfile[field];
            }
        });

        if (
            !serverProfile.interests.length &&
            !serverProfile.onboardingCompleted &&
            Array.isArray(localProfile.interests)
        ) {
            merged.interests = localProfile.interests;
        }

        return merged;
    }

    function setValue(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.value = value || '';
        }
    }

    function savedProfileForSession() {
        const profile = LevelUpData.getProfile() || {};

        return profile.email?.toLowerCase() === session?.email?.toLowerCase()
            ? profile
            : {};
    }

    function renderProfile(profile) {
        document.getElementById('profile-heading').textContent =
            profile.name || user?.name || session?.name || 'LevelUp member';

        const avatar = document.getElementById('profile-avatar');
        avatar.textContent = '';
        avatar.style.backgroundImage = "url('assets/images/avatars/karina.jpg')";
        avatar.style.backgroundSize = 'cover';
        avatar.style.backgroundPosition = 'center';
        avatar.style.backgroundRepeat = 'no-repeat';

        document.getElementById('profile-summary').textContent =
            profile.email || session?.email || '';

        setValue('profile-name', profile.name || session?.name);
        setValue('profile-email', profile.email || session?.email);
        setValue('profile-bio', profile.bio);
        setValue('profile-goal', profile.goal);
        setValue('profile-time', profile.availableTime || '20–30 minutes per day');
        document.getElementById('profile-public').checked =
            !!profile.publicAchievements;
        document.getElementById('profile-reminders').checked =
            profile.remindersEnabled !== false;
    }

    async function requestProfile(method = 'GET', data = null) {
        const options = {
            method,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        };

        if (data) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(data);
        }

        const response = await fetch('api/profile/profile.php', options);
        let result;

        try {
            result = await response.json();
        } catch (error) {
            throw new Error('The profile service returned an invalid response.');
        }

        if (!response.ok || result.ok !== true || !result.profile) {
            throw new Error(result.message || 'Could not load or save your profile.');
        }

        return result.profile;
    }

    async function loadProfile() {
        try {
            const preferences = LS.get('preferences', null);
            const hasLegacyPreferences =
                preferences &&
                typeof preferences.publicAchievements === 'boolean' &&
                typeof preferences.reminders === 'boolean';
            const serverProfile = hasLegacyPreferences
                ? await requestProfile('PUT', {
                    publicAchievements: preferences.publicAchievements,
                    remindersEnabled: preferences.reminders
                })
                : await requestProfile();
            const localProfile = savedProfileForSession();
            const profile = mergeProfile(localProfile, serverProfile);

            if (hasLegacyPreferences) {
                LS.set('preferences', {
                    publicAchievements: serverProfile.publicAchievements,
                    reminders: serverProfile.remindersEnabled
                });
            }

            renderProfile(profile);
        } catch (error) {
            console.error('Could not load the profile from the API:', error);
            renderProfile(savedProfileForSession());
            LevelUpUI.toast(
                'Could not load your saved profile from the server.',
                'error'
            );
        }
    }

    async function loadProgression() {
        try {
            const response = await fetch('api/user/progression.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            });
            const result = await response.json();
            if (!response.ok || result.ok !== true || !Number.isFinite(Number(result.totalXp))) {
                throw new Error(result.message || 'Could not load your XP.');
            }
            document.getElementById('profile-level').textContent =
                `Level ${Math.floor(Number(result.totalXp) / 250) + 1}`;
        } catch (error) {
            console.error('Could not load XP for profile:', error);
            document.getElementById('profile-level').textContent = 'Level unavailable';
        }
    }

    profileForm.addEventListener('submit', async event => {
        event.preventDefault();

        const submitButton = profileForm.querySelector('[type="submit"]');
        submitButton.disabled = true;

        try {
            const savedProfile = await requestProfile('PUT', {
                name: document.getElementById('profile-name').value.trim(),
                bio: document.getElementById('profile-bio').value.trim(),
                goal: document.getElementById('profile-goal').value.trim(),
                availableTime: document.getElementById('profile-time').value
            });

            const localProfile = savedProfileForSession();
            const profile = mergeProfile(localProfile, savedProfile);
            LevelUpData.setProfile(profile);

            if (session) {
                LS.set('session', Object.assign({}, session, {
                    name: savedProfile.name
                }));
            }

            renderProfile(profile);
            LevelUpUI.toast('Profile saved successfully.');
        } catch (error) {
            console.error('Could not save the profile:', error);
            LevelUpUI.toast(error.message, 'error');
        } finally {
            submitButton.disabled = false;
        }
    });

    preferencesButton.addEventListener('click', async () => {
        preferencesButton.disabled = true;

        const preferences = {
            publicAchievements: document.getElementById('profile-public').checked,
            remindersEnabled: document.getElementById('profile-reminders').checked
        };

        try {
            const savedProfile = await requestProfile('PUT', preferences);
            const currentProfile = savedProfileForSession();
            if (Object.keys(currentProfile).length) {
                LevelUpData.setProfile(mergeProfile(currentProfile, savedProfile));
            }
            LS.set('preferences', {
                publicAchievements: savedProfile.publicAchievements,
                reminders: savedProfile.remindersEnabled
            });
            LevelUpUI.toast('Preferences saved.');
        } catch (error) {
            console.error('Could not save profile preferences:', error);
            LevelUpUI.toast(error.message, 'error');
        } finally {
            preferencesButton.disabled = false;
        }
    });

    renderProfile(savedProfileForSession());
    loadProfile();
    loadProgression();
});
