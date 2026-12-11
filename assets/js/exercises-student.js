/**
 * ChameFlow AI - Student Interactive Exercise Interface (Free)
 *
 * Built-in question types: Multiple Choice and True/False.
 * Exercise progress mechanics allow repeated attempts.
 *
 * @package ChameFlow AI
 * @since 1.0.15
 */
(function() {
'use strict';

let exerciseSession = null;
let currentAudio = null;
let sessionCompleted = false;
let xp = 0;

const FREE_TYPES = ['mcq', 'true_false'];

// Lesson/subject ids used to be read from window.ChameFlow only, which exists for
// teachers. Students render the lesson inside #chamelearn-root, so resolve the
// context from every place the ids can live.
function resolveLessonContext() {
    const config = window.ChameLearnConfig || {};
    const state = (window.ChameFlow && window.ChameFlow.state) || {};
    const root = document.getElementById('chamelearn-root');
    const bodyData = (document.body && document.body.dataset) || {};
    const rootData = (root && root.dataset) || {};
    const lessonEl = document.querySelector('#chamelearn-floating-interface[data-lesson-id], [data-lesson-id][data-subject-id]');
    const elData = (lessonEl && lessonEl.dataset) || {};
    return {
        lessonId: parseInt(state.lessonId || config.lessonId || rootData.lessonId || elData.lessonId || bodyData.lessonId || 0, 10) || 0,
        subjectId: parseInt(state.subjectId || config.subjectId || rootData.subjectId || elData.subjectId || bodyData.subjectId || 0, 10) || 0
    };
}

function getThemeColors() {
    return {
        primary: '#667eea', primaryDark: '#5568d3', secondary: '#764ba2', accent: '#8b5cf6',
        primaryLight: '#f5f3ff', primaryBorder: '#c4b5fd', success: '#10b981', successDark: '#059669',
        successBg: '#d1fae5', danger: '#ef4444', dangerDark: '#dc2626', dangerBg: '#fee2e2',
        warning: '#f59e0b', textDark: '#1e1b4b', textMedium: '#5b21b6', textLight: '#8b5cf6',
        bgLight: '#faf5ff', white: '#ffffff', gold: '#fbbf24'
    };
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function stopTTS() {
    if (currentAudio) { currentAudio.pause(); currentAudio = null; }
    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
}

function playTTS(text) {
    stopTTS();
    if (!text || !String(text).trim() || !('speechSynthesis' in window)) return;
    const value = String(text);
    const isArabic = /[\u0600-\u06FF]/.test(value);
    const utterance = new SpeechSynthesisUtterance(value);
    utterance.lang = isArabic ? 'ar-SA' : 'en-US';
    utterance.rate = 0.92;
    if (isArabic) {
        const voices = window.speechSynthesis.getVoices();
        const arabicVoice = voices.find(v => v.lang.startsWith('ar') || v.name.includes('Arabic'));
        if (arabicVoice) utterance.voice = arabicVoice;
    }
    window.speechSynthesis.speak(utterance);
}

function playSound(type) {
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;
        const audioContext = new AudioContextClass();
        const oscillator = audioContext.createOscillator();
        const gainNode = audioContext.createGain();
        oscillator.connect(gainNode);
        gainNode.connect(audioContext.destination);
        const duration = type === 'incorrect' ? 0.5 : (type === 'correct' ? 0.3 : 0.1);
        oscillator.frequency.value = type === 'incorrect' ? 200 : (type === 'correct' ? 800 : 600);
        gainNode.gain.setValueAtTime(type === 'click' ? 0.1 : 0.3, audioContext.currentTime);
        gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + duration);
        oscillator.start(audioContext.currentTime);
        oscillator.stop(audioContext.currentTime + duration);
    } catch (e) {
        // Audio feedback is optional; never block exercise use.
    }
}

function showConfetti() {
    const colors = ['#667eea', '#764ba2', '#8b5cf6', '#fbbf24', '#10b981', '#ef4444'];
    const container = document.createElement('div');
    container.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999999;overflow:hidden;';
    document.body.appendChild(container);
    for (let i = 0; i < 80; i++) {
        const piece = document.createElement('div');
        const color = colors[Math.floor(Math.random() * colors.length)];
        const left = Math.random() * 100;
        const delay = Math.random() * 0.5;
        const duration = 2 + Math.random() * 2;
        const size = 8 + Math.random() * 8;
        piece.style.cssText = `position:absolute;top:-20px;left:${left}%;width:${size}px;height:${size}px;background:${color};border-radius:${Math.random() > 0.5 ? '50%' : '2px'};animation:clFreeConfetti ${duration}s ease-in ${delay}s forwards;transform:rotate(${Math.random() * 360}deg);`;
        container.appendChild(piece);
    }
    setTimeout(() => container.remove(), 4500);
}

function generateSessionId(title, exercises) {
    const content = `${title}_${exercises.length}_${exercises.map(e => e.question).join('_').substring(0, 100)}`;
    let hash = 0;
    for (let i = 0; i < content.length; i++) {
        hash = ((hash << 5) - hash) + content.charCodeAt(i);
        hash |= 0;
    }
    const nonce = `${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;
    return `chamelearn_ex_${Math.abs(hash)}_${nonce}`;
}

function saveProgress(sessionId, data) {
    if (sessionCompleted) return;
    try {
        const progressData = { sessionId, timestamp: Date.now(), xp, ...data };
        localStorage.setItem(sessionId, JSON.stringify(progressData));
        if (window.ChameFlow?.state) {
            window.ChameFlow.state.studentProgress = window.ChameFlow.state.studentProgress || {};
            window.ChameFlow.state.studentProgress[sessionId] = progressData;
        }
    } catch (e) {
        console.error('[ChameFlow AI] Error saving progress:', e);
    }
}

function loadProgress(sessionId) {
    try {
        const saved = localStorage.getItem(sessionId);
        if (!saved) return null;
        const data = JSON.parse(saved);
        if (Date.now() - data.timestamp < 7 * 24 * 60 * 60 * 1000) return data;
        localStorage.removeItem(sessionId);
    } catch (e) {
        console.error('[ChameFlow AI] Error loading progress:', e);
    }
    return null;
}

function clearProgress(sessionId) {
    try {
        localStorage.removeItem(sessionId);
        if (window.ChameFlow?.state?.studentProgress) delete window.ChameFlow.state.studentProgress[sessionId];
    } catch (e) {
        console.error('[ChameFlow AI] Error clearing progress:', e);
    }
}


/* The dashboard's stat cards, subject progress and Recent Results are rendered by PHP on page
   load, and nothing on the page re-fetched them after an attempt. The old call here was to
   ChameFlow.updateProgress, a global that does not exist in this build, so it silently did
   nothing and a student finishing a set saw "4/10" in the results modal with "No results yet"
   and 0% directly behind it. Re-read the dashboard and swap the panels it owns, so the page
   behind the modal agrees with the modal. */
function refreshDashboardPanels() {
    if (!window.fetch || !document.querySelector('.sm-recent-scores')) return;
    fetch(window.location.href, { credentials: 'same-origin' })
        .then(response => (response.ok ? response.text() : ''))
        .then(html => {
            if (!html) return;
            const fresh = new DOMParser().parseFromString(html, 'text/html');
            const liveScores = document.querySelector('.sm-recent-scores');
            const freshScores = fresh.querySelector('.sm-recent-scores');
            if (liveScores && freshScores) liveScores.innerHTML = freshScores.innerHTML;

            const liveCards = document.querySelectorAll('.sm-stat-card');
            const freshCards = fresh.querySelectorAll('.sm-stat-card');
            liveCards.forEach((card, i) => {
                if (freshCards[i] && freshCards[i].outerHTML !== card.outerHTML) card.outerHTML = freshCards[i].outerHTML;
            });

            const fillsOutsideScores = root => Array.from(root.querySelectorAll('.sm-progress-fill')).filter(el => !el.closest('.sm-recent-scores'));
            const liveFills = fillsOutsideScores(document);
            const freshFills = fillsOutsideScores(fresh);
            liveFills.forEach((fill, i) => {
                if (freshFills[i] && freshFills[i].style.width !== fill.style.width) fill.style.width = freshFills[i].style.width;
            });
        })
        .catch(() => {});
}

async function saveStudentScore(sessionId, scoreData) {
    if (!window.ChameLearnConfig?.ajax_url) return;

    const currentSession = exerciseSession;
    const context = resolveLessonContext();
    const lessonId = currentSession?.lessonId || context.lessonId;
    const subjectId = currentSession?.subjectId || context.subjectId;
    if (!lessonId || !subjectId) {
        console.error('[ChameFlow AI] Score not saved: lesson_id or subject_id missing', { lessonId, subjectId });
        return;
    }

    const formData = new FormData();
    formData.append('action', 'chamelearn_save_exercise_score');
    formData.append('nonce', window.ChameLearnConfig.nonce || '');
    formData.append('session_id', sessionId);
    formData.append('score', JSON.stringify({
        lesson_id: parseInt(lessonId, 10),
        subject_id: parseInt(subjectId, 10),
        title: scoreData.title,
        score: scoreData.score,
        xp: scoreData.xp,
        answers: scoreData.answers
    }));

    try {
        const response = await fetch(window.ChameLearnConfig.ajax_url, { method: 'POST', body: formData });
        const data = await response.json();
        if (data.success) {
            refreshDashboardPanels();
        }
    } catch (error) {
        console.error('[ChameFlow AI] Error saving score:', error);
    }
}

function parseExercisesSmart(raw) {
    if (!raw) throw new Error('Empty data');
    if (typeof raw === 'object') return raw;
    if (typeof raw !== 'string') throw new Error('Invalid exercise data');

    const candidates = [raw.trim(), raw.trim().replace(/\\"/g, '"').replace(/\\\\/g, '\\')];
    for (const candidate of candidates) {
        try {
            const parsed = JSON.parse(candidate);
            if (parsed && (Array.isArray(parsed) || typeof parsed === 'object')) return parsed;
        } catch (e) {
            // Try the next representation.
        }
    }
    throw new Error('Unable to parse exercises JSON');
}

function normalizeExercise(ex) {
    if (!ex || !FREE_TYPES.includes(ex.type || ex.exercise_type)) return null;
    const type = ex.type || ex.exercise_type;
    const normalized = {
        type,
        question: ex.question || ex.text || ex.prompt || '',
        answer: ex.correct_answer || ex.answer || ex.correctAnswer || '',
        options: Array.isArray(ex.options) ? [...ex.options] : (ex.options || ex.choices || [])
    };
    if (!normalized.question || !normalized.answer) return null;
    if (type === 'true_false') {
        const answer = String(normalized.answer).trim().toLowerCase();
        normalized.answer = ['true', 'صح', 'صحيح'].includes(answer) ? 'True' : 'False';
        normalized.options = ['True', 'False'];
    }
    if (type === 'mcq' && normalized.options.length !== 4) return null;
    return normalized;
}

function startExercises(exercisesData, title, settingsOverride) {
    document.querySelectorAll('.exercise-student-modal').forEach(modal => modal.remove());
    let exercises = [];
    let settings = {};

    try {
        const parsed = typeof exercisesData === 'string' ? parseExercisesSmart(exercisesData) : exercisesData;
        if (Array.isArray(parsed)) {
            exercises = parsed;
        } else if (parsed && typeof parsed === 'object') {
            exercises = parsed.exercises || [];
            settings = parsed.settings || {};
        }
    } catch (e) {
        alert('No valid exercises for this section.');
        return;
    }

    if (settingsOverride && typeof settingsOverride === 'object') settings = { ...settings, ...settingsOverride };
    settings = { showImmediateFeedback: settings.showImmediateFeedback !== false };
    exercises = exercises.map(normalizeExercise).filter(Boolean);
    if (!exercises.length) {
        alert('No valid Free exercises were found.');
        return;
    }

    const sessionId = generateSessionId(title || 'Interactive Exercises', exercises);
    const savedProgress = loadProgress(sessionId);
    const { lessonId, subjectId } = resolveLessonContext();

    let currentQuestion = 0;
    let answers = Array(exercises.length).fill(null);
    let isResuming = false;
    if (savedProgress && !savedProgress.completed) {
        isResuming = true;
        currentQuestion = Math.min(parseInt(savedProgress.currentQuestion, 10) || 0, exercises.length - 1);
        answers = Array.isArray(savedProgress.answers) && savedProgress.answers.length === exercises.length ? savedProgress.answers : answers;
        xp = parseInt(savedProgress.xp, 10) || 0;
    } else {
        xp = 0;
    }

    exerciseSession = {
        sessionId,
        currentQuestion,
        answers,
        startTime: isResuming ? savedProgress.startTime : new Date(),
        completed: false,
        exercises,
        title: title || 'Interactive Exercises',
        settings,
        isResuming,
        subjectId,
        lessonId
    };

    showExerciseQuestion(currentQuestion, exerciseSession.title);
}

function showExerciseQuestion(index, title, fromNav) {
    // Each question after the first is a navigation step: Back returns to the previous question and Forward advances again.
    if (fromNav && exerciseSession) exerciseSession.currentQuestion = index;
    if (!fromNav && index > 0 && window.ClNav && typeof window.ClNav.push === 'function') {
        window.ClNav.push({
            type: 'step',
            kind: 'question',
            index: index,
            dedupe: true,
            close: function () { if (exerciseSession && !sessionCompleted && document.querySelector('.exercise-student-modal')) showExerciseQuestion(index - 1, title, true); },
            reopen: function () { if (exerciseSession && !sessionCompleted) showExerciseQuestion(index, title, true); }
        });
    }
    document.querySelectorAll('.exercise-student-modal').forEach(modal => modal.remove());
    const modal = document.createElement('div');
    modal.className = 'exercise-student-modal';
    const exercise = exerciseSession.exercises[index];
    const totalQ = exerciseSession.exercises.length;
    const progress = Math.round(((index + 1) / totalQ) * 100);
    const colors = getThemeColors();
    Object.entries(colors).forEach(([name, value]) => modal.style.setProperty(`--cl-color-${name}`, value));

    modal.innerHTML = `

        <div class="cl-free-student-root" style="animation:clFreeFadeIn .3s ease;">
            <div style="display:flex;align-items:center;gap:12px;padding:16px 22px;background:white;border-bottom:2px solid ${colors.primaryBorder};">
                <button class="cl-free-btn ghost" id="cl-free-close" aria-label="Close">✕</button>
                <div style="flex:1;height:12px;background:${colors.primaryLight};border-radius:12px;overflow:hidden;position:relative;">
                    <div style="width:${progress}%;height:100%;background:linear-gradient(90deg,${colors.primary} 0%,${colors.secondary} 100%);border-radius:12px;transition:width .5s ease;"></div>
                </div>
                <div style="color:${colors.gold};font-weight:800;white-space:nowrap;">⭐ ${xp}</div>
            </div>
            <div style="flex:1;display:flex;align-items:center;justify-content:center;padding:20px;overflow:auto;">
                <div style="width:100%;max-width:700px;animation:clFreeSlideUp .35s ease;">
                    <div style="background:white;padding:25px 28px;border-radius:20px;border:2px solid ${colors.primaryBorder};box-shadow:0 4px 16px rgba(102,126,234,.08);text-align:center;margin-bottom:18px;">
                        <div style="color:${colors.primary};font-size:40px;margin-bottom:10px;">?</div>
                        <h2 style="color:${colors.textDark};font-size:22px;font-weight:800;line-height:1.5;margin:0;">${escapeHtml(exercise.question)}</h2>
                        <div style="margin-top:8px;color:${colors.textLight};font-size:12px;font-weight:700;">Question ${index + 1} of ${totalQ} · ${exercise.type === 'mcq' ? 'Multiple Choice' : 'True/False'}</div>
                    </div>
                    <div id="cl-free-answers" style="display:flex;flex-direction:column;gap:12px;">${renderAnswerOptions(exercise)}</div>
                </div>
            </div>
            <div id="cl-free-bottom" style="background:white;border-top:2px solid ${colors.primaryBorder};padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:15px;">
                <button class="cl-free-btn ghost" id="cl-free-skip">Skip</button>
                <button class="cl-free-btn primary" id="cl-free-check" disabled>Check</button>
            </div>
        </div>`;

    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';

    const answersContainer = modal.querySelector('#cl-free-answers');
    const checkButton = modal.querySelector('#cl-free-check');
    answersContainer.querySelectorAll('.cl-free-option').forEach(button => {
        button.addEventListener('click', () => {
            answersContainer.querySelectorAll('.cl-free-option').forEach(item => item.classList.remove('selected'));
            button.classList.add('selected');
            checkButton.disabled = false;
            playSound('click');
        });
    });

    checkButton.addEventListener('click', () => {
        const selected = answersContainer.querySelector('.cl-free-option.selected');
        if (!selected) return;
        const value = selected.dataset.value;
        const normalize = value => String(value).trim().toLowerCase();
        const isCorrect = normalize(value) === normalize(exercise.answer);
        answersContainer.querySelectorAll('.cl-free-option').forEach(button => {
            button.disabled = true;
            if (normalize(button.dataset.value) === normalize(exercise.answer)) button.classList.add('correct');
            else if (button.classList.contains('selected')) button.classList.add('incorrect');
        });
        exerciseSession.answers[index] = { selected: value, correct: isCorrect, answer: value, type: exercise.type };
        if (isCorrect) { xp += 10; playSound('correct'); } else playSound('incorrect');
        saveProgress(exerciseSession.sessionId, { currentQuestion: index, answers: exerciseSession.answers, xp, completed: false });
        showQuestionFeedback(modal, isCorrect, exercise, index, title);
    });

    modal.querySelector('#cl-free-skip').addEventListener('click', () => {
        exerciseSession.answers[index] = { selected: null, correct: false, answer: 'Skipped', type: exercise.type, skipped: true };
        goNext(index, title);
    });

    modal.querySelector('#cl-free-close').addEventListener('click', () => {
        if (window.ClNav) { window.ClNav.requestClose('section'); return; }
        if (confirm('Do you want to exit the exercise? Your progress will be saved.')) {
            saveProgress(exerciseSession.sessionId, { currentQuestion: index, answers: exerciseSession.answers, xp, completed: false });
            modal.remove();
            document.body.style.overflow = '';
        }
    });

    const questionText = modal.querySelector('h2');
    if (questionText) questionText.addEventListener('click', () => playTTS(exercise.question));
}

function renderAnswerOptions(exercise) {
    const colors = getThemeColors();
    if (exercise.type === 'mcq') {
        return exercise.options.map((option, index) => `<button class="cl-free-option" data-value="${escapeHtml(option)}"><span style="font-weight:800;min-width:28px;">${String.fromCharCode(65 + index)}</span><span>${escapeHtml(option)}</span></button>`).join('');
    }
    return ['True', 'False'].map(option => `<button class="cl-free-option" data-value="${option}" style="justify-content:center;font-size:20px;"><span style="font-size:26px;color:${option === 'True' ? colors.success : colors.danger};">${option === 'True' ? '✓' : '✗'}</span><span>${option}</span></button>`).join('');
}

function showQuestionFeedback(modal, isCorrect, exercise, index, title) {
    const colors = getThemeColors();
    const bottom = modal.querySelector('#cl-free-bottom');
    if (!bottom) return;
    bottom.innerHTML = `
        <div style="display:flex;align-items:center;gap:14px;flex:1;">
            <div style="width:46px;height:46px;border-radius:50%;background:${isCorrect ? colors.success : colors.danger};display:flex;align-items:center;justify-content:center;color:white;font-size:25px;font-weight:800;">${isCorrect ? '✓' : '✗'}</div>
            <div>
                <strong style="color:${isCorrect ? colors.successDark : colors.dangerDark};font-size:18px;">${isCorrect ? 'Correct answer!' : 'Wrong answer'}</strong>
                ${!isCorrect ? `<div style="color:${colors.textMedium};margin-top:3px;">Correct answer: <strong>${escapeHtml(exercise.answer)}</strong></div>` : ''}
            </div>
        </div>
        <button class="cl-free-btn primary" id="cl-free-continue">Continue</button>`;
    bottom.querySelector('#cl-free-continue').addEventListener('click', () => goNext(index, title));
}

function goNext(index, title) {
    if (index >= exerciseSession.exercises.length - 1) showExerciseResults(title);
    else {
        exerciseSession.currentQuestion = index + 1;
        showExerciseQuestion(index + 1, title);
    }
}

function calculateScore() {
    const correct = exerciseSession.answers.filter(answer => answer && answer.correct).length;
    const total = exerciseSession.exercises.length;
    return { correct, total, percentage: total ? Math.round((correct / total) * 100) : 0 };
}

function showExerciseResults(title) {
    sessionCompleted = true;
    if (window.ClNav && typeof window.ClNav.collapseSteps === 'function') { window.ClNav.collapseSteps(); }
    const score = calculateScore();
    const colors = getThemeColors();
    document.querySelectorAll('.exercise-student-modal').forEach(modal => modal.remove());

    exerciseSession.completed = true;
    saveStudentScore(exerciseSession.sessionId, { title, score, xp, answers: exerciseSession.answers });
    clearProgress(exerciseSession.sessionId);

    // The exercises section is finished when the set is submitted, not when it is opened.
    if (window.ChameLearnStudent && typeof window.ChameLearnStudent.markSectionCompleted === 'function') {
        window.ChameLearnStudent.markSectionCompleted('exercises');
    }

    if (score.percentage >= 80) {
        showConfetti();
        setTimeout(showConfetti, 500);
    }

    const gradient = `linear-gradient(135deg, ${colors.primary} 0%, ${colors.secondary} 100%)`;
    const message = score.percentage >= 80 ? 'Excellent! Great performance' : (score.percentage >= 60 ? 'Good! You can improve' : 'Try again!');
    const modal = document.createElement('div');
    modal.className = 'exercise-student-modal';
    modal.style.cssText = 'position:fixed;inset:0;background:rgba(30,27,75,.8);display:flex;align-items:center;justify-content:center;z-index:1000000;padding:20px;backdrop-filter:blur(8px);';
    modal.innerHTML = `
        <div style="background:white;border-radius:24px;width:100%;max-width:650px;max-height:95vh;overflow:auto;box-shadow:0 25px 50px -12px rgba(0,0,0,.5);">
            <div style="background:${gradient};padding:45px 35px;text-align:center;border-radius:22px 22px 0 0;">
                <div style="font-size:58px;margin-bottom:10px;">${score.percentage >= 80 ? '🏆' : '📚'}</div>
                <h2 style="color:white;font-size:32px;margin:0 0 10px;font-weight:800;">${message}</h2>
                <p style="color:rgba(255,255,255,.95);font-size:17px;margin:0;font-weight:600;">${escapeHtml(title)}</p>
            </div>
            <div style="padding:35px;">
                <div style="text-align:center;margin-bottom:28px;">
                    <div style="width:135px;height:135px;border-radius:50%;background:${gradient};color:white;display:flex;align-items:center;justify-content:center;margin:0 auto 18px;font-size:40px;font-weight:800;border:8px solid white;box-shadow:0 10px 30px rgba(0,0,0,.18);">${score.correct}/${score.total}</div>
                    <h3 style="font-size:46px;font-weight:800;color:${colors.primary};margin:0 0 12px;">${score.percentage}%</h3>
                    <div style="display:inline-flex;align-items:center;gap:8px;padding:9px 18px;background:#fff7ed;border-radius:30px;color:#b45309;font-weight:800;border:2px solid ${colors.warning};">⭐ ${xp} XP Earned</div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:28px;">
                    <div style="background:#ecfdf5;padding:18px 10px;border-radius:14px;text-align:center;border:2px solid ${colors.success};"><div style="font-size:27px;font-weight:800;color:${colors.successDark};">${score.correct}</div><div style="color:${colors.successDark};font-size:13px;font-weight:700;">Correct</div></div>
                    <div style="background:#fef2f2;padding:18px 10px;border-radius:14px;text-align:center;border:2px solid ${colors.danger};"><div style="font-size:27px;font-weight:800;color:${colors.dangerDark};">${score.total - score.correct}</div><div style="color:${colors.dangerDark};font-size:13px;font-weight:700;">Wrong</div></div>
                    <div style="background:#f5f3ff;padding:18px 10px;border-radius:14px;text-align:center;border:2px solid ${colors.primary};"><div style="font-size:27px;font-weight:800;color:${colors.primaryDark};">${score.total}</div><div style="color:${colors.primaryDark};font-size:13px;font-weight:700;">Total</div></div>
                </div>
                <div style="text-align:center;display:flex;justify-content:center;gap:12px;flex-wrap:wrap;">
                    <button id="cl-free-close-results" class="cl-free-btn secondary" style="padding:14px 28px;">Close</button>
                </div>
            </div>
        </div>`;
    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';
    modal.querySelector('#cl-free-close-results').addEventListener('click', () => {
        if (window.ClNav) { window.ClNav.requestClose('section'); return; }
        modal.remove();
        document.body.style.overflow = '';
        exerciseSession = null;
        sessionCompleted = false;
    });
}

// Kept as a compatibility no-op for integrations that previously called stopTimer.
function stopTimer() {}

function closeActiveModal() {
    const m = document.querySelector('.exercise-student-modal');
    if (exerciseSession && !sessionCompleted) {
        saveProgress(exerciseSession.sessionId, { currentQuestion: exerciseSession.currentQuestion, answers: exerciseSession.answers, xp, completed: false });
    }
    if (m) m.remove();
    document.body.style.overflow = '';
    exerciseSession = null;
    sessionCompleted = false;
}

window.ChameLearnExercisesStudent = {
    start: startExercises,
    normalize: normalizeExercise,
    saveProgress,
    loadProgress,
    clearProgress,
    getSession: () => exerciseSession,
    stopTimer,
    closeActive: closeActiveModal,
    showQuestion: function (i) { if (exerciseSession) showExerciseQuestion(i || 0, exerciseSession.title, true); }
};

window.addEventListener('beforeunload', () => {
    if (exerciseSession && !exerciseSession.completed && !sessionCompleted) {
        saveProgress(exerciseSession.sessionId, {
            currentQuestion: exerciseSession.currentQuestion,
            answers: exerciseSession.answers,
            xp,
            completed: false
        });
    }
});

console.log('[ChameFlow AI Exercises Student] Free system ready - MCQ + True/False only');
})();
