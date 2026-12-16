document.addEventListener('DOMContentLoaded', async () => {
    const API = LevelUpAuth.rootPrefix() + 'index.php?page=api-admin-rewards';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));

    let state = {
        rewards: [],
        xpRules: { task: 5, challenge: 80, stage: 25 },
        achievements: [],
        challenges: []
    };

    const reqTypeEl = document.getElementById('reward-req-type');
    const reqWrapEl = document.getElementById('reward-req-value-wrap');

    function renderRequirementInput(selectedType, currentValue = '') {
        if (!selectedType) {
            reqWrapEl.innerHTML = `
                <label for="reward-req-value">Requirement Value</label>
                <input id="reward-req-value" type="text" placeholder="No prerequisite selected" disabled>
            `;
            return;
        }

        if (selectedType === 'min_level') {
            reqWrapEl.innerHTML = `
                <label for="reward-req-value">Minimum Level *</label>
                <input id="reward-req-value" type="number" min="1" value="${esc(currentValue || '2')}" required>
            `;
            return;
        }

        if (selectedType === 'achievement') {
            const opts = state.achievements.map(a =>
                `<option value="${esc(a.id)}" ${a.id === currentValue ? 'selected' : ''}>${esc(a.title)} (${esc(a.id)})</option>`
            ).join('');
            reqWrapEl.innerHTML = `
                <label for="reward-req-value">Required Achievement *</label>
                <select id="reward-req-value" required>${opts}</select>
            `;
            return;
        }

        if (selectedType === 'challenge') {
            const opts = state.challenges.map(c =>
                `<option value="${esc(c.id)}" ${c.id === currentValue ? 'selected' : ''}>${esc(c.title)} (${esc(c.id)})</option>`
            ).join('');
            reqWrapEl.innerHTML = `
                <label for="reward-req-value">Completed Challenge *</label>
                <select id="reward-req-value" required>${opts}</select>
            `;
        }
    }

    reqTypeEl.addEventListener('change', () => {
        renderRequirementInput(reqTypeEl.value, '');
    });

    function resetRewardForm() {
        document.getElementById('reward-id').value = '';
        document.getElementById('reward-title').value = '';
        document.getElementById('reward-category').value = 'Learning Material';
        document.getElementById('reward-description').value = '';
        document.getElementById('reward-icon').value = '🎁';
        document.getElementById('reward-xp-cost').value = '50';
        document.getElementById('reward-stock').value = '';
        document.getElementById('reward-max-claims').value = '1';
        document.getElementById('reward-status').value = 'active';
        document.getElementById('reward-link-url').value = '';
        document.getElementById('reward-req-type').value = '';
        document.getElementById('reward-req-label').value = '';
        renderRequirementInput('', '');

        document.getElementById('reward-form-heading').textContent = 'Add / Edit Benefit Reward';
        document.getElementById('reward-form-reset').classList.add('hidden');
    }

    document.getElementById('reward-form-reset').addEventListener('click', resetRewardForm);

    function editReward(id) {
        const r = state.rewards.find(x => x.id === id);
        if (!r) return;

        document.getElementById('reward-id').value = r.id;
        document.getElementById('reward-title').value = r.title;
        document.getElementById('reward-category').value = r.category;
        document.getElementById('reward-description').value = r.description;
        document.getElementById('reward-icon').value = r.icon || '🎁';
        document.getElementById('reward-xp-cost').value = r.xpCost;
        document.getElementById('reward-stock').value = r.stock !== null ? r.stock : '';
        document.getElementById('reward-max-claims').value = r.maxClaimsPerUser || 1;
        document.getElementById('reward-status').value = r.status;
        document.getElementById('reward-link-url').value = r.linkUrl || '';
        document.getElementById('reward-req-type').value = r.reqType || '';
        renderRequirementInput(r.reqType || '', r.reqValue || '');
        document.getElementById('reward-req-label').value = r.reqLabel || '';

        document.getElementById('reward-form-heading').textContent = `Edit: ${r.title}`;
        document.getElementById('reward-form-reset').classList.remove('hidden');
        document.getElementById('reward-rule-form').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function renderAll() {
        document.getElementById('xp-task').value = state.xpRules.task;
        document.getElementById('xp-challenge').value = state.xpRules.challenge;
        document.getElementById('xp-stage').value = state.xpRules.stage;

        const rewardsTbody = document.getElementById('admin-rewards-table');
        rewardsTbody.innerHTML = state.rewards.map(r => {
            const stockLabel = r.stock === null ? '∞' : r.stock;
            const reqText = r.reqType
                ? `${esc(r.reqLabel || `${r.reqType}: ${r.reqValue}`)}`
                : '<span class="muted">None</span>';

            return `
                <tr>
                    <td>
                        <div class="row">
                            <div class="icon-tile">${esc(r.icon)}</div>
                            <div>
                                <div class="table-title">${esc(r.title)}</div>
                                <div class="table-sub">${esc(r.category)}</div>
                            </div>
                        </div>
                    </td>
                    <td><strong>${r.xpCost} XP</strong></td>
                    <td>${stockLabel} / max ${r.maxClaimsPerUser}</td>
                    <td>${reqText}</td>
                    <td>${r.totalClaimed}x</td>
                    <td>${LevelUpUI.statusBadge(r.status === 'active' ? 'active' : 'rejected')}</td>
                    <td>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <button type="button" class="btn btn-secondary btn-sm" data-edit-reward="${esc(r.id)}">
                                Edit
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm" data-toggle-reward="${esc(r.id)}">
                                ${r.status === 'active' ? 'Disable' : 'Enable'}
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('') || `<tr><td colspan="7" class="muted">No rewards configured yet.</td></tr>`;

        const achList = state.achievements.length ? state.achievements : LevelUpData.getAchievements();
        document.getElementById('reward-achievement-table').innerHTML = achList.map(a => `
            <tr>
                <td>
                    <div class="row">
                        <div class="icon-tile">${esc(a.icon)}</div>
                        <div class="table-title">${esc(a.title)}</div>
                    </div>
                </td>
                <td>${esc(a.criteria)}</td>
                <td>${a.xp}</td>
                <td>${esc(a.unlockTitle || (a.unlock ? LevelUpData.challengeById(a.unlock)?.title || a.unlock : 'None'))}</td>
                <td>${LevelUpUI.statusBadge(a.status || 'active')}</td>
            </tr>
        `).join('');
    }

    // Simpan XP Rules ke MySQL
    document.getElementById('xp-rules-form').addEventListener('submit', async e => {
        e.preventDefault();

        const payload = {
            action: 'save_xp_rules',
            task: Number(document.getElementById('xp-task').value) || 0,
            challenge: Number(document.getElementById('xp-challenge').value) || 0,
            stage: Number(document.getElementById('xp-stage').value) || 0
        };

        try {
            const res = await fetch(API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (!res.ok || !json?.success) {
                throw new Error(json?.message || 'Gagal menyimpan XP Rules.');
            }

            state.xpRules = json.data;
            LS.set('xpRules', json.data);
            LevelUpUI.toast(json.message || 'XP rules updated.');
        } catch (err) {
            LevelUpUI.toast(err.message || 'Gagal menyimpan XP Rules.', 'error');
        }
    });

    // Simpan Reward Rule ke MySQL
    document.getElementById('reward-rule-form').addEventListener('submit', async e => {
        e.preventDefault();

        const reqValueInput = document.getElementById('reward-req-value');
        const payload = {
            action: 'save_reward',
            id: document.getElementById('reward-id').value.trim(),
            title: document.getElementById('reward-title').value.trim(),
            category: document.getElementById('reward-category').value.trim(),
            description: document.getElementById('reward-description').value.trim(),
            icon: document.getElementById('reward-icon').value.trim(),
            xp_cost: Number(document.getElementById('reward-xp-cost').value) || 0,
            stock: document.getElementById('reward-stock').value,
            max_claims_per_user: Number(document.getElementById('reward-max-claims').value) || 1,
            status: document.getElementById('reward-status').value,
            link_url: document.getElementById('reward-link-url').value.trim(),
            req_type: reqTypeEl.value,
            req_value: reqValueInput ? reqValueInput.value.trim() : '',
            req_label: document.getElementById('reward-req-label').value.trim()
        };

        try {
            const res = await fetch(API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (!res.ok || !json?.success) {
                throw new Error(json?.message || 'Gagal menyimpan aturan reward.');
            }

            state = json.data;
            resetRewardForm();
            renderAll();
            LevelUpUI.toast(json.message || 'Reward rule saved.');
        } catch (err) {
            LevelUpUI.toast(err.message || 'Gagal menyimpan aturan reward.', 'error');
        }
    });

    document.getElementById('admin-rewards-table').addEventListener('click', async e => {
        const editBtn = e.target.closest('[data-edit-reward]');
        if (editBtn) {
            editReward(editBtn.dataset.editReward);
            return;
        }

        const toggleBtn = e.target.closest('[data-toggle-reward]');
        if (toggleBtn) {
            try {
                const res = await fetch(API, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'toggle_status', id: toggleBtn.dataset.toggleReward })
                });
                const json = await res.json();
                if (!res.ok || !json?.success) {
                    throw new Error(json?.message || 'Gagal mengubah status.');
                }
                state = json.data;
                renderAll();
                LevelUpUI.toast(json.message || 'Status updated.');
            } catch (err) {
                LevelUpUI.toast(err.message || 'Gagal mengubah status.', 'error');
            }
        }
    });

    // Muat data admin dari MySQL
    try {
        const res = await fetch(API, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const json = await res.json();
        if (!res.ok || !json?.success || !json.data) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }
        state = json.data;
    } catch (err) {
        console.warn('[admin/rewards] gagal memuat data:', err);
        LevelUpUI.toast('Could not load reward rules from database.', 'error');
    }

    renderAll();
});