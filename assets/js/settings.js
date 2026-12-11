jQuery(document).ready(function($) {
        $('#toggle-key').on('click', function() {
            var input = $('#chamelearn-gemini-key');
            input.attr('type', input.attr('type') === 'password' ? 'text' : 'password');
        });
        
        $('.copy-key').on('click', function(e) {
            var key = $(this).data('key');
            if (!key) return;
            if (navigator.clipboard) {
                var btn = $(this);
                e.preventDefault();
                navigator.clipboard.writeText(key).then(function() {
                    var original = btn.text();
                    btn.text('✅');
                    setTimeout(function(){ btn.text(original); }, 1500);
                });
            }
        });
    });
