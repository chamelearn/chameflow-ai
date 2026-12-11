/**
 * ChameFlow AI source for assets/js/main.js.
 * No build step is required; this source is included for inspection and modification.
 */
// main.js - ChameFlow AI Complete Interface
(function() {
'use strict';

// === Shared Variables ===
window.ChameLearnConfig = window.ChameLearnConfig || {};
const AJAX_URL = window.ChameLearnConfig.ajax_url || '/wp-admin/admin-ajax.php';
const NONCE = window.ChameLearnConfig.nonce || '';
const PLUGIN_URL = window.ChameLearnConfig.pluginUrl || '';
const IS_TEACHER = window.ChameLearnConfig.is_teacher || false;
const ACTIVE_LMS = window.ChameLearnConfig.active_lms || 'WordPress';

const EXERCISE_TYPES = ['mcq', 'true_false'];
const SEPARATE_PRODUCT_URL = 'https://chamelearn.online/';

const SECTIONS = [
    { id: 'summary', title: 'Summary', icon: 'fa-book-open', hint: 'The big picture!', welcome: "Let's summarize this lesson in golden points!" },
    { id: 'explanation', title: 'Explanation', icon: 'fa-chalkboard-teacher', hint: 'Understand every detail!', welcome: 'I will explain each idea in simple language.' },
    { id: 'concepts', title: 'Concepts', icon: 'fa-lightbulb', hint: 'The gems!', welcome: 'Concepts are the heart of the lesson!' },
    { id: 'examples', title: 'Examples', icon: 'fa-globe', hint: 'Bring the idea to life!', welcome: 'Examples turn theory into reality!' },
    { id: 'questions', title: 'Questions', icon: 'fa-question-circle', hint: 'Test your understanding!', welcome: 'Questions reveal how much you have absorbed!' },
    { id: 'mindmap', title: 'Mind Map', icon: 'fa-project-diagram', hint: 'Visual mind map editor.', welcome: 'Organize the lesson visually.' },
    { id: 'exercises', title: 'Exercises', icon: 'fa-tasks', hint: 'Prepare your mind for the challenge!', welcome: 'Are you ready to test your skills?' }
];

const state = {
    sections: {}, sectionOrder: SECTIONS.map(s => s.id), sectionVisibility: {},
    lessonId: null, subjectId: null, editModeActive: false, exercisesEditMode: false,
    exercisesData: [], lessonTitle: '', lessonStatus: 'published',
    isNewLesson: false, mainText: '', videoUrl: null, currentVideoElement: null,
    fileReference: null, originalFile: null, fileSource: 'text',
    lessonsCache: window.ChameLearnConfig?.lessonsCache || {}, enrolledSubjects: []
};
SECTIONS.forEach(s => state.sections[s.id] = []);
let isRequesting = false;

// Mind Map is displayed only as a pointer to a separate product. Other sections are native.
function canUseFeature(featureId) {
    // Free capabilities are unchanged: native lesson sections remain functional;
    // Mind Map is rendered for UI parity only and has no Pro implementation.
    return featureId !== 'mindmap';
}

function showLockedFeatureNotice(featureName) {
    const existingModal = document.querySelector('.sm-locked-feature-modal');
    if (existingModal) existingModal.remove();
    const modal = document.createElement('div');
    modal.className = 'sm-locked-feature-modal modal-overlay';
    modal.innerHTML = `
        <div class="modal-content" style="padding:30px;text-align:center;max-width:520px;">
            <button class="modal-close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
            <div style="font-size:44px;color:#f59e0b;margin-bottom:12px;"><i class="fa-solid fa-crown"></i></div>
            <h2 style="margin-top:0;">${escapeHtml(featureName)} <span class="sm-pro-badge-inline">PRO</span></h2>
            <p style="color:#475569;line-height:1.7;">This feature is available in the paid edition.</p><a href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:10px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;text-decoration:none;font-weight:700;"><i class="fa-solid fa-rocket"></i> Upgrade to Pro</a>
        </div>`;
    document.body.appendChild(modal);
    modal.querySelector('.modal-close').addEventListener('click', () => modal.remove());
    modal.addEventListener('click', e => { if (e.target === modal) modal.remove(); });
}

// ================================================
// Edit Mode
// ================================================
function setupEditModeUI(root) {
    addSmartToolbar(root);
    const textArea = document.getElementById('sm-text');
    if (textArea) { textArea.disabled = false; textArea.style.opacity = '1'; textArea.style.cursor = 'text'; }
    addSectionControls();
    addDragAndDropSupport();
    state.exercisesEditMode = true;
}
function addSmartToolbar(root) {
    const existing = document.getElementById('smart-toolbar');
    if (existing) existing.remove();
    const toolbar = document.createElement('div');
    toolbar.id = 'smart-toolbar';
    toolbar.style.cssText = `position: sticky; top: 0; left: 0; right: 0; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-bottom: 1px solid #e2e8f0; padding: 12px 20px; display: flex; align-items: center; justify-content: space-between; gap: 15px; z-index: 10000 !important; box-shadow: 0 4px 12px rgba(0,0,0,0.05);`;
    const titleInput = document.createElement('input');
    titleInput.id = 'lesson-title-input'; titleInput.type = 'text'; titleInput.placeholder = 'Lesson title...'; titleInput.value = state.lessonTitle || '';
    titleInput.style.cssText = `flex:1; padding:8px 12px; border:2px solid #cbd5e1; border-radius:12px; font-size:16px; outline:none; transition:border-color 0.2s;`;
    titleInput.addEventListener('focus', () => titleInput.style.borderColor = '#667eea');
    titleInput.addEventListener('blur', () => titleInput.style.borderColor = '#cbd5e1');
    const statusBtn = document.createElement('button');
    statusBtn.id = 'lesson-status-btn';
    statusBtn.innerHTML = state.lessonStatus === 'published' ? '<i class="fa-solid fa-check"></i> Published' : '<i class="fa-solid fa-thumbtack"></i> Draft';
    statusBtn.style.cssText = `padding:8px 16px !important; border:2px solid #e2e8f0 !important; border-radius:12px !important; background:white !important; font-weight:700 !important; cursor:pointer !important; transition:all 0.2s !important; color: #2d3748 !important; display: flex !important; align-items: center !important; gap: 6px !important;`;
    statusBtn.addEventListener('click', toggleLessonStatus);
    const deleteBtn = document.createElement('button');
    deleteBtn.id = 'delete-lesson-btn'; deleteBtn.innerHTML = '<i class="fa-solid fa-trash"></i> Delete';
    deleteBtn.style.cssText = `padding:8px 16px; background:linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color:white; border:none; border-radius:12px; font-weight:600; cursor:pointer; box-shadow:0 2px 5px rgba(239,68,68,0.3); transition:all 0.2s; display: flex; align-items: center; gap: 6px;`;
    deleteBtn.addEventListener('click', confirmDeleteLesson);
    const saveBtn = document.createElement('button');
    saveBtn.id = 'save-lesson-btn'; saveBtn.innerHTML = '<i class="fa-solid fa-save"></i> Save Lesson';
    saveBtn.style.cssText = `padding:8px 16px; background:linear-gradient(135deg, #10b981 0%, #059669 100%); color:white; border:none; border-radius:12px; font-weight:600; cursor:pointer; box-shadow:0 2px 5px rgba(16,185,129,0.3); transition:all 0.2s; display: flex; align-items: center; gap: 6px;`;
    saveBtn.addEventListener('click', saveLesson);
    toolbar.appendChild(titleInput); toolbar.appendChild(statusBtn); toolbar.appendChild(deleteBtn); toolbar.appendChild(saveBtn);
    root.insertBefore(toolbar, root.firstChild);
    if (state.lessonId) loadLessonTitleAndStatus();
}
function toggleLessonStatus() {
    const btn = document.getElementById('lesson-status-btn');
    const isDraft = btn.textContent.includes('Draft');
    btn.innerHTML = isDraft ? '<i class="fa-solid fa-check"></i> Published' : '<i class="fa-solid fa-thumbtack"></i> Draft';
    state.lessonStatus = isDraft ? 'published' : 'draft';
    if (isDraft) setTimeout(() => { injectFloatingLessonButton(); showNotification('Published! The button will appear for students automatically.', 'success'); }, 500);
}
function loadLessonTitleAndStatus() {
    if (!state.lessonId) return;
    fetch(`${AJAX_URL}?action=chamelearn_load_title_status&lesson_id=${state.lessonId}&nonce=${NONCE}`).then(r => r.json()).then(data => {
        if (data.success) {
            document.getElementById('lesson-title-input').value = data.data.title || '';
            state.lessonTitle = data.data.title;
            let status = data.data.status || 'published';
            if (state.isNewLesson) status = 'published';
            const btn = document.getElementById('lesson-status-btn');
            btn.innerHTML = status === 'published' ? '<i class="fa-solid fa-check"></i> Published' : '<i class="fa-solid fa-thumbtack"></i> Draft';
            state.lessonStatus = status;
        }
    });
}
function confirmDeleteLesson() { if (!confirm('Are you sure you want to delete this lesson? This action cannot be undone!')) return; deleteLesson(); }
function deleteLesson() {
    if (!state.lessonId || !state.subjectId) { alert('Cannot delete lesson. Lesson ID or subject ID not specified.'); return; }
    const formData = new FormData();
    formData.append('action', 'chamelearn_delete_lesson');
    formData.append('lesson_id', state.lessonId);
    formData.append('nonce', NONCE);
    fetch(AJAX_URL, { method: 'POST', body: formData }).then(r => { if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`); return r.json(); }).then(data => {
        if (data.success) {
            const floatingInterface = document.getElementById('chamelearn-floating-interface');
            if (floatingInterface) floatingInterface.remove();
            const studentInterface = document.querySelector('.chamelearn-student-interface');
            if (studentInterface) { studentInterface.remove(); document.body.style.overflow = ''; }
            const root = document.getElementById('chamelearn-root');
            if (root) root.remove();
            Object.assign(state, { lessonId: null, subjectId: null, videoUrl: null, currentVideoElement: null, lessonTitle: '', lessonStatus: 'published', isNewLesson: false, mainText: '', fileReference: null, originalFile: null, fileSource: 'text', exercisesData: [] });
            state.sections = {}; SECTIONS.forEach(s => state.sections[s.id] = []);
            state.sectionOrder = SECTIONS.map(s => s.id); state.sectionVisibility = {};
            alert('Lesson deleted successfully! You can now create a new lesson.');
            window.location.reload();
        } else throw new Error(data.message || 'An unknown error occurred');
    }).catch(err => { console.error('[ChameFlow AI Delete Error]:', err); alert('Failed to delete lesson: ' + err.message); });
}
function addSectionControls() {
    document.querySelectorAll('.section-controls').forEach(el => el.remove());
    document.querySelectorAll('.flip-card').forEach(card => {
        const sectionId = card.dataset.sectionId;
        if (!sectionId || sectionId === 'mindmap') return; // Pro teaser card: no edit or visibility controls
        const cardFront = card.querySelector('.card-front');
        if (!cardFront) return;
        const controls = document.createElement('div');
        controls.className = 'section-controls';
        controls.style.cssText = `position:absolute; top:10px; left:10px; display:flex; gap:8px; z-index:10;`;
        const isVisible = state.sectionVisibility[sectionId] !== false;
        const visBtn = document.createElement('button');
        visBtn.className = `visibility-toggle ${isVisible ? 'visible' : 'hidden'}`;
        visBtn.innerHTML = isVisible ? '<i class="fa-solid fa-eye"></i>' : '<i class="fa-solid fa-eye-slash"></i>';
        visBtn.style.cssText = `width:32px; height:32px; border-radius:50%; border:none; background: transparent !important; color: ${isVisible ? '#10b981' : '#ef4444'} !important; cursor:pointer; font-size:18px; transition:all 0.2s; display: flex; align-items: center; justify-content: center; box-shadow: none !important;`;
        visBtn.addEventListener('click', () => toggleSectionVisibility(sectionId, card));
        const editBtn = document.createElement('button');
        editBtn.className = 'edit-section-btn'; editBtn.innerHTML = '<i class="fa-solid fa-pen"></i>';
        editBtn.style.cssText = `width:32px; height:32px; border-radius:50%; border:none; background: transparent !important; color: #667eea !important; cursor:pointer; font-size:18px; transition:all 0.2s; display: flex; align-items: center; justify-content: center; box-shadow: none !important;`;
        editBtn.addEventListener('click', () => editSectionContent(sectionId, card));
        controls.appendChild(visBtn); controls.appendChild(editBtn);
        cardFront.style.position = 'relative';
        cardFront.appendChild(controls);
    });
}
function addDragAndDropSupport() {
    const grid = document.getElementById('cards-grid');
    if (!grid || grid.dataset.dragInitialized) return;
    grid.dataset.dragInitialized = 'true';
    grid.querySelectorAll('.flip-card').forEach(card => {
        card.draggable = true;
        let dragged;
        card.addEventListener('dragstart', e => { dragged = card; card.style.opacity = '0.7'; e.dataTransfer.effectAllowed = 'move'; });
        card.addEventListener('dragend', () => { card.style.opacity = '1'; });
        card.addEventListener('dragover', e => { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; });
        card.addEventListener('drop', e => {
            e.preventDefault();
            if (!dragged || dragged === card) return;
            const children = Array.from(grid.children);
            const draggedIndex = children.indexOf(dragged);
            const droppedIndex = children.indexOf(card);
            if (draggedIndex < droppedIndex) grid.insertBefore(dragged, card.nextSibling);
            else grid.insertBefore(dragged, card);
            updateSectionOrderFromDOM();
        });
    });
}
function updateSectionOrderFromDOM() {
    const grid = document.getElementById('cards-grid');
    state.sectionOrder = Array.from(grid.children).map(c => c.dataset.sectionId).filter(id => id && id.trim() !== '');
}
function toggleSectionVisibility(sectionId, card) {
    state.sectionVisibility[sectionId] = !state.sectionVisibility[sectionId];
    const isVisible = state.sectionVisibility[sectionId];
    const btn = card.querySelector('.visibility-toggle');
    if (isVisible) { btn.innerHTML = '<i class="fa-solid fa-eye"></i>'; btn.className = 'visibility-toggle visible'; btn.style.color = '#10b981 !important'; card.style.opacity = '1'; card.classList.remove('hidden-section'); }
    else { btn.innerHTML = '<i class="fa-solid fa-eye-slash"></i>'; btn.className = 'visibility-toggle hidden'; btn.style.color = '#ef4444 !important'; card.style.opacity = '0.65'; card.classList.add('hidden-section'); }
    if (!IS_TEACHER) card.style.display = isVisible ? 'block' : 'none';
}
function refreshCardsFromServer() {
    if (!state.lessonId) return;
    fetch(`${AJAX_URL}?action=chamelearn_load_interactions&lesson_id=${state.lessonId}&nonce=${NONCE}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.data?.interactions) return;
            SECTIONS.forEach(s => state.sections[s.id] = []);
            res.data.interactions.forEach(inter => {
                const secId = inter.logical_key;
                if (!secId) return;
                state.sections[secId] = [{ id: inter.id, text: inter.content, type: inter.type }];
                if (secId === 'exercises') try { state.exercisesData = JSON.parse(inter.content); } catch (e) {}
            });
            const grid = document.getElementById('cards-grid');
            if (grid) buildCards(grid);
        })
        .catch(err => console.warn('[ChameFlow AI] Could not refresh sections:', err));
}

// Opens the saved questions themselves, read from the server on demand rather than from local state.
function openStoredExercisesEditor() {
    if (!state.lessonId) { showNotification('Open a saved lesson before editing its questions.', 'error'); return; }
    fetch(`${AJAX_URL}?action=chamelearn_load_interactions&lesson_id=${state.lessonId}&nonce=${NONCE}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success) throw new Error(res.data?.message || 'Could not load the saved questions.');
            const rows = (res.data?.interactions || []).filter(i => i.logical_key === 'exercises');
            const row = rows.length ? rows[rows.length - 1] : null;
            if (!row) { showNotification('There are no saved questions yet. Use Create Exercises first.', 'info'); return; }
            let items = [];
            let settings = {};
            try {
                const parsed = JSON.parse(row.content);
                if (Array.isArray(parsed)) items = parsed;
                else { items = parsed.exercises || []; settings = parsed.settings || {}; }
            } catch (e) { items = []; }
            if (!items.length) { showNotification('There are no saved questions to edit yet.', 'info'); return; }
            // Stored questions use the generation field names; the editor expects correct_answer.
            items = items.map(it => {
                const rawType = String(it.type || it.exercise_type || 'mcq').toLowerCase().replace(/[\s-]/g, '_');
                const type = rawType === 'truefalse' || rawType === 'tf' ? 'true_false' : rawType;
                const answer = it.correct_answer ?? it.answer ?? it.correct ?? '';
                const options = Array.isArray(it.options) ? it.options : (Array.isArray(it.choices) ? it.choices : []);
                return Object.assign({}, it, { type, question: it.question || it.text || '', correct_answer: answer, options });
            });
            if (window.ChameLearnExercises?.openEditableInterface) {
                window.ChameLearnExercises.openEditableInterface(items, state.mainText || '', settings);
            } else {
                showNotification('The exercise editor is unavailable on this page.', 'error');
            }
        })
        .catch(err => showNotification('Could not load the saved questions: ' + err.message, 'error'));
}

