/**
 * ChameFlow AI source for assets/js/exercises.js.
 * No build step is required; this source is included for inspection and modification.
 */
/**
 * ChameFlow AI - Smart Exercise System
 * Exercise generation with a default of ten questions and two built-in question types.
 * There is no commercial quota or plan gate in this WordPress.org build.
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */
(function() {
'use strict';

if (typeof window.ChameLearnExercises !== 'undefined') return;

const config = window.ChameLearnConfig || {};
const AJAX_URL = config.ajax_url || '/wp-admin/admin-ajax.php';
const NONCE = config.nonce || '';
const IS_TEACHER = config.is_teacher || false;


const SUPPORTED_TYPES = ['mcq', 'true_false'];
const DEFAULT_QUESTION_COUNT = 10;

// Uploaded file reference (processed only during actual generation)
let currentFileReference = null;
let cachedExtractedText = '';
let currentAudio = null;
let exercisesModal = null;
let saveTimeout = null;

let currentSettings = {
    count: DEFAULT_QUESTION_COUNT,
    estimatedTime: null,
    showImmediateFeedback: true,
    allowedTypes: ['mcq', 'true_false']
};

// ================================================
// General Helper Functions
// ================================================
function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

function stopTTS() {
    if (currentAudio) { currentAudio.pause(); currentAudio = null; }
    if ('speechSynthesis' in window) speechSynthesis.cancel();
}

function playTTS(text) {
    stopTTS();
    if (!text.trim()) return;
    const isArabic = /[\u0600-\u06FF]/.test(text);
    if ('speechSynthesis' in window) {
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = isArabic ? 'ar-SA' : 'en-US';
        utterance.rate = 0.92;
        if (isArabic) {
            const voices = speechSynthesis.getVoices();
            const arabicVoice = voices.find(v => v.lang.startsWith('ar') || v.name.includes('Arabic'));
            if (arabicVoice) utterance.voice = arabicVoice;
        }
        speechSynthesis.speak(utterance);
    }
}

function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `cl-notification ${type}`;
    notification.style.cssText = `
        position: fixed !important; bottom: 30px !important; left: 50% !important;
        transform: translateX(-50%) !important;
        background: linear-gradient(135deg, ${type === 'success' ? '#10b981' : type === 'error' ? '#ef4444' : '#667eea'} 0%, ${type === 'success' ? '#059669' : type === 'error' ? '#dc2626' : '#764ba2'} 100%) !important;
        color: white !important; padding: 14px 28px !important; border-radius: 14px !important;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2) !important;
        font-weight: 700 !important; font-size: 15px !important; z-index: 9999999 !important;
        animation: clSlideUp 0.3s ease, clFadeOut 0.5s ease 2.5s forwards !important;
        display: flex !important; align-items: center !important; gap: 10px !important;
        font-family: 'Segoe UI', Tahoma, sans-serif !important; direction: inherit !important;
    `;
    const icon = type === 'success' ? 'fa-circle-check' : (type === 'error' ? 'fa-circle-xmark' : 'fa-circle-info');
    notification.innerHTML = `<i class="fa-solid ${icon}"></i> <span>${message}</span>`;
    document.body.appendChild(notification);
    setTimeout(() => { if (notification.parentNode) notification.parentNode.removeChild(notification); }, 3000);
}


// ================================================
// Save to Database (with retry)
// ================================================
async function saveSettingsToDatabase(settings, exercisesData = [], showSuccessMsg = true) {
    const lessonId = window.ChameFlow?.state?.lessonId ||
                     document.querySelector('[data-lesson-id]')?.dataset.lessonId ||
                     document.querySelector('[data-post-id]')?.dataset.postId || '';
    const subjectId = window.ChameFlow?.state?.subjectId ||
                      document.querySelector('[data-subject-id]')?.dataset.subjectId || 0;
    
    if (!lessonId) {
        showNotification('Could not find lesson ID for saving', 'error');
        return false;
    }
    if (!NONCE) {
        showNotification('Security error (NONCE missing)', 'error');
        return false;
    }
    
    const payloadData = { exercises: exercisesData || [], settings: settings || {} };
    
    for (let attempt = 1; attempt <= 3; attempt++) {
        const formData = new FormData();
        formData.append('action', 'chamelearn_save_interaction');
        formData.append('nonce', NONCE);
        formData.append('lesson_id', lessonId);
        formData.append('subject_id', subjectId);
        formData.append('type', 'exercises');
        formData.append('logical_key', 'exercises');
        formData.append('content', JSON.stringify(payloadData));
        formData.append('interaction_data', JSON.stringify(payloadData));
        
        try {
            const res = await fetch(AJAX_URL, { method: 'POST', body: formData });
            const rawText = await res.text();
            let data;
            try { data = JSON.parse(rawText); } catch (e) {
                if (attempt < 3) { await new Promise(r => setTimeout(r, 1000)); continue; }
                showNotification('Save failed: Invalid response', 'error');
                return false;
            }
            if (data.success) {
                if (showSuccessMsg) showNotification('✅ Settings and exercises saved successfully', 'success');
                return true;
            } else {
                if (attempt < 3) { await new Promise(r => setTimeout(r, 1000)); continue; }
                showNotification('Save failed: ' + (data.data?.message || 'Error'), 'error');
                return false;
            }
        } catch (err) {
            if (attempt < 3) { await new Promise(r => setTimeout(r, 1000)); continue; }
            showNotification('Server connection error', 'error');
            return false;
        }
    }
    return false;
}

function debouncedAutoSave(settings, exercisesData = []) {
    if (saveTimeout) clearTimeout(saveTimeout);
    saveTimeout = setTimeout(() => {
        saveSettingsToDatabase(settings, exercisesData, false);
    }, 2000);
}

// ================================================
// Exercise Generation (supports text or file reference)
// ================================================

async function generateExercises(text, count = DEFAULT_QUESTION_COUNT, settings = null) {
    const requestedCount = Math.max(1, parseInt(count, 10) || DEFAULT_QUESTION_COUNT);
    const s = settings || currentSettings;
    const finalTypes = (s.allowedTypes || []).filter(t => SUPPORTED_TYPES.includes(t));
    const allowedTypes = finalTypes.length ? finalTypes : ['mcq', 'true_false'];

    const formData = new FormData();
    formData.append('action', 'chamelearn_process');
    formData.append('section', 'exercises');
    formData.append('exercise_count', String(requestedCount));
    formData.append('allowed_types', JSON.stringify(allowedTypes));
    formData.append('show_immediate_feedback', 'true');
    if (NONCE) formData.append('nonce', NONCE);

    const fileRef = currentFileReference || window.ChameFlow?.getFileReference?.() || window.ChameFlow?.state?.fileReference;
    if (text && String(text).trim()) {
        formData.append('text', String(text));
        formData.append('source_type', 'text');
    } else if (fileRef) {
        currentFileReference = fileRef;
        formData.append('file_reference', fileRef);
        formData.append('source_type', 'file');
    } else {
        throw new Error('Please enter lesson text or upload a file first!');
    }

    try {
        if (window.updateBatchProgress) window.updateBatchProgress(1, 1, 0, requestedCount);
        const res = await fetch(AJAX_URL, { method: 'POST', body: formData });
        const data = await res.json();
        if (!data.success) throw new Error(data.data?.error || 'Failed to generate exercises');

        let items = data.data.result;
        if (typeof items === 'string') {
            try {
                const match = items.match(/\[.*\]/s);
                items = match ? JSON.parse(match[0]) : [];
            } catch (e) {
                items = [];
            }
        }
        if (items && items.exercises) items = items.exercises;
        if (!Array.isArray(items)) items = [];

        const validItems = items.filter(q => {
            if (!q || !q.type || !q.question || !allowedTypes.includes(q.type)) return false;
            if (q.type === 'mcq') return Array.isArray(q.options) && q.options.length === 4 && q.correct_answer;
            if (q.type === 'true_false') return ['true', 'false', 'صح', 'خطأ'].includes(String(q.correct_answer).trim().toLowerCase());
            return false;
        });

        if (window.updateBatchProgress) window.updateBatchProgress(1, 1, validItems.length, requestedCount);
        if (data.data.estimated_time) {
            s.estimatedTime = parseInt(data.data.estimated_time, 10) || null;
        }
        return validItems.map(q => { const clean = { ...q }; delete clean.explanation; return clean; });
    } catch (err) {
        console.error('[ChameFlow AI] Exercise generation error:', err);
        throw err;
    }
}

function getTypeLabel(type) {
    const labels = {
        'mcq': 'Multiple Choice',
        'true_false': 'True/False',
        'word_order': 'Word Order',
        'find_error': 'Find Error',
        'matching': 'Matching'
    };
    return labels[type] || type;
}


// ================================================
// Normalize openSetup calls (compatibility with main.js)
// ================================================
function normalizeSetupArgs(arg2, arg3, arg4) {
    const optionKeys = ['allowedTypes','fileReference','fileSource'];
    const isOptions = (v) => v && typeof v === 'object' && !Array.isArray(v) && optionKeys.some(k => k in v);
    if (Array.isArray(arg2)) {
        return { existingExercises: arg2, existingSettings: arg3 || null, options: arg4 || {} };
    }
    if (isOptions(arg2)) {
        return { existingExercises: [], existingSettings: null, options: arg2 };
    }
    return { existingExercises: [], existingSettings: arg2 || null, options: arg3 || {} };
}

// ================================================
// Open Settings - No file processing here!
// ================================================
function openSetup(text, arg2, arg3, arg4) {
    const { existingExercises, existingSettings, options } = normalizeSetupArgs(arg2, arg3, arg4);

    if (options.fileReference) currentFileReference = options.fileReference;
    if (text) cachedExtractedText = text;

    let exExercises = existingExercises || [];
    if (!exExercises.length && window.ChameFlow?.state?.exercisesData?.length) {
        exExercises = window.ChameFlow.state.exercisesData;
    }
    let exSettings = existingSettings || window.ChameFlow?.state?.exercisesSettings || null;
    if (exExercises.length && exSettings) currentSettings = { ...currentSettings, ...exSettings };

    // Free permissions/capabilities remain unchanged. Paid controls are rendered
    // for visual parity only and are deliberately non-functional.
    currentSettings.count = Math.max(1, parseInt(currentSettings.count, 10) || DEFAULT_QUESTION_COUNT);
    currentSettings.allowedTypes = ['mcq', 'true_false'];
    currentSettings.showImmediateFeedback = currentSettings.showImmediateFeedback !== false;
    delete currentSettings.isTimed;
    delete currentSettings.randomOrder;
    delete currentSettings.allowRetake;
    delete currentSettings.showExplanations;
    delete currentSettings.timeHours;
    delete currentSettings.timeMinutes;

    if (exercisesModal) { exercisesModal.remove(); exercisesModal = null; }
    const hasExisting = exExercises.length > 0;
    const modal = document.createElement('div');
    modal.className = 'cl-exercise-modal';
    exercisesModal = modal;

    const allTypes = ['mcq', 'true_false'];
    const typesHtml = allTypes.map(type => `<label class="cl-type-checkbox">
            <input type="checkbox" value="${type}" checked />
            <span>${getTypeLabel(type)} <span class="cl-free-badge">Free</span></span>
        </label>`).join('') ;

    const actionButtonsHtml = hasExisting ? `
        <div class="existing-info">
            <p><i class="fa-solid fa-circle-check"></i> You have <strong>${exExercises.length}</strong> saved question${exExercises.length !== 1 ? 's' : ''}</p>
            <div class="cl-action-grid">
                <button class="cl-action-btn" id="edit-settings"><span class="cl-action-icon"><i class="fa-solid fa-gear"></i></span><span class="cl-action-label">Edit Settings</span></button>
                <button class="cl-action-btn" id="edit-existing"><span class="cl-action-icon"><i class="fa-solid fa-pen"></i></span><span class="cl-action-label">Edit Exercises</span></button>
                <button class="cl-action-btn cl-danger-btn" id="delete-all-exercises"><span class="cl-action-icon"><i class="fa-solid fa-trash"></i></span><span class="cl-action-label">Delete All</span></button>
            </div>
            <button class="cl-save-db-btn" id="save-settings-db"><i class="fa-solid fa-floppy-disk"></i> Save Settings to Database</button>
        </div>` : '';

    modal.innerHTML = `
        <div class="cl-ex-overlay">
            <div class="cl-ex-content">
                <div class="cl-ex-header">
                    <div class="header-icon"><i class="fa-solid fa-bullseye"></i></div>
                    <h3>${hasExisting ? 'Manage Exercises' : 'Exercise Settings'}</h3>
                    <button class="cl-close"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="cl-plan-banner cl-free-only-banner">
                    <span class="cl-plan-banner-text"><i class="fa-solid fa-crown"></i> Free — 2 functional question types</span>
                    <span class="cl-plan-banner-note">Paid options are listed below</span>
                </div>
                ${actionButtonsHtml}
                <div class="cl-ex-grid">
                    <div class="cl-setting-card cl-main-card">
                        <div class="cl-card-icon"><i class="fa-solid fa-chart-bar"></i></div>
                        <label>Number of Questions ${hasExisting ? '(New)' : ''}</label>
                        <div class="cl-number-input-wrapper">
                            <input type="number" id="ex-count" min="1" max="10" value="${currentSettings.count}" />
                            <span class="cl-input-hint">Choose the number of questions you want.</span>
                        </div>
                    </div>
                    <div class="cl-setting-card cl-options-card cl-full-width">
                        <div class="cl-card-icon"><i class="fa-solid fa-list-check"></i></div>
                        <label>Exercise Types <span style="font-weight:400;font-size:12px;color:#64748b;">(2 Free + paid options)</span></label>
                        <div class="cl-types-grid">${typesHtml}</div>
                    </div>
                    <div class="cl-setting-card cl-options-card cl-full-width">
                        <div class="cl-toggle-group">
                            <div class="cl-toggle-item">
                                <div class="cl-toggle-info"><span class="cl-toggle-icon"><i class="fa-solid fa-bolt"></i></span><div><div class="cl-toggle-title">Instant Feedback <span class="cl-free-badge">Free</span></div><div class="cl-toggle-desc">Show result immediately after answering</div></div></div>
                                <div class="cl-toggle-switch"><input type="checkbox" id="ex-feedback" ${currentSettings.showImmediateFeedback ? 'checked' : ''} /><label for="ex-feedback" class="cl-toggle-label"></label></div>
                            </div>
                        </div>
                    </div>
                    <div class="cl-pro-list cl-full-width"><div class="cl-pro-list-head"><span class="cl-pro-list-title"><i class="fa-solid fa-crown"></i> More in ChameLearn Pro</span><a class="cl-pro-list-cta" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer">See ChameLearn Pro</a></div><div class="cl-pro-grid"><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-stopwatch"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Timer and time limit</span><span class="cl-pro-item-desc">Set a countdown for each exercise</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-shuffle"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Word Order</span><span class="cl-pro-item-desc">Students arrange words into a sentence</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-magnifying-glass"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Find Error</span><span class="cl-pro-item-desc">Students spot the mistake in a sentence</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-link"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Matching</span><span class="cl-pro-item-desc">Pair terms with their meanings</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-lightbulb"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Explanations</span><span class="cl-pro-item-desc">Show why an answer is right or wrong</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-dice"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Random order</span><span class="cl-pro-item-desc">Shuffle questions and options</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-rotate-right"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Retake</span><span class="cl-pro-item-desc">Let students try an exercise again</span></span><span class="cl-pro-badge">PRO</span></a><a class="cl-pro-item" href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer"><span class="cl-pro-item-icon"><i class="fa-solid fa-plus"></i></span><span class="cl-pro-item-text"><span class="cl-pro-item-name">Add more questions</span><span class="cl-pro-item-desc">Grow a saved exercise later</span></span><span class="cl-pro-badge">PRO</span></a></div></div>
                </div>
                ${!hasExisting ? `<div class="cl-ex-footer"><button class="cl-btn cl-btn-ghost" id="ex-cancel"><i class="fa-solid fa-xmark"></i> Cancel</button><button class="cl-btn cl-btn-primary" id="ex-start"><i class="fa-solid fa-wand-magic-sparkles"></i> Start Exercises</button></div>` : ''}
            </div>
        </div>`;

    document.body.appendChild(modal);

    modal.querySelectorAll('.cl-locked, .cl-locked-btn').forEach(el => {
        if (el.classList.contains('cl-locked-btn')) el.removeAttribute('disabled');
        el.setAttribute('role', 'button');
        el.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            const label = el.querySelector('.cl-toggle-title, .cl-action-label, span')?.textContent?.replace(/PRO/g, '').trim() || 'This feature';
            if (typeof window.ChameFlow?.showProductNotice === 'function') window.ChameFlow.showProductNotice(label);
            else window.open('https://chamelearn.online/', '_blank', 'noopener,noreferrer');
        });
    });

    const autoSaveSettings = () => {
        saveCurrentSettingsFromModal(modal);
        if (window.ChameFlow?.state) window.ChameFlow.state.exercisesSettings = { ...currentSettings };
        if (hasExisting) debouncedAutoSave(currentSettings, exExercises);
    };

    modal.querySelector('#ex-count')?.addEventListener('change', e => {
        currentSettings.count = Math.max(1, parseInt(e.target.value, 10) || DEFAULT_QUESTION_COUNT);
        e.target.value = currentSettings.count;
        autoSaveSettings();
    });
    modal.querySelector('#ex-feedback')?.addEventListener('change', autoSaveSettings);

    const close = () => { autoSaveSettings(); modal.remove(); exercisesModal = null; };
    modal.querySelector('.cl-close')?.addEventListener('click', close);
    modal.querySelector('#ex-cancel')?.addEventListener('click', close);

    if (hasExisting) {
        modal.querySelector('#edit-settings')?.addEventListener('click', () => modal.querySelector('.cl-ex-grid')?.scrollIntoView({ behavior: 'smooth' }));
        modal.querySelector('#edit-existing')?.addEventListener('click', () => { autoSaveSettings(); close(); openInterfaceFromState(exExercises, text, currentSettings); });
        modal.querySelector('#delete-all-exercises')?.addEventListener('click', async () => {
            if (!confirm('Are you sure you want to delete all exercises and settings from the database?')) return;
            const deleteBtn = modal.querySelector('#delete-all-exercises');
            deleteBtn.disabled = true;
            try {
                const lId = window.ChameFlow?.state?.lessonId || document.querySelector('[data-lesson-id]')?.dataset.lessonId || '';
                const sId = window.ChameFlow?.state?.subjectId || document.querySelector('[data-subject-id]')?.dataset.subjectId || 0;
                if (!lId) throw new Error('Lesson ID not found');
                const fd = new FormData(); fd.append('action','chamelearn_save_interaction'); fd.append('nonce',NONCE); fd.append('lesson_id',lId); fd.append('subject_id',sId); fd.append('type','exercises'); fd.append('logical_key','exercises'); fd.append('content',JSON.stringify({exercises:[],settings:{}}));
                const res = await fetch(AJAX_URL,{method:'POST',body:fd}); const data=await res.json();
                if (!data.success) throw new Error(data.data?.message || 'Delete failed');
                if (window.ChameFlow?.state) { window.ChameFlow.state.exercisesData=[]; window.ChameFlow.state.exercisesSettings={}; }
                close(); showNotification('Exercises deleted successfully','success');
            } catch(err) { showNotification('Delete failed: '+err.message,'error'); deleteBtn.disabled=false; }
        });
        modal.querySelector('#save-settings-db')?.addEventListener('click', async function(){
            autoSaveSettings(); const original=this.innerHTML; this.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Saving...'; this.disabled=true;
            await saveSettingsToDatabase(currentSettings, exExercises, true); this.innerHTML=original; this.disabled=false; setTimeout(close,500);
        });
    } else {
        modal.querySelector('#ex-start')?.addEventListener('click', () => {
            autoSaveSettings();
            const count = Math.max(1, parseInt(modal.querySelector('#ex-count')?.value, 10) || DEFAULT_QUESTION_COUNT);
            currentSettings.count = count;
            currentSettings.allowedTypes = ['mcq','true_false'];
            const fileRef = currentFileReference || window.ChameFlow?.getFileReference?.() || window.ChameFlow?.state?.fileReference;
            if (!(text && text.trim()) && !fileRef) { showNotification('Please enter lesson text or upload a file first!', 'error'); return; }
            close(); openInterface(text, count, currentSettings);
        });
    }
}

