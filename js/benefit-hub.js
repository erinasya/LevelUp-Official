document.addEventListener('DOMContentLoaded', async () => {
    const API = LevelUpAuth.rootPrefix() + 'index.php?page=api-rewards';
    const esc = v => LevelUpUI.escapeHTML(v == null ? '' : String(v));

    const grid = document.getElementById('benefit-grid');
    const filterButtons = Array.from(document.querySelectorAll('#benefit-filters [data-benefit-filter]'));

    let state = {
        totalXp: 0,
        spentXp: 0,
        xpBalance: 0,
        level: 1,
        rewards: []
    };
    let activeFilter = 'all';
    let claimingId = null;

    // Sisipkan indikator XP Balance ke bagian hero
    function renderWalletSummary() {
        const hero = document.querySelector('.benefit-hero');
        if (!hero) return;

        let wallet = document.getElementById('benefit-xp-wallet');
        if (!wallet) {
            wallet = document.createElement('div');
            wallet.id = 'benefit-xp-wallet';
            wallet.style.cssText = 'margin-top: 14px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;';
            const firstCol = hero.querySelector('div');
            if (firstCol) {
                firstCol.appendChild(wallet);
            }
        }

        wallet.innerHTML = `
            <span class="badge blue" style="font-size: 0.9rem; padding: 6px 12px;">
                ⚡ XP Balance: <strong>${state.xpBalance} XP</strong>
            </span>
            <span class="badge lavender" style="font-size: 0.85rem; padding: 6px 12px;">
                Level ${state.level} · Total Earned: ${state.totalXp} XP
            </span>
        `;
    }

    function renderGrid() {
        renderWalletSummary();

        let list = state.rewards.slice();
        if (activeFilter === 'available') {
            list = list.filter(r => r.requirementsMet || r.alreadyClaimed);
        } else if (activeFilter === 'locked') {
            list = list.filter(r => !r.requirementsMet && !r.alreadyClaimed);
        }

        if (!list.length) {
            grid.innerHTML = LevelUpUI.emptyState(
                'No benefits in this view',
                'Try switching filters or complete more challenges to unlock new benefits.'
            );
            return;
        }

        grid.innerHTML = list.map(r => {
            let statusBadge = '';
            if (r.alreadyClaimed) {
                statusBadge = '<span class="badge green">Claimed ✓</span>';
            } else if (r.canClaim) {
                statusBadge = '<span class="badge blue">Available</span>';
            } else if (!r.requirementsMet) {
                statusBadge = '<span class="badge yellow">Locked</span>';
            } else if (!r.inStock) {
                statusBadge = '<span class="badge peach">Out of Stock</span>';
            } else {
                statusBadge = '<span class="badge lavender">Need XP</span>';
            }

            const reqListHTML = (r.requirements || []).map(rq => `
                <div class="small" style="display: flex; align-items: center; gap: 6px; margin-top: 4px; color: ${rq.met ? '#1f7a4c' : '#64748b'};">
                    <span>${rq.met ? '✓' : '🔒'}</span>
                    <span>${esc(rq.label)}</span>
                </div>
            `).join('');

            const stockText = r.stock === null
                ? 'Unlimited availability'
                : (r.stock > 0 ? `${r.stock} remaining` : 'Out of stock');

            let actionHTML = '';
            if (r.alreadyClaimed) {
                actionHTML = r.linkUrl
                    ? `<a href="${esc(r.linkUrl)}" target="_blank" rel="noopener" class="btn btn-dark btn-block">Open Benefit ↗</a>`
                    : `<button class="btn btn-secondary btn-block" disabled>Claimed ✓</button>`;
            } else if (r.canClaim) {
                const isBusy = claimingId === r.id;
                actionHTML = `
                    <button
                        type="button"
                        class="btn btn-primary btn-block"
                        data-claim-id="${esc(r.id)}"
                        data-claim-cost="${r.xpCost}"
                        data-claim-title="${esc(r.title)}"
                        ${isBusy ? 'disabled' : ''}
                    >
                        ${isBusy ? 'Claiming...' : `Claim Benefit (${r.xpCost} XP)`}
                    </button>
                `;
            } else {
                actionHTML = `
                    <button type="button" class="btn btn-secondary btn-block" disabled>
                        ${esc(r.lockReason || 'Locked')}
                    </button>
                `;
            }

            return `
                <article class="card" style="display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                    <div>
                        <div class="between" style="align-items: flex-start; gap: 10px;">
                            <div class="icon-tile" style="font-size: 1.5rem;">${esc(r.icon)}</div>
                            ${statusBadge}
                        </div>

                        <div style="margin-top: 12px;">
                            <span class="eyebrow">${esc(r.category)}</span>
                            <h3 style="margin: 4px 0 6px;">${esc(r.title)}</h3>
                            <p class="small">${esc(r.description)}</p>
                        </div>

                        <div class="divider"></div>

                        <div class="between small">
                            <span>Cost: <strong>${r.xpCost} XP</strong></span>
                            <span class="muted">${esc(stockText)}</span>
                        </div>

                        ${reqListHTML ? `<div style="margin-top: 8px;">${reqListHTML}</div>` : ''}
                    </div>

                    <div>
                        ${actionHTML}
                    </div>
                </article>
            `;
        }).join('');
    }

    filterButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            filterButtons.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activeFilter = btn.dataset.benefitFilter || 'all';
            renderGrid();
        });
    });

    grid.addEventListener('click', async e => {
        const btn = e.target.closest('[data-claim-id]');
        if (!btn || claimingId) return;

        const rewardId = btn.dataset.claimId;
        const cost = btn.dataset.claimCost;
        const title = btn.dataset.claimTitle;

        if (!confirm(`Tukar ${cost} XP untuk mengklaim "${title}"?`)) {
            return;
        }

        claimingId = rewardId;
        renderGrid();

        try {
            const res = await fetch(API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ reward_id: rewardId })
            });

            let json = null;
            try {
                json = await res.json();
            } catch (err) {
                json = null;
            }

            if (!res.ok || !json?.success) {
                throw new Error(json?.message || `Gagal mengklaim reward (HTTP ${res.status}).`);
            }

            if (json.data?.state) {
                state = json.data.state;
            }

            LevelUpUI.toast(json.message || 'Benefit claimed!');
        } catch (err) {
            LevelUpUI.toast(err.message || 'Gagal mengklaim benefit.', 'error');
        } finally {
            claimingId = null;
            renderGrid();
        }
    });

    // Muat daftar reward dari MySQL
    try {
        const res = await fetch(API, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });

        let json = null;
        try {
            json = await res.json();
        } catch (err) {
            json = null;
        }

        if (!res.ok || !json?.success || !json.data) {
            throw new Error(json?.message || `HTTP ${res.status}`);
        }

        state = json.data;
        if (typeof LevelUpData?.setXP === 'function') {
            LevelUpData.setXP(state.totalXp);
        }
    } catch (err) {
        console.warn('[benefit-hub] gagal memuat rewards:', err);
        grid.innerHTML = LevelUpUI.emptyState(
            'Could not load benefits',
            'Please make sure the rewards migration has been executed and refresh the page.'
        );
        return;
    }

    renderGrid();
});