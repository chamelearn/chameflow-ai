<?php
/**
 * ChameFlow AI — Secure AI File Upload Handler.
 *
 * Files are never parsed or text-extracted by the plugin. They are stored
 * temporarily and passed as binary content to the configured AI provider.
 *
 * @package ChameFlow AI
 * @since 1.0.6
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Allowed file extensions and MIME types accepted for AI processing.
 *
 * @return array<string,string>
 */
function chamelearn_allowed_ai_file_types() {
    return [
        'txt'  => 'text/plain',
        'csv'  => 'text/csv',
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'mp3'  => 'audio/mpeg',
        'wav'  => 'audio/wav',
        'ogg'  => 'audio/ogg',
        'm4a'  => 'audio/mp4',
        'webm' => 'video/webm',
        'flac' => 'audio/flac',
        'aac'  => 'audio/aac',
        'mp4'  => 'video/mp4',
        'mov'  => 'video/quicktime',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
}

/**
 * Return a private-ish upload directory used for temporary AI source files.
 * The directory is not exposed through a plugin URL and contains deny/index files.
 *
 * @return string|WP_Error
 */
function chamelearn_get_ai_upload_dir() {
    $upload_dir = wp_upload_dir();
    if (!empty($upload_dir['error'])) {
        return new WP_Error('upload_dir_error', $upload_dir['error']);
    }

    $dir = trailingslashit($upload_dir['basedir']) . 'chamelearn-ai-files/';
    if (!wp_mkdir_p($dir)) {
        return new WP_Error('mkdir_failed', __('Unable to create the temporary AI file directory.', 'chameflow-ai'));
    }

    $index = $dir . 'index.php';
    if (!file_exists($index)) {
        file_put_contents($index, "<?php\n// Silence is golden.\n");
    }

    $htaccess = $dir . '.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
    }

    return $dir;
}

/**
 * Store an uploaded file for temporary direct AI processing.
 */
