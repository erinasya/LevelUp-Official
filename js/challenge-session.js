document.addEventListener('DOMContentLoaded', async () => {
    const user = LevelUpAuth.currentSession();
    const id = new URLSearchParams(location.search).get('id') || 'reading-01';
    const challenge = LevelUpData.challengeById(id);
    const taskRoot = document.getElementById('session-tasks');
    const saveButton = document.getElementById('save-session');

    function showLoading(text) {
        taskRoot.innerHTML = `<p class="small muted">${LevelUpUI.escapeHTML(text)}</p>`;
    }

    showLoading('Loading saved challenge progress...');

    if (!user || !challenge) {
        showLoading('Challenge unavailable. Return to Explore to select a challenge.');
        saveButton.disabled = true;
        return;
    }

    let responseData;
    try {
        const response = await fetch(
            `api/enrollments/index.php?challenge_id=${encodeURIComponent(id)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }
        );
        responseData = await response.json();

        if (!response.ok || responseData.ok !== true || !responseData.challenge) {
            throw new Error(responseData.message || 'Could not load challenge progress.');
        }

        if (!responseData.challenge.enrollment) {
            LevelUpUI.toast('Join this challenge before starting a session.', 'error');
            location.replace(`challenge-detail.html?id=${encodeURIComponent(id)}`);
            return;
        }
    } catch (error) {
        console.error('Could not load challenge session:', error);
        showLoading(error.message || 'Could not load saved progress. Please try again.');
        saveButton.disabled = true;
        LevelUpUI.toast(
            error.message || 'Could not load saved progress.',
            'error'
        );
        return;
    }

    const enrollment = responseData.challenge.enrollment;
    if (enrollment.status !== 'in-progress') {
        LevelUpUI.toast('This challenge session is no longer active.', 'error');
        location.replace(`progress.html`);
        return;
    }

    const tasks = responseData.challenge.tasks;
    const taskIds = new Set(tasks.map(task => task.id));
    let completed = new Set(
        enrollment.completedTaskIds.filter(taskId => taskIds.has(taskId))
    );
    let savingChecklist = false;

    document.getElementById('session-title').textContent = challenge.title;
    document.getElementById('session-subtitle').textContent = challenge.description;
    document.getElementById('session-progress-title').textContent = challenge.title;
    document.getElementById('session-step-title').textContent =
        tasks[0]?.text || challenge.tasks[0] || 'Complete the activity';
    document.getElementById('session-step-desc').textContent =
        challenge.objective || challenge.description;
    document.getElementById('session-criteria').innerHTML =
        `<div class="criteria-row"><span class="check">✓</span><span>${LevelUpUI.escapeHTML(challenge.criteria || '')}</span></div>`;

    taskRoot.innerHTML = tasks
        .map((task, index) => `
            <label class="task-check ${completed.has(task.id) ? 'done' : ''}">
                <input
                    type="checkbox"
                    data-task-id="${task.id}"
                    ${completed.has(task.id) ? 'checked' : ''}
                >
                <span>${LevelUpUI.escapeHTML(task.text)}<small>Task ${index + 1} of ${tasks.length}</small></span>
            </label>
        `)
        .join('');

    const noteInput = document.getElementById('session-note');
    const noteStatus = document.getElementById('session-note-status');
    const noteCacheKey = `${user.userId}:${challenge.id}`;
    const cachedNote = LS.get('sessionNotes', {})[noteCacheKey] || '';
    noteInput.value = cachedNote;
    if (cachedNote) {
        noteStatus.textContent = 'Showing your saved note while checking MySQL.';
    }

    try {
        const noteResponse = await fetch(
            `api/session-notes/index.php?challenge_id=${encodeURIComponent(challenge.id)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }
        );
        const noteResult = await noteResponse.json();
        if (
            !noteResponse.ok ||
            noteResult.ok !== true ||
            typeof noteResult.note !== 'string'
        ) {
            throw new Error(noteResult.message || 'Could not load your quick note.');
        }

        noteInput.value = noteResult.note;
        const notes = LS.get('sessionNotes', {});
        notes[noteCacheKey] = noteResult.note;
        LS.set('sessionNotes', notes);
        noteStatus.textContent = '';
    } catch (error) {
        console.error('Could not load quick note from MySQL:', error);
        noteStatus.textContent = cachedNote
            ? 'Could not load the MySQL note. Showing the local copy; save to sync it.'
            : 'Could not load your saved note. You can try Save Progress to save your note.';
        LevelUpUI.toast(error.message || 'Could not load your quick note.', 'error');
    }

    const timerLabel = document.getElementById('session-timer');
    const totalSecs = Math.max(60, Number(challenge.minutes || 20) * 60);
    let remaining = totalSecs;
    let interval = null;

    function drawTimer() {
        timerLabel.textContent =
            `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
    }

    function pause() {
        if (interval) {
            clearInterval(interval);
            interval = null;
        }

        document.getElementById('timer-pause').disabled = true;
        document.getElementById('timer-start').disabled = false;
    }

    document.getElementById('timer-start').addEventListener('click', () => {
        if (interval) return;

        document.getElementById('timer-start').disabled = true;
        document.getElementById('timer-pause').disabled = false;

        interval = setInterval(() => {
            remaining = Math.max(0, remaining - 1);
            drawTimer();

            if (remaining === 0) {
                pause();
                LevelUpUI.toast(
                    'The session time is up. Record your result before continuing.'
                );
            }
        }, 1000);
    });

    document.getElementById('timer-pause').addEventListener('click', pause);
    document.getElementById('timer-reset').addEventListener('click', () => {
        pause();
        remaining = totalSecs;
        drawTimer();
    });
    drawTimer();

    function refresh() {
        const percent = Math.round(
            completed.size / (tasks.length || 1) * 100
        );

        document.getElementById('task-count').textContent =
            `${completed.size}/${tasks.length}`;
        document.getElementById('session-progress-percent').textContent =
            percent + '%';
        document.getElementById('session-progress-bar').style.width =
            percent + '%';
        document.getElementById('session-progress-copy').textContent =
            percent === 100
                ? 'All tasks completed. You can prepare your submission.'
                : `Complete ${tasks.length - completed.size} more tasks to finish the checklist.`;

        const submitLink = document.getElementById('go-submit');
        submitLink.classList.toggle('disabled', percent < 100);
        submitLink.setAttribute('aria-disabled', percent < 100 ? 'true' : 'false');
        submitLink.href = percent === 100
            ? `proof-submission.html?id=${encodeURIComponent(challenge.id)}`
            : '#';

        taskRoot.querySelectorAll('[data-task-id]').forEach(input => {
            input.closest('.task-check').classList.toggle('done', input.checked);
        });
    }

    async function saveChecklist(nextCompleted) {
        const response = await fetch('api/enrollments/progress.php', {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json'
            },
            body: JSON.stringify({
                challenge_id: challenge.id,
                completed_task_ids: [...nextCompleted]
            })
        });
        const result = await response.json();

        if (!response.ok || result.ok !== true) {
            throw new Error(result.message || 'Could not save your checklist.');
        }

        return result;
    }

    async function saveNote(note) {
        const response = await fetch('api/session-notes/index.php', {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json'
            },
            body: JSON.stringify({
                challenge_id: challenge.id,
                note
            })
        });
        const result = await response.json();

        if (
            !response.ok ||
            result.ok !== true ||
            result.challengeId !== challenge.id ||
            result.note !== note
        ) {
            throw new Error(result.message || 'Could not save your quick note.');
        }

        return result;
    }

    function setChecklistDisabled(disabled) {
        taskRoot.querySelectorAll('[data-task-id]').forEach(input => {
            input.disabled = disabled;
        });
        saveButton.disabled = disabled;
        noteInput.disabled = disabled;
    }

    taskRoot.querySelectorAll('[data-task-id]').forEach(input => {
        input.addEventListener('change', async () => {
            if (savingChecklist) {
                return;
            }

            const taskId = Number(input.dataset.taskId);
            const previous = new Set(completed);
            const next = new Set(completed);

            if (input.checked) {
                next.add(taskId);
            } else {
                next.delete(taskId);
            }

            savingChecklist = true;
            setChecklistDisabled(true);
            try {
                await saveChecklist(next);
                completed = next;
                refresh();
            } catch (error) {
                console.error('Could not save checklist change:', error);
                completed = previous;
                input.checked = previous.has(taskId);
                refresh();
                LevelUpUI.toast(error.message, 'error');
            } finally {
                savingChecklist = false;
                setChecklistDisabled(false);
            }
        });
    });

    saveButton.addEventListener('click', async () => {
        if (savingChecklist) {
            return;
        }

        savingChecklist = true;
        setChecklistDisabled(true);
        try {
            await saveChecklist(completed);
            refresh();

            const note = noteInput.value;
            try {
                await saveNote(note);

                const notes = LS.get('sessionNotes', {});
                notes[noteCacheKey] = note;
                LS.set('sessionNotes', notes);
                noteStatus.textContent = 'Quick note saved.';
                LevelUpUI.toast('Session progress and quick note saved.');
            } catch (error) {
                console.error('Could not save quick note:', error);
                noteStatus.textContent = 'Quick note was not saved.';
                LevelUpUI.toast(
                    `Checklist saved, but the quick note could not be saved: ${error.message}`,
                    'error'
                );
            }
        } catch (error) {
            console.error('Could not save session progress:', error);
            LevelUpUI.toast(error.message, 'error');
        } finally {
            savingChecklist = false;
            setChecklistDisabled(false);
        }
    });

    document.getElementById('go-submit').addEventListener('click', event => {
        if (completed.size < tasks.length) {
            event.preventDefault();
            LevelUpUI.toast(
                'Finish the checklist before submitting.',
                'error'
            );
            return;
        }

    });

    refresh();
});