function editSectionContent(sectionId, card) {
    if (sectionId === 'exercises') { openStoredExercisesEditor(); return; }
    const snippet = document.getElementById(`snippet-${sectionId}`);
    if (!snippet) return;
    let content = '';
    const interaction = snippet.querySelector('.sm-interaction-content');
    if (interaction) { const fullContent = interaction.dataset.fullContent; content = fullContent ? decodeURIComponent(fullContent) : interaction.textContent; }
    else content = snippet.textContent;
    if (!content || content.trim() === '' || content === SECTIONS.find(s => s.id === sectionId)?.hint) { alert('No content to edit. Click "Start Now" first.'); return; }
    const modal = document.createElement('div');
    modal.className = 'modal-overlay edit-section-modal';
    modal.innerHTML = `<div class="modal-content edit-modal" style="max-width:800px; width:90%;">
        <div class="modal-header" style="padding:20px; border-bottom:2px solid #e2e8f0;">
            <h3 style="margin:0; color:#2d3748; font-size:22px;"><i class="fa-solid fa-pen"></i> Edit: ${SECTIONS.find(s => s.id === sectionId)?.title}</h3>
            <button class="modal-close"><i class="fa-solid fa-times"></i></button>
        </div>
        <div class="modal-body" style="padding:20px;">
            <textarea id="section-edit-content" rows="12" style="width:100%; padding:16px; border:2px solid #cbd5e1; border-radius:14px; font-family:'Segoe UI', Tahoma, sans-serif; direction:inherit; resize:vertical; font-size:16px; line-height:1.6;">${escapeHtml(content)}</textarea>
            <div class="modal-footer" style="margin-top:25px; display:flex; gap:15px; justify-content:flex-end;">
                <button id="cancel-edit-btn" style="padding:12px 24px; background:#e2e8f0; border:none; border-radius:12px; font-weight:600; font-size:16px; color:#4a5568; cursor:pointer;">Cancel</button>
                <button id="save-edit-btn" style="padding:12px 24px; background:linear-gradient(135deg, #667eea 0%, #764ba2 100%); color:white; border:none; border-radius:12px; font-weight:600; font-size:16px; cursor:pointer;">Save Changes</button>
            </div>
        </div></div>`;
    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';
    setTimeout(() => document.getElementById('section-edit-content').focus(), 100);
    modal.querySelector('.modal-close').addEventListener('click', () => modal.remove());
    modal.querySelector('#cancel-edit-btn').addEventListener('click', () => modal.remove());
    modal.querySelector('#save-edit-btn').addEventListener('click', () => {
        const newContent = document.getElementById('section-edit-content').value.trim();
        if (!newContent) { alert('Content must not be empty'); return; }
        if (interaction) { interaction.innerHTML = formatEducationalText(newContent); interaction.dataset.fullContent = encodeURIComponent(newContent); }
        else snippet.innerHTML = `<div class="sm-interaction-content" data-full-content="${encodeURIComponent(newContent)}">${formatEducationalText(newContent)}</div>`;
        if (!state.sections[sectionId][0]) state.sections[sectionId].unshift({ text: newContent, edited: true });
        else { state.sections[sectionId][0].text = newContent; state.sections[sectionId][0].edited = true; }
        if (state.subjectId) saveInteractionToServer(sectionId, newContent, state.lessonId, state.subjectId, state.videoUrl);
        modal.remove(); document.body.style.overflow = '';
        showNotification('Saved successfully!', 'success');
    });
}
function activateEditMode(auto = false) {
    state.editModeActive = true;
    const root = document.getElementById('chamelearn-root');
    if (!root) return;
    root.querySelectorAll('.section-controls, #smart-toolbar').forEach(el => el.remove());
    buildCards(document.getElementById('cards-grid'));
    setupEditModeUI(root);
    if (auto) showNotification('Edit mode activated automatically.', 'success');
    setTimeout(() => enableEditingInInteractiveWindows(), 300);
}
function deactivateEditMode() {
    state.editModeActive = false;
    const root = document.getElementById('chamelearn-root');
    if (!root) return;
    root.querySelectorAll('.section-controls, #smart-toolbar').forEach(el => el.remove());
    const textArea = document.getElementById('sm-text');
    if (textArea) { textArea.disabled = true; textArea.style.opacity = '0.85'; textArea.style.cursor = 'not-allowed'; }
    buildCards(document.getElementById('cards-grid'));
    showNotification('Exited edit mode', 'info');
}
function saveLesson() {
    if (!state.lessonId || !state.subjectId) { alert('Please specify subject and lesson first'); return; }
    const studentInterface = document.querySelector('.chamelearn-student-interface');
    if (studentInterface) { studentInterface.remove(); document.body.style.overflow = ''; }
    const data = {
        lesson_id: state.lessonId, subject_id: state.subjectId, sections: {},
        section_order: [...state.sectionOrder], section_visibility: { ...state.sectionVisibility },
        main_text: state.mainText || '', title: state.lessonTitle || '', status: state.lessonStatus || 'published',
        video_url: state.videoUrl || '', file_reference: state.fileReference || '', file_source: state.fileSource || 'text', original_file: state.originalFile || null
    };
    SECTIONS.forEach(section => {
        const sectionContent = state.sections[section.id]?.[0]?.text;
        if (sectionContent && sectionContent.trim() !== '') data.sections[section.id] = sectionContent;
    });
    if (state.exercisesData?.length) data.sections['exercises'] = JSON.stringify(state.exercisesData);
    const formData = new FormData();
    formData.append('action', 'chamelearn_save_state');
    formData.append('nonce', NONCE);
    formData.append('lessonData', JSON.stringify(data));
    const btn = document.getElementById('save-lesson-btn');
    if (btn) { btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...'; btn.disabled = true; }
    fetch(AJAX_URL, { method: 'POST', body: formData }).then(r => r.json()).then(res => {
        if (btn) { btn.disabled = false; btn.innerHTML = res.success ? '<i class="fa-solid fa-check"></i> Saved' : '<i class="fa-solid fa-exclamation-circle"></i> Error'; setTimeout(() => { btn.innerHTML = '<i class="fa-solid fa-save"></i> Save Lesson'; }, 2000); }
        if (res.success) {
            state.isNewLesson = false;
            showNotification('Saved successfully!', 'success');
            if (state.lessonStatus === 'published' && state.videoUrl) {
                let videoId = '';
                const youtubeMatch = state.videoUrl.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
                const vimeoMatch = state.videoUrl.match(/vimeo\.com\/(\d+)/);
                if (youtubeMatch) videoId = 'yt_' + youtubeMatch[1];
                else if (vimeoMatch) videoId = 'vm_' + vimeoMatch[1];
                else { const urlParts = state.videoUrl.split('/'); videoId = 'local_' + urlParts[urlParts.length - 1].split('?')[0]; }
                if (videoId && window.ChameLearnConfig?.lessonsCache) {
                    window.ChameLearnConfig.lessonsCache[videoId] = { lesson_id: state.lessonId, subject_id: state.subjectId, title: state.lessonTitle || 'Interactive Lesson', status: 'published', video_url: state.videoUrl };
                }
                setTimeout(() => { injectFloatingLessonButton(); }, 300);
            }
            const floatingInterface = document.getElementById('chamelearn-floating-interface');
            if (floatingInterface) { floatingInterface.remove(); showNotification('Published! The button is now visible to students.', 'success'); }
        } else alert('Save failed: ' + (res.message || 'An error occurred'));
    }).catch(err => {
        console.error(err);
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-exclamation-circle"></i> Error'; setTimeout(() => { btn.innerHTML = '<i class="fa-solid fa-save"></i> Save Lesson'; }, 2000); }
        alert('An error occurred while saving.');
    });
}

function formatFileSize(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
    if (n < 1024 * 1024 * 1024) return `${(n / (1024 * 1024)).toFixed(1)} MB`;
    return `${(n / (1024 * 1024 * 1024)).toFixed(1)} GB`;
}

async function uploadFileToServerAsLesson(file, statusEl) {
    if (!file) return;
    if (state.fileReference && state.originalFile && state.originalFile.name === file.name && Number(state.originalFile.size) === Number(file.size)) {
        if (statusEl) statusEl.textContent = '✓ This file is already attached to this lesson — reusing it.';
        return;
    }

    if (statusEl) {
        statusEl.innerHTML = '<div class="cl-upload-progress-card"><div class="cl-upload-progress-head"><span><i class="fa-solid fa-cloud-arrow-up"></i> Uploading file</span><strong id="cl-upload-percent">0%</strong></div><div class="cl-upload-progress-track"><div id="cl-upload-progress-fill" class="cl-upload-progress-fill" style="width:0%"></div></div><div id="cl-upload-progress-label" class="cl-upload-progress-label">Preparing upload...</div></div>';
    }

    const formData = new FormData();
    formData.append('action', 'chamelearn_upload_file');
    formData.append('file', file);
    formData.append('nonce', NONCE);
    if (state.lessonId) formData.append('lesson_id', state.lessonId);
    if (state.subjectId) formData.append('subject_id', state.subjectId);

    const data = await new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', AJAX_URL, true);
        xhr.responseType = 'json';
        xhr.upload.onprogress = (e) => {
            if (!e.lengthComputable) return;
            const pct = Math.max(0, Math.min(100, Math.round((e.loaded / e.total) * 100)));
            const fill = document.getElementById('cl-upload-progress-fill');
            const percent = document.getElementById('cl-upload-percent');
            const label = document.getElementById('cl-upload-progress-label');
            if (fill) fill.style.width = `${pct}%`;
            if (percent) percent.textContent = `${pct}%`;
            if (label) label.textContent = pct < 100 ? `Uploading ${formatFileSize(e.loaded)} of ${formatFileSize(e.total)}` : 'Upload complete — saving the file to this lesson...';
        };
        xhr.onload = () => {
            let payload = xhr.response;
            if (!payload) {
                try { payload = JSON.parse(xhr.responseText); } catch (e) { payload = null; }
            }
            if (xhr.status >= 200 && xhr.status < 300 && payload) resolve(payload);
            else reject(new Error(payload?.data?.error || payload?.data?.message || `Upload failed (HTTP ${xhr.status})`));
        };
        xhr.onerror = () => reject(new Error('Network error while uploading file.'));
        xhr.send(formData);
    });

    if (!data.success || !data.data?.file_reference) {
        throw new Error(data.data?.error || data.data?.message || data.message || 'Failed to upload file');
    }

    state.fileReference = data.data.file_reference;
    state.originalFile = {
        name: data.data.filename || file.name,
        size: Number(data.data.size || file.size),
        type: file.type || '',
        mime: data.data.mime_type || file.type || '',
        file_ext: data.data.file_ext || '',
        sha256: data.data.sha256 || ''
    };
    state.fileSource = 'file';
    state.mainText = '';

    const ta = document.getElementById('sm-text');
    if (ta) {
        ta.value = '';
        ta.placeholder = `📎 "${file.name}" attached to this lesson and reused for all AI sections.`;
        ta.disabled = true;
        ta.style.opacity = '.7';
        ta.style.cursor = 'default';
        ta.style.background = '#f0fdf4';
    }
    renderPersistedFileInfo();
    if (statusEl) {
        statusEl.innerHTML = '<div class="cl-upload-complete"><i class="fa-solid fa-circle-check"></i><div><strong>100% — File attached successfully</strong><span>The file is saved with this lesson and reused for the requested AI sections.</span></div></div>';
    }
    showNotification(`🧠 "${file.name}" attached successfully.`, 'success');
}

