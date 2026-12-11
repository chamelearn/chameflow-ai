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
                if (!courses.length) {
                    selectEl.innerHTML = '<option value="">No courses found</option>';
                    if (hintEl) {
                        hintEl.style.display = 'block';
                        hintEl.textContent = 'Create a course in ' + ((data && data.data && data.data.active_lms) ? data.data.active_lms : 'your LMS') + ' first, then come back to add an interactive lesson to it.';
                    }
                    return;
                }
                if (hintEl) hintEl.style.display = 'none';
                selectEl.innerHTML = '<option value="">Select a course</option>';
                courses.forEach(function (c) {
                    var opt = document.createElement('option');
                    opt.value = c.id || c.ID || c.course_id || '';
                    opt.textContent = c.title || c.name || c.post_title || ('#' + opt.value);
                    selectEl.appendChild(opt);
                });
                if (courses.length === 1) {
                    selectEl.selectedIndex = 1;
                    selectEl.dispatchEvent(new Event('change'));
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

    document.addEventListener('change', function (e) {
        if (!e.target || e.target.id !== 'smLessonSubjectSelect') return;
        var subjectIdEl = document.getElementById('smLessonSubjectId');
        var nameEl = document.getElementById('smLessonSubjectName');
        if (subjectIdEl) subjectIdEl.value = e.target.value;
        if (nameEl) nameEl.textContent = e.target.value ? ('Course: ' + e.target.options[e.target.selectedIndex].textContent) : '';
    });
})();
