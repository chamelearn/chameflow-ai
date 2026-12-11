<?php
/**
 * ChameFlow AI - Lesson Editor Backend
 * 
 * Edit lessons and save interactions
 * Core fix: prevent wp_kses_post from corrupting exercise JSON data
 * Enforce actual subject_id from database before any save
 * Fix: unify logical_key between save and read operations
 * 
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

// ================================================
// Permission verification functions
// ================================================
function chamelearn_verify_teacher_access() {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('You must log in.', 'chameflow-ai')], 401);
        return false;
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('Only teachers can edit.', 'chameflow-ai')], 403);
        return false;
    }
    return true;
}

// ================================================
// Unified helper function: extract video key
// ================================================
function chamelearn_extract_video_key($url) {
    if (empty($url)) return null;
    if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $url, $m)) return 'yt_' . $m[1];
    if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $m)) return 'vm_' . $m[1];
    if (preg_match('/\/wp-content\/uploads\/[^\/]+\/([^\/]+\.(mp4|webm|ogg|mov))$/i', $url, $m)) return 'local_' . md5($m[1]);
    $parts = wp_parse_url($url);
    if ($parts && isset($parts['path'])) {
        $filename = basename($parts['path']);
        if ($filename && strpos($filename, '.') !== false) return 'local_' . md5($filename);
    }
    return null;
}


/**
 * Store lesson-owned source-file metadata in WordPress post meta.
 * This is Free's own persistence layer; it does not depend on any paid runtime.
 */
function chamelearn_store_lesson_source($lesson_id, $context) {
    $lesson_id = absint($lesson_id);
    if (!$lesson_id || !is_array($context)) return;
    $existing = chamelearn_get_lesson_source($lesson_id);
    $safe = [
        'file_reference' => sanitize_key($context['file_reference'] ?? ($existing['file_reference'] ?? '')),
        'file_source' => sanitize_key($context['file_source'] ?? ($existing['file_source'] ?? 'file')),
        'filepath' => sanitize_text_field($context['filepath'] ?? ($existing['filepath'] ?? '')),
        'mime_type' => sanitize_mime_type($context['mime_type'] ?? ($existing['mime_type'] ?? 'application/octet-stream')),
        'original_file' => is_array($context['original_file'] ?? null) ? map_deep($context['original_file'], 'sanitize_text_field') : (is_array($existing['original_file'] ?? null) ? $existing['original_file'] : []),
    ];
    if (empty($safe['file_reference'])) {
        delete_post_meta($lesson_id, '_chameflow_ai_source_context');
        return;
    }
    update_post_meta($lesson_id, '_chameflow_ai_source_context', $safe);
}

function chamelearn_get_lesson_source($lesson_id) {
    $lesson_id = absint($lesson_id);
    if (!$lesson_id) return [];
    $context = get_post_meta($lesson_id, '_chameflow_ai_source_context', true);
    return is_array($context) ? $context : [];
}

function chamelearn_clear_lesson_source($lesson_id) {
    $lesson_id = absint($lesson_id);
    if ($lesson_id) delete_post_meta($lesson_id, '_chameflow_ai_source_context');
}