function renderPersistedFileInfo() {
    const dropArea = document.getElementById('file-drop-area');
    if (!dropArea || !state.fileReference) return;
    document.getElementById('sm-file-info')?.remove();
    const f = state.originalFile || {};
    const info = document.createElement('div');
    info.id = 'sm-file-info';
    info.className = 'sm-persisted-file';
    info.innerHTML = `<div class="sm-file-icon"><i class="fa-solid fa-file-circle-check"></i></div><div class="sm-file-meta"><strong>${escapeHtml(f.name || 'Lesson source file')}</strong><span>${f.size ? formatFileSize(f.size) + ' • ' : ''}Saved with this lesson • The same source is reused</span></div><span class="sm-file-state"><i class="fa-solid fa-link"></i> Attached</span><button id="sm-remove-file" title="Remove attached file"><i class="fa-solid fa-xmark"></i></button>`;
    dropArea.appendChild(info);
    info.querySelector('#sm-remove-file')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!confirm('Remove the source file from this lesson?')) return;
        const oldRef = state.fileReference;
        state.fileReference = null;
        state.originalFile = null;
        state.fileSource = 'text';
        info.remove();
        const ta = document.getElementById('sm-text');
        if (ta) {
            ta.placeholder = 'Put lesson text here...';
            ta.disabled = false;
            ta.style.opacity = '1';
            ta.style.cursor = 'text';
            ta.style.background = '';
        }
        if (oldRef && state.lessonId) {
            const fd = new FormData();
            fd.append('action', 'chamelearn_detach_lesson_file');
            fd.append('nonce', NONCE);
            fd.append('lesson_id', state.lessonId);
            fetch(AJAX_URL, { method: 'POST', body: fd }).catch(() => {});
        }
        showNotification('Source file detached.', 'info');
    });
}

