<?php
/**
 * ChameFlow AI - User Profile & Dashboard System
 * 
 * Isolate all data by subject_id in every query
 * Prevent duplicate lessons or subjects in display
 * Full integration with student-dashboard.php and teacher-dashboard.php
 * 
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/dashboards/dashboard-styles.php';
require_once __DIR__ . '/dashboards/student-dashboard.php';
require_once __DIR__ . '/dashboards/teacher-dashboard.php';

// ================================================
// 1. Create profile on first login
// ================================================
if (!function_exists('chamelearn_init_user_profile')) {
    add_action('wp_login', 'chamelearn_init_user_profile', 10, 2);
    function chamelearn_init_user_profile($user_login, $user) {
        if (get_user_meta($user->ID, 'chamelearn_profile_initialized', true)) return;
        update_user_meta($user->ID, 'chamelearn_theme_mode', 'light');
        update_user_meta($user->ID, 'chamelearn_profile_initialized', '1');
    }
}

// ================================================
// 2. Compatibility functions
// ================================================

// ================================================
// 3. LMS Bridge functions (Wrappers)
// ================================================
if (!function_exists('chamelearn_get_active_lms_name')) {
    function chamelearn_get_active_lms_name() {
        if (class_exists('ChameLearn_LMS_Bridge')) return ChameLearn_LMS_Bridge::get_active_lms_name();
        return 'WordPress';
    }
}

if (!function_exists('chamelearn_get_active_lms_icon')) {
    function chamelearn_get_active_lms_icon() {
        $lms = chamelearn_get_active_lms_name();
        $icons = array('Tutor LMS' => 'fa-graduation-cap', 'Sensei LMS' => 'fa-chalkboard-teacher', 'LifterLMS' => 'fa-graduation-cap', 'MasterStudy LMS' => 'fa-graduation-cap', 'WordPress' => 'fa-wordpress');
        return isset($icons[$lms]) ? $icons[$lms] : 'fa-folder';
    }
}

if (!function_exists('chamelearn_get_course_post_type')) {
    function chamelearn_get_course_post_type() {
        if (class_exists('ChameLearn_LMS_Bridge')) return ChameLearn_LMS_Bridge::get_course_post_type();
        return 'post';
    }
}

if (!function_exists('chamelearn_get_course_details')) {
    function chamelearn_get_course_details($course_id) {
        if (class_exists('ChameLearn_LMS_Bridge')) {
            $details = ChameLearn_LMS_Bridge::get_course_details($course_id);
            if ($details) return array('id' => $details['id'], 'name' => $details['title'], 'thumbnail' => $details['thumbnail'], 'permalink' => $details['permalink'], 'author_id' => $details['author_id']);
            return null;
        }
        $post = get_post($course_id);
        if (!$post || !in_array($post->post_status, array('publish', 'private'))) return null;
        return array('id' => $post->ID, 'name' => $post->post_title, 'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium'), 'permalink' => get_permalink($post->ID), 'author_id' => (int)$post->post_author);
    }
}

if (!function_exists('chamelearn_is_user_enrolled_in_course')) {
    function chamelearn_is_user_enrolled_in_course($user_id, $course_id) {
        if (user_can($user_id, 'edit_posts')) return true;
        if (class_exists('ChameLearn_LMS_Bridge')) return ChameLearn_LMS_Bridge::is_user_enrolled($user_id, $course_id);
        $enrolled = get_user_meta($user_id, '_chamelearn_enrolled_courses', true);
        return is_array($enrolled) && in_array($course_id, $enrolled);
    }
}

// ================================================
// 4. Fetch subjects with detailed statistics (isolated)
// ================================================
if (!function_exists('chamelearn_get_subjects_with_sm_lessons')) {
    function chamelearn_get_subjects_with_sm_lessons() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read from ChameFlow AI-owned tables; results are used to build the dashboard and are not user-submitted SQL.
        $subject_ids = $wpdb->get_col("
            SELECT DISTINCT l.subject_id 
            FROM {$wpdb->prefix}sm_lessons l
            INNER JOIN {$wpdb->posts} p ON l.subject_id = p.ID
            WHERE p.post_status = 'publish'
            ORDER BY l.subject_id ASC
        ");
        
        if (empty($subject_ids)) return array();
        $subjects = array();
        $seen_subjects = array();
        
        foreach ($subject_ids as $subject_id) {
            if (in_array($subject_id, $seen_subjects)) continue;
            $seen_subjects[] = $subject_id;
            
            $course_data = chamelearn_get_course_details($subject_id);
            if (!$course_data) continue;
            
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $lessons_count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE subject_id = %d", $subject_id));
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $published_lessons = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE subject_id = %d AND status = 'published'", $subject_id));
            
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $students_count = (int)$wpdb->get_var($wpdb->prepare("
                SELECT COUNT(DISTINCT user_id) FROM (
                    SELECT user_id FROM {$wpdb->prefix}sm_student_progress WHERE subject_id = %d
                    UNION
                    SELECT user_id FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND is_first_attempt = 1
                ) AS unique_students",
                $subject_id, $subject_id
            ));
            
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $avg_score = $wpdb->get_var($wpdb->prepare("SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND is_first_attempt = 1", $subject_id));
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $total_exercises = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND is_first_attempt = 1", $subject_id));
            
            $subjects[] = array(
                'id' => (int)$subject_id, 'name' => $course_data['name'], 'thumbnail' => $course_data['thumbnail'],
                'permalink' => $course_data['permalink'], 'lessons_count' => $lessons_count, 'published_lessons' => $published_lessons,
                'students_count' => $students_count, 'average_score' => $avg_score ? round((float)$avg_score) : 0, 'total_exercises' => $total_exercises,
            );
        }
        return $subjects;
    }
}

if (!function_exists('chamelearn_get_lms_categories')) {
    /**
     * One map from the active LMS to the taxonomy its course categories live in, so the
     * category list and the per-subject reader can never drift apart again. Every value here
     * was read off a live install, not assumed: Tutor and Sensei register course-category,
     * LearnPress registers course_category (not the core 'category'), LifterLMS and Masteriyo
     * register course_cat, MasterStudy registers stm_lms_course_taxonomy, Academy registers
     * academy_courses_category.
     */
    function chamelearn_get_lms_course_taxonomy($lms = null) {
        if ($lms === null) $lms = chamelearn_get_active_lms_name();
        switch ($lms) {
            case 'LifterLMS':
            case 'Masteriyo LMS':
                return 'course_cat';
            case 'LearnPress':
                return 'course_category';
            case 'Tutor LMS':
            case 'Sensei LMS':
                return 'course-category';
            case 'MasterStudy LMS':
                return 'stm_lms_course_taxonomy';
            case 'Academy LMS':
                return 'academy_courses_category';
            default:
                return 'category';
        }
    }

    function chamelearn_get_lms_categories() {
        $lms = chamelearn_get_active_lms_name();
        $taxonomy = chamelearn_get_lms_course_taxonomy($lms);
        
        $terms = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
        $categories = array();
        if (!is_wp_error($terms) && !empty($terms)) {
            foreach ($terms as $term) $categories[] = array('id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'count' => $term->count);
        }
        return $categories;
    }
}