/** Detach the source file from a teacher-owned lesson. */
function chamelearn_detach_lesson_file() {
    if (!chamelearn_verify_teacher_access()) return;
    if (!wp_verify_nonce(isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
    }
    $lesson_id = absint(wp_unslash($_POST['lesson_id'] ?? 0));
    if (!$lesson_id) wp_send_json_error(['message' => __('Lesson ID is required.', 'chameflow-ai')], 400);
    global $wpdb;
    $owner_cache_key = 'lesson_owner_' . $lesson_id;
    $owner = wp_cache_get($owner_cache_key, 'chameflow_ai');
    if (false === $owner) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- ChameFlow AI owns this custom table and requires an authoritative ownership check.
        $owner = (int) $wpdb->get_var($wpdb->prepare("SELECT teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id));
        wp_cache_set($owner_cache_key, $owner, 'chameflow_ai');
    }
    $owner = (int) $owner;
    if (!$owner || ($owner !== get_current_user_id() && !current_user_can('manage_options'))) {
        wp_send_json_error(['message' => __('You do not have permission to modify this lesson.', 'chameflow-ai')], 403);
    }
    $context = chamelearn_get_lesson_source($lesson_id);
    if (!empty($context['file_reference']) && function_exists('chamelearn_delete_file_reference')) {
        chamelearn_delete_file_reference($context['file_reference'], get_current_user_id());
    }
    chamelearn_clear_lesson_source($lesson_id);
    wp_send_json_success(['message' => __('Source file detached.', 'chameflow-ai')]);
}
add_action('wp_ajax_chamelearn_detach_lesson_file', 'chamelearn_detach_lesson_file');
// Backward-compatible AJAX action alias; callback remains fully prefixed.
add_action('wp_ajax_chameflow_detach_lesson_file', 'chamelearn_detach_lesson_file');

// ================================================
// Save individual section (secured and fixed to prevent JSON corruption)
// ================================================
if (!function_exists('chamelearn_collapse_duplicate_interactions')) {
    /**
     * One row per section per lesson. Every reader and the save path agree on the newest
     * row by id, so older copies of the same section are deleted here instead of being
     * left to reappear if the newest row is ever removed.
     */
    function chamelearn_collapse_duplicate_interactions($lesson_id, $logical_key) {
        global $wpdb;
        $table = $wpdb->prefix . 'sm_interactions';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $newest = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE lesson_id = %d AND logical_key = %s ORDER BY id DESC LIMIT 1",
            $lesson_id, $logical_key
        ));
        if (!$newest) return 0;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE lesson_id = %d AND logical_key = %s AND id <> %d",
            $lesson_id, $logical_key, $newest
        ));
    }
}

function chamelearn_save_interaction() {
    if (!chamelearn_verify_teacher_access()) return;
    if (!wp_verify_nonce(isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    }

    $lesson_id = absint(wp_unslash($_POST['lesson_id'] ?? 0));
    $provided_subject_id = absint(wp_unslash($_POST['subject_id'] ?? 0));
    $video_url = sanitize_url(wp_unslash($_POST['video_url'] ?? ''));
    
    if (!$lesson_id && $video_url && $provided_subject_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'sm_lessons';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sm_interactions WHERE teacher_id = %d AND video_url = %s AND subject_id = %d",
            get_current_user_id(), $video_url, $provided_subject_id
        ));
        if (!$existing) {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $wpdb->insert($table, [
                'teacher_id' => get_current_user_id(),
                'subject_id' => $provided_subject_id,
                'title' => __('New interactive lesson', 'chameflow-ai'),
                'video_url' => $video_url,
                'status' => 'draft',
                'created_at' => current_time('mysql')
            ]);
            $lesson_id = $wpdb->insert_id;
        } else {
            $lesson_id = $existing;
        }
    }

    if (!$lesson_id) wp_send_json_error(['message' => __('Lesson ID is required.', 'chameflow-ai')]);

    $raw_content = wp_unslash($_POST['content'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Content is subsequently validated as JSON or passed through wp_kses_post().
    $logical_key = sanitize_text_field(wp_unslash($_POST['logical_key'] ?? ''));
    $type = sanitize_text_field(wp_unslash($_POST['type'] ?? ''));

    // Core fix: check if logical_key contains 'exercises'
    if (strpos($logical_key, 'exercises') !== false) {
        // If it's an exercises section, verify it's valid JSON and save as-is
        $decoded = json_decode($raw_content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $content = $raw_content; // Preserve JSON 100% intact
        } else {
            // If not valid JSON (rare case), sanitize as plain text
            $content = sanitize_textarea_field($raw_content);
        }
    } else {
        // For other sections (summary, explanation, concepts...) use safe HTML sanitization as usual to preserve features
        $content = wp_kses_post($raw_content);
    }

    global $wpdb;
    
    // Maximum protection: enforce actual subject_id from database
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $actual_subject_id = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT subject_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
    ));
    
    $subject_id = $actual_subject_id ? $actual_subject_id : $provided_subject_id;

    if ($lesson_id) {
        $lesson_owner = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
        ));
        if (!$lesson_owner || ($lesson_owner !== get_current_user_id() && !current_user_can('manage_options'))) {
            wp_send_json_error(['message' => __('You do not have permission to modify this lesson.', 'chameflow-ai')], 403);
        }
    }

    if (!$content || !$logical_key || !$subject_id) {
        wp_send_json_error(['message' => __('Missing data (content, key, or subject ID).', 'chameflow-ai')]);
    }

    $table = $wpdb->prefix . 'sm_interactions';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    // The write must land on the row the readers read: the newest row for this lesson and key.
    // Picking the first match let a save update an old row while every screen kept showing the
    // newest one, so the teacher saw a success message and nothing changed. The key is
    // (lesson_id, logical_key) alone: subject_id is derived per writer and older rows carry a
    // different value, so including it makes the lookup miss and inserts a duplicate instead.
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}sm_interactions WHERE lesson_id = %d AND logical_key = %s ORDER BY id DESC LIMIT 1",
        $lesson_id, $logical_key
    ));

    $current_time = current_time('mysql');
    if ($existing) {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $wpdb->update($table, ['content' => $content, 'updated_at' => $current_time], ['id' => $existing]);
        if (function_exists('chamelearn_collapse_duplicate_interactions')) {
            chamelearn_collapse_duplicate_interactions($lesson_id, $logical_key);
        }
        wp_send_json_success(['message' => __('Updated', 'chameflow-ai'), 'interaction_id' => $existing, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id]);
    } else {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $wpdb->insert($table, [
            'lesson_id' => $lesson_id,
            'type' => $type,
            'content' => $content,
            'logical_key' => $logical_key,
            'subject_id' => $subject_id,
            'created_at' => $current_time,
            'updated_at' => $current_time
        ]);
        if (function_exists('chamelearn_collapse_duplicate_interactions')) {
            chamelearn_collapse_duplicate_interactions($lesson_id, $logical_key);
        }
        wp_send_json_success(['message' => __('Created', 'chameflow-ai'), 'interaction_id' => $wpdb->insert_id, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id]);
    }
}
add_action('wp_ajax_chamelearn_save_interaction', 'chamelearn_save_interaction');