async function handleFiles(files) {
    const statusEl = document.getElementById('upload-status');
    if (!files || !files.length) return;
    if (statusEl) statusEl.textContent = 'Processing file...';

    for (const file of Array.from(files)) {
        try {
            // Plain text can remain local until the teacher explicitly generates a section.
            if (file.type === 'text/plain' || file.name.toLowerCase().endsWith('.txt')) {
                const text = await new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = () => resolve(String(reader.result || ''));
                    reader.onerror = () => reject(new Error('Unable to read the text file.'));
                    reader.readAsText(file, 'UTF-8');
                });
                const ta = document.getElementById('sm-text');
                if (ta) {
                    ta.value = text;
                    ta.disabled = false;
                    ta.style.opacity = '1';
                    ta.style.cursor = 'text';
                    ta.style.background = '';
                }
                state.mainText = text.trim();
                state.fileSource = 'text';
                state.fileReference = null;
                state.originalFile = null;
                if (statusEl) statusEl.innerHTML = '<div class="cl-upload-complete"><i class="fa-solid fa-circle-check"></i><div><strong>Text loaded successfully</strong><span>You can edit the text before generating lesson sections.</span></div></div>';
            } else {
                await uploadFileToServerAsLesson(file, statusEl);
            }
        } catch (error) {
            console.error('[ChameFlow AI] File upload error:', error);
            if (statusEl) statusEl.innerHTML = `<div class="cl-upload-error"><i class="fa-solid fa-circle-exclamation"></i> ${escapeHtml(error.message || 'Failed to process file.')}</div>`;
            showNotification(`❌ ${error.message || 'Failed to process file.'}`, 'error');
        }
    }
}

function loadLessonData() {
    if (!state.lessonId || !state.subjectId) return;
    showStatus('Loading lesson...', '#3b82f6');
    fetch(`${AJAX_URL}?action=chamelearn_load_interactions&lesson_id=${state.lessonId}&nonce=${NONCE}`).then(r => r.json()).then(data => {
        if (!data.success) throw new Error(data.message || 'Failed to load');
        SECTIONS.forEach(s => state.sections[s.id] = []);
        state.exercisesData = [];
        data.data.interactions.forEach(inter => {
            const secId = inter.logical_key;
            if (!secId) return;
            // One row per logical key. Rows arrive oldest first, so the last one seen wins,
            // which is the same row the save path now updates.
            state.sections[secId] = [{ id: inter.id, text: inter.content, type: inter.type }];
            if (secId === 'exercises') try { state.exercisesData = JSON.parse(inter.content); } catch (e) {}
        });
        if (data.data.section_order?.length) state.sectionOrder = data.data.section_order;
        if (data.data.section_visibility) state.sectionVisibility = data.data.section_visibility;
        if (data.data.main_text) { state.mainText = data.data.main_text; const ta = document.getElementById('sm-text'); if (ta) ta.value = data.data.main_text; }
        if (data.data.file_reference) {
            state.fileReference = data.data.file_reference;
            state.fileSource = data.data.file_source || 'file';
            state.originalFile = data.data.original_file || null;
            const ta = document.getElementById('sm-text');
            if (ta && state.fileSource === 'file') {
                const fileName = state.originalFile?.name || 'Uploaded file';
                ta.placeholder = `📎 "${fileName}" saved on server — click any section to generate content`;
                ta.disabled = true; ta.style.opacity = '0.7'; ta.style.cursor = 'default'; ta.style.background = '#f0fdf4';
            }
        }
        state.lessonTitle = data.data.lesson_title || '';
        state.lessonStatus = (state.isNewLesson) ? 'published' : (data.data.lesson_status || 'published');
        buildCards(document.getElementById('cards-grid'));
        showStatus('Loaded successfully!', '#10b981');
        setTimeout(() => showStatus('Ready to work', '#94a3b8'), 2000);
        if (IS_TEACHER) setTimeout(() => activateEditMode(false), 500);
        setTimeout(() => enableEditingInInteractiveWindows(), 800);
        if (state.lessonStatus === 'published') setTimeout(() => { injectFloatingLessonButton(); }, 500);
    }).catch(err => { console.error(err); showError('Failed to load lesson: ' + err.message); });
}

// ================================================
// Events
// ================================================
function setupEventListeners() {
    document.getElementById('clear-all')?.addEventListener('click', () => {
        if (confirm('Are you sure you want to clear the text and current file?')) {
            document.getElementById('sm-text').value = '';
            state.mainText = ''; state.fileReference = null; state.originalFile = null; state.fileSource = 'text';
            const fileInfo = document.getElementById('sm-file-info');
            if (fileInfo) fileInfo.remove();
            const ta = document.getElementById('sm-text');
            if (ta) { ta.placeholder = 'Put lesson text here...'; ta.disabled = false; ta.style.opacity = '1'; ta.style.cursor = 'text'; ta.style.background = ''; }
            showStatus('Everything cleared successfully');
        }
    });
    document.getElementById('cards-grid')?.addEventListener('click', e => {
        const card = e.target.closest('.flip-card');
        if (!card) return;
        const sectionId = card.dataset.sectionId;
        const section = SECTIONS.find(s => s.id === sectionId);
        if (!section) return;
        if (e.target.classList.contains('request-product') || e.target.closest('.request-product')) {
            showProductNotice(section.title);
            return;
        }
        if (e.target.classList.contains('request-section') || e.target.closest('.request-section')) {
            const text = document.getElementById('sm-text')?.value.trim();
            if (!text && !state.fileReference) return alert('Please enter lesson text or upload a file first!');
            requestSection(sectionId, text);
        }
        if (e.target.classList.contains('edit-exercises') || e.target.closest('.edit-exercises')) { openStoredExercisesEditor(); return; }
        if (e.target.classList.contains('view-section') || e.target.closest('.view-section')) openFullscreenCard(sectionId, section.title);
        if (e.target.classList.contains('start-exercises') || e.target.closest('.start-exercises')) {
            const text = state.mainText || document.getElementById('sm-text')?.value.trim() || '';
            const openExercisesSetup = () => {
                if (typeof ChameLearnExercises !== 'undefined') {
                    const opts = { fileReference: state.fileReference, fileSource: state.fileSource, allowedTypes: EXERCISE_TYPES };
                    if (typeof ChameLearnExercises.setFileReference === 'function') ChameLearnExercises.setFileReference(state.fileReference);
                    ChameLearnExercises.openSetup(text, opts);
                }
            };
            if (typeof ChameLearnExercises !== 'undefined') openExercisesSetup();
            else loadModule('exercises').then(openExercisesSetup);
        }
        if (e.target.classList.contains('start-mindmap') || e.target.closest('.start-mindmap')) {
            e.preventDefault();
            e.stopPropagation();
            showLockedFeatureNotice('Mind Map');
        }
    });
    if (IS_TEACHER && !state.editModeActive && !document.getElementById('edit-mode-btn')) {
        const header = document.querySelector('#chamelearn-root header h1');
        if (header) {
            const btn = document.createElement('button');
            btn.id = 'edit-mode-btn'; btn.innerHTML = '<i class="fa-solid fa-pen"></i> Edit Mode';
            btn.style.cssText = `position:absolute; left:15px; top:15px; background:linear-gradient(135deg, #667eea 0%, #764ba2 100%); color:white; border:none; padding:6px 12px; border-radius:20px; cursor:pointer; font-weight:bold; box-shadow:0 2px 5px rgba(102,126,234,0.3); z-index:100;`;
            btn.onmouseenter = () => btn.style.transform = 'scale(1.05)';
            btn.onmouseleave = () => btn.style.transform = 'scale(1)';
            header.parentElement.style.position = 'relative';
            header.parentElement.appendChild(btn);
            btn.addEventListener('click', () => activateEditMode());
        }
    }
}

// ================================================
// Video lesson creation (Free implementation)
// ================================================
function normalizeVideoUrl(url) {
    if (!url || typeof url !== 'string') return null;
    const value = url.trim();
    if (!value) return null;
    try {
        const parsed = new URL(value, window.location.href);
        if (!/^https?:$/i.test(parsed.protocol)) return null;
        return parsed.href;
    } catch (e) {
        return null;
    }
}

function getVideoUrlFromElement(element) {
    if (!element || !element.tagName) return null;
    const tag = element.tagName.toUpperCase();
    let candidates = [];

    if (tag === 'VIDEO') {
        candidates = [
            element.currentSrc,
            element.src,
            element.getAttribute('src'),
            element.getAttribute('data-src'),
            element.getAttribute('data-video-src')
        ];
        const source = element.querySelector('source[src], source[data-src], source[data-video-src]');
        if (source) candidates.push(source.src, source.getAttribute('src'), source.getAttribute('data-src'), source.getAttribute('data-video-src'));
    } else if (tag === 'IFRAME') {
        candidates = [
            element.src,
            element.getAttribute('src'),
            element.getAttribute('data-src'),
            element.getAttribute('data-video-src')
        ];
    } else {
        candidates = [
            element.getAttribute('data-video-src'),
            element.getAttribute('data-src'),
            element.getAttribute('src')
        ];
    }

    for (const candidate of candidates) {
        const normalized = normalizeVideoUrl(candidate);
        if (normalized && isSupportedVideoUrl(normalized)) return normalized;
    }
    return null;
}

