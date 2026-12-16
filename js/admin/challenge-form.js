document.addEventListener('DOMContentLoaded', async () => {
    const params = new URLSearchParams(location.search),
        id = params.get('id');
    const byId = x => document.getElementById(x);
    const form = byId('admin-challenge-form');
    const prereq = byId('challenge-prerequisite');
    const pathSelect = byId('challenge-path');

    let existing = null;

    function preview() {
        const catText = byId('challenge-category').selectedOptions[0]?.text || '';
        byId('challenge-form-preview').innerHTML = `
            <span class="badge">${LevelUpUI.escapeHTML(catText)}</span>
            <h3 style="margin-top:10px">${LevelUpUI.escapeHTML(byId('challenge-title').value || 'Challenge name')}</h3>
            <p class="small">${LevelUpUI.escapeHTML(byId('challenge-description').value || 'Short challenge description.')}</p>
            <p class="small muted">${LevelUpUI.escapeHTML(byId('challenge-duration').value)} · ${byId('challenge-xp').value || 0} XP</p>
        `;
    }

    try {
        const [pathsRes, chalsRes] = await Promise.all([
            fetch('../index.php?page=api-growth-paths', { credentials: 'same-origin' }),
            fetch('../index.php?page=api-challenges', { credentials: 'same-origin' })
        ]);
        const pathsData = await pathsRes.json();
        const chalsData = await chalsRes.json();

        if (!pathsData.success) throw new Error(pathsData.message || 'Failed to load growth paths.');
        if (!chalsData.success) throw new Error(chalsData.message || 'Failed to load challenges.');

        const paths = pathsData.paths || [];
        const all = chalsData.challenges || [];
        existing = id ? all.find(c => c.id === id) || null : null;

        pathSelect.innerHTML = `<option value="">No Growth Path</option>` + paths
            .map(p => `<option value="${LevelUpUI.escapeHTML(p.id)}">${LevelUpUI.escapeHTML(p.title)}</option>`)
            .join('');

        all.filter(c => c.id !== id).forEach(c => {
            const o = document.createElement('option');
            o.value = c.id;
            o.textContent = c.title;
            prereq.appendChild(o);
        });

        if (existing) {
            byId('admin-challenge-form-title').textContent = 'Edit Challenge';
            byId('challenge-title').value = existing.title;
            byId('challenge-description').value = existing.description;
            byId('challenge-category').value = existing.categoryKey;
            byId('challenge-difficulty').value = existing.difficulty;
            byId('challenge-duration').value = existing.duration;
            byId('challenge-xp').value = existing.xp;
            byId('challenge-objective').value = existing.objective || '';
            byId('challenge-tasks').value = (existing.tasks || []).join('\n');
            byId('challenge-criteria').value = existing.criteria;
            byId('challenge-proof').value = existing.proofType;
            byId('challenge-verification').value = existing.verification;
            byId('challenge-path').value = existing.pathId || '';
            byId('challenge-stage').value = existing.stage || 1;
            prereq.value = existing.prerequisite || '';
            byId('challenge-status').value = existing.status;
        }
    } catch (err) {
        LevelUpUI.toast('Failed to load form data: ' + err.message, 'error');
    }

    function payload(forceStatus) {
        const title = byId('challenge-title').value.trim(),
            description = byId('challenge-description').value.trim(),
            criteria = byId('challenge-criteria').value.trim(),
            categoryKey = byId('challenge-category').value;

        const category = ({
            'learning': 'Learning & Focus',
            'creative': 'Creative & Digital Skills',
            'healthy': 'Healthy Habits'
        })[categoryKey] || 'Learning & Focus';

        const dur = byId('challenge-duration').value.trim() || '5 days';

        const tasks = byId('challenge-tasks').value
            .split('\n')
            .map(x => x.trim())
            .filter(Boolean);

        return {
            id: existing ? existing.id : '',
            featured: existing ? existing.featured : false,
            title,
            description,
            category,
            categoryKey,
            difficulty: byId('challenge-difficulty').value,
            duration: dur,
            durationDays: parseInt(dur, 10) || 5,
            objective: byId('challenge-objective').value.trim() || description,
            tasks,
            criteria,
            proofType: byId('challenge-proof').value,
            verification: byId('challenge-verification').value,
            xp: Math.max(0, Number(byId('challenge-xp').value) || 0),
            pathId: byId('challenge-path').value,
            stage: Math.max(1, Number(byId('challenge-stage').value) || 1),
            prerequisite: prereq.value || null,
            status: forceStatus || byId('challenge-status').value,
            icon: categoryKey === 'learning' ? '📚' :
                categoryKey === 'creative' ? '🎨' : '🌱',
            art: categoryKey === 'learning' ? 'assets/images/illustrations/reading.svg' :
                categoryKey === 'creative' ? 'assets/images/illustrations/creative.svg' :
                    'assets/images/illustrations/healthy.svg'
        };
    }

    async function save(forceStatus) {
        const title = byId('challenge-title').value.trim(),
            desc = byId('challenge-description').value.trim(),
            criteria = byId('challenge-criteria').value.trim();

        if (!title || !desc || !criteria) {
            LevelUpUI.toast('Enter a name, description, and completion criteria.', 'error');
            form.reportValidity();
            return false;
        }

        const item = payload(forceStatus);

        if (item.status === 'active' && item.tasks.length === 0) {
            LevelUpUI.toast('An active challenge must have at least one task.', 'error');
            return false;
        }

        try {
            const res = await fetch('../index.php?page=api-challenges', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(item)
            });
            const data = await res.json();

            if (!data.success) {
                throw new Error(data.message || 'Failed to save challenge.');
            }

            LevelUpUI.toast('Challenge saved successfully.');
            setTimeout(() => location.href = LevelUpUI.rootPrefix() + 'index.php?page=admin-challenges', 450);
            return true;
        } catch (err) {
            LevelUpUI.toast(err.message, 'error');
            return false;
        }
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        save();
    });

    byId('save-challenge-draft').addEventListener('click', () => save('draft'));

    [
        'challenge-title',
        'challenge-description',
        'challenge-category',
        'challenge-duration',
        'challenge-xp'
    ].forEach(fieldId => byId(fieldId).addEventListener('input', preview));

    preview();
});