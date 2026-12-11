<?php
/**
 * Remove ChameFlow AI data when the plugin is deleted from the Plugins screen.
 *
 * @package ChameFlow AI
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Temporary AI source files and their references.
$chamelearn_users = get_users(array(
    'meta_key' => 'chamelearn_ai_file_reference', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time uninstall cleanup.
    'fields'   => 'ID',
));
foreach ($chamelearn_users as $chamelearn_user_id) {
    foreach (get_user_meta($chamelearn_user_id, 'chamelearn_ai_file_reference', false) as $chamelearn_ref) {
        $chamelearn_data = get_transient($chamelearn_ref);
        if (is_array($chamelearn_data) && !empty($chamelearn_data['filepath'])) {
            wp_delete_file($chamelearn_data['filepath']);
        }
        delete_transient($chamelearn_ref);
    }
    delete_user_meta($chamelearn_user_id, 'chamelearn_ai_file_reference');
}

wp_clear_scheduled_hook('chamelearn_daily_cleanup');

// Options.
foreach (array('chamelearn_gemini_key', 'chamelearn_gemini_status', 'chamelearn_welcomed', 'chamelearn_dashboard_page_id') as $chamelearn_option) {
    delete_option($chamelearn_option);
}

// Custom tables.
foreach (array('sm_lessons', 'sm_interactions', 'sm_subjects', 'sm_lesson_reports', 'sm_student_progress', 'sm_exercise_scores') as $chamelearn_table) {
    $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . $chamelearn_table) . '`'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names on uninstall.
}