function isSupportedVideoUrl(url) {
    if (!url) return false;
    try {
        const parsed = new URL(url, window.location.href);
        const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
        if (host === 'youtube.com' || host === 'youtu.be' || host === 'youtube-nocookie.com' || host.endsWith('.youtube-nocookie.com')) return true;
        if (host === 'vimeo.com' || host.endsWith('.vimeo.com')) return true;
        return /\.(mp4|m4v|webm|ogg|ogv|mov)(?:$|[?#])/i.test(parsed.pathname + parsed.search);
    } catch (e) {
        return false;
    }
}

function getVideoKey(url) {
    if (!url) return '';
    try {
        const parsed = new URL(url, window.location.href);
        const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
        if (host === 'youtu.be') return 'yt_' + parsed.pathname.replace(/^\//, '').split('/')[0];
        if (host === 'youtube.com' || host === 'youtube-nocookie.com') {
            const id = parsed.searchParams.get('v') || parsed.pathname.match(/(?:embed|shorts)\/([^/?]+)/)?.[1];
            return id ? 'yt_' + id : '';
        }
        if (host === 'vimeo.com' || host.endsWith('.vimeo.com')) {
            const match = parsed.pathname.match(/\/(\d+)(?:$|\/)/);
            return match ? 'vm_' + match[1] : '';
        }
        return 'local_' + parsed.href;
    } catch (e) {
        return '';
    }
}

function findVideoElementByUrl(url) {
    const normalized = normalizeVideoUrl(url);
    if (!normalized) return null;
    const elements = [
        ...document.querySelectorAll('video'),
        ...document.querySelectorAll('iframe[src], iframe[data-src], iframe[data-video-src]'),
        ...document.querySelectorAll('[data-video-src], [data-src]')
    ];
    return elements.find(el => getVideoUrlFromElement(el) === normalized) || null;
}

function initVideoLessonCreator() {
    if (!IS_TEACHER || window.__chameFlowVideoCreatorInitialized) return;
    window.__chameFlowVideoCreatorInitialized = true;

    function detectCurrentSubject() {
        const configId = parseInt(window.ChameLearnConfig?.current_subject_id || 0, 10);
        if (configId > 0) return configId;
        const urlParams = new URLSearchParams(window.location.search);
        const subjectFromURL = parseInt(urlParams.get('subject_id') || urlParams.get('course_id') || urlParams.get('subject') || '0', 10);
        if (subjectFromURL > 0) return subjectFromURL;
        const subjectData = document.querySelector('[data-subject-id]');
        const subjectDataId = parseInt(subjectData?.dataset.subjectId || '0', 10);
        if (subjectDataId > 0) return subjectDataId;
        const metaSubject = document.querySelector('meta[name="subject-id"]');
        const metaId = parseInt(metaSubject?.content || '0', 10);
        if (metaId > 0) return metaId;
        const tutorCourseId = document.querySelector('.tutor-course-id, [data-course-id]');
        const tutorId = parseInt(tutorCourseId?.value || tutorCourseId?.dataset.courseId || '0', 10);
        return tutorId > 0 ? tutorId : null;
    }

    function showSubjectSelectionModal(videoUrl, player, onSelected) {
        fetch(`${AJAX_URL}?action=chamelearn_get_teacher_subjects&nonce=${encodeURIComponent(NONCE)}`, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (!data.success || !Array.isArray(data.data) || !data.data.length) {
                    showNotification('No subjects are available. Create or connect a subject first.', 'error');
                    return;
                }
                const modal = document.createElement('div');
                modal.className = 'sm-subject-selection-modal';
                modal.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.7);display:flex;align-items:center;justify-content:center;z-index:100000;';
                let selectedSubjectId = 0;
                modal.innerHTML = `<div style="background:#fff;padding:30px;border-radius:20px;width:90%;max-width:600px;max-height:80vh;overflow-y:auto;direction:inherit;box-shadow:0 25px 50px rgba(0,0,0,.3)">
                    <h2 style="margin:0 0 10px;text-align:center">Select Subject</h2>
                    <p style="text-align:center;color:#64748b">Select the subject for this video.</p>
                    <div id="sm-subjects-list">${data.data.map(subject => `<button type="button" class="sm-subject-option" data-subject-id="${parseInt(subject.id,10)}" style="width:100%;padding:15px;margin:6px 0;border:2px solid #e2e8f0;border-radius:12px;background:#fff;text-align:left;cursor:pointer">${escapeHtml(subject.name || '')}</button>`).join('')}</div>
                    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:15px"><button type="button" id="sm-cancel-subject" style="padding:10px 20px">Cancel</button><button type="button" id="sm-confirm-subject" disabled style="padding:10px 20px">Confirm</button></div>
                </div>`;
                document.body.appendChild(modal);
                const confirmBtn = modal.querySelector('#sm-confirm-subject');
                modal.querySelectorAll('.sm-subject-option').forEach(option => option.addEventListener('click', () => {
                    modal.querySelectorAll('.sm-subject-option').forEach(item => item.style.borderColor = '#e2e8f0');
                    option.style.borderColor = '#667eea';
                    selectedSubjectId = parseInt(option.dataset.subjectId, 10);
                    confirmBtn.disabled = !selectedSubjectId;
                }));
                modal.querySelector('#sm-cancel-subject').addEventListener('click', () => modal.remove());
                confirmBtn.addEventListener('click', () => { if (selectedSubjectId) { modal.remove(); onSelected(selectedSubjectId); } });
                modal.addEventListener('click', e => { if (e.target === modal) modal.remove(); });
            })
            .catch(() => showNotification('Unable to load subjects. Please try again.', 'error'));
    }

    function createLessonWithSubject(subjectId, videoUrl, player) {
        const validUrl = normalizeVideoUrl(videoUrl);
        if (!validUrl || !subjectId) return showNotification('A valid video and subject are required.', 'error');
        const formData = new FormData();
        formData.append('action', 'chamelearn_create_from_video');
        formData.append('video_url', validUrl);
        formData.append('subject_id', subjectId);
        formData.append('page_title', document.title || 'Interactive Lesson');
        formData.append('nonce', NONCE);
        const container = player.closest('.sm-video-container');
        const btn = container?.querySelector('.sm-create-lesson-btn');
        if (btn) { btn.disabled = true; btn.dataset.originalText = btn.innerHTML; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating...'; }
        fetch(AJAX_URL, { method: 'POST', body: formData, credentials: 'same-origin' })
            .then(response => response.json())
            .then(result => {
                if (!result.success || !result.data?.lesson_id) throw new Error(result.data?.message || 'Failed to create lesson.');
                state.lessonStatus = 'draft'; state.isNewLesson = !!result.data.created_new;
                showFloatingLessonInterface(parseInt(result.data.lesson_id, 10), parseInt(subjectId, 10), validUrl, player);
                showNotification(result.data.created_new === false ? 'This video is already linked to a lesson.' : 'Lesson created successfully.', 'success');
            })
            .catch(error => {
                showNotification(error.message || 'An error occurred while creating the lesson.', 'error');
                if (btn) { btn.disabled = false; btn.innerHTML = btn.dataset.originalText || '<i class="fa-solid fa-video"></i> Create Lesson'; }
            });
    }

    function attachButtonToVideo(player) {
        if (!player || player.dataset.chameflowVideoProcessed === '1') return;
        const videoUrl = getVideoUrlFromElement(player);
        if (!videoUrl) return;
        player.dataset.chameflowVideoProcessed = '1';

        const key = getVideoKey(videoUrl);
        const cached = key ? (state.lessonsCache?.[key] || window.ChameLearnConfig?.lessonsCache?.[key]) : null;
        if (cached?.status === 'published') return;

        let container = player.closest('.sm-video-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'sm-video-container';
            container.style.cssText = 'position:relative;display:block;max-width:100%;width:100%;';
            player.parentNode?.insertBefore(container, player);
            container.appendChild(player);
        }
        if (container.querySelector('.sm-create-lesson-btn')) return;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sm-create-lesson-btn';
        btn.innerHTML = '<i class="fa-solid fa-video"></i> Create Lesson';
        btn.style.cssText = 'position:absolute;top:12px;left:12px;background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;border:0;border-radius:12px;padding:8px 16px;font-size:14px;font-weight:700;cursor:pointer;box-shadow:0 4px 15px rgba(239,68,68,.45);z-index:1000;display:flex;align-items:center;gap:6px;';
        btn.addEventListener('click', e => {
            e.preventDefault(); e.stopPropagation();
            const freshUrl = getVideoUrlFromElement(player) || videoUrl;
            const subjectId = detectCurrentSubject();
            if (subjectId) createLessonWithSubject(subjectId, freshUrl, player);
            else showSubjectSelectionModal(freshUrl, player, selectedId => createLessonWithSubject(selectedId, freshUrl, player));
        });
        container.appendChild(btn);
    }

    function findAndAttach() {
        const selectors = [
            'video', 'video[src]', 'video source[src]',
            'iframe[src*="youtube"]', 'iframe[src*="youtu.be"]', 'iframe[src*="youtube-nocookie"]',
            'iframe[src*="vimeo"]', 'iframe[data-src*="youtube"]', 'iframe[data-video-src*="youtube"]',
            'iframe[id*="tutor-video"]', '.plyr iframe', '.video-js video', '.mejs-container video',
            '[data-video-src]', '[data-src*="youtube"]', '[data-src*="vimeo"]'
        ];
        const elements = [...new Set(selectors.flatMap(selector => Array.from(document.querySelectorAll(selector))))];
        elements.forEach(element => {
            const target = element.tagName.toUpperCase() === 'SOURCE' ? element.parentElement : element;
            if (target) attachButtonToVideo(target);
        });
    }

    findAndAttach();
    const observer = new MutationObserver(findAndAttach);
    observer.observe(document.body, { childList: true, subtree: true });
}

function showFloatingLessonInterface(lessonId, subjectId, videoUrl, videoElement) {
    let floatingInterface = document.getElementById('chamelearn-floating-interface');
    if (!floatingInterface) {
        floatingInterface = document.createElement('div');
        floatingInterface.id = 'chamelearn-floating-interface';
        floatingInterface.className = 'chamelearn-container floating-interface';
        floatingInterface.dataset.lessonId = lessonId; floatingInterface.dataset.subjectId = subjectId; floatingInterface.dataset.videoUrl = videoUrl;
        floatingInterface.style.cssText = `position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); max-width: 1200px; width: 95%; max-height: 90vh; background: white; border-radius: 20px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); z-index: 10000; overflow: auto; padding: 20px; animation: fadeIn 0.3s ease;`;
        const closeBtn = document.createElement('button');
        closeBtn.innerHTML = '<i class="fa-solid fa-times"></i>';
        closeBtn.style.cssText = `position: absolute; top: 10px; right: 10px; background: none; border: none; font-size: 24px; cursor: pointer; color: #64748b; z-index: 10;`;
        closeBtn.onclick = () => { floatingInterface.remove(); document.body.style.overflow = ''; };
        floatingInterface.appendChild(closeBtn);
        document.body.appendChild(floatingInterface);
    }
    state.lessonId = lessonId; state.subjectId = subjectId; state.videoUrl = videoUrl; state.currentVideoElement = videoElement; state.editModeActive = true;
    document.body.style.overflow = 'hidden';
    buildInterface(floatingInterface);
    setupEventListeners();
    loadLessonData();
    setTimeout(() => { activateEditMode(true); showStatus('Lesson created successfully.', '#667eea'); }, 500);
}

// ================================================
// Request Section
// ================================================
function requestSection(sectionId, text) {
    return new Promise((resolve, reject) => {
        if (isRequesting) { reject(new Error('Another request is being processed')); return; }
        isRequesting = true;
        const section = SECTIONS.find(s => s.id === sectionId);
        const hasText = text && text.trim().length > 0;
        const hasFileRef = state.fileReference && state.fileSource === 'file';
        if (!hasText && !hasFileRef) { isRequesting = false; reject(new Error('No content')); return alert('Please enter lesson text or upload a file first!'); }
        showStatus(hasFileRef ? '🧠 Processing from uploaded file...' : '🧠 Processing...', '#f59e0b');
        const snippet = document.getElementById(`snippet-${sectionId}`);
        if (snippet) snippet.innerHTML = '<div class="loading-spinner" style="border:3px solid #f3f3f3; border-top:3px solid #667eea; border-radius:50%; width:24px; height:24px; animation:spin 1s linear infinite; display:inline-block; margin-right:10px;"></div> Loading...';
        const fd = new FormData();
        fd.append('action', 'chamelearn_process');
        fd.append('section', sectionId);
        fd.append('nonce', NONCE);
        if (state.lessonId) fd.append('lesson_id', state.lessonId);
        if (state.subjectId) fd.append('subject_id', state.subjectId);
        if (hasText) { fd.append('text', text); fd.append('source_type', 'text'); }
        else if (hasFileRef) { fd.append('file_reference', state.fileReference); fd.append('source_type', 'file'); }
        if (sectionId === 'exercises') {
            if (typeof ChameLearnExercises !== 'undefined' && ChameLearnExercises.getOptions) {
                const options = ChameLearnExercises.getOptions();
                if (options.exercise_count) fd.append('exercise_count', options.exercise_count);
                if (options.allowed_types) fd.append('allowed_types', JSON.stringify(options.allowed_types));
                if (options.show_immediate_feedback !== undefined) fd.append('show_immediate_feedback', options.show_immediate_feedback);
            }
        }
        fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            if (!data.success) throw new Error(data.data?.error || 'Processing failed');
            let result = data.data.result;
            if (sectionId === 'exercises' && typeof result === 'object' && result.exercises) {
                result = JSON.stringify(result.exercises);
                if (data.data.exercises_json) { try { state.exercisesData = typeof data.data.exercises_json === 'string' ? JSON.parse(data.data.exercises_json) : data.data.exercises_json; } catch (e) {} }
            }
            state.sections[sectionId].unshift({ text: typeof result === 'string' ? result : JSON.stringify(result), ts: new Date().toLocaleString('en-US'), id: null });
            if (snippet) {
                const displayText = typeof result === 'string' ? result : JSON.stringify(result);
                snippet.innerHTML = `<div class="sm-interaction-content" data-full-content="${encodeURIComponent(displayText)}">${displayText.length > 100 ? escapeHtml(displayText.substring(0, 100)) + '...' : escapeHtml(displayText)}</div>`;
            }
            showStatus('✅ Success!', '#10b981');
            if (state.subjectId) saveInteractionToServer(sectionId, typeof result === 'string' ? result : JSON.stringify(result), state.lessonId, state.subjectId, state.videoUrl);
            if (IS_TEACHER && !state.editModeActive) setTimeout(() => { activateEditMode(true); addSectionControls(); }, 300);
            setTimeout(() => showStatus('Ready to work!', '#94a3b8'), 3000);
            resolve(result);
        }).catch(err => {
            console.error(err);
            showError(err.message || 'Unexpected error');
            if (snippet) snippet.textContent = section?.hint || 'Failed to load. Try again.';
            reject(err);
        }).finally(() => { isRequesting = false; });
    });
}
function openFullscreenCard(sectionId, title) {
    const data = state.sections[sectionId]?.[0];
    if (!data?.text) {
        if (state.lessonId && state.subjectId) {
            showStatus('Loading content...', '#3b82f6');
            fetch(`${AJAX_URL}?action=chamelearn_load_interactions&lesson_id=${state.lessonId}&nonce=${NONCE}`).then(r => r.json()).then(res => {
                if (res.success) {
                    const inter = res.data.interactions.find(i => i.logical_key === sectionId);
                    if (inter) { state.sections[sectionId].unshift({ text: inter.content, id: inter.id }); showFullscreenModal(sectionId, title, inter.content); }
                    else alert('No content for this section yet. Click "Start Now" to create it.');
                }
            }).catch(err => alert('No data. Try again.'));
        } else alert('No data. Try again.');
        return;
    }
    showFullscreenModal(sectionId, title, data.text);
}
function showFullscreenModal(sectionId, title, content) {
    const modal = document.createElement('div');
    modal.className = 'modal-overlay fullscreen-modal';
    modal.innerHTML = `<div class="modal-content fullscreen-content">
        <div class="modal-header"><h3><i class="fa-solid fa-book"></i> ${title}</h3><button class="modal-close"><i class="fa-solid fa-times"></i></button></div>
        <div class="modal-body">
            <div class="section-content">${formatEducationalText(content)}</div>
            <div class="encouragement" style="background:linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); border-radius:16px; padding:16px; margin-top:20px; border-left:3px solid #3b82f6; font-size:18px; font-weight:600; color:#1e40af; text-align:center;"><i class="fa-solid fa-lightbulb"></i> ${getRandomEncouragement()}</div>
        </div></div>`;
    document.body.appendChild(modal);
    modal.querySelector('.modal-close').addEventListener('click', () => modal.remove());
}
function loadModule(name) {
    return new Promise((resolve, reject) => {
        if (name === 'exercises' && window.ChameLearnExercises) { resolve(); return; }
        const script = document.createElement('script');
        script.src = `${PLUGIN_URL}assets/js/${name}.js?v=${Date.now()}`;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error(`Failed to load ${name}.js`));
        document.head.appendChild(script);
    });
}
function enableEditingInInteractiveWindows() { console.log('[ChameFlow AI] Edit tools activated in interactive windows'); }