function saveCurrentSettingsFromModal(modal) {
    currentSettings = {
        count: Math.max(1, parseInt(modal.querySelector('#ex-count')?.value, 10) || currentSettings.count),
        showImmediateFeedback: modal.querySelector('#ex-feedback')?.checked !== false,
        allowedTypes: ['mcq', 'true_false']
    };
}


// ================================================
// Open Interface from Saved State (without generation)
// ================================================
function openInterfaceFromState(items, fullText, settings = {}) {
    const modal = document.createElement('div');
    modal.className = 'cl-exercise-modal';
    exercisesModal = modal;
    modal.innerHTML = `
        <div class="cl-ex-overlay">
            <div class="cl-ex-content cl-wide-content">
                <div class="cl-ex-header">
                    <div class="header-icon"><i class="fa-solid fa-brain"></i></div>
                    <h3>Interactive Exercises</h3>
                    ${IS_TEACHER ? '<button class="cl-edit-ex-btn" title="Edit"><i class="fa-solid fa-pen"></i></button>' : ''}
                    <button class="cl-close"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="cl-ex-body">
                    <div id="ex-questions"></div>
                    <div id="ex-summary" style="display:none;"></div>
                </div>
            </div>
        </div>`;
    
    document.body.appendChild(modal);
    modal.querySelector('.cl-close').addEventListener('click', () => { stopTTS(); modal.remove(); exercisesModal = null; });
    modal.querySelector('.cl-edit-ex-btn')?.addEventListener('click', () => {
        modal.remove(); exercisesModal = null;
        openEditableInterface(items, fullText, settings);
    });
    IS_TEACHER ? renderEditableInterface(modal, items, fullText, settings) : renderInteractiveInterface(modal, items, fullText, settings);
}

