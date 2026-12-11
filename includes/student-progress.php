<?php
// phpcs:ignoreFile
/**
 * ChameFlow AI - Student Progress Tracker
 *
 * Central file for tracking student progress with full data isolation
 * between subjects.
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

add_action('init', 'chamelearn_create_progress_tables');
function chamelearn_create_progress_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    
    $progress_table = $wpdb->prefix . 'sm_student_progress';
    $sql_progress = "CREATE TABLE IF NOT EXISTS {$progress_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        learner_id bigint(20) NOT NULL DEFAULT 0,
        lesson_id bigint(20) NOT NULL,
        subject_id bigint(20) NOT NULL,
        completed_sections longtext,
        section_scores longtext,
        last_accessed datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_lesson (user_id, learner_id, lesson_id),
        KEY subject_id (subject_id),
        KEY user_id (user_id),
        KEY learner_id (learner_id)
    ) {$charset_collate};";
    
    $scores_table = $wpdb->prefix . 'sm_exercise_scores';
    $sql_scores = "CREATE TABLE IF NOT EXISTS {$scores_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        learner_id bigint(20) NOT NULL DEFAULT 0,
        session_id varchar(100) NOT NULL,
        lesson_id bigint(20) NOT NULL,
        subject_id bigint(20) NOT NULL,
        exercise_title varchar(255) NOT NULL,
        score_correct int(11) NOT NULL,
        score_total int(11) NOT NULL,
        score_percentage int(11) NOT NULL,
        xp_earned int(11) DEFAULT 0,
        answers longtext,
        completed_at datetime NOT NULL,
        is_first_attempt tinyint(1) DEFAULT 1,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY learner_id (learner_id),
        KEY lesson_id (lesson_id),
        KEY subject_id (subject_id),
        KEY session_id (session_id),
        KEY completed_at (completed_at)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_progress);
    dbDelta($sql_scores);

    // A signed-out learner needs its own column and its own key, or every visitor on a site
    // with no LMS would share one row. Added explicitly because dbDelta does not reliably
    // alter a table it did not create in exactly this shape.
    if (get_option('chamelearn_progress_learner_key') !== 'yes') {
        foreach (array($progress_table, $scores_table) as $table_name) {
            $has_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'learner_id'));
            if (!$has_column) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time column addition on a ChameFlow AI-owned table.
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN learner_id bigint(20) NOT NULL DEFAULT 0");
            }
        }
        $index = $wpdb->get_results($wpdb->prepare("SHOW INDEX FROM {$progress_table} WHERE Key_name = %s", 'user_lesson'), ARRAY_A);
        $cols = array();
        foreach ((array) $index as $row) {
            $cols[(int) $row['Seq_in_index']] = $row['Column_name'];
        }
        ksort($cols);
        if (array_values($cols) !== array('user_id', 'learner_id', 'lesson_id')) {
            if (!empty($index)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time index migration on a ChameFlow AI-owned table.
                $wpdb->query("ALTER TABLE {$progress_table} DROP INDEX user_lesson");
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time index migration on a ChameFlow AI-owned table.
            $wpdb->query("ALTER TABLE {$progress_table} ADD UNIQUE KEY user_lesson (user_id, learner_id, lesson_id)");
        }
        update_option('chamelearn_progress_learner_key', 'yes');
    }
}

if (!function_exists('chamelearn_get_lesson_sections_count')) {
    function chamelearn_get_lesson_sections_count($lesson_id) {
        global $wpdb;
        $count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT logical_key) FROM {$wpdb->prefix}sm_interactions WHERE lesson_id = %d AND content != '' AND content IS NOT NULL",
            $lesson_id
        ));
        return max(1, $count);
    }
}

if (!function_exists('chamelearn_calculate_lesson_progress')) {
    function chamelearn_calculate_lesson_progress($user_id, $lesson_id, $subject_id) {
        global $wpdb;
        $total_sections = chamelearn_get_lesson_sections_count($lesson_id);
        $learner_id = function_exists('chamelearn_current_learner_id') ? chamelearn_current_learner_id(false) : 0;
        $progress_record = $wpdb->get_row($wpdb->prepare(
            "SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d",
            $user_id, $learner_id, $lesson_id, $subject_id
        ), ARRAY_A);
        
        $completed_sections = 0;
        $completed_list = [];
        if ($progress_record && !empty($progress_record['completed_sections'])) {
            $decoded = json_decode($progress_record['completed_sections'], true);
            if (is_array($decoded)) {
                $completed_list = $decoded;
                $completed_sections = count($decoded);
            }
        }
        
        $percentage = $total_sections > 0 ? round(($completed_sections / $total_sections) * 100) : 0;
        return [
            'percentage' => min(100, $percentage),
            'completed' => $completed_sections,
            'total' => $total_sections,
            'completed_list' => $completed_list
        ];
    }
}

if (!function_exists('chamelearn_update_student_progress')) {
    function chamelearn_update_student_progress($user_id, $lesson_id, $subject_id) {
        global $wpdb;
        
        if (empty($subject_id)) {
            return false;
        }
        
        $learner_id = function_exists('chamelearn_current_learner_id') ? chamelearn_current_learner_id(false) : 0;
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT completed_sections, section_scores FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d",
            $user_id, $learner_id, $lesson_id, $subject_id
        ), ARRAY_A);
        
        $completed_sections = [];
        if ($existing && !empty($existing['completed_sections'])) {
            $decoded = json_decode($existing['completed_sections'], true);
            if (is_array($decoded)) $completed_sections = $decoded;
        }
        
        $exercise_score = $wpdb->get_row($wpdb->prepare(
            "SELECT score_correct, score_total, score_percentage, xp_earned FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d AND is_first_attempt = 1 ORDER BY completed_at DESC LIMIT 1",
            $user_id, $learner_id, $lesson_id, $subject_id
        ), ARRAY_A);
        
        $section_scores = [];
        if ($existing && !empty($existing['section_scores'])) {
            $decoded = json_decode($existing['section_scores'], true);
            if (is_array($decoded)) $section_scores = $decoded;
        }
        
        if ($exercise_score) {
            $section_scores['exercises'] = [
                'score' => (int)$exercise_score['score_percentage'],
                'correct' => (int)$exercise_score['score_correct'],
                'total' => (int)$exercise_score['score_total'],
                'xp' => (int)$exercise_score['xp_earned']
            ];
        }
        
        if ($existing) {
            $wpdb->update($wpdb->prefix . 'sm_student_progress', [
                'completed_sections' => wp_json_encode($completed_sections),
                'section_scores' => wp_json_encode($section_scores),
                'last_accessed' => current_time('mysql')
            ], ['user_id' => $user_id, 'learner_id' => $learner_id, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id], ['%s', '%s', '%s'], ['%d', '%d', '%d', '%d']);
        } else {
            $wpdb->insert($wpdb->prefix . 'sm_student_progress', [
                'user_id' => $user_id, 'learner_id' => $learner_id, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id,
                'completed_sections' => wp_json_encode($completed_sections),
                'section_scores' => wp_json_encode($section_scores),
                'last_accessed' => current_time('mysql')
            ], ['%d', '%d', '%d', '%d', '%s', '%s', '%s']);
        }
        return true;
    }
}

if (!function_exists('chamelearn_ajax_get_student_progress')) {
    function chamelearn_ajax_get_student_progress() {
        $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
        }
        $user_id = get_current_user_id();
        $learner_id = function_exists('chamelearn_current_learner_id') ? chamelearn_current_learner_id() : 0;
        if (!$user_id && !$learner_id) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        $subject_id = intval($_GET['subject_id'] ?? 0);
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        
        if (!$subject_id || !$lesson_id) {
            wp_send_json_error(['message' => __('Incomplete data.', 'chameflow-ai')]);
        }
        
        global $wpdb;
        $progress_record = $wpdb->get_row($wpdb->prepare(
            "SELECT completed_sections, section_scores FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d", 
            $user_id, $learner_id, $lesson_id, $subject_id
        ), ARRAY_A);
        
        $completed_sections_list = [];
        if ($progress_record && !empty($progress_record['completed_sections'])) {
            $decoded = json_decode($progress_record['completed_sections'], true);
            if (is_array($decoded)) $completed_sections_list = $decoded;
        }
        
        $section_scores = [];
        if ($progress_record && !empty($progress_record['section_scores'])) {
            $decoded = json_decode($progress_record['section_scores'], true);
            if (is_array($decoded)) $section_scores = $decoded;
        }
        
        $total_sections = chamelearn_get_lesson_sections_count($lesson_id);
        $completed_count = count($completed_sections_list);
        $percentage = $total_sections > 0 ? round(($completed_count / $total_sections) * 100) : 0;
        
        $exercises = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND learner_id = %d AND subject_id = %d AND lesson_id = %d ORDER BY completed_at DESC",
            $user_id, $learner_id, $subject_id, $lesson_id
        ), ARRAY_A);
        
        $total_exercises = count($exercises);
        $total_correct = 0; 
        $total_questions = 0;
        foreach ($exercises as $ex) {
            $total_correct += intval($ex['score_correct']);
            $total_questions += intval($ex['score_total']);
        }
        $average_score = $total_questions > 0 ? round(($total_correct / $total_questions) * 100) : 0;
        
        wp_send_json_success([
            'total_exercises' => $total_exercises, 
            'total_correct' => $total_correct,
            'total_questions' => $total_questions, 
            'average_score' => $average_score,
            'section_scores' => $section_scores, 
            'completed_sections_list' => $completed_sections_list,
            'completed_sections' => $completed_count, 
            'total_sections' => $total_sections,
            'progress_percentage' => min(100, $percentage), 
            'exercises' => $exercises
        ]);
    }
    add_action('wp_ajax_chamelearn_get_student_progress', 'chamelearn_ajax_get_student_progress');
    add_action('wp_ajax_nopriv_chamelearn_get_student_progress', 'chamelearn_ajax_get_student_progress');
    }

if (!function_exists('chamelearn_ajax_mark_section_completed')) {
    function chamelearn_ajax_mark_section_completed() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
        }
        $user_id = get_current_user_id();
        $learner_id = function_exists('chamelearn_current_learner_id') ? chamelearn_current_learner_id() : 0;
        if (!$user_id && !$learner_id) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        $lesson_id = intval($_POST['lesson_id'] ?? 0);
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $section_id = sanitize_text_field($_POST['section_id'] ?? '');
        
        if (!$lesson_id || !$section_id || !$subject_id) {
            wp_send_json_error(['message' => __('Incomplete data.', 'chameflow-ai')]);
        }
        
        global $wpdb;
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT completed_sections, section_scores FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d", 
            $user_id, $learner_id, $lesson_id, $subject_id
        ), ARRAY_A);
        
        $completed_sections = [];
        if ($existing && !empty($existing['completed_sections'])) {
            $decoded = json_decode($existing['completed_sections'], true);
            if (is_array($decoded)) $completed_sections = $decoded;
        }
        
        if (!in_array($section_id, $completed_sections)) {
            $completed_sections[] = $section_id;
            
            $section_scores = [];
            if ($existing && !empty($existing['section_scores'])) {
                $decoded = json_decode($existing['section_scores'], true);
                if (is_array($decoded)) $section_scores = $decoded;
            }
            
            $total_sections = chamelearn_get_lesson_sections_count($lesson_id);
            $completed_count = count($completed_sections);
            $new_percentage = $total_sections > 0 ? round(($completed_count / $total_sections) * 100) : 0;
            
            if ($existing) {
                $wpdb->update($wpdb->prefix . 'sm_student_progress', [
                    'completed_sections' => wp_json_encode($completed_sections),
                    'section_scores' => wp_json_encode($section_scores),
                    'last_accessed' => current_time('mysql')
                ], ['user_id' => $user_id, 'learner_id' => $learner_id, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id], ['%s', '%s', '%s'], ['%d', '%d', '%d', '%d']);
            } else {
                $wpdb->insert($wpdb->prefix . 'sm_student_progress', [
                    'user_id' => $user_id, 'learner_id' => $learner_id, 'lesson_id' => $lesson_id, 'subject_id' => $subject_id,
                    'completed_sections' => wp_json_encode($completed_sections),
                    'section_scores' => wp_json_encode($section_scores),
                    'last_accessed' => current_time('mysql')
                ], ['%d', '%d', '%d', '%d', '%s', '%s', '%s']);
            }
            
            wp_send_json_success([
                'message' => __('Recorded.', 'chameflow-ai'), 
                'completed_sections' => $completed_sections,
                'completed_count' => $completed_count, 
                'total_sections' => $total_sections,
                'progress_percentage' => min(100, $new_percentage)
            ]);
            return;
        }
        
        $total_sections = chamelearn_get_lesson_sections_count($lesson_id);
        $completed_count = count($completed_sections);
        $current_percentage = $total_sections > 0 ? round(($completed_count / $total_sections) * 100) : 0;
        
        wp_send_json_success([
            'message' => __('Already recorded.', 'chameflow-ai'), 
            'completed_sections' => $completed_sections,
            'completed_count' => $completed_count, 
            'total_sections' => $total_sections,
            'progress_percentage' => min(100, $current_percentage)
        ]);
    }
    add_action('wp_ajax_chamelearn_mark_section_completed', 'chamelearn_ajax_mark_section_completed');
    add_action('wp_ajax_nopriv_chamelearn_mark_section_completed', 'chamelearn_ajax_mark_section_completed');
    }

if (!function_exists('chamelearn_ajax_save_exercise_score')) {
    function chamelearn_ajax_save_exercise_score() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(['message' => __('Invalid security token.', 'chameflow-ai')], 403);
        }
        $user_id = get_current_user_id();
        $learner_id = function_exists('chamelearn_current_learner_id') ? chamelearn_current_learner_id() : 0;
        if (!$user_id && !$learner_id) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        
        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $raw_score = isset($_POST['score']) ? wp_unslash($_POST['score']) : '{}';
        $score_data = json_decode($raw_score, true);
        if (!is_array($score_data)) {
            wp_send_json_error(['message' => __('Invalid score data.', 'chameflow-ai')], 400);
        }
        $score_data = map_deep($score_data, 'sanitize_text_field');
        
        $lesson_id = intval($score_data['lesson_id'] ?? $_POST['lesson_id'] ?? 0);
        $provided_subject_id = intval($score_data['subject_id'] ?? $_POST['subject_id'] ?? 0);
        
        if (empty($lesson_id)) {
            wp_send_json_error(['message' => __('Save failed: Invalid lesson ID (0).', 'chameflow-ai')]);
            return;
        }
        
        global $wpdb;
        
        $actual_subject_id = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT subject_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d",
            $lesson_id
        ));
        
        if (!$actual_subject_id) {
            wp_send_json_error(['message' => __('Save failed: Lesson not found in database.', 'chameflow-ai')]);
            return;
        }
        
        $subject_id = $actual_subject_id;
        
        if ($provided_subject_id && $provided_subject_id !== $subject_id) {
        }
        
        if (empty($session_id) || empty($score_data)) {
            wp_send_json_error(['message' => __('Invalid data.', 'chameflow-ai')]);
            return;
        }
        
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sm_exercise_scores WHERE session_id = %s AND user_id = %d AND learner_id = %d",
            $session_id, $user_id, $learner_id
        ));
        if ($existing) {
            wp_send_json_success(['message' => __('Score already recorded for this exercise session.', 'chameflow-ai')]);
            return;
        }

        $previous_attempts = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND learner_id = %d AND lesson_id = %d AND subject_id = %d",
            $user_id, $learner_id, $lesson_id, $subject_id
        ));
        $is_first_attempt = $previous_attempts > 0 ? 0 : 1;
        
        $result = $wpdb->insert("{$wpdb->prefix}sm_exercise_scores", [
            'user_id' => $user_id, 
            'learner_id' => $learner_id,
            'session_id' => $session_id, 
            'lesson_id' => $lesson_id, 
            'subject_id' => $subject_id,
            'exercise_title' => sanitize_text_field($score_data['title'] ?? __('Exercise', 'chameflow-ai')),
            'score_correct' => intval($score_data['score']['correct'] ?? 0),
            'score_total' => intval($score_data['score']['total'] ?? 0),
            'score_percentage' => intval($score_data['score']['percentage'] ?? 0),
            'xp_earned' => intval($score_data['xp'] ?? 0),
            'answers' => wp_json_encode($score_data['answers'] ?? []),
            'completed_at' => current_time('mysql'), 
            'is_first_attempt' => $is_first_attempt
        ], ['%d', '%d', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d']);
        
        if ($result) {
            chamelearn_update_student_progress($user_id, $lesson_id, $subject_id);
            wp_send_json_success([
                'message' => __('Score saved successfully.', 'chameflow-ai'), 
                'id' => $wpdb->insert_id, 
                'lesson_id' => $lesson_id, 
                'subject_id' => $subject_id
            ]);
        } else {
            wp_send_json_error(['message' => __('Failed to save to database.', 'chameflow-ai')]);
        }
    }
    add_action('wp_ajax_chamelearn_save_exercise_score', 'chamelearn_ajax_save_exercise_score');
    add_action('wp_ajax_nopriv_chamelearn_save_exercise_score', 'chamelearn_ajax_save_exercise_score');
    }

if (!function_exists('chamelearn_get_lesson_student_count')) {
    function chamelearn_get_lesson_student_count() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'chameflow-ai')], 403);
        }
        global $wpdb;
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        $subject_id = intval($_GET['subject_id'] ?? 0);
        
        if (!$lesson_id) {
            wp_send_json_error(['message' => __('Lesson ID is required.', 'chameflow-ai')]);
        }

        // Only the lesson's own teacher (or a site admin) reads its numbers.
        if (class_exists('ChameLearn_LMS_Access') && !ChameLearn_LMS_Access::user_teaches_lesson(get_current_user_id(), $lesson_id)) {
            wp_send_json_error(['message' => __('This lesson is not yours to read.', 'chameflow-ai')], 403);
        }
        
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $where_subject = $subject_id ? $wpdb->prepare(" AND subject_id = %d", $subject_id) : "";
        
        $student_count = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d AND is_first_attempt = 1" . $where_subject, 
            $lesson_id
        ));
        $total_attempts = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d" . $where_subject, 
            $lesson_id
        ));
        $average_score = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d AND is_first_attempt = 1" . $where_subject, 
            $lesson_id
        ));
        $best_score = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT MAX(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d" . $where_subject, 
            $lesson_id
        ));
        
        wp_send_json_success([
            'student_count' => (int)$student_count, 
            'total_attempts' => (int)$total_attempts,
            'average_score' => $average_score ? round((float)$average_score) : 0,
            'best_score' => $best_score ? round((float)$best_score) : 0
        ]);
    }
    add_action('wp_ajax_chamelearn_get_lesson_student_count', 'chamelearn_get_lesson_student_count');
    }

if (!function_exists('chamelearn_get_lesson_top_students')) {
    function chamelearn_get_lesson_top_students() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'chameflow-ai')], 403);
        }
        global $wpdb;
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        $subject_id = intval($_GET['subject_id'] ?? 0);
        $limit = intval($_GET['limit'] ?? 10);
        
        if (!$lesson_id) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
            wp_send_json_error(['message' => __('Lesson ID is required.', 'chameflow-ai')]);
        }

        // Student names and email addresses leave the server only to the lesson's own teacher.
        if (class_exists('ChameLearn_LMS_Access') && !ChameLearn_LMS_Access::user_teaches_lesson(get_current_user_id(), $lesson_id)) {
            wp_send_json_error(['message' => __('This lesson is not yours to read.', 'chameflow-ai')], 403);
        }
        
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $where_subject = $subject_id ? $wpdb->prepare(" AND s.subject_id = %d", $subject_id) : "";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        
        // The phpcs ignore below belongs outside the SQL string: pasted inside it, it made the
        // query a syntax error, and this endpoint answered every caller with an empty list.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $students = $wpdb->get_results($wpdb->prepare("
            SELECT u.ID, u.display_name, u.user_email, COUNT(s.id) as attempts,
                   ROUND(AVG(s.score_percentage), 2) as average_score, MAX(s.score_percentage) as best_score, SUM(s.xp_earned) as total_xp
            FROM {$wpdb->users} u
            JOIN {$wpdb->prefix}sm_exercise_scores s ON u.ID = s.user_id
            WHERE s.lesson_id = %d AND s.is_first_attempt = 1" . $where_subject . "
            GROUP BY u.ID ORDER BY average_score DESC, total_xp DESC LIMIT %d",
            $lesson_id, $limit
        ), ARRAY_A);
        
        wp_send_json_success(['students' => $students ?: [], 'total' => count($students ?: [])]);
    }
    add_action('wp_ajax_chamelearn_get_lesson_top_students', 'chamelearn_get_lesson_top_students');
}

if (!function_exists('chamelearn_get_student_subject_performance')) {
    function chamelearn_get_student_subject_performance($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        global $wpdb;
        
        $accessible_subjects = function_exists('chamelearn_get_student_accessible_subjects') ? chamelearn_get_student_accessible_subjects($user_id) : [];
        if (empty($accessible_subjects)) return [];
        
        $result = [];
        foreach ($accessible_subjects as $subject) {
            $subject_id = (int)$subject['id'];
            if (empty($subject_id)) continue;
            
            $total_lessons = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE subject_id = %d AND status = 'published'", 
                $subject_id
            ));
            if ($total_lessons == 0) continue;
            
            $lessons = $wpdb->get_results($wpdb->prepare("
                SELECT l.id, l.title,
                       (SELECT COUNT(DISTINCT i.logical_key) FROM {$wpdb->prefix}sm_interactions i WHERE i.lesson_id = l.id AND i.content != '' AND i.content IS NOT NULL) as total_sections
                FROM {$wpdb->prefix}sm_lessons l WHERE l.subject_id = %d AND l.status = 'published'",
                $subject_id
            ), ARRAY_A);
            
            $total_sections_all = 0; 
            $completed_sections_all = 0; 
            $completed_lessons = 0;
            foreach ($lessons as $lesson) {
                $lesson_id = (int)$lesson['id'];
                $total_sections = max(1, (int)$lesson['total_sections']);
                $total_sections_all += $total_sections;
                
                $progress = $wpdb->get_row($wpdb->prepare(
                    "SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND lesson_id = %d AND subject_id = %d", 
                    $user_id, $lesson_id, $subject_id
                ), ARRAY_A);
                
                $completed_sections = 0;
                if ($progress && !empty($progress['completed_sections'])) {
                    $completed_list = json_decode($progress['completed_sections'], true);
                    if (is_array($completed_list)) $completed_sections = count($completed_list);
                }
                $completed_sections_all += min($completed_sections, $total_sections);
                if ($completed_sections >= ($total_sections * 0.8)) $completed_lessons++;
            }
            
            $lesson_progress_percentage = $total_sections_all > 0 ? round(($completed_sections_all / $total_sections_all) * 100) : 0;
            
            $exercise_stats = $wpdb->get_row($wpdb->prepare("
                SELECT COUNT(DISTINCT lesson_id) as lessons_with_exercises, 
                       ROUND(AVG(score_percentage), 2) as average_score, 
                       MAX(score_percentage) as best_score,
                       SUM(score_correct) as total_correct, SUM(score_total) as total_questions, SUM(xp_earned) as total_xp,
                       COUNT(*) as total_exercises_count
                FROM {$wpdb->prefix}sm_exercise_scores 
                WHERE user_id = %d AND subject_id = %d AND is_first_attempt = 1",
                $user_id, $subject_id
            ), ARRAY_A);
            
            $exercises_completed = $exercise_stats ? (int)$exercise_stats['lessons_with_exercises'] : 0;
            $total_exercises_count = $exercise_stats ? (int)$exercise_stats['total_exercises_count'] : 0;
            $success_rate = ($exercise_stats && $exercise_stats['total_questions'] > 0) ? round(($exercise_stats['total_correct'] / $exercise_stats['total_questions']) * 100) : 0;
            $average_score = $exercise_stats ? (float)$exercise_stats['average_score'] : 0;
            
            $overall_progress = round(($lesson_progress_percentage * 0.6) + ($average_score * 0.4));
            $completion_rate = $total_lessons > 0 ? round(($completed_lessons / $total_lessons) * 100) : 0;
            
            $grade = __('Not Started', 'chameflow-ai'); 
            $grade_color = '#94a3b8'; 
            $grade_class = 'grade-not-started';
            if ($overall_progress >= 90) { 
                $grade = __('Excellent', 'chameflow-ai'); 
                $grade_color = '#10b981'; 
                $grade_class = 'grade-excellent'; 
            } elseif ($overall_progress >= 80) { 
                $grade = __('Very Good', 'chameflow-ai'); 
                $grade_color = '#3b82f6'; 
                $grade_class = 'grade-very-good'; 
            } elseif ($overall_progress >= 70) { 
                $grade = __('Good', 'chameflow-ai'); 
                $grade_color = '#8b5cf6'; 
                $grade_class = 'grade-good'; 
            } elseif ($overall_progress >= 60) { 
                $grade = __('Pass', 'chameflow-ai'); 
                $grade_color = '#f59e0b'; 
                $grade_class = 'grade-pass'; 
            } elseif ($overall_progress > 0) { 
                $grade = __('Needs Improvement', 'chameflow-ai'); 
                $grade_color = '#ef4444'; 
                $grade_class = 'grade-needs-work'; 
            }
            
            $rank = function_exists('chamelearn_get_student_rank_in_subject') ? chamelearn_get_student_rank_in_subject($user_id, $subject_id) : null;
            
            $result[] = [
                'subject_id' => $subject_id, 
                'subject_name' => $subject['name'], 
                'subject_thumbnail' => $subject['thumbnail'] ?? '',
                'total_lessons' => $total_lessons, 
                'completed_lessons' => $completed_lessons,
                'completion_rate' => $completion_rate, 
                'success_rate' => $success_rate, 
                'overall_progress' => min(100, $overall_progress),
                'lesson_progress_percentage' => $lesson_progress_percentage, 
                'exercise_success_rate' => $average_score,
                'average_score' => $average_score, 
                'best_score' => $exercise_stats ? (float)$exercise_stats['best_score'] : 0,
                'total_xp' => $exercise_stats ? (int)$exercise_stats['total_xp'] : 0, 
                'total_exercises' => $total_exercises_count, 
                'rank' => $rank,
                'grade' => $grade, 
                'grade_color' => $grade_color, 
                'grade_class' => $grade_class,
            ];
        }
        return $result;
    }
}

if (!function_exists('chamelearn_get_student_top_subjects')) {
    function chamelearn_get_student_top_subjects($user_id = null, $limit = 3) {
        $performance = chamelearn_get_student_subject_performance($user_id);
        usort($performance, function($a, $b) { return $b['overall_progress'] <=> $a['overall_progress']; });
        return array_slice($performance, 0, $limit);
    }
}

if (!function_exists('chamelearn_get_student_focus_subjects')) {
    function chamelearn_get_student_focus_subjects($user_id = null) {
        $performance = chamelearn_get_student_subject_performance($user_id);
        $focus_subjects = [];
        foreach ($performance as $perf) {
            if ($perf['overall_progress'] < 70 && $perf['overall_progress'] > 0) $focus_subjects[] = $perf;
        }
        usort($focus_subjects, function($a, $b) { return $a['overall_progress'] <=> $b['overall_progress']; });
        return $focus_subjects;
    }
}

if (!function_exists('chamelearn_get_student_rank_in_subject')) {
    function chamelearn_get_student_rank_in_subject($user_id, $subject_id) {
        global $wpdb;
        $student_avg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND subject_id = %d AND is_first_attempt = 1", 
            $user_id, $subject_id
        ));
        if (!$student_avg) return null;
        $better_students = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND is_first_attempt = 1 GROUP BY user_id HAVING AVG(score_percentage) > %f", 
            $subject_id, $student_avg
        ));
        return $better_students ? (int)$better_students + 1 : 1;
    }
}

if (!function_exists('chamelearn_get_user_total_xp')) {
    function chamelearn_get_user_total_xp($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        global $wpdb;
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(xp_earned), 0) FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND is_first_attempt = 1", 
            $user_id
        ));
        return (int)$total;
    }
}

if (!function_exists('chamelearn_get_user_stats')) {
    function chamelearn_get_user_stats($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        global $wpdb;
        
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT COUNT(*) as total_exercises,
                   COALESCE(SUM(CASE WHEN score_percentage >= 80 THEN 1 ELSE 0 END), 0) as excellent_count,
                   COALESCE(SUM(CASE WHEN score_percentage >= 60 AND score_percentage < 80 THEN 1 ELSE 0 END), 0) as good_count,
                   COALESCE(SUM(CASE WHEN score_percentage < 60 THEN 1 ELSE 0 END), 0) as needs_improvement_count,
                   COALESCE(AVG(score_percentage), 0) as average_percentage,
                   COALESCE(MAX(score_percentage), 0) as best_score,
                   COALESCE(SUM(score_correct), 0) as total_correct,
                   COALESCE(SUM(score_total), 0) as total_questions
            FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND is_first_attempt = 1",
            $user_id
        ), ARRAY_A);
        
        if ($stats) {
            $stats['total_exercises'] = (int)$stats['total_exercises'];
            $stats['excellent_count'] = (int)$stats['excellent_count'];
            $stats['good_count'] = (int)$stats['good_count'];
            $stats['needs_improvement_count'] = (int)$stats['needs_improvement_count'];
            $stats['average_percentage'] = (float)$stats['average_percentage'];
            $stats['best_score'] = (int)$stats['best_score'];
            $stats['total_correct'] = (int)$stats['total_correct'];
            $stats['total_questions'] = (int)$stats['total_questions'];
            $stats['success_rate'] = $stats['total_questions'] > 0 ? round(($stats['total_correct'] / $stats['total_questions']) * 100) : 0;
        } else {
            $stats = [
                'total_exercises' => 0, 
                'excellent_count' => 0, 
                'good_count' => 0, 
                'needs_improvement_count' => 0, 
                'average_percentage' => 0.0, 
                'best_score' => 0, 
                'total_correct' => 0, 
                'total_questions' => 0, 
                'success_rate' => 0
            ];
        }
        return $stats;
    }
}

if (!function_exists('chamelearn_get_user_scores')) {
    function chamelearn_get_user_scores($user_id = null, $subject_id = null, $limit = 50) {
        if (!$user_id) $user_id = get_current_user_id();
        global $wpdb;
        $sql = "SELECT s.*, p.post_title as subject_name FROM {$wpdb->prefix}sm_exercise_scores s LEFT JOIN {$wpdb->posts} p ON s.subject_id = p.ID WHERE s.user_id = %d AND s.is_first_attempt = 1";
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
        $params = [$user_id];
        if ($subject_id) { 
            $sql .= " AND s.subject_id = %d"; 
            $params[] = $subject_id; 
        }
        $sql .= " ORDER BY s.completed_at DESC LIMIT %d"; 
        $params[] = $limit;
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    }
}

if (!function_exists('chamelearn_get_subject_students')) {
    function chamelearn_get_subject_students($subject_id) {
        global $wpdb;
        $students = $wpdb->get_results($wpdb->prepare("
            SELECT u.ID, u.display_name, u.user_email, 
                   COUNT(DISTINCT s.id) as exercise_count,
                   ROUND(AVG(s.score_percentage), 2) as average_score, 
                   MAX(s.score_percentage) as best_score,
                   COALESCE(SUM(s.xp_earned), 0) as total_xp, 
                   COUNT(DISTINCT s.lesson_id) as lessons_completed_exercises
            FROM {$wpdb->users} u
            INNER JOIN {$wpdb->prefix}sm_exercise_scores s ON u.ID = s.user_id 
            WHERE s.subject_id = %d AND s.is_first_attempt = 1
            GROUP BY u.ID 
            ORDER BY average_score DESC, total_xp DESC",
            $subject_id
        ), ARRAY_A);
        
        foreach ($students as &$student) {
            $completed_lessons = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT lesson_id) FROM {$wpdb->prefix}sm_student_progress 
                 WHERE user_id = %d AND subject_id = %d AND completed_sections IS NOT NULL AND completed_sections != ''",
                $student['ID'], $subject_id
            ));
            $student['completed_lessons_progress'] = $completed_lessons;
            
            $avg = (float)($student['average_score'] ?? 0);
            if ($avg >= 90) { 
                $student['grade'] = __('Excellent', 'chameflow-ai'); 
                $student['grade_color'] = '#10b981'; 
                $student['grade_class'] = 'grade-excellent'; 
            } elseif ($avg >= 80) { 
                $student['grade'] = __('Very Good', 'chameflow-ai'); 
                $student['grade_color'] = '#3b82f6'; 
                $student['grade_class'] = 'grade-very-good'; 
            } elseif ($avg >= 70) { 
                $student['grade'] = __('Good', 'chameflow-ai'); 
                $student['grade_color'] = '#8b5cf6'; 
                $student['grade_class'] = 'grade-good'; 
            } elseif ($avg >= 60) { 
                $student['grade'] = __('Pass', 'chameflow-ai'); 
                $student['grade_color'] = '#f59e0b'; 
                $student['grade_class'] = 'grade-pass'; 
            } else { 
                $student['grade'] = __('Needs Improvement', 'chameflow-ai'); 
                $student['grade_color'] = '#ef4444'; 
                $student['grade_class'] = 'grade-needs-work'; 
            }
        }
        return (class_exists('ChameLearn_LMS_Bridge') && method_exists('ChameLearn_LMS_Bridge', 'merge_course_students'))
            ? ChameLearn_LMS_Bridge::merge_course_students((int)$subject_id, $students ?: [])
            : ($students ?: []);
    }
}