// ================================================
// Shared UI helpers and interface builders
// ================================================
function escapeHtml(text) {
    return String(text == null ? '' : text)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}
function showStatus(message, color) {
    const el = document.getElementById('status');
    if (!el) return;
    el.textContent = message || '';
    el.style.color = color || '#64748b';
}
function showNotification(message, type) {
    let host = document.getElementById('chameflow-notifications');
    if (!host) {
        host = document.createElement('div');
        host.id = 'chameflow-notifications';
        host.style.cssText = 'position:fixed;top:20px;right:20px;z-index:100010;display:flex;flex-direction:column;gap:10px;max-width:420px;';
        document.body.appendChild(host);
    }
    const item = document.createElement('div');
    item.textContent = message || '';
    item.style.cssText = 'padding:12px 16px;border-radius:12px;background:#fff;box-shadow:0 10px 30px rgba(0,0,0,.15);border:1px solid #e2e8f0;font-weight:600;color:#334155;';
    if (type === 'error') item.style.borderColor = '#fecaca';
    if (type === 'success') item.style.borderColor = '#bbf7d0';
    host.appendChild(item);
    setTimeout(() => item.remove(), 3500);
}
function showError(message) {
    showStatus(message, '#dc2626');
    showNotification(message, 'error');
}
function showProductNotice(featureName) { showLockedFeatureNotice(featureName); }
function saveInteractionToServer(sectionId, content, lessonId, subjectId, videoUrl) {
    const fd = new FormData();
    fd.append('action', 'chamelearn_save_interaction');
    fd.append('nonce', NONCE);
    fd.append('lesson_id', lessonId || '');
    fd.append('subject_id', subjectId || '');
    fd.append('logical_key', sectionId || '');
    fd.append('type', sectionId || 'text');
    fd.append('content', content || '');
    if (videoUrl) fd.append('video_url', videoUrl);
    return fetch(AJAX_URL, {method:'POST', body:fd, credentials:'same-origin'})
        .then(r => r.json()).then(res => {
            if (!res.success) throw new Error(res.data?.message || res.message || 'Unable to save interaction.');
            const id = res.data?.interaction_id;
            if (id && state.sections[sectionId]?.[0]) state.sections[sectionId][0].id = id;
            // Show what the server stored, not what we just sent it.
            refreshCardsFromServer();
            return res;
        });
}
function buildInterface(root) {
    if (!root) return;
    root.querySelectorAll(':scope > .chameflow-editor-shell').forEach(el => el.remove());
    const shell = document.createElement('div');
    shell.className = 'chameflow-editor-shell';
    shell.innerHTML = `
        <header style="position:relative"><h1><i class="fa-solid fa-book-open"></i> ChameFlow AI — Your Smart Study Companion</h1>
        <p id="sm-sub">Upload your files or enter text, and turn it into an interactive lesson.</p></header>
        <div class="composer"></div>
        <div id="cards-area"><div class="grid" id="cards-grid"></div></div>`;
    root.appendChild(shell);
    buildComposer(shell.querySelector('.composer'));
    buildCards(shell.querySelector('#cards-grid'));
    if (IS_TEACHER && state.editModeActive) setupEditModeUI(root);
}
function buildComposer(composer) {
    if (!composer) return;
    composer.innerHTML = `
        <textarea id="sm-text" placeholder="Put lesson text here (manual input only)..." style="width:100%;height:180px;"></textarea>
        <div id="file-drop-area" class="file-drop-area">
            <div class="file-icon"><i class="fa-solid fa-folder-open"></i></div>
            <p><strong>Drop your lesson file here</strong></p>
            <small>PDF, DOCX, images, audio, or video</small><p class="or-text">or</p>
            <div id="beautiful-plus" class="file-upload-btn"><i class="fa-solid fa-plus"></i></div>
            <input type="file" id="sm-file" accept=".txt,.csv,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,image/*,audio/*,video/*" multiple style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;" />
            <div id="upload-status" class="upload-status"></div></div>
        <div class="row"><button id="clear-all" class="btn ghost"><i class="fa-solid fa-trash"></i> Clear All</button><div id="status" class="status-bar"></div></div>`;
    const ta = composer.querySelector('#sm-text');
    ta.value = state.mainText || '';
    if (state.lessonId && !state.editModeActive) { ta.disabled = true; ta.style.opacity='.85'; }
    ta.addEventListener('input', () => { state.mainText = ta.value.trim(); if (state.mainText) { state.fileSource='text'; state.fileReference=null; state.originalFile=null; }});
    renderPersistedFileInfo();
    const input = composer.querySelector('#sm-file'), drop = composer.querySelector('#file-drop-area');
    input?.addEventListener('change', e => { if (e.target.files?.length) handleFiles(e.target.files); e.target.value=''; });
    drop?.addEventListener('dragover', e => { e.preventDefault(); drop.style.borderColor='#667eea'; });
    drop?.addEventListener('dragleave', () => { drop.style.borderColor=''; });
    drop?.addEventListener('drop', e => { e.preventDefault(); drop.style.borderColor=''; if (e.dataTransfer.files?.length) handleFiles(e.dataTransfer.files); });
}