// ================================================
// Open Interface with Actual Generation (files processed here only)
// ================================================
async function openInterface(text, count, settings = {}) {
    if (window.ChameFlow?.state?.exercisesData?.length > 0) {
        showNotification('Saved exercises found, opening settings...', 'info');
        openSetup(text, window.ChameFlow.state.exercisesData, window.ChameFlow.state.exercisesSettings);
        return;
    }
    
    const modal = document.createElement('div');
    modal.className = 'cl-exercise-modal';
    exercisesModal = modal;
    modal.innerHTML = `
        <div class="cl-ex-overlay">
            <div class="cl-ex-content cl-wide-content">
                <div class="cl-ex-header">
                    <div class="header-icon"><i class="fa-solid fa-brain"></i></div>
                    <h3>Interactive Exercises</h3>
                    ${IS_TEACHER ? '<button class="cl-edit-ex-btn" title="Edit"><i class="fa-solid fa-pen"></i></button>' : ''}
                    <button class="cl-close"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="cl-ex-body">
                    <div id="ex-loading" class="cl-loading">
                        <div class="cl-spinner"></div>
                        <p class="loading-text">${currentFileReference && !text ? '🧠 Processing uploaded file and generating questions...' : 'Generating...'}</p>
                        <div class="cl-batch-progress">
                            <div class="cl-progress-bar"><div class="cl-progress-fill" style="width:0%"></div></div>
                            <span class="cl-progress-text">0%</span>
                        </div>
                    </div>
                    <div id="ex-questions" style="display:none;"></div>
                    <div id="ex-summary" style="display:none;"></div>
                </div>
            </div>
        </div>`;
    
    document.body.appendChild(modal);
    modal.querySelector('.cl-close').addEventListener('click', () => { stopTTS(); modal.remove(); exercisesModal = null; });
    
    window.updateBatchProgress = (current, total, generated, target) => {
        const safeTarget = Math.max(1, target);
        const percent = Math.min(100, Math.max(0, Math.round((generated / safeTarget) * 100)));
        const fill = modal.querySelector('.cl-progress-fill');
        const pText = modal.querySelector('.cl-progress-text');
        const loadText = modal.querySelector('.loading-text');
        if (fill) fill.style.width = `${percent}%`;
        if (pText) pText.textContent = `${percent}%`;
        if (loadText) loadText.textContent = `Generating batch ${current} of ${total}...`;
    };
    
    try {
        const items = await generateExercises(text, count, settings);
        if (items.length === 0) throw new Error('Not enough questions generated.');
        modal.querySelector('#ex-loading').style.display = 'none';
        modal.querySelector('#ex-questions').style.display = 'block';
        if (IS_TEACHER && window.ChameFlow?.state) {
            window.ChameFlow.state.exercisesData = items.map(q => ({ ...q, edited: false }));
            window.ChameFlow.state.exercisesSettings = settings;
        }
        modal.querySelector('.cl-edit-ex-btn')?.addEventListener('click', () => {
            modal.remove(); exercisesModal = null;
            openEditableInterface(items, text, settings);
        });
        IS_TEACHER ? renderEditableInterface(modal, items, text, settings) : renderInteractiveInterface(modal, items, text, settings);
        if (IS_TEACHER) await saveSettingsToDatabase(settings, items, true);
    } catch (err) {
        const loadingEl = modal.querySelector('#ex-loading');
        if (loadingEl) {
            loadingEl.innerHTML = `
                <div class="cl-error">
                    <div class="cl-error-icon"><i class="fa-solid fa-circle-xmark"></i></div>
                    <h4>${err.message || 'Unexpected error'}</h4>
                    <button class="cl-btn cl-btn-primary" id="ex-retry"><i class="fa-solid fa-rotate-right"></i> Retry</button>
                </div>`;
            modal.querySelector('#ex-retry').addEventListener('click', () => {
                modal.remove();
                openInterface(text, count, settings);
            });
        }
    }
}