function chamelearn_upload_file() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
        wp_send_json_error(['error' => __('Invalid security token.', 'chameflow-ai')], 403);
    }

    if (!is_user_logged_in()) {
        wp_send_json_error(['error' => __('You must be logged in to upload a file.', 'chameflow-ai')], 401);
    }

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['error' => __('You do not have permission to upload lesson files.', 'chameflow-ai')], 403);
    }

    if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
        wp_send_json_error(['error' => __('No file sent.', 'chameflow-ai')], 400);
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The upload array is validated with is_uploaded_file(), size, extension, and MIME checks below.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES is validated immediately below by extension, MIME type, size, and WordPress upload handling.
    $file = $_FILES['file'];
    $lesson_id = isset($_POST['lesson_id']) ? absint(wp_unslash($_POST['lesson_id'])) : 0;
    $subject_id = isset($_POST['subject_id']) ? absint(wp_unslash($_POST['subject_id'])) : 0;
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        wp_send_json_error(['error' => __('Invalid uploaded file.', 'chameflow-ai')], 400);
    }

    $max_size = 100 * MB_IN_BYTES;
    $file_size = isset($file['size']) ? (int) $file['size'] : 0;
    if ($file_size <= 0 || $file_size > $max_size) {
        wp_send_json_error(['error' => __('File size must be between 1 byte and 100MB.', 'chameflow-ai')], 400);
    }

    $original_name = sanitize_file_name($file['name'] ?? '');
    $file_sha256 = hash_file('sha256', $file['tmp_name']);
    $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    $allowed = chamelearn_allowed_ai_file_types();
    if (!$extension || !isset($allowed[$extension])) {
        wp_send_json_error(['error' => __('This file type is not supported for AI processing.', 'chameflow-ai')], 400);
    }

    $detected_mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected_mime = (string) finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    }
    $expected_mime = $allowed[$extension];
    $mime = $detected_mime ?: $expected_mime;

    // Some office/container and media formats have server-specific MIME detection.
    // The extension is still restricted to the explicit allow-list above.
    $compatible_mimes = [$expected_mime];
    if (in_array($extension, ['docx', 'xlsx', 'pptx'], true)) {
        $compatible_mimes[] = 'application/zip';
    }
    if ($extension === 'jpg' || $extension === 'jpeg') {
        $compatible_mimes[] = 'image/pjpeg';
    }
    if ($extension === 'mp3') {
        $compatible_mimes[] = 'audio/mp3';
    }
    if (!in_array($mime, $compatible_mimes, true)) {
        wp_send_json_error(['error' => __('The uploaded file type does not match its extension.', 'chameflow-ai')], 400);
    }

    // If the same source is already attached to this lesson, reuse it instead
    // of creating a duplicate file. This mirrors the lesson-owned source flow
    // while keeping Free independent from any Pro runtime.
    if ($lesson_id && function_exists('chamelearn_get_lesson_source')) {
        $old_ctx = chamelearn_get_lesson_source($lesson_id);
        if (!empty($old_ctx['file_reference']) && !empty($old_ctx['original_file']['sha256']) &&
            hash_equals((string) $old_ctx['original_file']['sha256'], (string) $file_sha256) &&
            !empty($old_ctx['filepath']) && file_exists($old_ctx['filepath'])) {
            wp_send_json_success([
                'file_reference' => $old_ctx['file_reference'],
                'filename' => $old_ctx['original_file']['name'] ?? $original_name,
                'size' => (int) ($old_ctx['original_file']['size'] ?? $file_size),
                'mime_type' => $old_ctx['mime_type'] ?? $mime,
                'file_ext' => $old_ctx['original_file']['file_ext'] ?? $extension,
                'sha256' => $file_sha256,
                'use_gemini_direct' => true,
                'reused' => true,
                'message' => __('This exact file is already attached to the lesson and was reused.', 'chameflow-ai'),
            ]);
        }
        if (!empty($old_ctx['file_reference']) && function_exists('chamelearn_delete_file_reference')) {
            chamelearn_delete_file_reference($old_ctx['file_reference'], get_current_user_id());
        }
    }

    $dir = chamelearn_get_ai_upload_dir();
    if (is_wp_error($dir)) {
        wp_send_json_error(['error' => $dir->get_error_message()], 500);
    }

    try {
        $reference = 'chamelearn_ai_' . bin2hex(random_bytes(16));
    } catch (Exception $exception) {
        $reference = 'chamelearn_ai_' . wp_generate_password(32, false, false);
    }

    // Use WordPress' upload API instead of move_uploaded_file(). This keeps
    // upload handling inside the WordPress filesystem/upload abstraction.
    $upload_dir_filter = static function ($uploads) use ($dir) {
        $base_dir = untrailingslashit($dir);
        $uploads['path'] = $base_dir;
        $uploads['basedir'] = $base_dir;
        $uploads['subdir'] = '';
        $uploads['url'] = '';
        $uploads['baseurl'] = '';
        return $uploads;
    };

    add_filter('upload_dir', $upload_dir_filter);
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $upload_result = wp_handle_upload(
        $file,
        [
            'test_form' => false,
            'mimes' => $allowed,
        ]
    );
    remove_filter('upload_dir', $upload_dir_filter);

    if (isset($upload_result['error'])) {
        wp_send_json_error(['error' => $upload_result['error']], 400);
    }

    $destination = isset($upload_result['file']) ? (string) $upload_result['file'] : '';
    if ($destination === '' || !file_exists($destination)) {
        wp_send_json_error(['error' => __('Failed to store the uploaded file.', 'chameflow-ai')], 500);
    }

    $file_data = [
        'reference'    => $reference,
        'original_name'=> $original_name,
        'filepath'     => $destination,
        'mime_type'    => $expected_mime,
        'file_ext'     => $extension,
        'size'         => $file_size,
        'uploaded_at'  => time(),
        'expires_at'   => time() + (3 * DAY_IN_SECONDS),
        'user_id'      => get_current_user_id(),
        'lesson_id'    => $lesson_id,
        'subject_id'   => $subject_id,
        'sha256'       => $file_sha256,
        'use_gemini_direct' => true,
    ];

    set_transient($reference, $file_data, 3 * DAY_IN_SECONDS);
    add_user_meta(get_current_user_id(), 'chamelearn_ai_file_reference', $reference, false);

    if ($lesson_id && function_exists('chamelearn_store_lesson_source')) {
        chamelearn_store_lesson_source($lesson_id, [
            'file_reference' => $reference,
            'file_source' => 'file',
            'original_file' => [
                'name' => $original_name,
                'size' => $file_size,
                'type' => $file['type'] ?? $mime,
                'mime' => $mime,
                'file_ext' => $extension,
                'sha256' => $file_sha256,
            ],
            'filepath' => $destination,
            'mime_type' => $mime,
        ]);
    }

    wp_send_json_success([
        'file_reference' => $reference,
        'filename'       => $original_name,
        'size'           => $file_size,
        'mime_type'      => $expected_mime,
        'file_ext'       => $extension,
        'use_gemini_direct' => true,
        'message'        => __('File uploaded. It will be sent as-is to Google Gemini when you generate a lesson section.', 'chameflow-ai'),
    ]);
}
add_action('wp_ajax_chamelearn_upload_file', 'chamelearn_upload_file');

