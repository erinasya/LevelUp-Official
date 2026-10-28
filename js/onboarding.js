document.addEventListener('DOMContentLoaded', () => {
    const selected = new Set(['learning']);
    const goal = document.getElementById('goal');
    const recommendation = document.getElementById('onboarding-recommendation');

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

    document.querySelectorAll('[data-interest]').forEach(btn => {
        btn.addEventListener('click', () => {
            const key = btn.dataset.interest;

            if (selected.has(key)) {
                selected.delete(key);
                btn.classList.remove('selected');
            } else {
                selected.add(key);
                btn.classList.add('selected');
            }

            updateRec();
        });
    });

    function updateRec() {
        let txt = selected.has('creative')
            ? 'Creative Design Journey'
            : selected.has('healthy')
                ? 'Healthy Habit Starter'
                : 'Reading & Critical Thinking';

        recommendation.textContent =
            txt + ' · recommendation based on your interests';
    }

    goal.addEventListener('change', () => {
        if (
            goal.value.toLowerCase().includes('creative') ||
            goal.value.toLowerCase().includes('digital skill')
        ) {
            selected.add('creative');
        } else if (goal.value.toLowerCase().includes('routine')) {
            selected.add('healthy');
        } else {
            selected.add('learning');
        }

        document.querySelectorAll('[data-interest]').forEach(b => {
            b.classList.toggle(
                'selected',
                selected.has(b.dataset.interest)
            );
        });

        updateRec();
    });

    async function loadProfile() {
        try {
            const response = await fetch('api/profile/profile.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            });
            const result = await response.json();

            if (!response.ok || result.ok !== true || !result.profile) {
                throw new Error(result.message || 'Could not load your saved profile.');
            }

            const profile = result.profile;
            const savedProfile = LevelUpData.getProfile() || {};
            const localProfile = savedProfile.email?.toLowerCase() ===
                profile.email.toLowerCase()
                ? savedProfile
                : {};
            const displayedProfile = mergeProfile(localProfile, profile);

            if ([...goal.options].some(
                option => option.value === displayedProfile.goal
            )) {
                goal.value = displayedProfile.goal;
            }

            const skillLevel = document.getElementById('skill-level');
            if (['Beginner', 'Intermediate', 'Advanced'].includes(displayedProfile.skillLevel)) {
                skillLevel.value = displayedProfile.skillLevel;
            }

            const availableTime = document.getElementById('available-time');
            if ([...availableTime.options].some(
                option => option.value === displayedProfile.availableTime
            )) {
                availableTime.value = displayedProfile.availableTime;
            }

            if (displayedProfile.interests.length || displayedProfile.onboardingCompleted) {
                selected.clear();
                displayedProfile.interests.forEach(interest => selected.add(interest));
            }

            document.querySelectorAll('[data-interest]').forEach(button => {
                button.classList.toggle(
                    'selected',
                    selected.has(button.dataset.interest)
                );
            });

            if (profile.onboardingCompleted) {
                LS.set('onboardingDone', true);
            }
            updateRec();
        } catch (error) {
            console.error('Could not load the saved onboarding profile:', error);
            LevelUpUI.toast(
                'Could not load saved profile details. You can still update them and try again.',
                'error'
            );
        }
    }

    document.getElementById('onboarding-form').addEventListener('submit', async e => {
        e.preventDefault();

        const submitButton = e.currentTarget.querySelector('[type="submit"]');
        submitButton.disabled = true;

        const profile = {
            goal: goal.value,
            interests: [...selected],
            skillLevel: document.getElementById('skill-level').value,
            availableTime: document.getElementById('available-time').value,
            onboardingCompleted: true
        };

        try {
            const response = await fetch('api/profile/profile.php', {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json'
                },
                body: JSON.stringify(profile)
            });
            const result = await response.json();

            if (!response.ok || result.ok !== true || !result.profile) {
                throw new Error(result.message || 'Could not save your goal.');
            }

            const currentProfile = LevelUpData.getProfile() || {};
            const existingProfile = currentProfile.email?.toLowerCase() ===
                result.profile.email.toLowerCase()
                ? currentProfile
                : {};
            LevelUpData.setProfile(mergeProfile(
                existingProfile,
                Object.assign({}, result.profile, { skillLevel: profile.skillLevel })
            ));
            LS.set('onboardingDone', true);
            LevelUpUI.toast('Goal saved successfully.');

            setTimeout(() => location.href = 'dashboard.html', 500);
        } catch (error) {
            console.error('Could not save the onboarding profile:', error);
            LevelUpUI.toast(
                error.message || 'Could not save your goal. Please try again.',
                'error'
            );
        } finally {
            submitButton.disabled = false;
        }
    });

    loadProfile();
});