// ================================================
// Teacher Edit Interface
// ================================================
function openEditableInterface(items, fullText, settings = {}) {
    const modal = document.createElement('div');
    modal.className = 'cl-exercise-modal';
    exercisesModal = modal;
    modal.innerHTML = `
        <div class="cl-ex-overlay">
            <div class="cl-ex-content cl-wide-content">
                <div class="cl-ex-header">
                    <div class="header-icon"><i class="fa-solid fa-pen"></i></div>
                    <h3>Edit Exercises</h3>
                    <button class="cl-close"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="cl-ex-body">
                    <div class="cl-edit-instructions">
                        <i class="fa-solid fa-circle-info"></i>
                        <p>Edit each question and answer as needed.</p>
                    </div>
                    <div id="editable-exercises-container">
                        ${items.map((q, idx) => `
                            <div class="cl-exercise-editable-item" data-index="${idx}">
                                <div class="cl-exercise-editable-header">
                                    <span>Question ${idx + 1} • ${getTypeLabel(q.type)}</span>
                                    <button class="cl-btn cl-btn-danger cl-btn-sm remove-question"><i class="fa-solid fa-trash"></i> Delete</button>
                                </div>
                                <div class="cl-exercise-editable-content">
                                    <div class="cl-form-group">
                                        <label>Question Type</label>
                                        <select class="cl-question-type" disabled>
                                            <option value="mcq" ${q.type === 'mcq' ? 'selected' : ''}>Multiple Choice</option>
                                            <option value="true_false" ${q.type === 'true_false' ? 'selected' : ''}>True/False</option>
                                        </select>
                                    </div>
                                    <div class="cl-form-group">
                                        <label>Question</label>
                                        <textarea class="cl-question-text" rows="2">${escapeHtml(q.question)}</textarea>
                                    </div>
                                    <div class="cl-form-group">
                                        <label>Correct Answer</label>
                                        <input type="text" class="cl-answer-text" value="${escapeHtml(q.correct_answer || '')}">
                                    </div>
                                    ${q.type === 'mcq' ? `<div class="cl-form-group"><label>Answer Options</label>
                                        ${[0,1,2,3].map(function (i) { return `<input type="text" class="cl-option-input" value="${escapeHtml((q.options && q.options[i]) || '')}" placeholder="Option ${i + 1}">`; }).join('')}
                                    </div>` : ''}
                                </div>
                            </div>`).join('')}
                    </div>
                    <div class="cl-ex-footer">
                        <button class="cl-btn cl-btn-ghost" id="add-new-question"><i class="fa-solid fa-plus"></i> Add Question Manually</button>
                        <button class="cl-btn cl-btn-primary" id="save-editable-exercises"><i class="fa-solid fa-floppy-disk"></i> Save Exercises</button>
                    </div>
                </div>
            </div>
        </div>`;
    
    document.body.appendChild(modal);
    
    const bindRemove = (btn) => {
        btn.addEventListener('click', function() {
            if (confirm('Are you sure you want to delete this question? Changes will be saved automatically.')) {
                const item = this.closest('.cl-exercise-editable-item');
                const index = parseInt(item.dataset.index);
                items.splice(index, 1);
                item.remove();
                if (window.ChameFlow?.state) window.ChameFlow.state.exercisesData = items;
                debouncedAutoSave(settings, items);
                showNotification('✅ Question deleted. Auto-saving...', 'success');
            }
        });
    };
    
    modal.querySelectorAll('.remove-question').forEach(bindRemove);
    
    modal.querySelector('#add-new-question').addEventListener('click', () => {
        const container = document.getElementById('editable-exercises-container');
        const idx = container.children.length;
        const div = document.createElement('div');
        div.className = 'cl-exercise-editable-item';
        div.dataset.index = idx;
        div.innerHTML = `
            <div class="cl-exercise-editable-header">
                <span>New Question ${idx + 1}</span>
                <button class="cl-btn cl-btn-danger cl-btn-sm remove-question"><i class="fa-solid fa-trash"></i> Delete</button>
            </div>
            <div class="cl-exercise-editable-content">
                <div class="cl-form-group"><label>Question Type</label><select class="cl-question-type"><option value="mcq">Multiple Choice</option><option value="true_false">True/False</option></select></div>
                <div class="cl-form-group"><label>Question</label><textarea class="cl-question-text" rows="2"></textarea></div>
                <div class="cl-form-group"><label>Correct Answer</label><input type="text" class="cl-answer-text"></div>
                <div class="cl-form-group"><label>Answer Options</label>
                    ${[0,1,2,3].map(function (i) { return `<input type="text" class="cl-option-input" placeholder="Option ${i + 1}">`; }).join('')}
                </div>
            </div>`;
        container.appendChild(div);
        bindRemove(div.querySelector('.remove-question'));
    });
    
    modal.querySelector('#save-editable-exercises').addEventListener('click', async function() {
        const newItems = [];
        modal.querySelectorAll('.cl-exercise-editable-item').forEach(item => {
            const question = item.querySelector('.cl-question-text').value.trim();
            const type = item.querySelector('.cl-question-type').value;
            const answer = item.querySelector('.cl-answer-text').value.trim();
            if (!question || !answer) return;
            const exercise = { question, type, correct_answer: answer };
            if (type === 'mcq') {
                const options = [];
                item.querySelectorAll('.cl-option-input').forEach(input => {
                    const val = input.value.trim();
                    if (val) options.push(val);
                });
                if (options.length === 4) exercise.options = options;
            }
            if (exercise.options || type === 'true_false') newItems.push(exercise);
        });
        if (newItems.length === 0) { alert('You must enter at least one question'); return; }
        if (window.ChameFlow?.state) {
            window.ChameFlow.state.exercisesData = newItems.map(q => ({ ...q, edited: true }));
            window.ChameFlow.state.exercisesSettings = settings;
        }
        const originalText = this.innerHTML;
        this.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
        this.disabled = true;
        const success = await saveSettingsToDatabase(settings, newItems, true);
        this.innerHTML = originalText;
        this.disabled = false;
        if (success) {
            modal.remove();
            openInterfaceFromState(newItems, fullText, settings);
        }
    });
    
    modal.querySelector('.cl-close').addEventListener('click', () => { modal.remove(); exercisesModal = null; });
}