/**
 * Resolve a temporary AI file reference and enforce ownership.
 *
 * @param string $file_reference File reference.
 * @return array<string,mixed>|WP_Error
 */
function chamelearn_get_file_reference($file_reference) {
    $file_reference = sanitize_key($file_reference);
    if (empty($file_reference) || strpos($file_reference, 'chamelearn_ai_') !== 0) {
        return new WP_Error('invalid_reference', __('Invalid file reference.', 'chameflow-ai'));
    }

    $data = get_transient($file_reference);
    if (!is_array($data) || empty($data['filepath'])) {
        return new WP_Error('expired_reference', __('The uploaded file has expired. Please upload it again.', 'chameflow-ai'));
    }

    if (!empty($data['expires_at']) && (int) $data['expires_at'] < time()) {
        chamelearn_delete_file_reference($file_reference);
        return new WP_Error('expired_reference', __('The uploaded file has expired. Please upload it again.', 'chameflow-ai'));
    }

    if (!is_user_logged_in() || (int) ($data['user_id'] ?? 0) !== get_current_user_id()) {
        return new WP_Error('forbidden_reference', __('You do not have access to this file.', 'chameflow-ai'));
    }

    if (!file_exists($data['filepath'])) {
        delete_transient($file_reference);
        return new WP_Error('missing_file', __('The uploaded file is no longer available.', 'chameflow-ai'));
    }

    return $data;
}

/**
 * Delete a temporary AI file and its reference.
 *
 * @param string $file_reference File reference.
 * @param int    $user_id Optional owner user ID.
 * @return bool
 */
function chamelearn_delete_file_reference($file_reference, $user_id = 0) {
    $file_reference = sanitize_key($file_reference);
    $data = get_transient($file_reference);

    if ($data && (!empty($data['filepath']))) {
        if (!$user_id || (int) ($data['user_id'] ?? 0) === (int) $user_id) {
            wp_delete_file($data['filepath']);
        }
    }

    delete_transient($file_reference);
    if ($user_id) {
        delete_user_meta($user_id, 'chamelearn_ai_file_reference', $file_reference);
    }
    return true;
}

/**
 * Remove temporary AI files belonging to a deleted WordPress user.
 *
 * @param int $user_id User ID.
 */
function chamelearn_delete_user_ai_files($user_id) {
    $references = get_user_meta($user_id, 'chamelearn_ai_file_reference', false);
    foreach ($references as $reference) {
        chamelearn_delete_file_reference($reference, $user_id);
    }
    delete_user_meta($user_id, 'chamelearn_ai_file_reference');
}
add_action('delete_user', 'chamelearn_delete_user_ai_files');


/**
 * Daily cleanup: remove temporary AI files whose three-day period has passed.
 */
function chamelearn_cleanup_expired_ai_files() {
    $users = get_users(array(
        'meta_key' => 'chamelearn_ai_file_reference', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small daily cleanup.
        'fields'   => 'ID',
    ));
    foreach ($users as $user_id) {
        foreach (get_user_meta($user_id, 'chamelearn_ai_file_reference', false) as $reference) {
            $data = get_transient($reference);
            if (!is_array($data) || (!empty($data['expires_at']) && (int) $data['expires_at'] < time())) {
                if (is_array($data) && !empty($data['filepath'])) {
                    wp_delete_file($data['filepath']);
                }
                delete_transient($reference);
                delete_user_meta($user_id, 'chamelearn_ai_file_reference', $reference);
            }
        }
    }
}
add_action('chamelearn_daily_cleanup', 'chamelearn_cleanup_expired_ai_files');
add_action('init', function () {
    if (!wp_next_scheduled('chamelearn_daily_cleanup')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'chamelearn_daily_cleanup');
    }
});
register_deactivation_hook(CHAMELEARN_FILE, function () {
    wp_clear_scheduled_hook('chamelearn_daily_cleanup');
});