function getRandomEncouragement() {
    const msgs = ["Well done! Your intelligence shines like a star", "Excellent! You are on the right track", "Great! Your mind is like an arrow", "Wow! Your answer is excellent", "You are creative! Keep up this excellence"];
    return msgs[Math.floor(Math.random() * msgs.length)];
}
function loadStudentLessonInterface(lessonId, subjectId) {
    if (window.ChameLearnConfig) { window.ChameLearnConfig.preview_as_student = !!IS_TEACHER; }
    if (window.ChameLearnStudent && typeof window.ChameLearnStudent.loadLesson === 'function') {
        return window.ChameLearnStudent.loadLesson(lessonId, subjectId);
    }
    const root = document.getElementById('chamelearn-root') || document.body;
    const fallback = document.createElement('div');
    fallback.className = 'chamelearn-container';
    fallback.dataset.lessonId = lessonId;
    fallback.dataset.subjectId = subjectId;
    fallback.dataset.mode = 'student';
    root.appendChild(fallback);
    if (window.ChameLearnStudent && typeof window.ChameLearnStudent.refresh === 'function') {
        window.ChameLearnStudent.refresh();
    }
}
function formatEducationalText(text) {
    if (!text) return '';
    const raw = String(text).trim();
    if (raw.charAt(0) === '{' || raw.charAt(0) === '[') {
        try {
            const data = JSON.parse(raw);
            const items = Array.isArray(data) ? data : (data && Array.isArray(data.exercises) ? data.exercises : null);
            if (items && items.length) {
                return items.map(function (item, idx) {
                    const type = String(item.type || item.exercise_type || '').replace(/_/g, ' ');
                    let html = '<div class="exercise-item"><p class="exercise-question"><i class="fa-solid fa-question-circle"></i> ' + escapeHtml((idx + 1) + '. ' + String(item.question || '')) + '</p>';
                    if (Array.isArray(item.options) && item.options.length) {
                        html += '<div class="exercise-options">' + item.options.map(function (opt) {
                            return '<div class="exercise-option"><i class="fa-regular fa-circle"></i> ' + escapeHtml(String(opt)) + '</div>';
                        }).join('') + '</div>';
                    }
                    if (type) { html += '<p class="exercise-meta">' + escapeHtml(type) + '</p>'; }
                    return html + '</div>';
                }).join('');
            }
        } catch (e) {}
    }
    return raw.split(/\r?\n/).map(function (line) {
        const t = line.trim();
        if (!t) return '';
        if (t.charAt(0) === '\u2022' || t.charAt(0) === '-' || t.charAt(0) === '*') {
            return '<p class="bullet-point"><i class="fa-solid fa-circle" style="font-size:6px;margin:0 8px 0 0;vertical-align:middle;"></i>' + escapeHtml(t.replace(/^[\u2022\-*]\s*/, '')) + '</p>';
        }
        return '<p>' + escapeHtml(t) + '</p>';
    }).join('');
}
function buildSnippetHtml(id, content, hint) {
    if (!content) return escapeHtml(hint);
    if (String(id).indexOf('exercises') !== -1) {
        try {
            const data = JSON.parse(content);
            const items = Array.isArray(data) ? data : (data && Array.isArray(data.exercises) ? data.exercises : []);
            if (items.length) {
                const counts = {};
                items.forEach(function (item) {
                    const raw = String(item.type || item.exercise_type || 'question');
                    const key = raw === 'true_false' ? 'true or false' : raw === 'mcq' ? 'multiple choice' : raw.replace(/_/g, ' ');
                    counts[key] = (counts[key] || 0) + 1;
                });
                const parts = Object.keys(counts).map(function (k) { return counts[k] + ' ' + k; });
                const label = items.length + (items.length === 1 ? ' question' : ' questions');
                return escapeHtml(label) + (parts.length ? '<br>' + escapeHtml(parts.join(', ')) : '');
            }
        } catch (e) {}
        return escapeHtml(hint);
    }
    const lines = String(content).split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
    const out = [];
    let used = 0;
    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const room = 150 - used;
        if (out.length && line.length > room) break;
        const text = line.length > room ? line.slice(0, room - 1) + '\u2026' : line;
        out.push(escapeHtml(text));
        used += Math.min(line.length, room);
        if (used >= 150) break;
    }
    const hidden = lines.length - out.length;
    if (hidden > 0) out.push(escapeHtml('+' + hidden + ' more'));
    return out.length ? out.join('<br>') : escapeHtml(hint);
}
function buildCards(grid) {
    if (!grid) return;
    grid.innerHTML='';
    const order = state.sectionOrder?.length ? state.sectionOrder : SECTIONS.map(s=>s.id);
    order.forEach(id => {
        const sec = SECTIONS.find(s=>s.id===id); if (!sec) return;
        if (state.sectionVisibility[id] === false && !IS_TEACHER) return;
        const card=document.createElement('div'); card.className='flip-card'; card.id=`card-wrap-${id}`; card.dataset.sectionId=id;
        const content=state.sections[id]?.[0]?.text || '';
        const paid = ['mindmap'].includes(id);
        const badge = paid && IS_TEACHER ? '<span class="sm-pro-badge">PRO</span>' : '';
        let actions;
        if (id==='exercises') {
            const hasSaved = !!(content && String(content).trim());
            actions = '<button class="btn primary start-exercises"><i class="fa-solid fa-wand-magic-sparkles"></i> Create Exercises</button>'
                + (hasSaved && IS_TEACHER ? '<button class="btn edit-exercises"><i class="fa-solid fa-pen"></i> Edit the saved questions</button>' : '');
        } else if (paid) {
            actions = '<button class="btn primary start-mindmap"><i class="fa-solid fa-project-diagram"></i> Start Now</button>';
        } else {
            actions = '<button class="btn primary request-section"><i class="fa-solid fa-rocket"></i> Start Now</button><button class="btn view-section"><i class="fa-solid fa-eye"></i> View Results</button>';
        }
        card.innerHTML=`<div class="card-inner"><div class="card-front">${badge}<div class="card-title"><i class="fa-solid ${sec.icon}"></i> ${escapeHtml(sec.title)}</div><div class="card-snippet" id="snippet-${id}">${buildSnippetHtml(id, content, sec.hint)}</div><div class="card-actions">${actions}</div></div></div>`;
        grid.appendChild(card);
    });
    if (IS_TEACHER && state.editModeActive) addSectionControls();
}
function initUI(container=null, videoElement=null) {
    let root=container || document.getElementById('chamelearn-root');
    if (!root) { root=document.createElement('div'); root.id='chamelearn-root'; root.className='chamelearn-container'; document.body.insertBefore(root,document.body.firstChild); }
    if (root.dataset.lessonId) state.lessonId=parseInt(root.dataset.lessonId,10)||state.lessonId;
    if (root.dataset.subjectId) state.subjectId=parseInt(root.dataset.subjectId,10)||state.subjectId;
    if (videoElement) { state.currentVideoElement=videoElement; state.videoUrl=getVideoUrlFromElement(videoElement); }
    buildInterface(root);
    setupEventListeners();
    if (state.lessonId && state.subjectId) loadLessonData();
    else showStatus('Ready to work!','#64748b');
}
function injectFloatingLessonButton() {
    const videoElements = [
        ...document.querySelectorAll('video:not(#chamelearn-root video)'),
        ...document.querySelectorAll('iframe[src*="youtube"]:not(#chamelearn-root iframe)'),
        ...document.querySelectorAll('iframe[src*="youtu.be"]:not(#chamelearn-root iframe)'),
        ...document.querySelectorAll('iframe[src*="vimeo"]:not(#chamelearn-root iframe)'),
        ...document.querySelectorAll('iframe[id*="tutor-video"]:not(#chamelearn-root iframe)')
    ];
    if (videoElements.length === 0) return;
    videoElements.forEach(videoEl => {
        const existingContainer = videoEl.closest('.video-wrapper')?.querySelector('.chamelearn-lesson-button-container');
        if (existingContainer) return;
        if (videoEl.closest('#chamelearn-root') || videoEl.closest('.chamelearn-student-interface')) return;
        const videoUrl = videoEl.tagName === 'VIDEO' ? (videoEl.currentSrc || videoEl.src || videoEl.dataset.src) : (videoEl.src || videoEl.getAttribute('data-src'));
        if (!videoUrl) return;
        let videoId = '';
        const youtubeMatch = videoUrl.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
        const vimeoMatch = videoUrl.match(/vimeo\.com\/(?:video\/)?(\d+)/);
        if (youtubeMatch) videoId = 'yt_' + youtubeMatch[1];
        else if (vimeoMatch) videoId = 'vm_' + vimeoMatch[1];
        else { const urlParts = videoUrl.split('/'); videoId = 'local_' + urlParts[urlParts.length - 1].split('?')[0].split('#')[0]; }
        if (!videoId) return;
        const lesson = state.lessonsCache?.[videoId] || window.ChameLearnConfig?.lessonsCache?.[videoId];
        if (!lesson || lesson.status !== 'published') return;
        createFloatingLessonButton(videoEl, lesson.lesson_id, lesson.subject_id, lesson.title);
    });
}
function createFloatingLessonButton(videoElement, lessonId, subjectId, title) {
    if (document.querySelector('.chamelearn-lesson-button-container[data-lesson-id="' + lessonId + '"]')) return;
    if (videoElement.closest('.video-wrapper')?.querySelector('.chamelearn-lesson-button-container')) return;
    let videoWrapper = videoElement.closest('.video-wrapper');
    if (!videoWrapper) {
        videoWrapper = document.createElement('div');
        videoWrapper.className = 'video-wrapper';
        videoWrapper.style.cssText = 'position: relative !important; display: block !important; width: 100% !important; max-width: 100% !important; margin: 0 auto !important;';
        if (videoElement.parentNode) { videoElement.parentNode.insertBefore(videoWrapper, videoElement); videoWrapper.appendChild(videoElement); }
    }
    const btnContainer = document.createElement('div');
    btnContainer.className = 'chamelearn-lesson-button-container';
    btnContainer.setAttribute('data-lesson-id', lessonId);
    btnContainer.innerHTML = `
        <button class="sm-start-lesson-btn" data-lesson-id="${lessonId}" data-subject-id="${subjectId}">
            <i class="fa-solid fa-play" style="font-size: 20px;"></i> ${IS_TEACHER ? 'Preview as Student' : 'Start Interactive Lesson'}
        </button>
        <p class="cl-lesson-title">${escapeHtml(title || 'Complete Interactive Lesson')}</p>
        <p class="cl-lesson-note"><i class="fa-solid fa-book"></i> With summary, explanation, and interactive exercises</p>`;
    const startBtn = btnContainer.querySelector('.sm-start-lesson-btn');
    if (startBtn) startBtn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); loadStudentLessonInterface(lessonId, subjectId); });
    if (videoWrapper) videoWrapper.appendChild(btnContainer);
    addFloatingButtonCSS();
}
function addFloatingButtonCSS() {
    if (document.getElementById('floating-lesson-btn-css')) return;
    const style = document.createElement('style');
    style.id = 'floating-lesson-btn-css';
    style.textContent = `
        .video-wrapper { position: relative !important; display: block !important; width: 100% !important; max-width: 100% !important; margin: 0 auto !important; }
        .chamelearn-lesson-button-container { text-align: center !important; margin: 8px auto 10px !important; padding: 0 !important; background: transparent !important; border: 0 !important; box-shadow: none !important; width: 100% !important; box-sizing: border-box !important; display: block !important; }
        .sm-start-lesson-btn { padding: 10px 22px !important; background: linear-gradient(135deg,#667eea,#764ba2) !important; color:#fff !important; border:0 !important; border-radius:999px !important; font-size:15px !important; font-weight:700 !important; cursor:pointer !important; box-shadow:0 4px 14px rgba(102,126,234,.22) !important; transition:transform .2s ease,box-shadow .2s ease !important; display:inline-flex !important; align-items:center !important; justify-content:center !important; gap:8px !important; text-decoration:none !important; }
        .sm-start-lesson-btn:hover { transform:translateY(-1px) !important; box-shadow:0 6px 18px rgba(102,126,234,.3) !important; }
        .chamelearn-lesson-button-container p { display:none !important; }
    `;
    document.head.appendChild(style);
}
// ================================================
// Student Subjects — same data flow as Pro
// ================================================
async function loadStudentEnrolledSubjects() {
    if (IS_TEACHER) return;
    try {
        const response = await fetch(`${AJAX_URL}?action=chamelearn_bridge_get_user_enrolled&nonce=${encodeURIComponent(NONCE)}`, {
            credentials: 'same-origin'
        });
        const data = await response.json();
        if (!data.success) return;
        state.enrolledSubjects = Array.isArray(data.data?.accessible_subjects) ? data.data.accessible_subjects : [];
        if (typeof updateStudentDashboardUI === 'function') updateStudentDashboardUI();
        window.dispatchEvent(new CustomEvent('chamelearn:student-subjects-loaded', {detail: state.enrolledSubjects}));
    } catch (error) {
        console.error('[ChameFlow AI] Error fetching student subjects:', error);
    }
}