if (!function_exists('chamelearn_get_subject_categories')) {
    function chamelearn_get_subject_categories($subject_id) {
        $lms = chamelearn_get_active_lms_name();
        $taxonomy = chamelearn_get_lms_course_taxonomy($lms);
        $terms = wp_get_post_terms($subject_id, $taxonomy, array('fields' => 'ids'));
        return is_wp_error($terms) ? '' : implode(',', $terms);
    }
}

if (!function_exists('chamelearn_get_student_accessible_subjects')) {
    function chamelearn_get_student_accessible_subjects($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        if (!$user_id) return array();
        
        if (class_exists('ChameLearn_LMS_Bridge')) {
            return ChameLearn_LMS_Bridge::get_accessible_subjects($user_id);
        }
        
        $all_sm_subjects = chamelearn_get_subjects_with_sm_lessons();
        $accessible = array();
        $seen_ids = array();
        
        foreach ($all_sm_subjects as $subject) {
            if (chamelearn_is_user_enrolled_in_course($user_id, $subject['id'])) {
                if (!in_array($subject['id'], $seen_ids)) {
                    $accessible[] = $subject;
                    $seen_ids[] = $subject['id'];
                }
            }
        }
        return $accessible;
    }
}

// ================================================
// 5. Lesson management functions (fully isolated)
// ================================================
if (!function_exists('chamelearn_get_subject_lessons')) {
    function chamelearn_get_subject_lessons($subject_id) {
        global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        return $wpdb->get_results($wpdb->prepare("
            SELECT l.id, l.title, l.video_url, l.status, l.created_at,
                   COUNT(DISTINCT s.user_id) as student_count, ROUND(AVG(s.score_percentage), 2) as average_score,
                   COUNT(s.id) as total_attempts, MAX(s.score_percentage) as best_score
            FROM {$wpdb->prefix}sm_lessons l
            LEFT JOIN {$wpdb->prefix}sm_exercise_scores s ON l.id = s.lesson_id AND s.subject_id = %d AND s.is_first_attempt = 1
            WHERE l.subject_id = %d GROUP BY l.id ORDER BY l.created_at DESC, l.id DESC",
            $subject_id, $subject_id
        ), ARRAY_A) ?: array();
    }
}

