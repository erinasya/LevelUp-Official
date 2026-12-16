(function () {
    const API_PREFIX = location.pathname.includes('/admin/') ? '../' : '';
    const ENROLLMENTS_API = API_PREFIX + 'index.php?page=api-enrollments';
    const SESSION_NOTES_API = API_PREFIX + 'index.php?page=api-session-notes';
    const PROGRESS_API = API_PREFIX + 'index.php?page=api-progress';

    function currentUser() {
        const session = LevelUpAuth.currentSession();
        if (!session || !session.userId) return null;

        const users = (typeof LevelUpData !== 'undefined' && LevelUpData.getUsers)
            ? LevelUpData.getUsers()
            : [];

        const matched = users.find(u => String(u.id) === String(session.userId));
        if (matched) return matched;

        return {
            id: session.userId,
            name: session.name || 'Adventurer',
            email: session.email || '',
            role: session.role || 'user'
        };
    }

    /**
     * Ubah format kolom snake_case dari MySQL ke format camelCase frontend
     */
    function normalizeDbEnrollment(row, existingLocal) {
        let completedTasks = existingLocal?.completedTasks || [];

        if (Array.isArray(row.completed_tasks)) {
            completedTasks = row.completed_tasks;
        } else if (typeof row.completed_tasks === 'string' && row.completed_tasks.trim()) {
            try {
                completedTasks = JSON.parse(row.completed_tasks);
            } catch (err) {
                completedTasks = existingLocal?.completedTasks || [];
            }
        }

        const rawStatus = row.status || 'in-progress';
        const status = rawStatus === 'active' ? 'in-progress' : rawStatus;

        return {
            id: String(row.id),
            userId: row.user_id ?? row.userId,
            challengeId: row.challenge_id ?? row.challengeId,
            status,
            progress: Number(row.progress ?? existingLocal?.progress ?? 0),
            completedTasks,
            joinedAt: row.joined_at || row.created_at || existingLocal?.joinedAt || new Date().toISOString(),
            lastActivity: row.last_activity || row.updated_at || row.created_at || existingLocal?.lastActivity || new Date().toISOString()
        };
    }

    /**
     * Ambil daftar enrollment user yang sedang login dari MySQL lalu sinkronkan ke state frontend
     */
    async function syncEnrollmentsFromDB() {
        const user = currentUser();
        if (!user) return [];

        try {
            const res = await fetch(ENROLLMENTS_API, {
                method: 'GET',
                credentials: 'same-origin'
            });

            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }

            const json = await res.json();
            if (!json.success || !Array.isArray(json.data)) {
                return LevelUpData.getEnrollments();
            }

            const existingAll = LevelUpData.getEnrollments();
            const otherUsersEnrollments = existingAll.filter(
                e => String(e.userId) !== String(user.id)
            );
            const currentLocalEnrollments = existingAll.filter(
                e => String(e.userId) === String(user.id)
            );

            const dbMapped = json.data.map(row => {
                const matchLocal = currentLocalEnrollments.find(
                    e => String(e.challengeId) === String(row.challenge_id ?? row.challengeId)
                );
                return normalizeDbEnrollment(row, matchLocal);
            });

            const merged = otherUsersEnrollments.concat(dbMapped);
            LevelUpData.setEnrollments(merged);

            return dbMapped;
        } catch (err) {
            console.warn('[LevelUpProgression] Gagal sinkronisasi enrollments dari MySQL:', err);
            return LevelUpData.getEnrollments();
        }
    }

    /**
     * Kirim enrollment baru ke MySQL lewat EnrollmentController
     */
    async function persistEnrollmentToDB(challengeId, userId) {
        try {
            const res = await fetch(ENROLLMENTS_API, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ challenge_id: challengeId })
            });

            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Gagal menyimpan enrollment ke database');
            }

            if (json.data) {
                const all = LevelUpData.getEnrollments();
                const idx = all.findIndex(
                    e => String(e.userId) === String(userId) && String(e.challengeId) === String(challengeId)
                );

                if (idx >= 0) {
                    all[idx] = normalizeDbEnrollment(json.data, all[idx]);
                    LevelUpData.setEnrollments(all);
                }
            }

            return json.data;
        } catch (err) {
            console.error('[LevelUpProgression] Gagal simpan enrollment ke MySQL:', err);
            return null;
        }
    }

    /**
     * Kirim pembaruan checklist & progress ke MySQL
     */
    async function persistEnrollmentUpdateToDB(challengeId, patch) {
        try {
            const res = await fetch(ENROLLMENTS_API, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(Object.assign({
                    action: 'update',
                    challenge_id: challengeId
                }, patch))
            });

            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Gagal memperbarui progress ke database');
            }

            return json.data;
        } catch (err) {
            console.error('[LevelUpProgression] Gagal update progress ke MySQL:', err);
            return null;
        }
    }

    /**
     * Ambil catatan terbaru dari tabel session_notes di MySQL dan timpa cache lama localStorage
     */
    async function syncSessionNotesFromDB(challengeId = null) {
        const user = currentUser();
        if (!user) return [];

        try {
            const url = challengeId
                ? `${SESSION_NOTES_API}&challenge_id=${encodeURIComponent(challengeId)}`
                : SESSION_NOTES_API;

            const res = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin'
            });
            const json = await res.json();

            if (!res.ok || !json.success || !Array.isArray(json.data)) {
                return [];
            }

            // Bersihkan key milik user ini agar tidak ada sisa cache lama localStorage
            const rawMap = LS.get('sessionNotes', {});
            const notesMap = (rawMap && typeof rawMap === 'object' && !Array.isArray(rawMap)) ? rawMap : {};
            const userPrefix = `${user.id}:`;

            if (challengeId) {
                delete notesMap[`${user.id}:${challengeId}`];
            } else {
                Object.keys(notesMap).forEach(k => {
                    if (k.startsWith(userPrefix)) delete notesMap[k];
                });
            }

            // Data dari backend sudah urut DESC (terbaru di atas), ambil entri pertama per challenge
            const seenChallenges = new Set();
            json.data.forEach(item => {
                const cid = item.challengeId ?? item.challenge_id;
                if (cid && !seenChallenges.has(String(cid))) {
                    seenChallenges.add(String(cid));
                    notesMap[`${user.id}:${cid}`] = item.note ?? item.content ?? '';
                }
            });

            LS.set('sessionNotes', notesMap);
            LS.set('sessionNotesHistory', json.data);

            return json.data;
        } catch (err) {
            console.warn('[LevelUpProgression] Gagal sinkronisasi session_notes dari MySQL:', err);
            return [];
        }
    }

    /**
     * Simpan Quick Note ke tabel session_notes di MySQL
     */
    async function saveSessionNoteToDB(challengeId, noteText, sessionDay = 1) {
        const user = currentUser();
        if (!user) return null;

        const cleanText = String(noteText || '').trim();
        if (!cleanText) return null;

        const res = await fetch(SESSION_NOTES_API, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                challenge_id: challengeId,
                note: cleanText,
                session_day: sessionDay
            })
        });

        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menyimpan catatan sesi ke database');
        }

        await syncSessionNotesFromDB(challengeId);
        return json.data;
    }

        /**
     * Ambil total XP dan achievement user dari MySQL lalu salin ke cache frontend
     */
    async function syncProgressFromDB() {
        const user = currentUser();
        if (!user || user.role === 'admin') return null;

        try {
            const res = await fetch(PROGRESS_API, {
                method: 'GET',
                credentials: 'same-origin'
            });

            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }

            const json = await res.json();
            if (!json.success || !json.data) return null;

            LevelUpData.setXP(Number(json.data.totalXp) || 0);

            const others = LS.get('earnedAchievements', []).filter(
                a => String(a.userId) !== String(user.id)
            );

            const mine = (json.data.achievements || []).map(a => ({
                id: `db-${user.id}-${a.achievementId}`,
                userId: user.id,
                achievementId: a.achievementId,
                challengeId: a.challengeId,
                earnedAt: a.earnedAt
                    ? String(a.earnedAt).replace(' ', 'T')
                    : new Date().toISOString()
            }));

            LS.set('earnedAchievements', others.concat(mine));

            return json.data;
        } catch (err) {
            console.warn('[LevelUpProgression] Gagal sinkronisasi XP dari MySQL:', err);
            return null;
        }
    }

    function enrollment(challengeId) {
        const user = currentUser();

        return user
            ? LevelUpData.enrollmentFor(user.id, challengeId)
            : null;
    }

    function createEnrollment(challengeId) {
        const user = currentUser();

        if (!user) return null;

        const challenge = LevelUpData.challengeById(challengeId);

        if (!challenge) return null;

        const all = LevelUpData.getEnrollments();

        let found = all.find(
            e => String(e.userId) === String(user.id) && e.challengeId === challengeId
        );

        if (found) return found;

        if (challenge.prerequisite) {
            const preSub = LevelUpData.getSubmissions().find(
                s =>
                    String(s.userId) === String(user.id) &&
                    s.challengeId === challenge.prerequisite &&
                    s.status === 'approved'
            );

            const preEnrollment = all.find(
                e =>
                    String(e.userId) === String(user.id) &&
                    e.challengeId === challenge.prerequisite &&
                    e.status === 'completed'
            );

            if (!preSub && !preEnrollment) {
                LevelUpUI.toast(
                    'Complete the prerequisite before joining.',
                    'error'
                );

                return null;
            }
        }

        found = {
            id: LS.id(),
            userId: user.id,
            challengeId,
            status: 'in-progress',
            progress: 0,
            completedTasks: [],
            joinedAt: new Date().toISOString(),
            lastActivity: new Date().toISOString()
        };

        all.push(found);
        LevelUpData.setEnrollments(all);

        persistEnrollmentToDB(challengeId, user.id);

        return found;
    }

    function updateEnrollment(challengeId, patch) {
        const user = currentUser();

        if (!user) return;

        const arr = LevelUpData.getEnrollments();

        const idx = arr.findIndex(
            e => String(e.userId) === String(user.id) && e.challengeId === challengeId
        );

        if (idx < 0) return;

        arr[idx] = Object.assign({}, arr[idx], patch, {
            lastActivity: new Date().toISOString()
        });

        LevelUpData.setEnrollments(arr);

        // Simpan pembaruan checklist & progress ke MySQL
        persistEnrollmentUpdateToDB(challengeId, patch);

        return arr[idx];
    }

    function awardAchievement(challenge) {
        const user = currentUser();

        if (!user) return;

        const all = LS.get('earnedAchievements', []);
        let candidate = null;

        if (
            !all.some(
                a =>
                    String(a.userId) === String(user.id) &&
                    a.challengeId === challenge.id
            )
        ) {
            if (all.length === 0) {
                candidate = LevelUpData.getAchievements().find(
                    a => a.id === 'first-step'
                );
            } else if (challenge.id === 'reading-01') {
                candidate = LevelUpData.getAchievements().find(
                    a => a.id === 'book-explorer'
                );
            } else if (challenge.categoryKey === 'creative') {
                candidate = LevelUpData.getAchievements().find(
                    a => a.id === 'creative-mind'
                );
            }

            if (candidate) {
                all.push({
                    id: LS.id(),
                    userId: user.id,
                    achievementId: candidate.id,
                    challengeId: challenge.id,
                    earnedAt: new Date().toISOString()
                });

                LS.set('earnedAchievements', all);
            }
        }

        return candidate;
    }

    function approveSubmission(submissionId) {
        const userSession = LevelUpAuth.currentSession();

        if (!userSession || userSession.role !== 'admin') return false;

        const all = LevelUpData.getSubmissions();

        const sub = all.find(s => s.id === submissionId);

        if (!sub) return false;

        sub.status = 'approved';
        sub.reviewReason = 'Submission meets the criteria.';
        sub.reviewedAt = new Date().toISOString();
        sub.reviewerId = userSession.userId;

        LevelUpData.setSubmissions(all);

        const h = LevelUpData.getReviewHistory();

        h.unshift({
            id: LS.id(),
            submissionId: sub.id,
            userId: sub.userId,
            challengeId: sub.challengeId,
            decision: 'approved',
            reason: sub.reviewReason,
            reviewerId: userSession.userId,
            at: sub.reviewedAt
        });

        LevelUpData.setReviewHistory(h);

        let xp = LevelUpData.getXP();
        const c = LevelUpData.challengeById(sub.challengeId);

        if (c) {
            xp += Number(c.xp || 0);
        }

        LevelUpData.setXP(xp);

        const en = LevelUpData.getEnrollments();

        const ix = en.findIndex(
            e =>
                String(e.userId) === String(sub.userId) &&
                e.challengeId === sub.challengeId
        );

        if (ix >= 0) {
            en[ix].status = 'completed';
            en[ix].progress = 100;

            LevelUpData.setEnrollments(en);
        }

        const earned = LS.get('earnedAchievements', []);

        if (
            c &&
            !earned.some(
                a =>
                    String(a.userId) === String(sub.userId) &&
                    a.challengeId === c.id
            )
        ) {
            let ach = LevelUpData.getAchievements().find(
                a => a.id === 'first-step'
            );

            if (c.categoryKey === 'creative') {
                ach = LevelUpData.getAchievements().find(
                    a => a.id === 'creative-mind'
                );
            }

            if (c.id === 'reading-01') {
                ach = LevelUpData.getAchievements().find(
                    a => a.id === 'book-explorer'
                );
            }

            if (ach) {
                earned.push({
                    id: LS.id(),
                    userId: sub.userId,
                    achievementId: ach.id,
                    challengeId: c.id,
                    earnedAt: new Date().toISOString()
                });

                LS.set('earnedAchievements', earned);
            }
        }

        return true;
    }

    function rejectSubmission(submissionId, reason) {
        const s = LevelUpAuth.currentSession();

        if (!s || s.role !== 'admin') return false;

        const arr = LevelUpData.getSubmissions();

        const sub = arr.find(x => x.id === submissionId);

        if (!sub) return false;

        sub.status = 'rejected';
        sub.reviewReason = reason.trim();
        sub.reviewedAt = new Date().toISOString();
        sub.reviewerId = s.userId;

        LevelUpData.setSubmissions(arr);

        const hist = LevelUpData.getReviewHistory();

        hist.unshift({
            id: LS.id(),
            submissionId: sub.id,
            userId: sub.userId,
            challengeId: sub.challengeId,
            decision: 'rejected',
            reason: sub.reviewReason,
            reviewerId: s.userId,
            at: sub.reviewedAt
        });

        LevelUpData.setReviewHistory(hist);

        return true;
    }

    // Otomatis tarik data enrollments & session_notes terbaru dari MySQL saat halaman dibuka
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            syncEnrollmentsFromDB();
            syncSessionNotesFromDB();
            syncProgressFromDB();
        });
    } else {
        syncEnrollmentsFromDB();
        syncSessionNotesFromDB();
        syncProgressFromDB();
    }

    window.LevelUpProgression = {
        currentUser,
        enrollment,
        createEnrollment,
        updateEnrollment,
        syncEnrollmentsFromDB,
        syncSessionNotesFromDB,
        syncProgressFromDB,
        saveSessionNoteToDB,
        awardAchievement,
        approveSubmission,
        rejectSubmission
    };
})();