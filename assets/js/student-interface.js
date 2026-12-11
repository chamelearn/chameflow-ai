// student-interface.js - ChameFlow AI Student Interface
(function() {
'use strict';

const config = window.ChameLearnConfig || {};
const ajax_url = config.ajax_url || '/wp-admin/admin-ajax.php';
const nonce = config.nonce || '';
const pluginUrl = config.pluginUrl || '';
const lessonsCache = config.lessonsCache || {};
const is_teacher = !!config.is_teacher;

const STUDENT_INTERFACE_CLASS = 'chamelearn-student-interface';


const SECTIONS = [
    { id: 'summary', title: 'Summary', icon: 'fa-book-open', hint: 'The big picture!', welcome: "Let's summarize this lesson in golden points!" },
    { id: 'explanation', title: 'Explanation', icon: 'fa-chalkboard-teacher', hint: 'Understand every detail!', welcome: 'I will explain each idea in simple language.' },
    { id: 'concepts', title: 'Concepts', icon: 'fa-lightbulb', hint: 'The gems!', welcome: 'Concepts are the heart of the lesson!' },
    { id: 'examples', title: 'Examples', icon: 'fa-globe', hint: 'Bring the idea to life!', welcome: 'Examples turn theory into reality!' },
    { id: 'questions', title: 'Questions', icon: 'fa-question-circle', hint: 'Test your understanding!', welcome: 'Questions reveal how much you have absorbed!' },
    { id: 'exercises', title: 'Exercises', icon: 'fa-tasks', hint: 'Prepare your mind for the challenge!', welcome: 'Are you ready to test your skills?' }
];

let lessonData = null;
let currentLessonId = null;
let currentSubjectId = null;
let detectedVideos = new Map();
let studentProgress = {};
let completedSections = new Set();

async function loadStudentProgress(subjectId, lessonId) {
    try {
        const response = await fetch(`${ajax_url}?action=chamelearn_get_student_progress&subject_id=${subjectId}&lesson_id=${lessonId}&nonce=${nonce}`);
        const data = await response.json();
        if (data.success) {
            studentProgress = data.data;
            if (data.data.completed_sections_list && Array.isArray(data.data.completed_sections_list)) {
                data.data.completed_sections_list.forEach(section => completedSections.add(section));
            }
            return data.data;
        }
    } catch (error) {
        console.error('[ChameFlow AI Student] Error loading progress:', error);
    }
    return null;
}

function findAllVideoElements() {
    const selectors = [
        'video',
        'video[data-src]',
        'video[data-video-src]',
        'iframe[src*="youtube"]',
        'iframe[src*="youtu.be"]',
        'iframe[src*="youtube-nocookie"]',
        'iframe[data-src*="youtube"]',
        'iframe[data-video-src*="youtube"]',
        'iframe[src*="vimeo"]',
        'iframe[src*="player.vimeo"]',
        'iframe[data-src*="vimeo"]',
        'iframe[data-video-src*="vimeo"]',
        '[data-video-src]'
    ];
    const videoElements = [];
    selectors.forEach(selector => {
        const elements = document.querySelectorAll(selector);
        elements.forEach(el => {
            if (!videoElements.includes(el)) videoElements.push(el);
        });
    });
    return videoElements;
}

function extractVideoId(videoElement) {
    if (!videoElement) return null;
    let videoUrl = '';
    if (videoElement.tagName === 'VIDEO') {
        videoUrl = videoElement.currentSrc || videoElement.src || videoElement.dataset.src || '';
    } else if (videoElement.tagName === 'IFRAME') {
        videoUrl = videoElement.src || videoElement.getAttribute('data-src') || '';
    } else if (videoElement.dataset?.videoId) {
        return videoElement.dataset.videoId;
    }
    if (!videoUrl) return null;
    
    const youtubePatterns = [
        /(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/,
        /v=([a-zA-Z0-9_-]{11})/
    ];
    for (let pattern of youtubePatterns) {
        const match = videoUrl.match(pattern);
        if (match) return 'yt_' + match[1];
    }
    
    const vimeoMatch = videoUrl.match(/vimeo\.com\/(?:video\/)?(\d+)/);
    if (vimeoMatch) return 'vm_' + vimeoMatch[1];
    
    if (videoUrl && !videoUrl.includes('youtube') && !videoUrl.includes('vimeo')) {
        const urlParts = videoUrl.split('/');
        const filename = urlParts[urlParts.length - 1].split('?')[0].split('#')[0];
        return 'local_' + filename;
    }
    return null;
}

async function findLessonForVideo(videoId) {
    if (!videoId) return null;
    if (lessonsCache && lessonsCache[videoId]) {
        const lesson = lessonsCache[videoId];
        if (lesson.status === 'published') return lesson;
    }
    try {
        const response = await fetch(`${ajax_url}?action=chamelearn_find_by_video&video_id=${encodeURIComponent(videoId)}&nonce=${nonce}`);
        const data = await response.json();
        if (data.success && data.data.lesson_id) {
            if (data.data.status !== 'published') return null;
            
            window.ChameLearnConfig = window.ChameLearnConfig || {};
            if (!window.ChameLearnConfig.lessonsCache) window.ChameLearnConfig.lessonsCache = {};
            window.ChameLearnConfig.lessonsCache[videoId] = {
                lesson_id: data.data.lesson_id,
                subject_id: data.data.subject_id,
                title: data.data.title,
                status: data.data.status,
                video_url: data.data.video_url || ''
            };
            return window.ChameLearnConfig.lessonsCache[videoId];
        }
    } catch (error) {
        console.error('[ChameFlow AI Student] Error:', error);
    }
    return null;
}

async function autoDetectAndInjectButton() {
    const videoElements = findAllVideoElements();
    if (videoElements.length === 0) return;
    
    for (const videoEl of videoElements) {
        if (videoEl.closest('.video-wrapper')?.querySelector('.chamelearn-lesson-button-container')) continue;
        if (videoEl.closest('#chamelearn-root') || videoEl.closest('.chamelearn-student-interface')) continue;
        
        const videoId = extractVideoId(videoEl);
        if (!videoId || detectedVideos.has(videoId)) continue;
        
        const lesson = await findLessonForVideo(videoId);
        if (lesson && lesson.status === 'published') {
            injectStartLessonButton(videoEl, lesson.lesson_id, lesson.subject_id, lesson.title);
            detectedVideos.set(videoId, true);
        }
    }
}

function injectStartLessonButton(videoElement, lessonId, subjectId, title) {
    if (document.querySelector('.chamelearn-lesson-button-container[data-lesson-id="' + lessonId + '"]')) return;
    if (videoElement.closest('.video-wrapper')?.querySelector('.chamelearn-lesson-button-container')) return;
    
    let videoWrapper = videoElement.closest('.video-wrapper');
    if (!videoWrapper) {
        videoWrapper = document.createElement('div');
        videoWrapper.className = 'video-wrapper';
        videoWrapper.style.cssText = 'position: relative; display: inline-block; width: 100%; max-width: 100%;';
        if (videoElement.parentNode) {
            videoElement.parentNode.insertBefore(videoWrapper, videoElement);
            videoWrapper.appendChild(videoElement);
        }
    }
    
    const btnContainer = document.createElement('div');
    btnContainer.className = 'chamelearn-lesson-button-container';
    btnContainer.setAttribute('data-lesson-id', lessonId);
    btnContainer.style.cssText = `
        text-align: center;
        margin: 30px auto 20px;
        padding: 30px 25px;
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        border-radius: 24px;
        border: 2px solid #bfdbfe;
        box-shadow: 0 10px 35px rgba(102, 126, 234, 0.15);
        max-width: 650px;
        width: 95%;
        animation: fadeInUp 0.6s ease;
    `;
    
    btnContainer.innerHTML = `
        <button class="sm-start-lesson-btn" 
                data-lesson-id="${lessonId}" 
                data-subject-id="${subjectId}"
                style="
                    padding: 16px 40px;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    color: white;
                    border: none;
                    border-radius: 50px;
                    font-size: 20px;
                    font-weight: 800;
                    cursor: pointer;
                    box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);
                    transition: all 0.3s;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 12px;
                    width: 100%;
                    max-width: 400px;
                ">
            <i class="fa-solid fa-play" style="font-size: 22px;"></i>
            ${is_teacher ? 'Preview as Student' : 'Start Lesson'}
        </button>
        <p class="cl-lesson-title">
            ${escapeHtml(title || 'Complete Interactive Lesson')}
        </p>
        <p class="cl-lesson-note">
            <i class="fa-solid fa-book"></i> With summary, explanation, and interactive exercises
        </p>
    `;
    
    const startBtn = btnContainer.querySelector('.sm-start-lesson-btn');
    if (startBtn) {
        startBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            loadStudentLessonInterface(lessonId, subjectId);
        });
    }
    
    videoWrapper.appendChild(btnContainer);
}

// The lesson view is removed while a section or exercise is open, so Back to the lesson layer brings it back.
function restoreLessonIfTop() {
    try {
        const st = window.ClNav._stack();
        if (st.length && String(st[st.length - 1]).indexOf('lesson') === 0 && !document.querySelector('.' + STUDENT_INTERFACE_CLASS)) {
            loadStudentLessonInterface(currentLessonId, currentSubjectId);
        }
    } catch (e) {}
}

function loadStudentLessonInterface(lessonId, subjectId) {
    const navGen = window.ClNavLessonGen || 0;
    currentLessonId = lessonId;
    currentSubjectId = subjectId;
    // Exercise scoring reads the ids from ChameLearnConfig; without this the
    // student save path silently had lessonId/subjectId = 0.
    window.ChameLearnConfig = window.ChameLearnConfig || {};
    window.ChameLearnConfig.lessonId = parseInt(lessonId, 10) || 0;
    window.ChameLearnConfig.subjectId = parseInt(subjectId, 10) || 0;
    completedSections.clear();
    
    const existing = document.querySelector(`.${STUDENT_INTERFACE_CLASS}`);
    if (existing) existing.remove();
    
    const container = document.createElement('div');
    container.className = STUDENT_INTERFACE_CLASS;
    container.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        z-index: 999999;
        overflow-y: auto;
        padding: 15px;
        box-sizing: border-box;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        direction: inherit;
    `;
    
    container.innerHTML = `
        <button id="sm-close-student-interface" class="sm-close-btn" style="
            position: fixed;
            top: 15px;
            left: 15px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: none;
            font-size: 24px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
            z-index: 1000000;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        "><i class="fa-solid fa-times"></i></button>
        <div style="max-width: 800px; margin: 100px auto; text-align: center;">
            <h1 style="color: #4a1fa0; font-size: 28px; margin-bottom: 30px; font-weight: 700;">
                <i class="fa-solid fa-spinner fa-spin"></i> Loading lesson...
            </h1>
            <div style="
                border: 5px solid #f1f5f9;
                border-top: 5px solid #667eea;
                border-radius: 50%;
                width: 60px;
                height: 60px;
                margin: 40px auto;
                animation: spin 1s linear infinite;
            "></div>
        </div>
        
    `;
    
    document.body.style.overflow = "hidden";
    document.body.appendChild(container);
    
    Promise.all([
        fetch(`${ajax_url}?action=chamelearn_load_interactions&lesson_id=${lessonId}&nonce=${nonce}`).then(r => r.json()),
        loadStudentProgress(subjectId, lessonId)
    ]).then(([lessonDataRes, progressData]) => {
        if ((window.ClNavLessonGen || 0) !== navGen) { if (container.parentNode) container.remove(); return; }
        if (lessonDataRes.success) {
            if (lessonDataRes.data.lesson_status && lessonDataRes.data.lesson_status !== 'published' && !is_teacher) {
                showErrorInterface(container, 'This lesson is not published yet.');
                return;
            }
            
            lessonDataRes.data.student_progress = progressData;
            buildStudentInterface(container, lessonDataRes.data);
        } else {
            showErrorInterface(container, 'Failed to load lesson.');
        }
    }).catch(err => {
        console.error("[ChameFlow AI Student] Error:", err);
        showErrorInterface(container, 'Connection error.');
    });
}

function showErrorInterface(container, message) {
    container.innerHTML = `
        <button id="sm-close-student-interface" class="sm-close-btn" style="
            position: fixed;
            top: 15px;
            left: 15px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: none;
            font-size: 24px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
            z-index: 1000000;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        "><i class="fa-solid fa-times"></i></button>
        <div style="max-width: 500px; margin: 150px auto; text-align: center; padding: 40px; background: white; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.2);">
            <div style="font-size: 64px; margin-bottom: 20px; color: #ef4444;">
                <i class="fa-solid fa-exclamation-circle"></i>
            </div>
            <h2 style="color: #ef4444; margin-bottom: 20px; font-size: 24px;">Error</h2>
            <p style="font-size: 16px; color: #64748b; margin-bottom: 30px;">${message}</p>
            <button onclick="document.querySelector('.chamelearn-student-interface').remove(); document.body.style.overflow=''"
                style="padding: 12px 30px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 50px; font-size: 16px; cursor: pointer;">
                <i class="fa-solid fa-times"></i> Close
            </button>
        </div>
    `;
    document.getElementById("sm-close-student-interface").onclick = () => {
        container.remove();
        document.body.style.overflow = "";
    };
}

function buildStudentInterface(container, data) {
    const progress = data.student_progress || {};
    const sectionOrder = data.section_order?.length ? data.section_order : SECTIONS.map(s => s.id);
    const sectionVisibility = data.section_visibility || {};
    
    console.log('[ChameFlow AI Student] Lesson data received:', {
        lesson_id: currentLessonId,
        subject_id: currentSubjectId,
        interactions_count: data.interactions?.length || 0
    });
    
    const exercisesInteraction = data.interactions?.find(i => i.logical_key === 'exercises');
    if (exercisesInteraction) {
        console.log('[ChameFlow AI Student] Exercises found:', {
            content_type: typeof exercisesInteraction.content,
            content_length: exercisesInteraction.content?.length || 0
        });
    }
    
    let actualTotalSections = 0;
    sectionOrder.forEach(sectionId => {
        if (sectionVisibility[sectionId] !== false) {
            const interaction = data.interactions?.find(i => i.logical_key === sectionId);
            if (interaction && interaction.content && interaction.content.trim() !== '') {
                actualTotalSections++;
            }
        }
    });
    
    const completedSectionsCount = completedSections.size;
    const progressPercentage = actualTotalSections > 0 ? Math.round((completedSectionsCount / actualTotalSections) * 100) : 0;
    
    container.innerHTML = `
        <button id="sm-close-student-interface" class="sm-close-btn" style="
            position: fixed;
            top: 15px;
            left: 15px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: none;
            font-size: 24px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
            z-index: 1000000;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        "><i class="fa-solid fa-times"></i></button>
        
        <div style="max-width: 1200px; margin: 0 auto; padding: 80px 15px 40px;">
            <h1 style="color: #0f172a; text-align: center; font-size: 32px; margin-bottom: 30px; font-weight: 800; line-height: 1.3;">
                <i class="fa-solid fa-book-open" style="color: #667eea;"></i> ${escapeHtml(data.lesson_title || 'Interactive Lesson')}
            </h1>
            
            <div id="sm-progress-container" style="max-width: 500px; margin: 0 auto 40px; background: white; padding: 25px; border-radius: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.08);">
                <div style="display: flex; justify-content: space-between; margin-bottom: 12px; font-weight: 700; color: #334155; font-size: 15px;">
                    <span><i class="fa-solid fa-chart-line" style="color: #667eea;"></i> Your progress in this lesson</span>
                    <span id="sm-progress-percentage" style="color: #667eea; font-weight: 800;">${progressPercentage}%</span>
                </div>
                <div style="background: #e2e8f0; border-radius: 10px; height: 10px; overflow: hidden;">
                    <div id="sm-progress-bar" style="
                        background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
                        height: 100%;
                        width: ${progressPercentage}%;
                        transition: width 0.5s ease;
                        border-radius: 10px;
                    "></div>
                </div>
                <div id="sm-progress-info" style="margin-top: 12px; font-size: 13px; color: #64748b; font-weight: 600;">
                    <i class="fa-solid fa-check-circle" style="color: #10b981;"></i> 
                    ${completedSectionsCount} of ${actualTotalSections} sections completed
                </div>
            </div>
            
            <p style="text-align: center; color: #64748b; font-size: 16px; margin-bottom: 40px; font-weight: 600;">
                Choose a section to start learning
            </p>
            <div id="sections-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 25px; justify-items: center;"></div>
        </div>
    `;
    
    const grid = container.querySelector('#sections-grid');
    let sectionsAdded = 0;
    
    sectionOrder.forEach(sectionId => {
        if (sectionVisibility[sectionId] === false) return;
        
        const section = SECTIONS.find(s => s.id === sectionId);
        if (!section) return;
        
        const interaction = data.interactions?.find(i => i.logical_key === sectionId);
        if (!interaction || !interaction.content?.trim()) return;
        
        sectionsAdded++;
        
        const isCompleted = completedSections.has(sectionId) || (progress.completed_sections_list?.includes(sectionId));
        const sectionProgress = progress.section_scores?.[sectionId] || null;
        
        const card = document.createElement('div');
        card.className = 'section-card';
        card.dataset.sectionId = sectionId;
        if (isCompleted) card.dataset.completed = 'true';
        
        card.style.cssText = `
            background: white;
            border-radius: 20px;
            padding: 30px 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border: 2px solid ${isCompleted ? '#10b981' : '#e2e8f0'};
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            width: 100%;
            max-width: 100%;
            position: relative;
            display: flex;
            flex-direction: column;
        `;
        
        card.onmouseenter = () => {
            if (card.dataset.completed !== 'true') {
                card.style.transform = 'translateY(-6px)';
                card.style.boxShadow = '0 12px 30px rgba(102, 126, 234, 0.15)';
                card.style.borderColor = '#667eea';
            }
        };
        card.onmouseleave = () => {
            if (card.dataset.completed !== 'true') {
                card.style.transform = 'translateY(0)';
                card.style.boxShadow = '0 4px 15px rgba(0,0,0,0.08)';
                card.style.borderColor = '#e2e8f0';
            }
        };
        
        const completionBadge = isCompleted ? 
            `<div class="sm-completion-badge" style="position: absolute; top: 15px; left: 15px; background: #10b981; color: white; padding: 6px 12px; border-radius: 15px; font-size: 12px; font-weight: 700; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);">
                <i class="fa-solid fa-check"></i> Completed
            </div>` : '';
        
        let progressInfo = '';
        if (sectionProgress && sectionId === 'exercises') {
            const scoreColor = sectionProgress.score >= 80 ? '#10b981' : (sectionProgress.score >= 60 ? '#f59e0b' : '#ef4444');
            progressInfo = `
                <div style="margin-top: 15px; padding: 12px; background: #f8fafc; border-radius: 12px; text-align: center; border: 1px solid #e2e8f0;">
                    <div style="font-size: 22px; font-weight: 800; color: ${scoreColor};">
                        ${sectionProgress.score}%
                    </div>
                    <div style="font-size: 12px; color: #64748b; margin-top: 4px; font-weight: 600;">
                        ${sectionProgress.correct} of ${sectionProgress.total} correct answers
                    </div>
                </div>
            `;
        }
        
        let preview = '';
        let actionButton = '';
        
        if (sectionId === 'exercises') {
            preview = `<div style="color:#667eea; font-weight:700; font-size:15px; margin-top:10px;"><i class="fa-solid fa-tasks"></i> Interactive Exercises</div>`;
            actionButton = isCompleted ? `<button class="action-btn exercises-btn" disabled style="width:100%; padding:14px; background:#94a3b8; color:white; border:none; border-radius:14px; font-weight:700; font-size:16px; cursor:default; margin-top:15px; display:flex; align-items:center; justify-content:center; gap:8px; transition:all 0.2s; opacity:.75;"><i class="fa-solid fa-check"></i> Completed</button>` : `<button class="action-btn exercises-btn" style="width:100%; padding:14px; background:linear-gradient(135deg, #667eea 0%, #764ba2 100%); color:white; border:none; border-radius:14px; font-weight:700; font-size:16px; cursor:pointer; margin-top:15px; display:flex; align-items:center; justify-content:center; gap:8px; transition:all 0.2s;"><i class="fa-solid fa-tasks"></i> Start Exercise</button>`;
        } else {
            /* The generated text arrives with markdown markers; a card preview must show words, not syntax. */
            const previewText = stripMarkdown(interaction.content);
            preview = `<div style="color:#475569; font-size:14px; line-height:1.7; margin-top:10px; font-weight:500;">
                ${escapeHtml(previewText.substring(0, 150))}${previewText.length > 150 ? '...' : ''}
            </div>`;
            actionButton = `<button class="action-btn view-btn" style="width:100%; padding:14px; background:var(--cl-primary-600, #7c3aed); color:white; border:none; border-radius:14px; font-weight:700; font-size:16px; cursor:pointer; margin-top:15px; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s;"><i class="fa-solid fa-eye"></i> ${isCompleted ? 'Review Content' : 'View Content'}</button>`;
        }
        
        card.innerHTML = `
            ${completionBadge}
            <div style="display:flex; align-items:center; gap:12px; margin-bottom:15px;">
                <span style="font-size:36px; background:linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); padding:12px; border-radius:14px; color: #667eea; width: 60px; height: 60px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid ${section.icon}"></i>
                </span>
                <h3 style="color:#0f172a; font-size:20px; font-weight:800; margin:0; flex: 1;">${section.title}</h3>
            </div>
            <div style="flex: 1; background:linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-radius:14px; padding:18px; margin-bottom:12px; border:1px solid #e2e8f0; text-align:start; line-height:1.7; color:#334155; font-size:14px; min-height: 80px;">
                ${preview}
            </div>
            ${progressInfo}
            ${actionButton}
        `;
        
        if (sectionId === 'exercises') {
            const exercisesBtn = card.querySelector('.exercises-btn');
            if (exercisesBtn) {
                exercisesBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    startExercises(interaction.content, section.title);
                });
            }
        } else {
            const viewBtn = card.querySelector('.view-btn');
            if (viewBtn) {
                viewBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    openFullscreenSection(sectionId, interaction.content, section.title);
                });
            }
        }
        
        card.addEventListener('click', (e) => {
            if (!e.target.classList.contains('action-btn') && !e.target.closest('.action-btn')) {
                if (sectionId === 'exercises') {
                    if (isCompleted) return;
                    startExercises(interaction.content, section.title);
                } else {
                    openFullscreenSection(sectionId, interaction.content, section.title);
                }
            }
        });
        
        grid.appendChild(card);
    });
    
    if (sectionsAdded === 0) {
        grid.innerHTML = `
            <div style="grid-column: 1/-1; text-align: center; padding: 60px 30px; background: white; border-radius: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.08);">
                <div style="font-size: 72px; margin-bottom: 20px; color: #cbd5e0;">
                    <i class="fa-solid fa-book"></i>
                </div>
                <h3 style="color: #0f172a; font-size: 22px; margin-bottom: 10px; font-weight: 700;">No sections available</h3>
                <p style="color: #64748b; font-size: 15px;">The teacher has not added content for this lesson yet</p>
            </div>
        `;
    }
    
    const closeBtn = document.getElementById("sm-close-student-interface");
    if (closeBtn) {
        closeBtn.onmouseenter = () => closeBtn.style.transform = 'scale(1.1) rotate(90deg)';
        closeBtn.onmouseleave = () => closeBtn.style.transform = 'scale(1) rotate(0)';
        closeBtn.onclick = () => {
            if (window.ClNav) { window.ClNav.requestClose('lesson'); return; }
            container.remove();
            document.body.style.overflow = "";
        };
    }
    
    if (window.ClNav) {
        window.ClNav.push({
            type: 'lesson',
            dedupe: true,
            lessonId: currentLessonId,
            subjectId: currentSubjectId,
            close: function () {
                window.ClNavLessonGen = (window.ClNavLessonGen || 0) + 1;
                const si = document.querySelector('.' + STUDENT_INTERFACE_CLASS);
                if (si) si.remove();
                document.body.style.overflow = '';
            },
            reopen: function () {
                if (!document.querySelector('.' + STUDENT_INTERFACE_CLASS)) loadStudentLessonInterface(currentLessonId, currentSubjectId);
            }
        });
    }
}

function markSectionAsCompleted(sectionId) {
    if (!currentLessonId || !currentSubjectId) {
        console.error('[ChameFlow AI] Cannot mark section: missing lesson or subject ID');
        return;
    }
    
    if (completedSections.has(sectionId)) return;
    
    const formData = new FormData();
    formData.append('action', 'chamelearn_mark_section_completed');
    formData.append('lesson_id', currentLessonId);
    formData.append('subject_id', currentSubjectId);
    formData.append('section_id', sectionId);
    formData.append('nonce', nonce);
    
    fetch(`${ajax_url}`, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                completedSections.add(sectionId);
                updateProgressUI(sectionId, data.data);
            }
        })
        .catch(err => console.error('[ChameFlow AI] Error marking section:', err));
}

function updateProgressUI(sectionId, serverData = null) {
    const container = document.querySelector(`.${STUDENT_INTERFACE_CLASS}`);
    if (!container) return;
    
    const totalCards = serverData?.total_sections || container.querySelectorAll('.section-card').length;
    const completedCount = serverData?.completed_count || completedSections.size;
    const newPercentage = serverData?.progress_percentage || 
        (totalCards > 0 ? Math.round((completedCount / totalCards) * 100) : 0);
    
    const percentageEl = container.querySelector('#sm-progress-percentage');
    if (percentageEl) percentageEl.textContent = newPercentage + '%';
    
    const barEl = container.querySelector('#sm-progress-bar');
    if (barEl) barEl.style.width = newPercentage + '%';
    
    const infoEl = container.querySelector('#sm-progress-info');
    if (infoEl) {
        infoEl.innerHTML = `<i class="fa-solid fa-check-circle" style="color: #10b981;"></i> ${completedCount} of ${totalCards} sections completed`;
    }
    
    const card = container.querySelector(`.section-card[data-section-id="${sectionId}"]`);
    if (card && card.dataset.completed !== 'true') {
        card.style.borderColor = '#10b981';
        card.dataset.completed = 'true';
        
        if (!card.querySelector('.sm-completion-badge')) {
            const badge = document.createElement('div');
            badge.className = 'sm-completion-badge';
            badge.style.cssText = 'position: absolute; top: 15px; left: 15px; background: #10b981; color: white; padding: 6px 12px; border-radius: 15px; font-size: 12px; font-weight: 700; animation: fadeInUp 0.4s ease; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);';
            badge.innerHTML = '<i class="fa-solid fa-check"></i> Completed';
            card.style.position = 'relative';
            card.insertBefore(badge, card.firstChild);
        }
        
        const actionBtn = card.querySelector('.action-btn');
        if (actionBtn) {
            if (sectionId === 'exercises') {
                actionBtn.className = 'action-btn exercises-btn';
                actionBtn.innerHTML = '<i class="fa-solid fa-check"></i> Completed';
                actionBtn.disabled = true;
                actionBtn.style.cursor = 'default';
                actionBtn.style.opacity = '0.75';
                actionBtn.onclick = (event) => event.stopPropagation();
            } else {
                actionBtn.innerHTML = '<i class="fa-solid fa-eye"></i> Review Content';
            }
        }
    }
}

function startExercises(exercisesJson, title) {
    console.log('[ChameFlow AI Student] Starting exercises:', {
        title: title,
        exercisesJson_type: typeof exercisesJson,
        exercisesJson_preview: typeof exercisesJson === 'string' ? exercisesJson.substring(0, 150) : 'object'
    });
    
    if (!exercisesJson) {
        alert('No exercises available for this lesson.');
        return;
    }
    
    if (window.ClNav) {
        window.ClNav.push({
            type: 'section',
            kind: 'exercises',
            lessonId: currentLessonId,
            subjectId: currentSubjectId,
            close: function () {
                if (window.ChameLearnExercisesStudent && typeof window.ChameLearnExercisesStudent.closeActive === 'function') {
                    window.ChameLearnExercisesStudent.closeActive();
                } else {
                    document.querySelectorAll('.exercise-student-modal').forEach(function (n) { n.remove(); });
                    document.body.style.overflow = '';
                }
                restoreLessonIfTop();
            },
            reopen: function () {
                // Forward into the exercise: restart it from the saved session.
                loadExercisesModule().then(() => {
                    if (window.ChameLearnExercisesStudent && typeof window.ChameLearnExercisesStudent.start === 'function' && !document.querySelector('.exercise-student-modal')) {
                        window.ChameLearnExercisesStudent.start(exercisesJson, title);
                    }
                });
            }
        });
    }
    
    const studentInterface = document.querySelector('.chamelearn-student-interface');
    if (studentInterface) studentInterface.remove();
    
    loadExercisesModule().then(() => {
        if (window.ChameLearnExercisesStudent && typeof window.ChameLearnExercisesStudent.start === 'function') {
            console.log('[ChameFlow AI Student] Passing raw data to exercises-student.js');
            window.ChameLearnExercisesStudent.start(exercisesJson, title);
            return;
        }
        alert('Sorry, an error occurred while loading the exercise system.');
    }).catch(err => {
        console.error('[ChameFlow AI Student] Error loading exercises module:', err);
        alert('Sorry, an error occurred while loading the exercise system.');
    });
}

function loadExercisesModule() {
    return new Promise((resolve, reject) => {
        if (window.ChameLearnExercisesStudent) {
            resolve();
            return;
        }
        
        const script = document.createElement('script');
        script.src = `${pluginUrl}assets/js/exercises-student.js?v=${Date.now()}`;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('Failed to load exercises-student.js'));
        document.head.appendChild(script);
    });
}

function openFullscreenSection(sectionId, content, title) {
    const studentInterface = document.querySelector('.chamelearn-student-interface');
    if (studentInterface) studentInterface.remove();
    
    const container = document.createElement('div');
    container.className = 'sm-fullscreen-section';
    container.style.cssText = `
        position: fixed; top: 0; left: 0; width: 100%; height: 100%;
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        z-index: 999999; overflow-y: auto; padding: 15px;
        box-sizing: border-box; font-family: 'Segoe UI', Tahoma, sans-serif; direction: inherit;
    `;
    
    let formattedContent = content
        .split('\n')
        .filter(l => l.trim())
        .map(l => {
            if (l.startsWith('•')) {
                return `<div style="margin:12px 0; padding:14px 18px; background:linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-radius:12px; border-right:3px solid #667eea; box-shadow: 0 2px 6px rgba(0,0,0,0.04);">
                    <i class="fa-solid fa-circle" style="color:#667eea; font-size: 7px; margin-left: 10px;"></i>
                    <span style="color:#334155; font-size:16px; line-height:1.8; font-weight: 500;">${escapeHtml(l.replace('•', '').trim())}</span>
                </div>`;
            }
            return `<p style="margin:12px 0; line-height:1.8; color:#334155; font-size:16px; padding:14px 18px; background:white; border-radius:12px; box-shadow: 0 2px 6px rgba(0,0,0,0.04);">${escapeHtml(l)}</p>`;
        })
        .join('');
    
    container.innerHTML = `
        <button id="sm-close-fullscreen" class="sm-close-btn" style="
            position: fixed; top: 15px; left: 15px; width: 50px; height: 50px;
            border-radius: 50%; background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white; border: none; font-size: 24px; cursor: pointer;
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4); z-index: 1000;
            display: flex; align-items: center; justify-content: center; transition: all 0.3s;
        "><i class="fa-solid fa-times"></i></button>
        <div style="max-width: 900px; margin: 80px auto 40px; padding: 0 10px;">
            <div style="background: white; border-radius: 20px; padding: 40px 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.08);">
                <h1 style="color: #0f172a; text-align: center; font-size: 28px; margin-bottom: 30px; font-weight: 800; padding-bottom: 20px; border-bottom: 3px solid #e2e8f0;">
                    <i class="fa-solid fa-book" style="margin-left: 10px; color: #667eea;"></i> ${escapeHtml(title)}
                </h1>
                <div style="line-height: 1.9; color: #334155; font-size: 16px;">${formattedContent}</div>
            </div>
        </div>
    `;
    
    document.body.appendChild(container);
    document.body.style.overflow = 'hidden';
    
    const closeBtn = document.getElementById("sm-close-fullscreen");
    if (closeBtn) {
        closeBtn.onmouseenter = () => closeBtn.style.transform = 'scale(1.1) rotate(90deg)';
        closeBtn.onmouseleave = () => closeBtn.style.transform = 'scale(1) rotate(0)';
        closeBtn.onclick = () => {
            // Opening a section is not finishing it: a text section counts as done when the student closes it.
            markSectionAsCompleted(sectionId);
            if (window.ClNav) { window.ClNav.requestClose('section'); return; }
            container.remove();
            document.body.style.overflow = "";
        };
    }
    if (window.ClNav) {
        window.ClNav.push({
            type: 'section',
            kind: 'summary',
            lessonId: currentLessonId,
            subjectId: currentSubjectId,
            close: function () {
                markSectionAsCompleted(sectionId);
                const fs = document.querySelector('.sm-fullscreen-section');
                if (fs) fs.remove();
                document.body.style.overflow = '';
                restoreLessonIfTop();
            }
        });
    }
}

/* Strip the light markdown the generator emits (**bold**, *italic*, leading bullets and
   heading hashes) so a card preview reads as words. Full formatting still renders inside
   the content view. */
function stripMarkdown(text) {
    return String(text == null ? '' : text)
        .replace(/\*\*([^*]+)\*\*/g, '$1')
        .replace(/__([^_]+)__/g, '$1')
        .replace(/(^|\s)\*([^*\n]+)\*/g, '$1$2')
        .replace(/^\s{0,3}#{1,6}\s+/gm, '')
        .replace(/^\s*[\u2022\-*]\s+/gm, '')
        .replace(/\s+/g, ' ')
        .trim();
}
function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}



document.addEventListener('DOMContentLoaded', () => {
    console.log('[ChameFlow AI Student] Loaded');
    
    const root = document.getElementById('chamelearn-root');
    const mode = root ? root.dataset.mode : null;
    
    if (mode === 'student' && root) {
        const lessonId = root.dataset.lessonId;
        const subjectId = root.dataset.subjectId;
        if (lessonId && subjectId) loadStudentLessonInterface(lessonId, subjectId);
    }
    
    setTimeout(() => autoDetectAndInjectButton(), 500);
    
    const observer = new MutationObserver(() => autoDetectAndInjectButton());
    observer.observe(document.body, { childList: true, subtree: true });
    
    
    document.addEventListener('click', function(e) {
        const subjectBtn = e.target.closest('.sm-view-subject-lessons');
        if (subjectBtn) {
            e.preventDefault();
            e.stopPropagation();
            const subjectId = subjectBtn.dataset.subjectId;
            if (!subjectId) return;
            subjectBtn.disabled = true;
            fetch(`${ajax_url}?action=chamelearn_get_student_subject_lessons&subject_id=${encodeURIComponent(subjectId)}&nonce=${encodeURIComponent(nonce)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.success) throw new Error(data.data?.message || 'Unable to load lessons.');
                    let modal = document.getElementById('chameflow-student-lessons-modal');
                    if (modal) modal.remove();
                    modal = document.createElement('div');
                    modal.id = 'chameflow-student-lessons-modal';
                    modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.72);z-index:999998;overflow:auto;padding:40px 20px;';
                    modal.innerHTML = `<div style="max-width:900px;margin:0 auto;background:#fff;border-radius:20px;padding:24px;position:relative;"><button type="button" class="chameflow-close-lessons-modal" style="position:absolute;top:14px;left:14px;width:40px;height:40px;border:0;border-radius:50%;cursor:pointer;">×</button>${data.data?.html || ''}</div>`;
                    document.body.appendChild(modal);
                    modal.addEventListener('click', function(ev) {
                        if (ev.target === modal || ev.target.closest('.chameflow-close-lessons-modal')) { modal.remove(); return; }
                        const lessonBtn = ev.target.closest('.chamelearn-lesson-start-btn');
                        if (lessonBtn) {
                            ev.preventDefault();
                            const lessonId = lessonBtn.dataset.lessonId;
                            const lessonSubjectId = lessonBtn.dataset.subjectId;
                            if (lessonId && lessonSubjectId) { modal.remove(); loadStudentLessonInterface(lessonId, lessonSubjectId); }
                        }
                    });
                })
                .catch(err => { console.error('[ChameFlow AI Student] Lessons error:', err); alert(err.message); })
                .finally(() => { subjectBtn.disabled = false; });
            return;
        }

        const startBtn = e.target.closest('.sm-start-lesson-btn');
        if (!startBtn) return;
        if (startBtn.closest('.chamelearn-lesson-button-container')) return;
        
        e.preventDefault();
        e.stopPropagation();
        
        const lessonId = startBtn.dataset.lessonId;
        const subjectId = startBtn.dataset.subjectId;
        if (lessonId && subjectId) loadStudentLessonInterface(lessonId, subjectId);
    }, true);
    
    window.ChameLearnStudent = window.ChameLearnStudent || {
        loadLesson: loadStudentLessonInterface,
        detectLessons: autoDetectAndInjectButton,
        refresh: () => { detectedVideos.clear(); autoDetectAndInjectButton(); },
        cache: lessonsCache,
        config: { ajax_url, nonce, is_teacher },
        startExercises: startExercises,
        markSectionCompleted: markSectionAsCompleted,
        updateProgressUI: updateProgressUI
    };
    
    console.log('[ChameFlow AI Student] Ready');
});

})();