// ================================================
// 6. Teacher statistics
// ================================================
if (!function_exists('chamelearn_get_teacher_dashboard_stats')) {
    function chamelearn_get_teacher_dashboard_stats() {
        global $wpdb;
        $teacher_id = get_current_user_id();
        
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        // A student is someone on the roster, someone with a ChameLearn attempt, or a signed-out
        // device learner. Counting every non-editing WordPress account instead put a subscriber who
        // never opened a lesson into this card while the table below it listed only real learners,
        // so the screen showed two numbers for the same thing. The count now comes from that table.
        $total_students = 0;
        
        $sm_subjects = chamelearn_get_subjects_with_sm_lessons();
        $total_subjects = count($sm_subjects);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $total_lessons = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $published_lessons = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE status = 'published'");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $total_exercises = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores WHERE is_first_attempt = 1");
        // Mean of each student's own average, so a teacher can reproduce the number from the rows below it.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $scored_students = (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT user_id FROM {$wpdb->prefix}sm_exercise_scores WHERE is_first_attempt = 1 AND user_id > 0 GROUP BY user_id) AS scored");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $average_score = (float)$wpdb->get_var("SELECT AVG(user_avg) FROM (SELECT AVG(score_percentage) AS user_avg FROM {$wpdb->prefix}sm_exercise_scores WHERE is_first_attempt = 1 AND user_id > 0 GROUP BY user_id) AS per_student");
        
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        // One definition in both places: a student is active when they are on the roster of one of this
        // teacher's subjects, whether that comes from ChameLearn activity or from an LMS enrolment. The
        // subject tab counts those same rows, so the card and the tab cannot disagree.
        $active_ids = array();
        if (function_exists('chamelearn_get_subject_students')) {
            foreach ($sm_subjects as $cs) {
                foreach (chamelearn_get_subject_students((int)$cs['id']) as $roster_row) {
                    if (!empty($roster_row['ID'])) $active_ids[(int)$roster_row['ID']] = true;
                }
            }
        }
        $total_students_active = count($active_ids);
        
        /*
         * The panel is built from the roster, not from the scores. Joining the score table directly
         * meant a teacher with students enrolled and no attempts yet was told there were no active
         * students, while the subject card above it listed those same students as "Not scored".
         * Scores are LEFT JOINed and narrowed to this teacher's published lessons, so a student with
         * no attempts still appears, with a null average and a not-scored state.
         */
        $roster_ids = array_keys($active_ids);
        $top_students = array();
        if (!empty($roster_ids)) {
            $roster_placeholders = implode(',', array_fill(0, count($roster_ids), '%d'));
            // The only interpolation is a list of %d placeholders; every value goes through prepare() below.
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $top_students = $wpdb->get_results($wpdb->prepare("
                SELECT u.ID as user_id, u.display_name, u.user_email,
                       COUNT(DISTINCT s.lesson_id) as lessons_completed, COUNT(s.id) as total_exercises,
                       ROUND(AVG(s.score_percentage), 2) as average_score, SUM(s.xp_earned) as total_xp, MAX(s.score_percentage) as best_score,
                       MAX(s.completed_at) as last_seen
                FROM {$wpdb->users} u
                LEFT JOIN (
                    SELECT sc.id, sc.user_id, sc.lesson_id, sc.score_percentage, sc.xp_earned, sc.completed_at
                    FROM {$wpdb->prefix}sm_exercise_scores sc
                    INNER JOIN {$wpdb->prefix}sm_lessons sl ON sc.lesson_id = sl.id
                    WHERE sl.teacher_id = %d AND sc.is_first_attempt = 1
                ) s ON s.user_id = u.ID
                WHERE u.ID IN ({$roster_placeholders})
                GROUP BY u.ID
                ORDER BY (AVG(s.score_percentage) IS NULL) ASC, AVG(s.score_percentage) DESC, SUM(s.xp_earned) DESC LIMIT 10",
                array_merge(array($teacher_id), array_map('intval', $roster_ids))
            ), ARRAY_A);
            // phpcs:enable
        } else {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
            $top_students = $wpdb->get_results($wpdb->prepare("
                SELECT u.ID as user_id, u.display_name, u.user_email,
                       COUNT(DISTINCT s.lesson_id) as lessons_completed, COUNT(s.id) as total_exercises,
                       ROUND(AVG(s.score_percentage), 2) as average_score, SUM(s.xp_earned) as total_xp, MAX(s.score_percentage) as best_score,
                       MAX(s.completed_at) as last_seen
                FROM {$wpdb->users} u
                JOIN {$wpdb->prefix}sm_exercise_scores s ON u.ID = s.user_id
                JOIN {$wpdb->prefix}sm_lessons l ON s.lesson_id = l.id
                WHERE l.teacher_id = %d AND s.is_first_attempt = 1
                GROUP BY u.ID ORDER BY average_score DESC, total_xp DESC LIMIT 10",
                $teacher_id
            ), ARRAY_A);
        }
        
        // On a site with no LMS the students are this plugin's own learners, not WordPress users.
        // The cards and the panels must count the same people, or the page contradicts itself.
        if (function_exists('chamelearn_standalone_active') && chamelearn_standalone_active()) {
            $standalone_learners = chamelearn_get_learners(1000);
            $learner_total = count($standalone_learners);
            $learner_active = 0;
            $learner_scored = 0;
            $learner_avg_sum = 0.0;
            $learner_rows = array();
            foreach ($standalone_learners as $learner_row) {
                $exercises = (int) $learner_row['exercises'];
                $learner_avg = $learner_row['average_score'] === null ? null : (float) $learner_row['average_score'];
                if ($exercises > 0) $learner_active++;
                if ($learner_avg !== null) { $learner_scored++; $learner_avg_sum += $learner_avg; }
                $learner_rows[] = array(
                    'user_id' => 0,
                    'learner_id' => (int) $learner_row['id'],
                    'display_name' => !empty($learner_row['name']) ? $learner_row['name'] : sprintf(
                        /* translators: %d: learner row id */
                        __('Learner #%d', 'chameflow-ai'),
                        (int) $learner_row['id']
                    ),
                    'user_email' => __('Signed out, on this device', 'chameflow-ai'),
                    'lessons_completed' => 0,
                    'total_exercises' => $exercises,
                    'average_score' => $learner_avg === null ? 0 : $learner_avg,
                    'total_xp' => (int) $learner_row['total_xp'],
                    'best_score' => $learner_avg,
                    'last_seen' => $learner_row['last_seen_at'],
                    'lesson_completion_rate' => 0,
                );
            }
            $total_students += $learner_total;
            $total_students_active += $learner_active;
            $scored_total = $scored_students + $learner_scored;
            if ($scored_total > 0) {
                $average_score = (($average_score * $scored_students) + $learner_avg_sum) / $scored_total;
            }
            $scored_students = $scored_total;
            $top_students = array_merge($top_students, $learner_rows);
            usort($top_students, function ($a, $b) {
                $avg_a = (float) ($a['average_score'] ?? 0);
                $avg_b = (float) ($b['average_score'] ?? 0);
                if ($avg_a === $avg_b) {
                    return (int) ($b['total_xp'] ?? 0) <=> (int) ($a['total_xp'] ?? 0);
                }
                return $avg_b <=> $avg_a;
            });
        }

        // One list, three readers: the Total students card, the students table and the Top Students
        // panel all read this array, so they cannot show different numbers for the same thing.
        $all_students = $top_students;
        $total_students = count($all_students);
        if (function_exists('chamelearn_set_dashboard_students')) chamelearn_set_dashboard_students($all_students);
        $top_students = array_slice($all_students, 0, 10);

        if (!empty($top_students)) {
            foreach ($top_students as &$student) {
                $completed_lessons = 0;
                $total_lessons_for_student = 0;
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $student_lessons = $wpdb->get_results($wpdb->prepare("
                    SELECT l.id, l.subject_id, 
                           (SELECT COUNT(DISTINCT i.logical_key) FROM {$wpdb->prefix}sm_interactions i WHERE i.lesson_id = l.id AND i.content != '' AND i.content IS NOT NULL) as total_sections
                    FROM {$wpdb->prefix}sm_lessons l WHERE l.teacher_id = %d AND l.status = 'published'",
                    $teacher_id
                ), ARRAY_A);
                
                // A signed-out learner has user_id 0 and keeps their progress against learner_id, so the
                // row has to be read by whichever id that student actually writes with.
                $student_learner_id = (int) ($student['learner_id'] ?? 0);
                foreach ($student_lessons as $lesson) {
                    $total_lessons_for_student++;
                    $total_sections = max(1, (int)$lesson['total_sections']);
                    if ($student_learner_id > 0) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                        $progress = $wpdb->get_row($wpdb->prepare("SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress WHERE learner_id = %d AND lesson_id = %d AND subject_id = %d", $student_learner_id, $lesson['id'], $lesson['subject_id']), ARRAY_A);
                    } else {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                        $progress = $wpdb->get_row($wpdb->prepare("SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND lesson_id = %d AND subject_id = %d", $student['user_id'], $lesson['id'], $lesson['subject_id']), ARRAY_A);
                    }
                    
                    if ($progress && !empty($progress['completed_sections'])) {
                        $completed_list = json_decode($progress['completed_sections'], true);
                        if (is_array($completed_list) && count($completed_list) >= ($total_sections * 0.8)) {
                            $completed_lessons++;
                        }
                    }
                }
                $student['lesson_completion_rate'] = $total_lessons_for_student > 0 ? round(($completed_lessons / $total_lessons_for_student) * 100) : 0;
                $student['total_lessons_count'] = $total_lessons_for_student;
            }
        }
        
        return array(
            'total_students' => $total_students, 'total_students_active' => $total_students_active,
            'total_subjects' => $total_subjects, 'total_lessons' => $total_lessons,
            'published_lessons' => $published_lessons, 'total_exercises' => $total_exercises,
            'average_score' => $average_score ? round($average_score, 2) : 0, 'scored_students' => $scored_students,
            'top_students' => $top_students ? $top_students : array(), 'subject_stats' => $sm_subjects,
        );
    }
}