function renderEditableInterface(modal, items, fullText, settings = {}) {
    const questionsEl = modal.querySelector('#ex-questions') || modal.querySelector('.cl-ex-body');
    questionsEl.innerHTML = `
        <div class="cl-editable-header">
            <h3><i class="fa-solid fa-pen"></i> Exercises - Edit Mode</h3>
            <p>You can edit each question by clicking the edit button next to it</p>
        </div>
        <div class="cl-exercises-list">
            ${items.map((q, idx) => `
                <div class="cl-exercise-question" data-index="${idx}">
                    <div class="cl-question-header">
                        <span>Question ${idx + 1}</span>
                        <span class="cl-question-type-badge">${getTypeLabel(q.type)}</span>
                    </div>
                    <div class="cl-question-content">
                        <p><strong>Question:</strong> ${escapeHtml(q.question)}</p>
                        ${q.type === 'mcq' && q.options ? `<div class="cl-question-options"><p><strong>Options:</strong></p><ul>${q.options.map(opt => `<li>${escapeHtml(opt)}</li>`).join('')}</ul></div>` : ''}
                        <p><strong>Answer:</strong> ${escapeHtml(q.correct_answer)}</p>
                    </div>
                    <div class="cl-question-actions">
                        <button class="cl-btn cl-btn-primary cl-btn-sm edit-question-btn"><i class="fa-solid fa-pen"></i> Edit</button>
                    </div>
                </div>`).join('')}
        </div>
        <div class="cl-footer-actions">
            <button class="cl-btn cl-btn-ghost" id="back-to-generator"><i class="fa-solid fa-arrow-right"></i> Manage Exercises</button>
            <button class="cl-btn cl-btn-primary" id="finish-editing"><i class="fa-solid fa-check"></i> Finish Editing & Save</button>
        </div>`;
    
    questionsEl.querySelectorAll('.edit-question-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const container = this.closest('.cl-exercise-question');
            const idx = parseInt(container.dataset.index);
            editQuestionContent(container, idx, items, settings);
        });
    });
    
    questionsEl.querySelector('#back-to-generator').addEventListener('click', () => {
        modal.remove(); exercisesModal = null;
        openSetup(fullText, items, settings);
    });
    
    questionsEl.querySelector('#finish-editing').addEventListener('click', async () => {
        const finalItems = items.map(q => { const clean = { ...q, edited: true }; delete clean.explanation; return clean; });
        if (window.ChameFlow?.state) {
            window.ChameFlow.state.exercisesData = finalItems;
            window.ChameFlow.state.exercisesSettings = settings;
        }
        const saveBtn = questionsEl.querySelector('#finish-editing');
        const originalText = saveBtn.innerHTML;
        saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving to server...';
        saveBtn.disabled = true;
        const success = await saveSettingsToDatabase(settings, finalItems, true);
        saveBtn.innerHTML = originalText;
        saveBtn.disabled = false;
        if (success) showModalSummary(modal, finalItems, settings);
    });
}

