(function() {
    'use strict';

    var subjectForm = document.getElementById('chamelearn-add-subject-form');
    if (!subjectForm) return;

    var ajaxUrl = (typeof window.ajaxurl !== 'undefined') ? window.ajaxurl : '/wp-admin/admin-ajax.php';

    subjectForm.addEventListener('submit', function(e) {
        e.preventDefault();

        var input = subjectForm.querySelector('[name="subject_name"]');
        var name = input.value.trim();
        if (!name) return;

        var formData = new FormData();
        formData.append('action', 'chamelearn_save_profile');
        formData.append('nonce', subjectForm.querySelector('[name="nonce"]').value);
        formData.append('action_type', 'add_subject');
        formData.append('subject_name', name);

        var btn = subjectForm.querySelector('button[type="submit"]');
        var originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="dashicons dashicons-update"></span> ' +
            (window.chamelearnStrings?.adding || 'Adding...');

        fetch(ajaxUrl, { method: 'POST', body: formData })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.success) {
                    input.value = '';
                    if (typeof window.chamelearnShowNotification === 'function') {
                        window.chamelearnShowNotification(
                            window.chamelearnStrings?.subjectAdded || 'Subject added successfully!',
                            'success'
                        );
                    } else {
                        alert(window.chamelearnStrings?.subjectAdded || 'Subject added successfully!');
                    }
                    setTimeout(function() { location.reload(); }, 800);
                } else {
                    var msg = (data.data && data.data.message) ? data.data.message : 'Failed to add subject';
                    alert(msg);
                }
            })
            .catch(function() {
                alert('Connection failed. Please try again.');
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            });
    });
})();