// ================================================
// 7. AJAX: Save profile
// ================================================
if (!has_action('wp_ajax_chamelearn_save_profile')) {
    add_action('wp_ajax_chamelearn_save_profile', 'chamelearn_ajax_save_profile');
}

if (!function_exists('chamelearn_ajax_save_profile')) {
    function chamelearn_ajax_save_profile() {
        if (!is_user_logged_in()) wp_send_json_error(array('message' => esc_html__('You must log in first.', 'chameflow-ai')));
        $user_id = get_current_user_id();
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_profile_nonce') && !wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Invalid security token.', 'chameflow-ai')), 403);
        }
        $input = wp_unslash($_POST);
        $data = array();
        if (isset($input['theme']) && is_array($input['theme'])) {
            $data['theme'] = array('mode' => sanitize_key($input['theme']['mode'] ?? 'light'));
        }
        if (chamelearn_save_user_profile($user_id, $data)) wp_send_json_success(array('message' => esc_html__('Settings saved successfully', 'chameflow-ai')));
        else wp_send_json_error(array('message' => esc_html__('Save failed.', 'chameflow-ai')));
    }
}

if (!function_exists('chamelearn_save_user_profile')) {
    function chamelearn_save_user_profile($user_id, $data) {
        if (!current_user_can('edit_user', $user_id)) return false;
        if (isset($data['theme'])) {
            $mode = in_array(isset($data['theme']['mode']) ? $data['theme']['mode'] : 'light', array('light', 'dark', 'auto')) ? $data['theme']['mode'] : 'light';
            update_user_meta($user_id, 'chamelearn_theme_mode', $mode);
        }
        return true;
    }
}

// ================================================
// 8. AJAX: Fetch subject details
// ================================================
if (!has_action('wp_ajax_chamelearn_get_subject_details')) {
    add_action('wp_ajax_chamelearn_get_subject_details', 'chamelearn_ajax_get_subject_details');
}