function editQuestionContent(questionElement, questionIndex, items, settings) {
    const q = items[questionIndex];
    const modal = document.createElement('div');
    modal.className = 'cl-modal-overlay';
    modal.innerHTML = `
        <div class="cl-modal-content">
            <div class="cl-modal-header">
                <h3><i class="fa-solid fa-pen"></i> Edit Question ${questionIndex + 1}</h3>
                <button class="cl-modal-close"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="cl-modal-body">
                <div class="cl-form-group"><label>Question</label><textarea id="edit-question-text" rows="3">${escapeHtml(q.question)}</textarea></div>
                <div class="cl-form-group"><label>Correct Answer</label><input type="text" id="edit-answer-text" value="${escapeHtml(q.correct_answer)}"></div>
            </div>
            <div class="cl-modal-footer">
                <button class="cl-btn cl-btn-ghost modal-cancel">Cancel</button>
                <button class="cl-btn cl-btn-primary modal-save">Save Changes</button>
            </div>
        </div>`;
    document.body.appendChild(modal);
    
    const closeModal = () => modal.remove();
    modal.querySelector('.cl-modal-close').addEventListener('click', closeModal);
    modal.querySelector('.modal-cancel').addEventListener('click', closeModal);
    modal.querySelector('.modal-save').addEventListener('click', () => {
        const questionText = modal.querySelector('#edit-question-text').value.trim();
        const answerText = modal.querySelector('#edit-answer-text').value.trim();
        if (!questionText || !answerText) { alert('Question and answer are required'); return; }
        items[questionIndex] = { ...q, question: questionText, correct_answer: answerText };
        questionElement.querySelector('.cl-question-content').innerHTML = `
            <p><strong>Question:</strong> ${escapeHtml(questionText)}</p>
            <p><strong>Answer:</strong> ${escapeHtml(answerText)}</p>`;
        closeModal();
        debouncedAutoSave(settings, items);
        showNotification('Changes saved', 'success');
    });
}