// ================================================
// Save complete lesson state (secured)
// ================================================
function chamelearn_save_state() {
    if (!wp_verify_nonce(isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    }
    if (!chamelearn_verify_teacher_access()) return;

    // lessonData is structured JSON and may contain lesson HTML; sanitize each decoded field below.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Structured JSON is decoded first so nested lesson data can be sanitized without corrupting its JSON structure.
    $raw_lesson_data = isset($_POST['lessonData']) ? wp_unslash($_POST['lessonData']) : '';
    $data = json_decode($raw_lesson_data, true);
    if (!is_array($data) || !isset($data['lesson_id'])) {
        wp_send_json_error(['message' => __('Invalid data.', 'chameflow-ai')], 400);
    }
    $data['lesson_id'] = absint($data['lesson_id']);
    $data['subject_id'] = absint($data['subject_id'] ?? 0);
    $data['title'] = sanitize_text_field($data['title'] ?? '');
    $data['status'] = in_array($data['status'] ?? '', ['draft', 'published'], true) ? $data['status'] : 'draft';
    $data['video_url'] = esc_url_raw($data['video_url'] ?? '');
    $data['main_text'] = wp_kses_post($data['main_text'] ?? '');
    $data['section_order'] = is_array($data['section_order'] ?? null)
        ? array_values(array_filter(array_map('sanitize_key', $data['section_order'])))
        : [];
    $data['section_visibility'] = is_array($data['section_visibility'] ?? null)
        ? array_map('rest_sanitize_boolean', $data['section_visibility'])
        : [];


    global $wpdb;
    $lesson_id = (int) $data['lesson_id'];
    $provided_subject_id = (int) ($data['subject_id'] ?? 0);
    $video_url = sanitize_url($data['video_url'] ?? '');

    // Enforce actual subject_id
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $actual_subject_id = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT subject_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
    ));
    $subject_id = $actual_subject_id ? $actual_subject_id : $provided_subject_id;

    $lesson_owner = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
    ));
    if (!$lesson_owner || ($lesson_owner !== get_current_user_id() && !current_user_can('manage_options'))) {
        wp_send_json_error(['message' => __('You do not have permission to modify this lesson.', 'chameflow-ai')], 403);
    }

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $wpdb->update($wpdb->prefix . 'sm_lessons', [
        'title' => $data['title'],
        'status' => $data['status'],
        'video_url' => $video_url,
        'updated_at' => current_time('mysql')
    ], ['id' => $lesson_id]);

    update_post_meta($lesson_id, '_sm_main_text', $data['main_text']);
    update_post_meta($lesson_id, '_sm_section_order', $data['section_order']);
    update_post_meta($lesson_id, '_sm_section_visibility', $data['section_visibility']);

    if (!empty($data['file_reference'])) {
        chamelearn_store_lesson_source($lesson_id, [
            'file_reference' => $data['file_reference'],
            'file_source' => $data['file_source'] ?? 'file',
            'original_file' => is_array($data['original_file'] ?? null) ? $data['original_file'] : [],
        ]);
    } elseif (($data['file_source'] ?? 'text') === 'text') {
        chamelearn_clear_lesson_source($lesson_id);
    }

    foreach ($data['sections'] ?? [] as $logical_key => $content) {
        // Apply the same smart logic here too
        if (strpos($logical_key, 'exercises') !== false) {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $items_now = (isset($decoded['exercises']) && is_array($decoded['exercises'])) ? $decoded['exercises'] : $decoded;
                $settings_now = (isset($decoded['settings']) && is_array($decoded['settings'])) ? $decoded['settings'] : null;
                $items_now = map_deep($items_now, 'sanitize_text_field');
                if (function_exists('chamelearn_merge_edited_items')) {
                    $items_now = chamelearn_merge_edited_items($lesson_id, $items_now);
                }
                $safe_content = (null === $settings_now)
                    ? wp_json_encode(array_values($items_now))
                    : wp_json_encode(['exercises' => array_values($items_now), 'settings' => $settings_now]);
            } else {
                $safe_content = sanitize_textarea_field($content);
            }
        } else {
            $safe_content = wp_kses_post($content);
        }

        /* One row per section per lesson, the same row the readers show.
           This used to be a REPLACE with a hardcoded type of "custom". The table's only unique
           key is the auto-increment id, so a REPLACE that carries no id never collides with the
           row it means to overwrite: it inserts a new one. A section edited once through Save
           Changes and once through Save Lesson therefore ended up as two rows holding the same
           text, and every further save added another. This finds the newest row for the lesson
           and key, updates it in place, keeps the type it already had, and collapses any
           duplicates an earlier build left behind. */
        $cl_key = sanitize_text_field($logical_key);
        $cl_tbl = $wpdb->prefix . 'sm_interactions';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $cl_row = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $cl_tbl WHERE lesson_id = %d AND logical_key = %s ORDER BY id DESC LIMIT 1",
            $lesson_id, $cl_key
        ));
        if ($cl_row) {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $wpdb->update($cl_tbl, ['content' => $safe_content, 'updated_at' => current_time('mysql')], ['id' => (int) $cl_row]);
        } else {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $wpdb->insert($cl_tbl, [
                'lesson_id' => $lesson_id,
                'type' => 'custom',
                'content' => $safe_content,
                'logical_key' => $cl_key,
                'subject_id' => $subject_id,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            ]);
        }
        if (function_exists('chamelearn_collapse_duplicate_interactions')) {
            chamelearn_collapse_duplicate_interactions($lesson_id, $cl_key);
        }
    }

    if (($data['status'] ?? 'draft') === 'published' && $video_url) {
        $video_key = chamelearn_extract_video_key($video_url);
        if ($video_key) {
            wp_send_json_success([
                'message' => __('Saved and published successfully', 'chameflow-ai'),
                'video_key' => $video_key,
                'lesson_data' => [
                    'lesson_id' => $lesson_id,
                    'subject_id' => $subject_id,
                    'title' => $data['title'],
                    'status' => 'published',
                    'video_url' => $video_url
                ]
            ]);
            return;
        }
    }

    wp_send_json_success(['message' => __('Saved', 'chameflow-ai'), 'subject_id' => $subject_id]);
}
add_action('wp_ajax_chamelearn_save_state', 'chamelearn_save_state');