if (!function_exists('chamelearn_ajax_get_subject_details')) {
    function chamelearn_ajax_get_subject_details() {
        $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
        if (!empty($nonce) && !wp_verify_nonce($nonce, 'chamelearn_nonce')) wp_send_json_error(array('message' => esc_html__('Invalid security token', 'chameflow-ai')));
        if (!current_user_can('edit_posts')) wp_send_json_error(array('message' => esc_html__('Unauthorized', 'chameflow-ai')));
        $subject_id = intval(isset($_GET['subject_id']) ? $_GET['subject_id'] : 0);
        if (empty($subject_id)) wp_send_json_error(array('message' => esc_html__('Subject ID is required', 'chameflow-ai')));
        
        $course = chamelearn_get_course_details($subject_id);
        if (!$course) wp_send_json_error(array('message' => esc_html__('Subject not found', 'chameflow-ai')));
        $lessons = chamelearn_get_subject_lessons($subject_id);
        $students = function_exists('chamelearn_get_subject_students') ? chamelearn_get_subject_students($subject_id) : array();
        // The same rule the subject card uses: the mean of the students who have a score, and how many that is.
        $scored_averages = array();
        foreach ($students as $scored_row) {
            if ((int)($scored_row['exercise_count'] ?? 0) > 0) $scored_averages[] = (float)$scored_row['average_score'];
        }
        $scored_count = count($scored_averages);
        $scored_mean = $scored_count > 0 ? array_sum($scored_averages) / $scored_count : null;
        
        ob_start();
        ?>
        <div class="sm-subject-details-content">
            <div class="sm-lms-link-box"><i class="fa-solid fa-external-link-alt"></i><a href="<?php echo esc_url($course['permalink']); ?>" target="_blank"><?php esc_html_e('View subject in', 'chameflow-ai'); ?> <?php echo esc_html(chamelearn_get_active_lms_name()); ?></a></div>
            <div class="sm-subject-summary">
                <div class="sm-summary-item"><i class="fa-solid fa-users"></i><div><strong><?php echo count($students); ?></strong><span><?php esc_html_e('active students', 'chameflow-ai'); ?></span></div></div>
                <div class="sm-summary-item"><i class="fa-solid fa-book-open"></i><div><strong><?php echo count($lessons); ?></strong><span><?php esc_html_e('lessons', 'chameflow-ai'); ?></span></div></div>
                <div class="sm-summary-item"><i class="fa-solid fa-chart-line"></i><div><strong><?php echo $scored_mean === null ? '&ndash;' : intval(round($scored_mean)) . '%'; ?></strong><span><?php /* translators: %d: number of students who scored in this subject */ echo $scored_count > 0 ? esc_html(sprintf(_n('Overall average, %d student scored', 'Overall average, %d students scored', $scored_count, 'chameflow-ai'), $scored_count)) : esc_html__('Overall average, no student scored yet', 'chameflow-ai'); ?></span></div></div>
            </div>
            <div class="sm-details-tabs">
                <button class="sm-tab-btn active" data-tab="lessons" onclick="smShowTab('lessons', this)"><i class="fa-solid fa-book"></i> <?php esc_html_e('ChameFlow AI Lessons', 'chameflow-ai'); ?> (<?php echo count($lessons); ?>)</button>
                <button class="sm-tab-btn" data-tab="students" onclick="smShowTab('students', this)"><i class="fa-solid fa-users"></i> <?php esc_html_e('Students', 'chameflow-ai'); ?> (<?php echo count($students); ?>)</button>
            </div>
            <div id="sm-tab-lessons" class="sm-tab-content active">
                <?php if (empty($lessons)): ?>
                    <p class="sm-empty"><?php esc_html_e('No ChameFlow AI lessons in this subject yet', 'chameflow-ai'); ?></p>
                <?php else: ?>
                    <div class="chamelearn-lessons-list">
                        <?php foreach ($lessons as $lesson): 
                            $avg = !empty($lesson['average_score']) ? round($lesson['average_score']) : 0;
                            $student_count = intval($lesson['student_count']);
                            $status_class = $lesson['status'] === 'published' ? 'sm-badge-success' : 'sm-badge-warning';
                            $status_text = $lesson['status'] === 'published' ? esc_html__('Published', 'chameflow-ai') : esc_html__('Draft', 'chameflow-ai');
                        ?>
                            <div class="chamelearn-lesson-item">
                                <div class="chamelearn-lesson-info">
                                    <strong><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html($lesson['title']); ?></strong>
                                    <div class="chamelearn-lesson-meta">
                                        <span class="sm-badge-sm <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $status_class; ?>"><?php echo $status_text; ?></span>
                                        <span class="sm-badge-sm sm-badge-info"><i class="fa-solid fa-users"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $student_count; ?> <?php echo _n('student', 'students', $student_count, 'chameflow-ai'); ?></span>
                                        <span class="sm-badge-sm sm-badge-primary"><i class="fa-solid fa-chart-line"></i> <?php echo esc_html($avg); ?>%</span>
                                        <span class="sm-badge-sm"><i class="fa-solid fa-calendar"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo gmdate('d/m/Y', strtotime($lesson['created_at'])); ?></span>
                                    </div>
                                </div>
                                <div class="chamelearn-lesson-actions">
                                    <button class="chamelearn-btn-sm chamelearn-btn-primary sm-open-lesson-float" data-lesson-id="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($lesson['id']); ?>" data-subject-id="<?php echo $subject_id; ?>" data-mode="teacher" title="<?php echo esc_attr__('Edit lesson', 'chameflow-ai'); ?>"><i class="fa-solid fa-pen"></i> <?php esc_html_e('Edit', 'chameflow-ai'); ?></button>
                                    <button class="chamelearn-btn-sm chamelearn-btn-secondary sm-preview-lesson" data-lesson-id="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($lesson['id']); ?>" data-subject-id="<?php echo $subject_id; ?>" title="<?php echo esc_attr__('Preview as student', 'chameflow-ai'); ?>"><i class="fa-solid fa-eye"></i> <?php esc_html_e('Preview', 'chameflow-ai'); ?></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div id="sm-tab-students" class="sm-tab-content">
                <?php if (empty($students)): ?>
                    <p class="sm-empty"><?php esc_html_e('No active students in ChameFlow AI lessons for this subject', 'chameflow-ai'); ?></p>
                <?php else: ?>
                    <div class="sm-students-list">
                        <?php foreach ($students as $index => $student): ?>
                            <div class="sm-student-item">
                                <div class="sm-student-rank">#<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $index + 1; ?></div>
                                <div class="sm-student-info-col"><strong><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html($student['display_name']); ?></strong><small><?php echo esc_html($student['user_email']); ?></small></div>
                                <div class="sm-student-stats-col">
                                    <span class="sm-badge-sm <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $student['grade_class']; ?>"><i class="fa-solid fa-award"></i> <?php echo $student['grade']; ?></span>
                                    <?php if (!empty($student['lms_enrolled'])): ?>
                                    <span class="sm-badge-sm sm-badge-info" title="<?php echo esc_attr__('Progress through the course in the LMS', 'chameflow-ai'); ?>"><i class="fa-solid fa-graduation-cap"></i> <?php esc_html_e('Course', 'chameflow-ai'); ?> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval(isset($student['lms_progress']) ? $student['lms_progress'] : 0); ?>%</span>
                                    <?php endif; ?>
                                    <span class="sm-badge-sm"><i class="fa-solid fa-check"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($student['exercise_count']); ?> <?php echo _n('exercise', 'exercises', intval($student['exercise_count']), 'chameflow-ai'); ?></span>
                                                                        <?php if (intval($student['exercise_count']) > 0): ?>
                                    <span class="sm-badge-sm sm-badge-primary"><i class="fa-solid fa-chart-line"></i> <?php echo esc_html(round($student['average_score'])); ?>%</span>
                                    <?php else: ?>
                                    <span class="sm-badge-sm" title="<?php echo esc_attr__('No ChameLearn exercise attempted yet, so there is no score to show', 'chameflow-ai'); ?>"><i class="fa-solid fa-minus"></i> <?php esc_html_e('Not scored', 'chameflow-ai'); ?></span>
                                    <?php endif; ?>
                                    <span class="sm-badge-sm sm-badge-success"><i class="fa-solid fa-star"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($student['total_xp']); ?> XP</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $html = ob_get_clean();
        wp_send_json_success(array('subject_name' => $course['name'], 'html' => $html));
    }
}