// ================================================
// Student Interactive Interface
// ================================================
function renderInteractiveInterface(modal, items, fullText, settings = {}) {
    const questionsEl = modal.querySelector('#ex-questions');
    const summaryEl = modal.querySelector('#ex-summary');
    let userAnswers = new Array(items.length).fill(null);
    const exerciseItems = items.filter(q => ['mcq', 'true_false'].includes(q.type));
    const showImmediateFeedback = settings.showImmediateFeedback !== false;

    function showQuestion(idx) {
        const q = exerciseItems[idx];
        if (!q) return;
        stopTTS();
        const totalQ = Math.max(1, exerciseItems.length);
        const progressPercent = Math.round(((idx + 1) / totalQ) * 100);
        questionsEl.innerHTML = `
            <div class="cl-question-progress">
                <div class="cl-progress-info">
                    <span>Question ${idx + 1} of ${exerciseItems.length}</span>
                    <span class="cl-question-type-badge">${getTypeLabel(q.type)}</span>
                    <span class="cl-timer-badge cl-timer-visual" aria-label="Pro timer preview"><i class="fa-solid fa-stopwatch"></i> 10:00 <span class="cl-pro-badge">PRO</span></span>
                </div>
                <div class="cl-progress-bar"><div class="cl-progress-fill" style="width:${progressPercent}%"></div></div>
            </div>
            <div class="cl-question-card"><div class="cl-question-text" title="Click to hear the question">${escapeHtml(q.question)}</div></div>
            <div class="cl-options-grid" id="ex-choices"></div>
            <div class="cl-feedback-container" id="ex-feedback"></div>
            <div class="cl-question-nav">
                <button class="cl-btn cl-btn-ghost" id="ex-prev"${idx === 0 ? ' disabled' : ''}><i class="fa-solid fa-arrow-right"></i> Previous</button>
                ${idx < exerciseItems.length - 1 ? '<button class="cl-btn cl-btn-primary" id="ex-next" disabled>Next <i class="fa-solid fa-arrow-left"></i></button>' : '<button class="cl-btn cl-btn-primary" id="ex-finish">Finish Exercise <i class="fa-solid fa-trophy"></i></button>'}
            </div>`;

        const choicesEl = questionsEl.querySelector('#ex-choices');
        const feedbackEl = questionsEl.querySelector('#ex-feedback');
        // The free build grades in the browser: the stored item arrives from
        // chamelearn_load_interactions with correct_answer in it, and the comparison runs
        // here. ChameLearn Pro grades on the server and its student payload carries no key.
        // That is a product difference between the two builds, not an oversight in this one.
        const handleAnswer = (selected, isCorrect) => {
            if (userAnswers[idx] !== null) return;
            userAnswers[idx] = { selected, correct: isCorrect, correctAnswer: q.correct_answer };
            if (showImmediateFeedback) {
                feedbackEl.innerHTML = `<div class="cl-feedback-card ${isCorrect ? 'correct' : 'incorrect'}"><div class="cl-feedback-header"><i class="fa-solid ${isCorrect ? 'fa-circle-check' : 'fa-circle-xmark'}"></i><h4>${isCorrect ? 'Correct answer!' : 'Wrong answer'}</h4></div><p class="cl-feedback-text">${isCorrect ? 'Well done! Keep going.' : `Correct: <strong>${escapeHtml(String(q.correct_answer))}</strong>`}</p></div>`;
            }
            choicesEl.querySelectorAll('button').forEach(el => { el.disabled = true; el.style.opacity = '0.7'; });
            const nextBtn = questionsEl.querySelector('#ex-next');
            if (nextBtn) nextBtn.disabled = false;
        };

        if (q.type === 'mcq') {
            q.options.forEach((opt, i) => {
                const btn = document.createElement('button');
                btn.className = 'cl-option-btn';
                btn.innerHTML = `<span class="cl-option-letter">${String.fromCharCode(65 + i)}</span><span class="cl-option-text">${escapeHtml(opt)}</span>`;
                btn.addEventListener('click', () => {
                    const correct = String(opt).trim() === String(q.correct_answer).trim();
                    handleAnswer(opt, correct);
                    btn.classList.add(correct ? 'correct' : 'incorrect');
                });
                choicesEl.appendChild(btn);
            });
        } else {
            ['True', 'False'].forEach(opt => {
                const btn = document.createElement('button');
                btn.className = 'cl-option-btn cl-true-false-btn';
                btn.innerHTML = `<i class="fa-solid ${opt === 'True' ? 'fa-check' : 'fa-xmark'}"></i> ${opt}`;
                btn.addEventListener('click', () => {
                    const norm = v => String(v).trim().toLowerCase();
                    const correct = norm(opt) === norm(q.correct_answer);
                    handleAnswer(opt, correct);
                    btn.classList.add(correct ? 'correct' : 'incorrect');
                });
                choicesEl.appendChild(btn);
            });
        }

        questionsEl.querySelector('#ex-prev')?.addEventListener('click', () => showQuestion(idx - 1));
        questionsEl.querySelector('#ex-next')?.addEventListener('click', () => showQuestion(idx + 1));
        questionsEl.querySelector('#ex-finish')?.addEventListener('click', () => showSummary());
        questionsEl.querySelector('.cl-question-text')?.addEventListener('click', () => playTTS(q.question));
    }

    function showSummary() {
        const correctCount = userAnswers.filter(a => a && a.correct).length;
        const total = exerciseItems.length;
        const percent = total ? Math.round((correctCount / total) * 100) : 0;
        const mistakes = userAnswers.map((a, i) => ({ answer: a, item: exerciseItems[i] })).filter(({ answer }) => answer && !answer.correct);
        questionsEl.style.display = 'none';
        summaryEl.style.display = 'block';
        let html = `<div class="cl-summary-card"><div class="cl-summary-header"><div class="cl-score-circle"><span>${percent}%</span></div><div class="cl-summary-text"><h2>${percent >= 90 ? 'Excellent!' : percent >= 60 ? 'Good work!' : 'Needs Review'}</h2><p>You correctly answered ${correctCount} of ${total} questions</p></div></div></div>`;
        if (mistakes.length) {
            html += `<div class="cl-mistakes-section"><h3><i class="fa-solid fa-circle-xmark"></i> Review (${mistakes.length})</h3><div class="cl-mistakes-list">${mistakes.map((m, i) => `<div class="cl-mistake-item"><div class="cl-mistake-question">${i + 1}. ${escapeHtml(m.item.question)}</div><div class="cl-mistake-answer"><span class="cl-wrong"><i class="fa-solid fa-xmark"></i> Your answer: ${escapeHtml(String(m.answer.selected))}</span><span class="cl-correct"><i class="fa-solid fa-check"></i> Correct: ${escapeHtml(String(m.answer.correctAnswer))}</span></div></div>`).join('')}</div></div>`;
        }
        html += `<div class="cl-summary-actions"><button class="cl-btn cl-btn-primary" id="ex-done"><i class="fa-solid fa-xmark"></i> Go Back</button></div>`;
        summaryEl.innerHTML = html;
        summaryEl.querySelector('#ex-done').addEventListener('click', () => { modal.remove(); exercisesModal = null; });
    }

    if (!exerciseItems.length) {
        questionsEl.innerHTML = '<div class="cl-error"><h4>No supported exercises are available.</h4></div>';
        return;
    }
    showQuestion(0);
}

