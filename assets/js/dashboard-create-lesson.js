/* ChameFlow AI - Create Lesson modal opener.
 * The dashboard header button used to call smCreateLesson() directly, which reads
 * the hidden modal fields and does nothing visible when the modal is closed.
 * This opens the modal and fills the course picker from the active LMS. */
(function () {
    function fillCourses(selectEl, hintEl) {
        selectEl.innerHTML = '<option value="">Loading courses...</option>';
        fetch(window.ChameLearn_AJAX_URL + '?action=chamelearn_bridge_get_courses&nonce=' + encodeURIComponent(window.ChameLearn_NONCE))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var courses = (data && data.success && data.data && data.data.courses) ? data.data.courses : [];
                var courseGroup = document.getElementById('smLessonCourseGroup');
                var nativeGroup = document.getElementById('smNewCourseGroup');
                if (!courses.length) {
                    if (data && data.success && data.data && data.data.can_create_native) {
                        // No LMS on this site: let the teacher name the first course here.
                        selectEl.innerHTML = '<option value="">No courses yet</option>';
                        if (hintEl) hintEl.style.display = 'none';
                        if (courseGroup) courseGroup.style.display = 'none';
                        if (nativeGroup) nativeGroup.style.display = 'block';
                        var nameInput = document.getElementById('smNewCourseName');
                        if (nameInput) {
                            nameInput.value = '';
                            setTimeout(function () { nameInput.focus(); }, 60);
                        }
                        return;
                    }
                    selectEl.innerHTML = '<option value="">No courses found</option>';
                    if (hintEl) {
                        hintEl.style.display = 'block';
                        hintEl.textContent = 'Create a course in ' + ((data && data.data && data.data.active_lms) ? data.data.active_lms : 'your LMS') + ' first, then come back to add an interactive lesson to it.';
                    }
                    return;
                }
                if (hintEl) hintEl.style.display = 'none';
                if (courseGroup) courseGroup.style.display = '';
                if (nativeGroup) nativeGroup.style.display = 'none';
                selectEl.innerHTML = '<option value="">Select a course</option>';
                courses.forEach(function (c) {
                    var opt = document.createElement('option');
                    opt.value = c.id || c.ID || c.course_id || '';
                    opt.textContent = c.title || c.name || c.post_title || ('#' + opt.value);
                    selectEl.appendChild(opt);
                });
                if (courses.length === 1) {
                    selectEl.selectedIndex = 1;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                }
            })
            .catch(function () {
                selectEl.innerHTML = '<option value="">Could not load courses</option>';
            });
    }

    window.smOpenCreateLessonModal = function () {
        var modalEl = document.getElementById('smAddLessonModal');
        var selectEl = document.getElementById('smLessonSubjectSelect');
        var subjectIdEl = document.getElementById('smLessonSubjectId');
        var nameEl = document.getElementById('smLessonSubjectName');
        var hintEl = document.getElementById('smLessonCourseHint');
        var titleEl = document.getElementById('smNewLessonTitle');
        var videoEl = document.getElementById('smNewLessonVideo');
        if (titleEl) titleEl.value = '';
        if (videoEl) videoEl.value = '';
        if (nameEl) nameEl.textContent = '';
        if (subjectIdEl) subjectIdEl.value = '';
        if (modalEl) modalEl.style.display = 'flex';
        if (selectEl) fillCourses(selectEl, hintEl);
        setTimeout(function () { if (titleEl) titleEl.focus(); }, 120);
    };

    window.smCreateNativeCourse = function (btn) {
        var input = document.getElementById('smNewCourseName');
        var name = input ? input.value.trim() : '';
        if (!name) { alert('Enter a course name.'); return; }
        var selectEl = document.getElementById('smLessonSubjectSelect');
        var hintEl = document.getElementById('smLessonCourseHint');
        var original = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = 'Creating...'; }
        var body = new FormData();
        body.append('action', 'chamelearn_create_native_subject');
        body.append('nonce', window.ChameLearn_NONCE);
        body.append('name', name);
        fetch(window.ChameLearn_AJAX_URL, { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    alert((data && data.data && data.data.message) ? data.data.message : 'Could not create the course.');
                    if (btn) { btn.disabled = false; btn.innerHTML = original; }
                    return;
                }
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
                var nativeGroup = document.getElementById('smNewCourseGroup');
                if (nativeGroup) nativeGroup.style.display = 'none';
                var courseGroup = document.getElementById('smLessonCourseGroup');
                if (courseGroup) courseGroup.style.display = '';
                fillCourses(selectEl, hintEl);
                var titleEl = document.getElementById('smNewLessonTitle');
                if (titleEl) setTimeout(function () { titleEl.focus(); }, 200);
            })
            .catch(function () {
                alert('Connection error');
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
            });
    };

    document.addEventListener('change', function (e) {
        if (!e.target || e.target.id !== 'smLessonSubjectSelect') return;
        var subjectIdEl = document.getElementById('smLessonSubjectId');
        var nameEl = document.getElementById('smLessonSubjectName');
        if (subjectIdEl) subjectIdEl.value = e.target.value;
        if (nameEl) nameEl.textContent = e.target.value ? ('Course: ' + e.target.options[e.target.selectedIndex].textContent) : '';
    });
})();