// ================================================
// 9. AJAX: Create new lesson
// ================================================
if (!has_action('wp_ajax_chamelearn_create_from_dashboard')) {
    add_action('wp_ajax_chamelearn_create_from_dashboard', 'chamelearn_create_from_dashboard');
}

if (!function_exists('chamelearn_create_from_dashboard')) {
    function chamelearn_create_from_dashboard() {
        if (!is_user_logged_in() || !current_user_can('edit_posts')) wp_send_json_error(array('message' => esc_html__('Unauthorized', 'chameflow-ai')));
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Invalid security token.', 'chameflow-ai')), 403);
        }
        $subject_id = absint(wp_unslash($_POST['subject_id'] ?? 0));
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $video_url = esc_url_raw(wp_unslash($_POST['video_url'] ?? ''));
        if (empty($subject_id) || empty($title)) wp_send_json_error(array('message' => esc_html__('Subject ID and title are required', 'chameflow-ai')));
        
        $course = chamelearn_get_course_details($subject_id);
        if (!$course) wp_send_json_error(array('message' => esc_html__('Subject not found in LMS system', 'chameflow-ai')));
        
        global $wpdb;
        $current_time = current_time('mysql');
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $inserted = $wpdb->insert($wpdb->prefix . 'sm_lessons', array(
            'teacher_id' => get_current_user_id(), 'subject_id' => $subject_id, 'title' => $title, 'video_url' => $video_url,
            'status' => 'draft', 'created_at' => $current_time, 'updated_at' => $current_time
        ));
        if ($inserted) wp_send_json_success(array('message' => esc_html__('Lesson created successfully', 'chameflow-ai'), 'lesson_id' => $wpdb->insert_id));
        else wp_send_json_error(array('message' => esc_html__('Failed to create lesson', 'chameflow-ai')));
    }
}


// ================================================
// 11. Shortcode
// ================================================
if (!has_action('chamelearn_profile')) {
    add_shortcode('chamelearn_profile', 'chamelearn_profile_shortcode');
}