// ================================================
// Load all lesson sections (added subject_id to response)
// ================================================
function chamelearn_load_interactions() {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')], 401);
    }
    if (!wp_verify_nonce(isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    }
    $lesson_id = absint(wp_unslash($_GET['lesson_id'] ?? 0));
    if (!$lesson_id) wp_send_json_error(['message' => __('Lesson ID is required.', 'chameflow-ai')]);

    global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $interactions = $wpdb->get_results($wpdb->prepare(
        "SELECT id, type, content, logical_key FROM {$wpdb->prefix}sm_interactions WHERE lesson_id = %d ORDER BY created_at ASC",
        $lesson_id
    ), ARRAY_A);

    // One row per section, newest by id, for the teacher too. The save path updates the
    // newest row by id, while this list is ordered by created_at and the client unshifts each
    // row, so a lesson holding two rows for one section displayed the older one: the teacher
    // saw "Section saved successfully" and the card kept the old text. Picking the row by id
    // here makes the screen read the row the writer writes.
    $newest_by_key = array();
    foreach ($interactions as $row) {
        $k = (string) ($row['logical_key'] ?? '');
        if ($k === '') continue;
        if (!isset($newest_by_key[$k]) || (int) $row['id'] > (int) $newest_by_key[$k]['id']) $newest_by_key[$k] = $row;
    }
    $interactions = array_values($newest_by_key);

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $lesson = $wpdb->get_row($wpdb->prepare(
        "SELECT title, status, subject_id, video_url, teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
    ), ARRAY_A);

    $lesson_source = [];
    if (is_user_logged_in() && current_user_can('edit_posts') && $lesson && ((int)($lesson['teacher_id'] ?? 0) === get_current_user_id() || current_user_can('manage_options'))) {
        $lesson_source = chamelearn_get_lesson_source($lesson_id);
    }

    $section_order = get_post_meta($lesson_id, '_sm_section_order', true);
    $section_visibility = get_post_meta($lesson_id, '_sm_section_visibility', true);
    $main_text = get_post_meta($lesson_id, '_sm_main_text', true);

    wp_send_json_success([
        'interactions' => $interactions,
        'lesson_title' => $lesson['title'] ?? '',
        'lesson_status' => $lesson['status'] ?? 'draft',
        'video_url' => $lesson['video_url'] ?? '',
        'subject_id' => (int)($lesson['subject_id'] ?? 0),
        'section_order' => is_array($section_order) ? $section_order : [],
        'section_visibility' => is_array($section_visibility) ? $section_visibility : [],
        'main_text' => $main_text,
        'file_reference' => $lesson_source['file_reference'] ?? '',
        'file_source' => $lesson_source['file_source'] ?? 'text',
        'original_file' => $lesson_source['original_file'] ?? null
    ]);
}
add_action('wp_ajax_chamelearn_load_interactions', 'chamelearn_load_interactions');