function updateStudentDashboardUI() {
    const section = document.querySelector('[data-section="my-subjects"]');
    if (!section || !state.enrolledSubjects.length) return;
    const grid = section.querySelector('.sm-student-subjects') || section.querySelector('.sm-subjects-grid');
    if (!grid) return;
    const existing = new Set(Array.from(grid.querySelectorAll('[data-subject-id]')).map(el => String(el.dataset.subjectId)));
    state.enrolledSubjects.forEach(subject => {
        if (!subject || existing.has(String(subject.id))) return;
        const card = document.createElement('div');
        card.className = 'sm-subject-card sm-student-subject-card';
        card.dataset.subjectId = subject.id;
        card.innerHTML = `<div class="sm-subject-header"><h3>${escapeHtml(subject.name || '')}</h3></div>${subject.thumbnail ? `<div class="sm-subject-thumbnail"><img src="${escapeHtml(subject.thumbnail)}" alt=""></div>` : ''}<div class="sm-subject-details"><div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-video"></i> Lessons</span><span class="sm-detail-value">${Number(subject.lessons_count || 0)}</span></div></div><button type="button" class="chamelearn-btn chamelearn-btn-primary chamelearn-btn-full sm-view-subject-lessons" data-subject-id="${Number(subject.id)}" data-subject-name="${escapeHtml(subject.name || '')}"><i class="fa-solid fa-play"></i> View Lessons</button>`;
        grid.appendChild(card);
    });
}

// ================================================
// Entry Point
// ================================================
document.addEventListener('DOMContentLoaded', () => {
    console.log('[ChameFlow AI] Initializing ChameFlow AI...');
    
    const urlParams = new URLSearchParams(window.location.search);
    const lessonId = urlParams.get('chamelearn_lesson_id');
    const subjectId = urlParams.get('subject');
    let videoUrl = urlParams.get('video_url');
    const root = document.getElementById('chamelearn-root');
    const mode = root ? root.dataset.mode : 'teacher';
    if (mode === 'student') {
        setTimeout(() => { injectFloatingLessonButton(); }, 800);
        const observer = new MutationObserver(() => { injectFloatingLessonButton(); });
        observer.observe(document.body, { childList: true, subtree: true });
        return;
    }
    if (lessonId && subjectId && mode === 'teacher') {
        if (!root) {
            const newRoot = document.createElement('div');
            newRoot.id = 'chamelearn-root'; newRoot.className = 'chamelearn-container';
            newRoot.dataset.lessonId = lessonId; newRoot.dataset.subjectId = subjectId;
            if (videoUrl) newRoot.dataset.videoUrl = videoUrl;
            document.body.insertBefore(newRoot, document.body.firstChild);
        }
        state.lessonId = parseInt(lessonId); state.subjectId = parseInt(subjectId);
        if (videoUrl) state.videoUrl = videoUrl;
        initUI(root);
        return;
    }
    if (document.getElementById('chamelearn-root') && mode === 'teacher') initUI();
    setTimeout(() => { injectFloatingLessonButton(); }, 800);
    const observer = new MutationObserver(() => { injectFloatingLessonButton(); });
    observer.observe(document.body, { childList: true, subtree: true });
    if (IS_TEACHER) initVideoLessonCreator();
    else setTimeout(() => { loadStudentEnrolledSubjects(); }, 1000);
});

// === Exports ===
window.ChameFlow = {
    init: initUI, state,
    config: { AJAX_URL, NONCE, SECTIONS, PLUGIN_URL, IS_TEACHER, ACTIVE_LMS },
    activateEditMode: () => activateEditMode(),
    deactivateEditMode: () => deactivateEditMode(),
    getFileReference: () => state.fileReference,
    getFileSource: () => state.fileSource,
    showProductNotice: showProductNotice
};
// Backward-compatible runtime alias for Free modules that still read ChameLearn.
window.ChameLearn = window.ChameFlow;

// Interface styles are enqueued by WordPress.

})();