if (!function_exists('chamelearn_profile_shortcode')) {
    function chamelearn_profile_shortcode() {
        /* translators: %s: placeholder values */
        if (!is_user_logged_in()) return '<p>' . sprintf(esc_html__('Please %s to view your settings.', 'chameflow-ai'), '<a href="' . esc_url(wp_login_url(get_permalink())) . '">' . esc_html__('log in', 'chameflow-ai') . '</a>') . '</p>';
        ob_start();
        chamelearn_render_profile_dashboard();
        return ob_get_clean();
    }
}

// ================================================
// 12. Render dashboard
// ================================================
if (!function_exists('chamelearn_render_profile_dashboard')) {
    function chamelearn_render_profile_dashboard() {
        $user_id = get_current_user_id();
        $is_teacher = current_user_can('edit_posts');
        $user = wp_get_current_user();
        if ($is_teacher) chamelearn_render_teacher_dashboard($user);
        else chamelearn_render_student_dashboard($user);
        // Dashboard CSS/JS are enqueued in chamelearn_enqueue_dashboard_assets() on wp_enqueue_scripts.
    }
}

// ================================================
// 13. AJAX: Fetch subject lessons for student (fully isolated)
// ================================================
if (!function_exists('chamelearn_ajax_get_student_subject_lessons')) {
    function chamelearn_ajax_get_student_subject_lessons() {
        $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'chamelearn_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Invalid security token', 'chameflow-ai')), 403);
        }
        $subject_id = intval(isset($_GET['subject_id']) ? $_GET['subject_id'] : 0);
        $user_id = get_current_user_id();
        if (empty($subject_id)) wp_send_json_error(array('message' => esc_html__('Subject ID is required', 'chameflow-ai')));
        if (!$user_id) {
            wp_send_json_error(array('message' => esc_html__('You must be logged in to access lessons.', 'chameflow-ai')), 401);
        }
        if (!current_user_can('edit_posts') && !ChameLearn_LMS_Bridge::is_subject_accessible_to_user($user_id, $subject_id)) {
            wp_send_json_error(array('message' => esc_html__('You are not enrolled in this subject.', 'chameflow-ai')), 403);
        }
        global $wpdb;
        
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $raw_lessons = $wpdb->get_results($wpdb->prepare("
            SELECT id, title, video_url, status, created_at 
            FROM {$wpdb->prefix}sm_lessons 
            WHERE subject_id = %d AND status = 'published' 
            ORDER BY created_at DESC, id DESC", 
            $subject_id
        ), ARRAY_A);
        
        if (empty($raw_lessons)) {
            wp_send_json_success(array('html' => '<div class="sm-empty-state"><i class="fa-solid fa-inbox"></i><h3>' . esc_html__('No lessons yet', 'chameflow-ai') . '</h3><p>' . esc_html__('The teacher has not added any published interactive lessons for this subject yet', 'chameflow-ai') . '</p></div>'));
            return;
        }
        
        $lessons = array();
        $seen_ids = array();
        
        foreach ($raw_lessons as $raw_lesson) {
            if (in_array($raw_lesson['id'], $seen_ids)) continue;
            $seen_ids[] = $raw_lesson['id'];
            
            $lesson = array(
                'id' => $raw_lesson['id'], 'title' => $raw_lesson['title'], 'video_url' => $raw_lesson['video_url'],
                'status' => $raw_lesson['status'], 'created_at' => $raw_lesson['created_at'],
                'progress' => null, 'attempts' => 0, 'avg_score' => 0, 'best_score' => null,
                'best_correct' => 0, 'best_total' => 0, 'total_students' => 0, 'class_avg' => 0
            );
            
            if ($user_id) {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $progress = $wpdb->get_row($wpdb->prepare(
                    "SELECT completed_sections, section_scores FROM {$wpdb->prefix}sm_student_progress WHERE user_id = %d AND lesson_id = %d AND subject_id = %d", 
                    $user_id, $lesson['id'], $subject_id
                ), ARRAY_A);
                $lesson['progress'] = $progress;
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $lesson['attempts'] = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND lesson_id = %d AND subject_id = %d AND is_first_attempt = 1", 
                    $user_id, $lesson['id'], $subject_id
                ));
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $lesson['avg_score'] = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND lesson_id = %d AND subject_id = %d AND is_first_attempt = 1", 
                    $user_id, $lesson['id'], $subject_id
                ));
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $best_score = $wpdb->get_row($wpdb->prepare(
                    "SELECT score_percentage, score_correct, score_total FROM {$wpdb->prefix}sm_exercise_scores WHERE user_id = %d AND lesson_id = %d AND subject_id = %d AND is_first_attempt = 1 ORDER BY score_percentage DESC LIMIT 1", 
                    $user_id, $lesson['id'], $subject_id
                ), ARRAY_A);
                
                if ($best_score) {
                    $lesson['best_score'] = $best_score['score_percentage'];
                    $lesson['best_correct'] = $best_score['score_correct'];
                    $lesson['best_total'] = $best_score['score_total'];
                }
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $lesson['total_students'] = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d AND subject_id = %d AND is_first_attempt = 1", 
                    $lesson['id'], $subject_id
                ));
                
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
                $lesson['class_avg'] = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores WHERE lesson_id = %d AND subject_id = %d AND is_first_attempt = 1", 
                    $lesson['id'], $subject_id
                ));
            }
            $lessons[] = $lesson;
        }
        
        ob_start();
        ?>
        <div class="sm-student-lessons-list">
            <?php foreach ($lessons as $index => $lesson): 
                $attempts = $lesson['attempts'];
                $class_avg = $lesson['class_avg'] ? round($lesson['class_avg']) : 0;
                $has_progress = !empty($lesson['progress']);
                $best_score = $lesson['best_score'];
                
                $status_color = '#94a3b8'; $status_text = esc_html__('Not started', 'chameflow-ai'); $status_icon = 'fa-play';
                if ($has_progress) { $status_color = '#10b981'; $status_text = esc_html__('In progress', 'chameflow-ai'); $status_icon = 'fa-spinner'; }
                
                if ($best_score !== null) {
                    if ($best_score >= 90) { $status_color = '#10b981'; $status_text = esc_html__('Excellent', 'chameflow-ai'); $status_icon = 'fa-trophy'; }
                    elseif ($best_score >= 80) { $status_color = '#3b82f6'; $status_text = esc_html__('Very Good', 'chameflow-ai'); $status_icon = 'fa-star'; }
                    elseif ($best_score >= 70) { $status_color = '#8b5cf6'; $status_text = esc_html__('Good', 'chameflow-ai'); $status_icon = 'fa-check'; }
                    elseif ($best_score >= 60) { $status_color = '#f59e0b'; $status_text = esc_html__('Acceptable', 'chameflow-ai'); $status_icon = 'fa-check-circle'; }
                    else { $status_color = '#ef4444'; $status_text = esc_html__('Needs improvement', 'chameflow-ai'); $status_icon = 'fa-arrow-up'; }
                }
            ?>
                <div class="sm-student-lesson-item" style="border-right: 4px solid <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $status_color; ?>; background: linear-gradient(135deg, <?php echo $status_color; ?>10 0%, white 100%);">
                    <div class="sm-student-lesson-info">
                        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                            <span style="background: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $status_color; ?>; color: white; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 14px;"><?php echo $index + 1; ?></span>
                            <strong style="font-size: 18px; color: #2d3748;"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html($lesson['title']); ?></strong>
                        </div>
                        <div class="sm-student-lesson-meta">
                            <span class="sm-badge-sm" style="background: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $status_color; ?>20; color: <?php echo $status_color; ?>; border-color: <?php echo $status_color; ?>;"><i class="fa-solid <?php echo $status_icon; ?>"></i> <?php echo $status_text; ?></span>
                            <?php if ($best_score !== null): ?>
                                <span class="sm-badge-sm sm-badge-primary"><i class="fa-solid fa-trophy"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 esc_html_e('Best score:', 'chameflow-ai'); ?> <strong><?php echo $best_score; ?>%</strong> (<?php echo $lesson['best_correct']; ?>/<?php echo $lesson['best_total']; ?>)</span>
                            <?php endif; ?>
                            <span class="sm-badge-sm"><i class="fa-solid fa-users"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $lesson['total_students']; ?> <?php echo _n('student', 'students', $lesson['total_students'], 'chameflow-ai'); ?></span>
                            <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 if ($class_avg > 0): ?><span class="sm-badge-sm sm-badge-info"><i class="fa-solid fa-chart-bar"></i> <?php esc_html_e('Subject average:', 'chameflow-ai'); ?> <?php echo $class_avg; ?>%</span><?php endif; ?>
                            <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 if ($attempts > 0): ?><span class="sm-badge-sm sm-badge-warning"><i class="fa-solid fa-redo"></i> <?php echo $attempts; ?> <?php echo _n('attempt', 'attempts', $attempts, 'chameflow-ai'); ?></span><?php endif; ?>
                        </div>
                    </div>
                    <button class="chamelearn-btn-sm chamelearn-btn-primary chamelearn-lesson-start-btn" data-lesson-id="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($lesson['id']); ?>" data-subject-id="<?php echo $subject_id; ?>" style="padding: 12px 24px; font-size: 14px;"><i class="fa-solid fa-play"></i> <?php echo $attempts > 0 ? esc_html__('Continue lesson', 'chameflow-ai') : esc_html__('Start lesson', 'chameflow-ai'); ?></button>
                </div>
            <?php endforeach; ?>
        </div>
        <div style="margin-top: 20px; padding: 15px; background: #f0f9ff; border-radius: 12px; border: 2px solid #93c5fd; text-align: center; color: #0369a1;"><i class="fa-solid fa-info-circle"></i> <strong><?php esc_html_e('Note:', 'chameflow-ai'); ?></strong> <?php esc_html_e('Click on any lesson to start or continue it', 'chameflow-ai'); ?></div>
        <?php
        wp_send_json_success(array('html' => ob_get_clean()));
    }
    add_action('wp_ajax_chamelearn_get_student_subject_lessons', 'chamelearn_ajax_get_student_subject_lessons');
}

// ================================================
// 14. Automatic cleanup of deleted subjects
// ================================================
if (!function_exists('chamelearn_cleanup_deleted_subjects')) {
    function chamelearn_cleanup_deleted_subjects() {
        global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $wpdb->query("DELETE FROM {$wpdb->prefix}sm_lessons WHERE subject_id NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit'))");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $wpdb->query("DELETE FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit'))");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $wpdb->query("DELETE FROM {$wpdb->prefix}sm_student_progress WHERE subject_id NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit'))");
        if (function_exists('wp_cache_flush')) wp_cache_flush();
    }
    add_action('init', 'chamelearn_cleanup_deleted_subjects', 5);
    add_action('admin_init', 'chamelearn_cleanup_deleted_subjects', 5);
}