// ================================================
// Find lesson by video ID
// ================================================
function chamelearn_find_by_video() {
    if (!wp_verify_nonce(isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    }
    
    if (!is_user_logged_in()) {
        wp_send_json_success(['found' => false]);
    }

    $video_id = sanitize_text_field(wp_unslash($_GET['video_id'] ?? ''));
    if (empty($video_id)) wp_send_json_error(['message' => __('Video ID is required.', 'chameflow-ai')]);
    
    global $wpdb;
    $lessons_table = $wpdb->prefix . 'sm_lessons';
    
    $search_id = $video_id;
    if (strpos($video_id, 'yt_') === 0) $search_id = substr($video_id, 3);
    elseif (strpos($video_id, 'vm_') === 0) $search_id = substr($video_id, 3);
    elseif (strpos($video_id, 'local_') === 0) $search_id = substr($video_id, 7);
    
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $lesson = $wpdb->get_row($wpdb->prepare(
        "SELECT id, subject_id, title, status, video_url 
         FROM {$wpdb->prefix}sm_lessons 
         WHERE video_url LIKE %s AND status = 'published' 
         ORDER BY created_at DESC 
         LIMIT 1",
        '%' . $wpdb->esc_like($search_id) . '%'
    ));
    
    if (!$lesson) {
        wp_send_json_success(['found' => false]);
    }

    $user_id = get_current_user_id();
    if (!current_user_can('edit_posts')) {
        $subject_id = (int) $lesson->subject_id;
        $course = function_exists('chamelearn_get_course_details') ? chamelearn_get_course_details($subject_id) : null;
        // A lesson created on a normal post or page has no LMS course behind it, so
        // there is nothing to enrol in and the old check hid it from every student.
        if ($course && !ChameLearn_LMS_Bridge::is_subject_accessible_to_user($user_id, $subject_id)) {
            wp_send_json_success(['found' => false]);
        }
    }
    
    wp_send_json_success([
        'found' => true,
        'lesson_id' => $lesson->id,
        'subject_id' => (int)$lesson->subject_id,
        'title' => $lesson->title,
        'status' => $lesson->status,
        'video_url' => $lesson->video_url
    ]);
}
add_action('wp_ajax_chamelearn_find_by_video', 'chamelearn_find_by_video');

// ================================================
// Load published lessons cache
// ================================================
function chamelearn_load_cache() {
    if (!chamelearn_verify_teacher_access()) return;
    if (!wp_verify_nonce(isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
    }
    global $wpdb;
    $lessons_table = $wpdb->prefix . 'sm_lessons';
    
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $lessons = $wpdb->get_results("
        SELECT id, subject_id, title, video_url, status 
        FROM {$wpdb->prefix}sm_lessons 
        WHERE status = 'published' 
        ORDER BY created_at DESC", ARRAY_A);
    
    $cache = [];
    foreach ($lessons as $lesson) {
        $video_key = chamelearn_extract_video_key($lesson['video_url']);
        if ($video_key) {
            $cache[$video_key] = [
                'lesson_id' => $lesson['id'],
                'subject_id' => (int)$lesson['subject_id'],
                'title' => $lesson['title'],
                'status' => $lesson['status'],
                'video_url' => $lesson['video_url']
            ];
        }
    }
    
    wp_send_json_success($cache);
}
add_action('wp_ajax_chamelearn_load_cache', 'chamelearn_load_cache');

// ================================================
// Load lesson title and status
// ================================================
function chamelearn_load_title_status() {
    if (!chamelearn_verify_teacher_access()) return;
    if (!wp_verify_nonce(isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    }
    $lesson_id = absint(wp_unslash($_GET['lesson_id'] ?? 0));
    if (!$lesson_id) wp_send_json_error(['message' => 'Lesson ID required.']);
    global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $lesson = $wpdb->get_row($wpdb->prepare(
        "SELECT title, status, video_url, subject_id, teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id
    ), ARRAY_A);
    if (!$lesson) wp_send_json_error(['message' => 'Lesson not found.']);
    if ((int) ($lesson['teacher_id'] ?? 0) !== get_current_user_id() && !current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to access this lesson.', 'chameflow-ai')], 403);
    }
    wp_send_json_success([
        'title' => $lesson['title'], 
        'status' => $lesson['status'],
        'video_url' => $lesson['video_url'] ?? '',
        'subject_id' => (int)($lesson['subject_id'] ?? 0)
    ]);
}
add_action('wp_ajax_chamelearn_load_title_status', 'chamelearn_load_title_status');

// ================================================
// Delete lesson
// ================================================
function chamelearn_delete_lesson() {
    if (!wp_verify_nonce(isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '', 'chamelearn_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
        return;
    }
    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('You do not have permission to delete this lesson.', 'chameflow-ai')], 403);
        return;
    }
    
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Value is converted to an integer immediately.
    $lesson_id = isset($_POST['lesson_id']) ? (int) wp_unslash($_POST['lesson_id']) : 0;
    if (!$lesson_id) wp_send_json_error(['message' => __('Invalid lesson ID.', 'chameflow-ai')], 400);
    
    global $wpdb;
    $lessons_table = $wpdb->prefix . 'sm_lessons';
    
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $lesson = $wpdb->get_row($wpdb->prepare("SELECT id, teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id));
    if (!$lesson) wp_send_json_error(['message' => __('Lesson not found.', 'chameflow-ai')], 404);
    if ($lesson->teacher_id != get_current_user_id() && !current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to delete this lesson.', 'chameflow-ai')], 403);
    }
    
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $wpdb->delete($wpdb->prefix . 'sm_interactions', ['lesson_id' => $lesson_id], ['%d']);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $wpdb->delete($lessons_table, ['id' => $lesson_id], ['%d']);
    
    delete_post_meta($lesson_id, '_sm_section_order');
    delete_post_meta($lesson_id, '_sm_section_visibility');
    delete_post_meta($lesson_id, '_sm_main_text');
    
    wp_send_json_success(['message' => __('Lesson deleted successfully!', 'chameflow-ai'), 'lesson_id' => $lesson_id]);
}
add_action('wp_ajax_chamelearn_delete_lesson', 'chamelearn_delete_lesson');

// ================================================
// Create lesson from video
// ================================================
function chamelearn_create_from_video() {
    if (!wp_verify_nonce(isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '', 'chamelearn_nonce')) wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    if (!is_user_logged_in() || !current_user_can('edit_posts')) wp_send_json_error(['message' => 'Unauthorized.'], 403);
    
    $data = wp_parse_args(wp_unslash($_POST), ['video_url' => '', 'subject_id' => 0, 'page_title' => '']);
    $video_url = esc_url_raw($data['video_url']);
    $subject_id = (int) $data['subject_id'];
    $page_title = sanitize_text_field($data['page_title']);
    
    if (!$video_url || !$subject_id) wp_send_json_error(['message' => 'Video URL and subject are required.']);
    
    global $wpdb;
    $lessons_table = $wpdb->prefix . 'sm_lessons';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}sm_lessons WHERE teacher_id = %d AND video_url = %s AND subject_id = %d",
        get_current_user_id(), $video_url, $subject_id
    ));
    
    if ($existing) {
        wp_send_json_success(['lesson_id' => $existing, 'message' => 'Lesson already exists.', 'created_new' => false]);
    }
    
    $current_time = current_time('mysql', true);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $inserted = $wpdb->insert($lessons_table, [
        'teacher_id' => get_current_user_id(),
        'subject_id' => $subject_id,
        'title' => $page_title ? $page_title : __('Interactive lesson', 'chameflow-ai'),
        'video_url' => $video_url,
        'status' => 'draft',
        'created_at' => $current_time,
        'updated_at' => $current_time
    ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s']);
    
    if (!$inserted) wp_send_json_error(['message' => 'Failed to create lesson.']);
    
    wp_send_json_success(['lesson_id' => $wpdb->insert_id, 'message' => 'Interactive lesson created successfully.', 'created_new' => true]);
}
add_action('wp_ajax_chamelearn_create_from_video', 'chamelearn_create_from_video');

// ================================================
// Get teacher subjects
// ================================================
function chamelearn_get_teacher_subjects() {
    if (!wp_verify_nonce(isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '', 'chamelearn_nonce')) wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')]);
    if (!is_user_logged_in() || !current_user_can('edit_posts')) wp_send_json_error(['message' => 'Unauthorized.'], 403);
    
    global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
    $subjects = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}sm_subjects ORDER BY name", ARRAY_A);
    
    if (!$subjects || empty($subjects)) {
        $terms = get_terms(['taxonomy' => 'category', 'hide_empty' => false, 'number' => 100]);
        if (!is_wp_error($terms) && !empty($terms)) {
            $subjects = array_map(function($term) {
                return ['id' => $term->term_id, 'name' => $term->name];
            }, $terms);
        } else {
            $default_subject = __('General', 'chameflow-ai');
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $subject_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sm_subjects WHERE name = %s", $default_subject));
            if (!$subject_id) {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $wpdb->insert("{$wpdb->prefix}sm_subjects", ['name' => $default_subject], ['%s']);
                $subject_id = $wpdb->insert_id;
            }
            $subjects = [['id' => $subject_id, 'name' => $default_subject]];
        }
    }
    wp_send_json_success($subjects);
}
add_action('wp_ajax_chamelearn_get_teacher_subjects', 'chamelearn_get_teacher_subjects');