function showModalSummary(modal, items, settings = {}) {
    const questionsEl = modal.querySelector('#ex-questions');
    const summaryEl = document.createElement('div');
    summaryEl.id = 'ex-summary';
    summaryEl.style.display = 'block';
    questionsEl.style.display = 'none';
    questionsEl.parentNode.appendChild(summaryEl);
    summaryEl.innerHTML = `
        <div class="cl-summary-card">
            <div class="cl-summary-header">
                <h2><i class="fa-solid fa-circle-check"></i> Finished and saved to database</h2>
                <p>Number of questions: <strong>${items.length}</strong></p>
            </div>
        </div>
        <div class="cl-summary-actions">
            <button class="cl-btn cl-btn-ghost" id="back-to-editing"><i class="fa-solid fa-arrow-right"></i> Back to Editing</button>
            <button class="cl-btn cl-btn-primary" id="close-exercises"><i class="fa-solid fa-xmark"></i> Close</button>
        </div>`;
    summaryEl.querySelector('#back-to-editing').addEventListener('click', () => {
        summaryEl.remove();
        renderEditableInterface(modal, items, '', settings);
    });
    summaryEl.querySelector('#close-exercises').addEventListener('click', () => { modal.remove(); exercisesModal = null; });
}

// ================================================
// Exports
// ================================================
window.ChameLearnExercises = {
    openSetup,
    openInterfaceFromState,
    openEditableInterface,
    getModal: () => exercisesModal,
    setFileReference: (ref) => { currentFileReference = ref; },
    getFileReference: () => currentFileReference || window.ChameFlow?.state?.fileReference,
    getOptions: () => ({
        exercise_count: Math.max(1, Math.min(10, currentSettings.count || DEFAULT_QUESTION_COUNT)),
        allowed_types: ['mcq', 'true_false'],
        show_immediate_feedback: currentSettings.showImmediateFeedback
    })
};

// ================================================
// CSS - Consistent button system
// ================================================
// Exercise styles are enqueued by WordPress.


console.log('[ChameFlow AI Exercises] ✅ v1.0.5 ready');
console.log('[ChameFlow AI Exercises] Supported types:', SUPPORTED_TYPES);
})();
