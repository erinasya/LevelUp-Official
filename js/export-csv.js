// File: js/export-csv.js
(function () {
    function convertToCSV(rows, headers) {
        const escapeCell = (val) => {
            if (val === null || val === undefined) return '""';
            return `"${String(val).replace(/"/g, '""')}"`;
        };

        const headerRow = headers.map(h => escapeCell(h.label)).join(';');
        const dataRows = rows.map(row =>
            headers.map(h => escapeCell(row[h.key])).join(';')
        );

        return '\uFEFFsep=;\r\n' + [headerRow, ...dataRows].join('\r\n');
    }

    function downloadCSV(filename, csvContent) {
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', filename);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }

    async function exportUserProgress() {
        await Promise.all([LevelUpData.syncChallengesFromDB(), LevelUpProgression.syncEnrollmentsFromDB?LevelUpProgression.syncEnrollmentsFromDB():Promise.resolve(), fetch('index.php?page=api-submissions',{credentials:'same-origin'}).then(r=>r.json()).then(j=>{if(j&&j.success){const list=Array.isArray(j.data)?j.data:(Array.isArray(j.submissions)?j.submissions:null);if(list)LS.set('submissions',list);}}).catch(()=>{})]);
        const session = LevelUpAuth.currentSession();
        if (!session) return;

        const enrollments = LevelUpData.getEnrollments().filter(e => e.userId === session.userId);
        const submissions = LevelUpData.getSubmissions().filter(s => s.userId === session.userId);

        const itemMap = new Map();

        enrollments.forEach(e => {
            const challenge = LevelUpData.challengeById(e.challengeId);
            if (!challenge) return;
            itemMap.set(challenge.id, {
                challengeId: challenge.id,
                title: challenge.title || 'Unknown Challenge',
                category: challenge.category || '-',
                difficulty: challenge.difficulty || '-',
                xpReward: challenge.xp || 0,
                status: e.status === 'completed' ? 'approved' : e.status,
                progressPercent: e.status === 'completed' ? '100%' : `${e.progress || 0}%`,
                joinedAt: LevelUpUI.formatDate(e.joinedAt),
                lastActivity: LevelUpUI.formatDate(e.lastActivity)
            });
        });

        submissions.forEach(s => {
            const challenge = LevelUpData.challengeById(s.challengeId);
            if (!challenge) return;
            if (itemMap.has(challenge.id)) {
                const existing = itemMap.get(challenge.id);
                existing.status = s.status;
                if (s.status === 'approved') existing.progressPercent = '100%';
                existing.lastActivity = LevelUpUI.formatDate(s.submittedAt);
            } else {
                itemMap.set(challenge.id, {
                    challengeId: challenge.id,
                    title: challenge.title || 'Unknown Challenge',
                    category: challenge.category || '-',
                    difficulty: challenge.difficulty || '-',
                    xpReward: challenge.xp || 0,
                    status: s.status,
                    progressPercent: s.status === 'approved' ? '100%' : '100% (Submitted)',
                    joinedAt: LevelUpUI.formatDate(s.submittedAt),
                    lastActivity: LevelUpUI.formatDate(s.submittedAt)
                });
            }
        });

        const rows = Array.from(itemMap.values());

        if (rows.length === 0) {
            LevelUpUI.toast('Belum ada data progres untuk diekspor.', 'error');
            return;
        }

        const headers = [
            { key: 'challengeId', label: 'ID Challenge' },
            { key: 'title', label: 'Judul Challenge' },
            { key: 'category', label: 'Kategori' },
            { key: 'difficulty', label: 'Tingkat Kesulitan' },
            { key: 'xpReward', label: 'XP Reward' },
            { key: 'status', label: 'Status' },
            { key: 'progressPercent', label: 'Progres' },
            { key: 'joinedAt', label: 'Tanggal Mulai' },
            { key: 'lastActivity', label: 'Aktivitas Terakhir' }
        ];

        const csv = convertToCSV(rows, headers);
        const dateTag = new Date().toISOString().slice(0, 10);
        downloadCSV(`levelup-progress-${dateTag}.csv`, csv);
        LevelUpUI.toast('File CSV progres berhasil diunduh.');
    }

    async function exportAdminSubmissions() {
        await Promise.all([LevelUpData.syncChallengesFromDB(), fetch('index.php?page=api-admin-submissions',{credentials:'same-origin'}).then(r=>r.json()).then(j=>{if(j&&j.success){const list=Array.isArray(j.data)?j.data:(Array.isArray(j.submissions)?j.submissions:null);if(list)LS.set('submissions',list);}}).catch(()=>{})]);
        const submissions = LevelUpData.getSubmissions();
        const users = LevelUpData.getUsers();

        const rows = submissions.map(s => {
            const user = users.find(u => String(u.id) === String(s.userId));
            const challenge = LevelUpData.challengeById(s.challengeId);
            return {
                submissionId: s.id,
                userName: s.userName || s.user_name || user?.name || 'User',
                userEmail: s.userEmail || s.user_email || user?.email || '-',
                challengeTitle: challenge?.title || s.challengeId,
                status: s.status,
                risk: s.risk || 'normal',
                filename: s.filename || '-',
                reflection: s.reflection || '',
                submittedAt: LevelUpUI.formatDate(s.submittedAt),
                reviewReason: s.reviewReason || '-'
            };
        });

        if (rows.length === 0) {
            LevelUpUI.toast('Tidak ada data submission untuk diekspor.', 'error');
            return;
        }

        const headers = [
            { key: 'submissionId', label: 'ID Submission' },
            { key: 'userName', label: 'Nama Pengguna' },
            { key: 'userEmail', label: 'Email' },
            { key: 'challengeTitle', label: 'Challenge' },
            { key: 'status', label: 'Status' },
            { key: 'risk', label: 'Prioritas' },
            { key: 'filename', label: 'File Bukti' },
            { key: 'reflection', label: 'Refleksi' },
            { key: 'submittedAt', label: 'Tanggal Submit' },
            { key: 'reviewReason', label: 'Catatan Reviewer' }
        ];

        const csv = convertToCSV(rows, headers);
        const dateTag = new Date().toISOString().slice(0, 10);
        downloadCSV(`levelup-submissions-${dateTag}.csv`, csv);
        LevelUpUI.toast('Data submissions berhasil diekspor ke CSV.');
    }

    window.LevelUpCSV = {
        exportUserProgress,
        exportAdminSubmissions
    };
})();