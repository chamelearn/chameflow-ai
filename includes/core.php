<?php
/**
 * ChameFlow AI core. Loaded from chamelearn.php only when no other ChameLearn build is active.
 *
 * @package ChameFlow AI
 */

if (!defined('ABSPATH')) exit;


// WordPress.org automatically loads translations for the plugin text domain.

require_once CHAMELEARN_PATH . 'includes/class-chamelearn-config.php';
require_once CHAMELEARN_PATH . 'includes/user-profile.php';
require_once CHAMELEARN_PATH . 'includes/student-progress.php';
require_once CHAMELEARN_PATH . 'includes/interactive-lessons/lesson-editor.php';
require_once CHAMELEARN_PATH . 'includes/interactive-lessons/item-integrity.php';
require_once CHAMELEARN_PATH . 'includes/file-upload-handler.php';
require_once CHAMELEARN_PATH . 'includes/translate-handler.php';
require_once CHAMELEARN_PATH . 'includes/tts-handler.php';
require_once CHAMELEARN_PATH . 'includes/ask-handler.php';
require_once CHAMELEARN_PATH . 'includes/class-chamelearn-lms-bridge.php';
if (!defined('CHAMELEARN_GEMINI_KEY')) {
    define('CHAMELEARN_GEMINI_KEY', get_option('chamelearn_gemini_key', ''));
}

// Embed Mode
add_action('template_redirect', 'chamelearn_embed_mode_check', 1);
function chamelearn_embed_mode_check() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed URL parameters.
    if (isset($_GET['sm_lesson_id']) && isset($_GET['sm_embed']) && sanitize_text_field(wp_unslash($_GET['sm_embed'])) === '1') {
        remove_all_actions('wp_head');
        remove_all_actions('wp_print_styles');
        remove_all_actions('wp_print_head_scripts');
        remove_all_actions('wp_footer');
        remove_all_actions('wp_print_footer_scripts');
        remove_all_actions('wp_enqueue_scripts');
        remove_all_actions('loop_start');
        remove_all_actions('loop_end');
        remove_all_actions('the_content');
        remove_all_actions('the_post');
        
        show_admin_bar(false);
        
        add_action('wp_head', 'chamelearn_embed_head', 1);
        add_action('wp_footer', 'chamelearn_embed_footer', 1);
        add_filter('template_include', 'chamelearn_embed_template_inline', 999);
    }
}

function chamelearn_embed_head() {
    ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ChameFlow AI Lesson</title>
<!-- assets loaded via wp_enqueue -->
    

    <?php
}

function chamelearn_embed_footer() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed URL parameters are used only to select the lesson view.
    $lesson_id = absint(wp_unslash($_GET['sm_lesson_id'] ?? 0));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed URL parameter.
    $subject_id = absint(wp_unslash($_GET['subject'] ?? 0));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter controls the display mode only.
    $mode = (isset($_GET['sm_edit_mode']) && sanitize_text_field(wp_unslash($_GET['sm_edit_mode'])) === 'true') ? 'teacher' : 'student';
    ?>
    

    <div id="chamelearn-root" class="chamelearn-container" 
         data-lesson-id="<?php echo esc_attr($lesson_id); ?>" 
         data-subject-id="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_attr($subject_id); ?>"
         data-mode="<?php echo esc_attr($mode); ?>"></div>
    <?php
}

function chamelearn_embed_template_inline($template) {
    ?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head><?php wp_head(); ?></head>
    <body <?php body_class(); ?>><?php wp_footer(); ?></body>
    </html>
    <?php
    exit;
}

register_activation_hook(CHAMELEARN_FILE, 'chamelearn_create_profile_page');
function chamelearn_create_profile_page() {
    // تم تغيير المسار لتعزيز هوية ChameFlow AI وإزالة Study Mate
    $page = get_page_by_path('chamelearn-dashboard');
    if (!$page) {
        wp_insert_post([
            'post_title'   => __('ChameFlow AI Dashboard', 'chameflow-ai'),
            'post_name'    => 'chamelearn-dashboard',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => '[chamelearn_profile]',
            'post_author'  => 1,
            'post_excerpt' => __('ChameFlow AI Dashboard — Shows personalized content based on your role', 'chameflow-ai')
        ]);
    }
    
    if (!get_option('chamelearn_welcomed')) {
        update_option('chamelearn_welcomed', 'pending');
    }
}

register_activation_hook(CHAMELEARN_FILE, 'chamelearn_create_tables');
function chamelearn_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $lessons_table = esc_sql($wpdb->prefix . 'sm_lessons');
    $sql_lessons = "CREATE TABLE IF NOT EXISTS {$lessons_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        teacher_id bigint(20) NOT NULL,
        subject_id bigint(20) NOT NULL,
        title text NOT NULL,
        video_url text NULL,
        status varchar(20) NOT NULL DEFAULT 'draft',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY teacher_id (teacher_id), KEY subject_id (subject_id)
    ) {$charset_collate};";

    $interactions_table = $wpdb->prefix . 'sm_interactions';
    $sql_interactions = "CREATE TABLE IF NOT EXISTS {$interactions_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        lesson_id bigint(20) NOT NULL,
        type varchar(50) NOT NULL,
        content longtext NOT NULL,
        logical_key varchar(100) NOT NULL,
        subject_id bigint(20) NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY lesson_id (lesson_id), KEY subject_id (subject_id)
    ) {$charset_collate};";

    $subjects_table = $wpdb->prefix . 'sm_subjects';
    $sql_subjects = "CREATE TABLE IF NOT EXISTS {$subjects_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        name varchar(100) NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY name (name)
    ) {$charset_collate};";

    $reports_table = esc_sql($wpdb->prefix . 'sm_lesson_reports');
    $sql_reports = "CREATE TABLE IF NOT EXISTS {$reports_table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        lesson_id bigint(20) NOT NULL,
        subject_id bigint(20) NOT NULL,
        user_id bigint(20) NOT NULL,
        issue text NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY lesson_id (lesson_id), KEY user_id (user_id)
    ) {$charset_collate};";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_lessons);
    dbDelta($sql_interactions);
    dbDelta($sql_subjects);
    dbDelta($sql_reports);
}

add_action('init', 'chamelearn_add_rewrite_rules');
function chamelearn_add_rewrite_rules() {
    add_rewrite_rule('^study-myte/lesson/([0-9]+)/?$', 'index.php?sm_lesson_id=$matches[1]', 'top');
}

add_filter('query_vars', 'chamelearn_register_query_vars');
function chamelearn_register_query_vars($vars) {
    $vars[] = 'sm_lesson_id';
    return $vars;
}

register_activation_hook(CHAMELEARN_FILE, 'chamelearn_flush_rewrites');
register_deactivation_hook(CHAMELEARN_FILE, 'chamelearn_flush_rewrites');
function chamelearn_flush_rewrites() {
    chamelearn_add_rewrite_rules();
    flush_rewrite_rules();
}

function chamelearn_get_lesson_context() {
    $lesson_id = null;
    $subject_id = null;

    if (get_query_var('sm_lesson_id')) {
        $lesson_id = (int) get_query_var('sm_lesson_id');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter.
        $subject_id = absint(wp_unslash($_GET['subject'] ?? 0));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only for lesson routing; no state is changed.
    } elseif (isset($_GET['sm_lesson_id'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used for lesson routing; no state is changed.
        $lesson_id = absint(wp_unslash($_GET['sm_lesson_id']));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter.
        $subject_id = absint(wp_unslash($_GET['subject'] ?? 0));
    }

    if ($lesson_id && $subject_id) {
        global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional query against ChameFlow AI-owned tables; parameters are prepared where applicable.
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sm_lessons WHERE id = %d AND subject_id = %d",
            $lesson_id, $subject_id
        ));
        if ($exists) return compact('lesson_id', 'subject_id');
    }
    return null;
}

add_shortcode('chameflow-ai', 'chamelearn_shortcode');
function chamelearn_shortcode($atts) {
    $atts = shortcode_atts(['lesson_id' => '', 'subject_id' => ''], $atts, 'chameflow-ai');
    $lesson_id = (int) $atts['lesson_id'];
    $subject_id = (int) $atts['subject_id'];

    if (!$lesson_id || !$subject_id) {
        return '<p style="color:red; padding: 1rem; background: #fee;">❌ ' . esc_html__('Shortcode error: You must specify lesson_id and subject_id.', 'chameflow-ai') . '</p>';
    }

    global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional query against ChameFlow AI-owned tables; parameters are prepared where applicable.
    $lesson = $wpdb->get_row($wpdb->prepare(
        "SELECT id, status, teacher_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d AND subject_id = %d",
        $lesson_id, $subject_id
    ));

    if (!$lesson) return '<p style="color:#6b7280; padding: 1rem; background: #f9fafb;">🔒 ' . esc_html__('Lesson not found with this ID.', 'chameflow-ai') . '</p>';
    if (!current_user_can('edit_posts') && $lesson->status !== 'published') {
        return '<p style="color:#6b7280; padding: 1rem; background: #f9fafb;">🔒 ' . esc_html__('This lesson is not available for students right now.', 'chameflow-ai') . '</p>';
    }

    return sprintf('<div id="chamelearn-root" class="chamelearn-container" data-lesson-id="%d" data-subject-id="%d"></div>', $lesson_id, $subject_id);
}

if (!shortcode_exists('chamelearn_profile')) {
    add_shortcode('chamelearn_profile', 'chamelearn_profile_shortcode_fallback');
    function chamelearn_profile_shortcode_fallback() {
        if (function_exists('chamelearn_profile_shortcode')) {
            return chamelearn_profile_shortcode([]);
        }
        return '<p style="padding: 20px; background: #fef3c7; border-radius: 8px; text-align: center;">⚠️ ' . esc_html__('Dashboard shortcode is not available right now.', 'chameflow-ai') . '</p>';
    }
}

add_action('wp_footer', 'chamelearn_auto_inject_interface');
function chamelearn_auto_inject_interface() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only for page routing.
    if (empty($_GET['sm_lesson_id']) || !is_user_logged_in()) return;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only for page routing.
    if (isset($_GET['sm_embed']) && sanitize_text_field(wp_unslash($_GET['sm_embed'])) === '1') return;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only for page routing.
    if ((is_page() || is_singular('page')) && !isset($_GET['sm_lesson_id'])) return;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lesson URL parameter.
    $lesson_id = absint(wp_unslash($_GET['sm_lesson_id']));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter.
        $subject_id = absint(wp_unslash($_GET['subject'] ?? 0));
    if (!$subject_id) {
        global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional query against ChameFlow AI-owned tables; parameters are prepared where applicable.
        $subject_id = (int) $wpdb->get_var($wpdb->prepare("SELECT subject_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $lesson_id));
    }
    if (!$subject_id) return;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter controls preview mode only.
    $is_preview = isset($_GET['preview_as_student']) && sanitize_text_field(wp_unslash($_GET['preview_as_student'])) === 'true';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter controls editor mode only.
    $is_edit = isset($_GET['sm_edit_mode']) && sanitize_text_field(wp_unslash($_GET['sm_edit_mode'])) === 'true';
    $mode = ($is_edit && !$is_preview && current_user_can('edit_posts')) ? 'teacher' : 'student';

    echo '<div id="chamelearn-root" class="chamelearn-container" 
              data-lesson-id="' . esc_attr($lesson_id) . '" 
              data-subject-id="' . esc_attr($subject_id) . '"
              data-mode="' . esc_attr($mode) . '"></div>';
}

add_action('wp_enqueue_scripts', 'chamelearn_load_core_scripts');

/**
 * Whether the current front-end request renders the ChameFlow AI dashboard.
 */
function chamelearn_is_dashboard_page() {
    if (is_admin()) return false;
    if (is_singular()) {
        $post = get_post();
        if ($post && has_shortcode($post->post_content, 'chamelearn_profile')) return true;
    }
    $page_id = (int) get_option('chamelearn_dashboard_page_id');
    if ($page_id && is_page($page_id)) return true;
    return false;
}

/**
 * Enqueue the dashboard stylesheet and its inline CSS/JS during wp_enqueue_scripts.
 *
 * The dashboard used to enqueue its assets while the shortcode rendered, which is
 * after wp_head has printed, so the inline CSS and the inline dashboard script
 * (smCreateLesson, smOpenSubjectDetails, smOpenLessonFloat ...) never reached the
 * page and every button on the dashboard was dead.
 */
add_action('wp_enqueue_scripts', 'chamelearn_enqueue_dashboard_assets', 20);
function chamelearn_enqueue_dashboard_assets() {
    if (!is_user_logged_in()) return;
    if (!chamelearn_is_dashboard_page()) return;
    wp_enqueue_style('chamelearn-dashboard');
    wp_add_inline_style('chamelearn-dashboard', chamelearn_get_dashboard_css());
    wp_enqueue_script('chamelearn-dashboard');
    wp_add_inline_script('chamelearn-dashboard', chamelearn_get_dashboard_js());
    wp_enqueue_script('chamelearn-dashboard-create', CHAMELEARN_URL . 'assets/js/dashboard-create-lesson.js', ['chamelearn-dashboard'], CHAMELEARN_VERSION, true);
}

function chamelearn_load_core_scripts() {
    $is_teacher = is_user_logged_in() && current_user_can('edit_posts');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only to select the frontend view.
    $is_dashboard = (is_page() || is_singular('page')) && !isset($_GET['sm_lesson_id']);

    wp_enqueue_style('chamelearn-fontawesome', CHAMELEARN_URL . 'assets/vendor/fontawesome/css/all.min.css', [], '6.7.2');
    wp_enqueue_style('chamelearn-tokens', CHAMELEARN_URL . 'assets/css/cl-tokens.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-fonts', CHAMELEARN_URL . 'assets/css/cl-fonts.css', ['chamelearn-tokens'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-css', CHAMELEARN_URL . 'assets/css/chame-learn.css', ['chamelearn-tokens', 'chamelearn-fonts'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-touch', CHAMELEARN_URL . 'assets/css/cl-touch.css', ['chamelearn-css'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-video-buttons', CHAMELEARN_URL . 'assets/css/cl-video-buttons.css', ['chamelearn-touch'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-main-interface', CHAMELEARN_URL . 'assets/css/main-interface.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-exercises', CHAMELEARN_URL . 'assets/css/exercises.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-student-interface', CHAMELEARN_URL . 'assets/css/student-interface.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-exercises-student', CHAMELEARN_URL . 'assets/css/exercises-student.css', [], CHAMELEARN_VERSION);

    wp_enqueue_style('chamelearn-profile', CHAMELEARN_URL . 'assets/css/profile-settings.css', [], CHAMELEARN_VERSION);
    wp_register_style('chamelearn-dashboard', CHAMELEARN_URL . 'assets/css/dashboard-base.css', [], CHAMELEARN_VERSION);
    wp_register_script('chamelearn-dashboard', CHAMELEARN_URL . 'assets/js/dashboard.js', ['jquery'], CHAMELEARN_VERSION, true);
    wp_enqueue_script('chamelearn-profile', CHAMELEARN_URL . 'assets/js/profile-settings.js', ['jquery'], CHAMELEARN_VERSION, true);

    wp_enqueue_script('chamelearn-student', CHAMELEARN_URL . 'assets/js/student-interface.js', ['jquery'], CHAMELEARN_VERSION, true);
    
    $lessons_cache = chamelearn_get_published_lessons_cache();

    // Lesson view context: students render the lesson from #chamelearn-root and the
    // student scripts have no ChameFlow state, so expose the ids here as well.
    $current_lesson_id = 0;
    $current_subject_id = 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used for lesson routing.
    $maybe_lesson_id = absint(wp_unslash($_GET['sm_lesson_id'] ?? 0));
    if (!$maybe_lesson_id) {
        $maybe_lesson_id = absint(get_query_var('sm_lesson_id'));
    }
    if ($maybe_lesson_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional read from a ChameFlow AI-owned table.
        $lesson_row = $wpdb->get_row($wpdb->prepare("SELECT id, subject_id FROM {$wpdb->prefix}sm_lessons WHERE id = %d", $maybe_lesson_id), ARRAY_A);
        if ($lesson_row) {
            $current_lesson_id = (int) $lesson_row['id'];
            $current_subject_id = (int) $lesson_row['subject_id'];
        }
    }
    
    wp_localize_script('chamelearn-student', 'ChameLearnConfig', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('chamelearn_nonce'),
        'pluginUrl' => CHAMELEARN_URL,
        'lessonsCache' => $lessons_cache,
        'is_teacher' => $is_teacher,
        'is_dashboard' => $is_dashboard,
        'version' => CHAMELEARN_VERSION,
        'lessonId' => $current_lesson_id,
        'subjectId' => $current_subject_id,
        'strings' => [
            'loading' => __('Loading...', 'chameflow-ai'),
            'error' => __('Error', 'chameflow-ai'),
            'success' => __('Success', 'chameflow-ai'),
            'save' => __('Save', 'chameflow-ai'),
            'cancel' => __('Cancel', 'chameflow-ai'),
            'delete' => __('Delete', 'chameflow-ai'),
            'confirm_delete' => __('Are you sure you want to delete this?', 'chameflow-ai'),
            
        ]
    ]);

    if ($is_teacher) {
        wp_enqueue_script('chamelearn-main', CHAMELEARN_URL . 'assets/js/main.js', ['jquery', 'chamelearn-student'], CHAMELEARN_VERSION, true);
        wp_enqueue_script('chamelearn-exercises', CHAMELEARN_URL . 'assets/js/exercises.js', ['chamelearn-main'], CHAMELEARN_VERSION, true);
        wp_enqueue_script('chamelearn-text-tools', CHAMELEARN_URL . 'assets/js/text-tools.js', ['chamelearn-main'], CHAMELEARN_VERSION, true);
        // Optional advanced modules are not enqueued on this view.

        wp_localize_script('chamelearn-main', 'ChameLearnConfig', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('chamelearn_nonce'),
            'ajax_nonce' => wp_create_nonce('sm_ajax_nonce'),
            'is_teacher' => $is_teacher,
            'pluginUrl' => CHAMELEARN_URL,
            'lessonsCache' => $lessons_cache,
            'current_subject_id' => function_exists('chamelearn_detect_current_subject_id') ? chamelearn_detect_current_subject_id() : 0,
            'active_lms' => function_exists('chamelearn_get_active_lms_name') ? chamelearn_get_active_lms_name() : 'WordPress',
            'is_dashboard' => $is_dashboard,
            'version' => CHAMELEARN_VERSION,
            'plan' => ChameLearn_Config::get_plan(),
        ]);
    } else {
        wp_enqueue_script('chamelearn-exercises-student', CHAMELEARN_URL . 'assets/js/exercises-student.js', ['chamelearn-student'], CHAMELEARN_VERSION, true);
        // Optional advanced modules are not enqueued on this view.
    }
}

function chamelearn_get_published_lessons_cache() {
    global $wpdb;
    // This is a fixed ChameFlow AI-owned table name; it cannot contain user input.
    $lessons_table = esc_sql($wpdb->prefix . 'sm_lessons');
    
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional read from a fixed ChameFlow AI-owned table.
    $lessons = $wpdb->get_results(
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed plugin-owned table identifier; no user-controlled SQL fragments.
        "SELECT id, subject_id, title, video_url, status FROM " . $lessons_table . " WHERE status = 'published' ORDER BY subject_id ASC, created_at DESC",
        ARRAY_A
    );
    
    $cache = [];
    foreach ($lessons as $lesson) {
        $video_key = null;
        if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $lesson['video_url'], $m)) {
            $video_key = 'yt_' . $m[1];
        } elseif (preg_match('/vimeo\.com\/(\d+)/', $lesson['video_url'], $m)) {
            $video_key = 'vm_' . $m[1];
        } elseif (preg_match('/\/wp-content\/uploads\/[^\/]+\/([^\/]+\.(mp4|webm|ogg|mov))$/i', $lesson['video_url'], $m)) {
            $video_key = 'local_' . md5($m[1]);
        }
        
        if ($video_key) {
            $cache_key = $lesson['subject_id'] . '_' . $video_key;
            $cache[$cache_key] = [
                'lesson_id' => $lesson['id'],
                'subject_id' => $lesson['subject_id'],
                'title' => $lesson['title'],
                'status' => $lesson['status'],
                'video_url' => $lesson['video_url']
            ];
        }
    }
    return $cache;
}

// Build smart prompt (AI prompts stay in English - they go to AI model)
/**
 * The two instructions every section prompt carries, plus the claim rules.
 * Written once and used by both the text path and the file path, so the two
 * builds and the two input modes cannot drift apart.
 */
function chamelearn_section_rules() {
    return <<<'CHAMELEARN_RULES'
Two rules come before everything else in this task.

Coverage. Every section of the source must appear in this section. This is not a summary of the first part of the source. Where the source has layers, each layer appears; where it has headings, each heading is answered.

Verify before emitting. Check each statement you are about to make according to the lesson's own material, before you emit the section, and remove any statement that material does not support. The reference for the check is the source in front of you, never general knowledge and never your own priors. Where what you know and what the material says disagree, the material wins.

Every causal claim ("because", "so", "leads to", "results in"), every temporal claim ("before", "after", "first"), every directional claim ("toward", "away from", "in the direction of") and every quantity you write must be one the source states. Where the source does not state it, drop it. Do not soften it into weaker words. Do not add a quotation, a citation, a line reference or a source sentence to support a claim: a citation the reader cannot verify is worse than the omission, and an invented quotation is the worst output you can produce.

Write in the same language as the source. Write for the reader the source itself is written for: define a word that reader would not know where you first use it, and do not explain what that reader already knows.

Do not report that you checked, do not describe your process, and do not add an introduction, a title or a conclusion. Return only the section.
CHAMELEARN_RULES;
}

/**
 * The allowed exercise types for this build, as a clean list.
 */
function chamelearn_resolve_allowed_types($input) {
    $plan_types = ChameLearn_Config::get_plan()['types'];
    $types = null !== $input
        ? (is_array($input) ? $input : json_decode((string) $input, true))
        : $plan_types;
    if (!is_array($types)) {
        $types = $plan_types;
    }
    $types = array_values(array_filter(array_map('sanitize_key', $types)));
    $types = array_values(array_intersect($types, $plan_types));
    if (empty($types)) {
        $types = $plan_types;
    }
    return $types;
}

/**
 * What one exercise type must carry, for the shape line in the exercises prompt.
 */
function chamelearn_exercise_type_rule($type) {
    $rules = array(
        'mcq'        => 'an mcq item carries exactly four options, and its correct_answer equals exactly one of them',
        'true_false' => 'a true_false item carries correct_answer exactly "true" or "false", and the statement is false because of the material, never only because of a negation added to a true sentence',
        'matching'   => 'a matching item carries pairs of {"left":"...","right":"..."}, the right column shuffled so the key is not the identity mapping, and may carry extra_rights as decoys',
        'word_order' => 'a word_order item carries its elements in the order the material fixes, as correct_answer',
        'find_error' => 'a find_error item carries the wrong span as correct_answer and the corrected_sentence',
    );
    return isset($rules[$type]) ? $rules[$type] : '';
}

/**
 * One example item of the given type, for the JSON shape line.
 */
function chamelearn_exercise_example_item($type) {
    $examples = array(
        'mcq'        => '{"type": "mcq", "question": "Question text", "options": ["A", "B", "C", "D"], "correct_answer": "the one option that is right", "explanation": "one line naming the source fact the answer rests on"}',
        'true_false' => '{"type": "true_false", "question": "Statement text", "correct_answer": "true", "explanation": "one line naming the source fact the answer rests on"}',
        'matching'   => '{"type": "matching", "question": "Match each item with its description", "pairs": [{"left": "term", "right": "its description"}], "extra_rights": ["a decoy description"], "explanation": "one line naming the source fact the key rests on"}',
        'word_order' => '{"type": "word_order", "question": "Put the steps in order", "elements": ["first", "second", "third"], "correct_answer": ["first", "second", "third"], "explanation": "one line naming the source fact the order rests on"}',
        'find_error' => '{"type": "find_error", "question": "The sentence with one wrong word", "correct_answer": "the wrong word", "corrected_sentence": "the sentence with the right word restored", "explanation": "one line naming the source fact that makes it wrong"}',
    );
    return isset($examples[$type]) ? $examples[$type] : $examples['mcq'];
}

/**
 * The definition of one section, as instructions the model reads.
 * Returns null for a section this build does not have.
 */
function chamelearn_section_brief($section, $exercise_count = 10, $allowed_types = null) {
    $briefs = array(
        'summary' => <<<'CHAMELEARN_SECTION'
## What this section is
The summary is the spine of the lesson. A student who reads only the summary must be able to answer this lesson's exercises and state the source's main claims. A teacher points at it and says: this is what the lesson teaches.

## What it must contain
- The relation, rule or law the lesson is about, stated in the summary itself and in the source's own form, with the equation where the source gives one. This is not conditional on whether it reads as one of the source's claims: a summary of a lesson about a law that never states the law is not a summary of that lesson.
- The source's main claim, stated as a claim.
- The distinctions the source draws, each attached to what it distinguishes.
- Every quantity, name, date, formula or worked result that carries a claim in the source, with what it is attached to: 70 percent of what, measured how. A number without its subject is not a fact.
- The source's own framing of why the material matters, where the source gives one.
- The source's own layers, by name. Take the source's headings, and the sub-claims under each, as a checklist, and represent every one of them somewhere in the summary.
- Every fact the lesson's exercises and questions test. You do not see those items, so carry this as full coverage of the source: a fact an item tests and the summary never states is a defect in the summary, whatever else the summary does well.

## What it must never contain
- A bullet in the shape "X is Y, as in Z", where Z is a phrase lifted from the source to fill a format rather than to teach anything.
- A definition list. Definitions belong to the key concepts section.
- A misconception line ("Wrong: ... Correct: ..."). That is an exercise, and it hands the student the answer before they are asked.
- The same fact twice in different words.
- A sentence built out of the source's title, chapter name or author and presented as content.
- Anything the source does not say.

## Check before you emit it
- Every heading of the source is represented, and every sub-claim under it. A layer of the source that appears in no bullet is a defect even when every bullet is true.
- The layers are ranked, not merely present. Where the source's layers are unequal, the layer carrying the governing relation and its distinctions outranks the historical and background layers, and a summary in which historical or background bullets outnumber the bullets carrying the relation and its distinctions is a defect. Judge this as a property of the summary: do not compute a ratio and do not pad the relation bullets to win one.
- Every fact an exercise or a question tests appears here. If the summary would leave an item's fact unstated, the summary is wrong, not the item.

## Form
Bullet points, one fact per bullet, each starting with •, in the source's own order. There is no length target: a long summary is not a defect and a short one is not a virtue. What counts is whether it does this job on this source.
CHAMELEARN_SECTION,

        'explanation' => <<<'CHAMELEARN_SECTION'
## What this section is
The explanation supplies the connective tissue the source leaves implicit: the order in which things happen, and what causes what. Your reader has not read the source and needs the mechanism, not a list of its parts. A teacher uses it to walk a class through the material once, in the source's own order, before practice starts.

## What it must contain
- The sequence the source states, in the source's order.
- Every mechanism the source teaches, including the ones its later headings carry. Take the headings and the mechanisms under each as a checklist and trace every one of them. An explanation built from the opening paragraphs and stopped there has covered the source's first layer and missed the rest.
- Every cause-and-effect link the source states, with its direction intact.
- The transitions the source gives between stages, so the reader can follow from one to the next.
- Where the source explains why something matters, that reason.

## What it must never contain
- Definitions. That is the key concepts section's work, and a section that defines its terms leaves its own work undone.
- A line with no mechanism in it. Every line must name something that starts, drives, changes or results from something else. A line that would read the same in a glossary of terms is not an explanation line.
- A causal link the source does not state, however true it is in the world. "Because" is the easiest word in the language to invent with.
- Certainty beyond the source's, for example turning "reduces the error" into "reaches the best result".

## Form
Prose, in the source's order, in paragraphs. A chain of cause and effect does not survive being cut into bullets. There is no length target.
CHAMELEARN_SECTION,

        'concepts' => <<<'CHAMELEARN_SECTION'
## What this section is
This is the vocabulary the student must be able to use after the lesson. Each line is a term the source defines or relies on, with a definition that says what the thing is or what it does. A teacher uses the list for pre-teaching and for the vocabulary question on a test, so every line must work as a flashcard: term on one side, a correct definition on the other.

## What it must contain
- Every term the source defines, in the source's own sense.
- Every term the source relies on without defining, where the source's meaning is clear from its use.
- For a source in a language other than English, the standard English term in parentheses after the term.
- A definition that says what the concept is or what it does.

## What it must never contain
- The source's title, book name, chapter heading or author as a concept. A heading is a location, not a term.
- A circular definition, where the term reappears inside its own definition.
- A definition that only spells out the term's name, or only says where the term sits.
- A definition that contradicts the source, including a familiar definition imported from outside it. This is the section a student memorises, so a confident wrong definition is the worst defect you can produce here.
- A concept the source does not mention.
- Two definitions for one term. One gloss and then a second after a semicolon, a dash or an "or" is two definitions, and it teaches the student that the term means two unrelated things.

## Form
One line per term, each starting with •, in the shape "Term (English term): one-sentence definition". There is no length target.
CHAMELEARN_SECTION,

        'examples' => <<<'CHAMELEARN_SECTION'
## What this section is
An example here is a worked application: the concept applied to numeric values or to a concrete case, with the steps shown and a result reached. Its value is that a student watches the rule do something instead of reading it stated again. A sentence lifted from the source that merely mentions the concept is a summary line, not an example, however true it is.

## What it must contain
- For each example: the concrete case or the numeric values, the concept applied to them, the steps that follow, and the result they reach.
- Where the source works a calculation or a case, that work with its result, not a description of it.
- The concept named at the point where it is applied, so the student sees which rule is doing the work.
- Where the source states a condition or class of case under which the rule stops holding, that case is an example, worked from the source's own statement; where the source gives no numbers for it, the case is stated without inventing values.

## What it must never contain
- A source sentence that mentions the concept without applying it to anything.
- A restatement of a definition with an example label on it.
- A case the source does not support, unless its facts are marked as outside the text.
- The claim that the source has no examples, when the source applies any rule to any value or case.

## Test each example before you emit it
Delete the concept's name from the line. If what remains is a general claim rather than a case with values or steps, the line is not an example and must be replaced. Each example answers "applied to what?" with a case or with values, and "and then what?" with a result. A formula restated with its symbols in place of numbers is not a worked application: the values are numeric, or the case is concrete.

The failure case is what the rule governs, not the worked example. A worked example may apply the source's own equation to values that are plainly the example's own setup, because the arithmetic is checkable: ten volts across two ohms is five amperes whatever the source says. What is forbidden is an invented fact presented as something the source stated.

## Form
Bullet points, one worked case per bullet, each starting with •. There is no length target.
CHAMELEARN_SECTION,

        'questions' => <<<'CHAMELEARN_SECTION'
## What this section is
This is the comprehension check that follows the lesson. It exists so a teacher can see whether the student took the material in, and so the student can test themselves before the exercises. Every question must be answerable from the lesson, must ask about something the source actually says, and must come with its answer.

## What it must contain
- A question on the source's opening claim and on each of its sections.
- Questions on the specific facts, including the numbers, named items and definitions that carry the lesson.
- The answer to each question, stated, not implied.
- Answers in complete sentences, in the source's terms.

## What it must never contain
- The same question shape repeated for every bullet ("what is the primary function of X", "what is the primary role of Y"). If the set can be generated by rewriting each heading as a question, it is not a comprehension check.
- A question about the source's title, chapter name or author.
- A question whose answer is not in the lesson.
- Two questions on one fact while another fact goes untested.
- A question that gives away its own answer, or one a student can answer without the lesson.

## Form
One question per line, each starting with •, in the shape "• question [answer]". There is no length target.
CHAMELEARN_SECTION,

        'exercises' => <<<'CHAMELEARN_SECTION'
## What this section is
The exercises are where the lesson is tested. Each item must be answerable by a student who has done the lesson, must test something the source actually teaches, and must have an answer key a teacher can defend to a class. The set as a whole must use the item types the source can support, so the student meets the material in more than one form.

## The count
Generate exactly {exercise_count} exercises. The count changes how many facts are tested, never how well one item is written.
- Each item is a complete item of its type, held to every condition below. A short set is not a licence for easier items, thinner distractors or a cheaper type.
- No padding. If {exercise_count} items are asked for, {exercise_count} facts are tested. An item that repeats another's fact, or that exists to reach the count, is a defect.
- Choose by coverage. With fewer items than the source has parts, take one item per part of the source in its own order, and never a second item on a fact while a part of the source goes untested.

## The types
Use only these types: {allowed_types}. A restricted type list removes types; it does not lower the bar on the types that remain, and those items carry the whole coverage load on their own.

## What every item must contain
- Items spread across the lesson's facts, not clustered on the first paragraph.
- A correct answer key for every item, checked against the source.
- A one-line explanation naming the source fact the answer rests on.
- Distractors that are wrong for a reason a student could be tempted by.

## What no item may contain
{type_specific_prohibitions}
- Two items testing the same fact.
- An answer key that is wrong, or an explanation that argues for the wrong answer.
- An item type the source cannot support, filled with content the source does not contain.

## Form
Return JSON only, in this shape:
{"exercises": [{example_item}], "estimated_time_minutes": 10}
CHAMELEARN_SECTION,
    );

    if (!isset($briefs[$section])) {
        return null;
    }

    $types = chamelearn_resolve_allowed_types($allowed_types);
    $brief = $briefs[$section];

    if ('exercises' === $section) {
        $count = absint($exercise_count);
        if ($count < 1) {
            $count = 10;
        }
        // Never ask the model for more than this build will keep: the plan maximum is the
        // ceiling the request is validated against, so the prompt and the trim agree.
        $count = min($count, ChameLearn_Config::get_plan()['questions_per_exercise']);
        $shape_lines = array();
        foreach ($types as $type) {
            $rule = chamelearn_exercise_type_rule($type);
            if ('' !== $rule) {
                $shape_lines[] = '- ' . $rule . '.';
            }
        }
        $brief .= "\nPer type, in this set:\n" . implode("\n", $shape_lines);

        // Only the prohibitions that can apply to a type this set allows are stated, so a
        // restricted list never reads as an invitation to emit the types it excludes.
        $prohibitions = array();
        if (in_array('matching', $types, true)) {
            $prohibitions[] = '- A matching item whose correct answer is the identity mapping, or any mapping a student can produce by counting. Shuffle the right column so the answer is a real choice.';
        }
        if (in_array('true_false', $types, true)) {
            $prohibitions[] = '- A true-or-false item that is false only because of a negation added to a true sentence. It tests reading care, not the material.';
        }
        if (in_array('find_error', $types, true)) {
            $prohibitions[] = '- A find-the-error item whose marked span is not actually wrong, or cannot be located by a student who knows the lesson.';
            $prohibitions[] = '- A find-the-error item whose only error is a number no reader could know was wrong without having memorised the source.';
        }
        if (empty($prohibitions)) {
            $prohibitions[] = '- An item whose answer a student could reach by counting or by guessing rather than by knowing the material.';
        }

        $brief = str_replace(
            array('{exercise_count}', '{allowed_types}', '{type_specific_prohibitions}', '{example_item}'),
            array((string) $count, implode(', ', $types), implode("\n", $prohibitions), chamelearn_exercise_example_item($types[0])),
            $brief
        );
    }

    return $brief;
}

function chamelearn_build_smart_prompt($section, $text, $user_context = '', $exercise_count = null, $allowed_types_input = null) {
    $brief = chamelearn_section_brief($section, null !== $exercise_count ? $exercise_count : 10, $allowed_types_input);
    if (null === $brief) {
        return ["ok" => false, "error" => __("Unknown section", "chameflow-ai")];
    }
    return chamelearn_section_rules()
        . "\n\n" . $brief
        . "\n\nSource text:\n" . $text;
}


add_action('wp_ajax_chamelearn_process', 'chamelearn_process');

function chamelearn_process() {
    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_send_json_error(['error' => __('You do not have permission to generate lesson content.', 'chameflow-ai')], 403);
    }
    if (!is_user_logged_in()) {
        wp_send_json_error(['error' => __('You must be logged in.', 'chameflow-ai')], 401);
    }
    $chamelearn_nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($chamelearn_nonce, 'chamelearn_nonce')) {
        wp_send_json_error(['error' => __('Invalid security token.', 'chameflow-ai')], 403);
    }

    $section = sanitize_text_field(wp_unslash($_POST['section'] ?? 'summary'));
    // user_profile is structured JSON; its decoded values are recursively sanitized below.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Structured JSON is decoded first, then every value is sanitized with map_deep().
    $user_profile = json_decode(isset($_POST['user_profile']) ? wp_unslash($_POST['user_profile']) : '[]', true);
    if (!is_array($user_profile)) {
        $user_profile = [];
    } else {
        $user_profile = map_deep($user_profile, 'sanitize_text_field');
    }

    $lesson_id = isset($_POST['lesson_id']) ? intval(wp_unslash($_POST['lesson_id'])) : 0;
    $subject_id = isset($_POST['subject_id']) ? intval(wp_unslash($_POST['subject_id'])) : 0;

    $prompt_exercise_count = isset($_POST['exercise_count']) ? absint(wp_unslash($_POST['exercise_count'])) : 10;
    $prompt_allowed_types = isset($_POST['allowed_types']) ? sanitize_textarea_field(wp_unslash($_POST['allowed_types'])) : null;

    if ($section === 'exercises') {
        $user_id = get_current_user_id();
        
        $request_data = [
            'exercise_count' => absint(wp_unslash($_POST['exercise_count'] ?? 10)),
            'allowed_types' => isset($_POST['allowed_types']) ? sanitize_textarea_field(wp_unslash($_POST['allowed_types'])) : null
        ];
        
        $validation = ChameLearn_Config::validate_exercise_request($request_data);
        if (is_wp_error($validation)) {
            wp_send_json_error(['error' => $validation->get_error_message()]);
            wp_die();
        }
        // The count the teacher requests is exactly what the student gets: trim the
        // generated set to it, never to the plan maximum.
        $requested_count = min(
            absint($request_data['exercise_count']),
            ChameLearn_Config::get_plan()['questions_per_exercise']
        );
    }

    $source_type = sanitize_text_field(wp_unslash($_POST['source_type'] ?? 'text'));
    $text = '';
    $use_gemini_multimodal = false;
    $file_path_for_gemini = null;
    $file_mime_for_gemini = null;

    $file_reference = isset($_POST['file_reference']) ? sanitize_key(wp_unslash($_POST['file_reference'])) : '';
    if ($source_type === 'file' && $file_reference !== '') {
        $file_data = chamelearn_get_file_reference($file_reference);
        if (is_wp_error($file_data)) {
            wp_send_json_error(['error' => $file_data->get_error_message()]);
            wp_die();
        }

        $use_gemini_multimodal = true;
        $file_path_for_gemini = $file_data['filepath'];
        $file_mime_for_gemini = $file_data['mime_type'];
    } else {
        $text = sanitize_textarea_field(wp_unslash($_POST['text'] ?? ''));
    }

    if (empty($text) && !$use_gemini_multimodal) {
        wp_send_json_error(['error' => __('Text is required', 'chameflow-ai')]);
        wp_die();
    }

    if (!$use_gemini_multimodal && strlen($text) > 250000) {
        wp_send_json_error(['error' => __('Text is too long. Maximum: 250,000 characters.', 'chameflow-ai')]);
        wp_die();
    }

    if ($use_gemini_multimodal && $file_path_for_gemini) {
        $result = chamelearn_call_gemini_multimodal($section, $file_path_for_gemini, $file_mime_for_gemini, $prompt_exercise_count, $prompt_allowed_types);
    } else {
        $full_prompt = chamelearn_build_smart_prompt($section, $text, '', $prompt_exercise_count, $prompt_allowed_types);
        $result = chamelearn_call_gemini($full_prompt);
    }

    if (!$result['ok']) {
        wp_send_json_error(['error' => $result['error']]);
        wp_die();
    }

    if ($section === 'exercises') {
        $clean_json = chamelearn_extract_json($result['result']);
        if ($clean_json === null || !is_array($clean_json)) {
            wp_send_json_error(['error' => __('Failed to generate valid JSON exercises', 'chameflow-ai')]);
            wp_die();
        }
        
        $estimated_time = null;
        if (isset($clean_json['estimated_time_minutes'])) {
            $estimated_time = (int) $clean_json['estimated_time_minutes'];
            unset($clean_json['estimated_time_minutes']);
        }
        
        // Same normalization Pro applies: keep only valid free-plan items.
        $items = isset($clean_json['exercises']) && is_array($clean_json['exercises']) ? $clean_json['exercises'] : $clean_json;
        $clean_json = ['exercises' => chamelearn_normalize_exercises($items, $requested_count)];
        if (empty($clean_json['exercises'])) {
            wp_send_json_error(['error' => __('Failed to generate valid JSON exercises', 'chameflow-ai')]);
            wp_die();
        }
        
        $result['result'] = $clean_json;
        
        $response_data = ['result' => $result['result']];
        if ($estimated_time) $response_data['estimated_time'] = $estimated_time;
        if ($use_gemini_multimodal) $response_data['processed_by'] = 'gemini_direct_file';
        
        wp_send_json_success($response_data);
        wp_die();
    }
    
    $response_data = ['result' => $result['result']];
    if ($use_gemini_multimodal) $response_data['processed_by'] = 'gemini_direct_file';
    
    wp_send_json_success($response_data);
    wp_die();
}

if (!function_exists('chamelearn_normalize_exercises')) {
    /**
     * Keep only usable free-plan exercises, in Pro's normalized shape.
     *
     * @param array $items Raw items from the generation response.
     * @param int   $max   How many to keep: the count the teacher requested, capped
     *                     at the plan maximum by the caller.
     */
    function chamelearn_normalize_exercises($items, $max = 10) {
        $out = array();
        $seen = array();
        foreach ((array) $items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = sanitize_key((string) ($item['type'] ?? $item['exercise_type'] ?? ''));
            // Free plan types only, so a matching item is never stored in this build. When it
            // grows that type, the invariant the Pro validator relies on is: pairs are kept in
            // pool order so the identity key is correct by construction, correct_answer indexes
            // the right pool (rights plus extra_rights) rather than the display order, and
            // right_order is a full permutation of that pool, so its length equals the pair
            // count plus the extra rights.
            if (!in_array($type, array('mcq', 'true_false'), true)) {
                continue;
            }
            $question = trim(wp_strip_all_tags((string) ($item['question'] ?? $item['text'] ?? '')));
            $answer = $item['correct_answer'] ?? $item['answer'] ?? '';
            if ('' === $question || (is_string($answer) && '' === trim($answer))) {
                continue;
            }
            $key = md5(strtolower($question));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $row = array(
                'type' => $type,
                'question' => $question,
                'correct_answer' => is_bool($answer) ? $answer : sanitize_text_field((string) $answer),
            );
            if ('mcq' === $type) {
                $options = array();
                foreach ((array) ($item['options'] ?? array()) as $option) {
                    $option = sanitize_text_field((string) $option);
                    if ('' !== $option) {
                        $options[] = $option;
                    }
                }
                if (count($options) < 2) {
                    continue;
                }
                $row['options'] = array_slice($options, 0, 4);
            } elseif (!empty($item['options']) && is_array($item['options'])) {
                $row['options'] = array_values(array_map('sanitize_text_field', $item['options']));
            } else {
                $row['options'] = array('True', 'False');
            }
            $out[] = $row;
            if (count($out) >= $max) {
                break;
            }
        }
        return $out;
    }
}

function chamelearn_extract_json($text) {
    $text = preg_replace('/^```(?:json)?\s*/m', '', $text);
    $text = preg_replace('/\s*```$/m', '', $text);
    
    if (preg_match('/(\[.*\])/s', $text, $matches)) {
        $data = json_decode($matches[1], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            return $data;
        }
    }
    return null;
}

function chamelearn_call_gemini($prompt) {
    if (empty(CHAMELEARN_GEMINI_KEY)) {
        return ["ok" => false, "error" => __("No Google Gemini API key is set. Go to ChameFlow AI > Settings, add your key and save it, then try again.", "chameflow-ai")];
    }

    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- ChameFlow AI's core Gemini integration is user-configured and required for the plugin's AI features.
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite-preview:generateContent?key=' . rawurlencode(CHAMELEARN_GEMINI_KEY);
    
    $response = wp_remote_post($url, [
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode([
            "contents" => [[ "parts" => [["text" => $prompt]] ]]
        ], JSON_UNESCAPED_UNICODE),
        'timeout' => 120
    ]);

    if (is_wp_error($response)) {
        return ["ok" => false, "error" => __('Connection error:', 'chameflow-ai') . ' ' . $response->get_error_message()];
    }

    $status = wp_remote_retrieve_response_code($response);
    if ($status !== 200) {
        $raw = wp_remote_retrieve_body($response);
        $json = json_decode($raw, true);
        $msg = $json['error']['message'] ?? __('Unknown error', 'chameflow-ai');
        return ["ok" => false, "error" => "Google AI ({$status}): {$msg}"];
    }

    $raw = wp_remote_retrieve_body($response);
    $json = json_decode($raw, true);

    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return ["ok" => true, "result" => trim($json['candidates'][0]['content']['parts'][0]['text'])];
    }

    return ["ok" => false, "error" => __("No content generated", "chameflow-ai")];
}

function chamelearn_call_gemini_multimodal($section, $file_path, $mime_type, $exercise_count = 10, $allowed_types_input = null) {
    if (empty(CHAMELEARN_GEMINI_KEY)) {
        return ["ok" => false, "error" => __("No Google Gemini API key is set. Go to ChameFlow AI > Settings, add your key and save it, then try again.", "chameflow-ai")];
    }
    
    if (!file_exists($file_path)) {
        return ["ok" => false, "error" => __("File does not exist on server", "chameflow-ai")];
    }
    
    $file_size = filesize($file_path);
    if ($file_size > 50 * 1024 * 1024) {
        return ["ok" => false, "error" => __("File too large for direct processing. Maximum 50MB.", "chameflow-ai")];
    }
    
    $file_content = @file_get_contents($file_path);
    if ($file_content === false) {
        return ["ok" => false, "error" => __("Failed to read file content", "chameflow-ai")];
    }
    
    $base64_data = base64_encode($file_content);
    $section_instructions = chamelearn_build_gemini_multimodal_prompt($section, $exercise_count, $allowed_types_input);
    
    $model = 'gemini-3.1-flash-lite-preview';
    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- ChameFlow AI's core Gemini integration is user-configured and required for the plugin's AI features.
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode(CHAMELEARN_GEMINI_KEY);
    
    $request_body = [
        "contents" => [[
            "parts" => [
                ["text" => $section_instructions],
                [
                    "inline_data" => [
                        "mime_type" => $mime_type,
                        "data" => $base64_data
                    ]
                ]
            ]
        ]],
        "generationConfig" => [
            "temperature" => 0.7,
            "maxOutputTokens" => 8192
        ]
    ];
    
    $response = wp_remote_post($url, [
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode($request_body, JSON_UNESCAPED_UNICODE),
        'timeout' => 180
    ]);

    if (is_wp_error($response)) {
        return ["ok" => false, "error" => __('Connection error:', 'chameflow-ai') . ' ' . $response->get_error_message()];
    }

    $status = wp_remote_retrieve_response_code($response);
    $raw = wp_remote_retrieve_body($response);
    
    if ($status !== 200) {
        $json = json_decode($raw, true);
        $msg = $json['error']['message'] ?? __('Unknown error', 'chameflow-ai');
        
        if (strpos($msg, 'not found') !== false || strpos($msg, 'not supported') !== false) {
            return ["ok" => false, "error" => __("The configured Google Gemini model or API plan does not support this file type for direct processing. Please choose a supported Gemini model or file format.", "chameflow-ai")];
        }
        
        return ["ok" => false, "error" => "Google AI ({$status}): {$msg}"];
    }

    $json = json_decode($raw, true);

    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return ["ok" => true, "result" => trim($json['candidates'][0]['content']['parts'][0]['text'])];
    }

    return ["ok" => false, "error" => __("No content generated from file", "chameflow-ai")];
}

function chamelearn_build_gemini_multimodal_prompt($section, $exercise_count = 10, $allowed_types_input = null) {
    $brief = chamelearn_section_brief($section, $exercise_count, $allowed_types_input);
    if (null === $brief) {
        $brief = chamelearn_section_brief('summary', $exercise_count, $allowed_types_input);
    }
    return chamelearn_section_rules()
        . "\n\n" . $brief
        . "\n\nSource: the attached file. Everything you write must come from that file, and nothing from outside it.";
}

add_action('admin_enqueue_scripts', 'chamelearn_enqueue_admin_assets');
function chamelearn_enqueue_admin_assets($hook_suffix) {
    if (strpos((string) $hook_suffix, 'chameflow-ai') === false) {
        return;
    }
    wp_enqueue_style('chamelearn-admin-dashboard', CHAMELEARN_URL . 'assets/css/admin-dashboard.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-profile', CHAMELEARN_URL . 'assets/css/profile-settings.css', [], CHAMELEARN_VERSION);
    wp_enqueue_script('chamelearn-profile', CHAMELEARN_URL . 'assets/js/profile-settings.js', ['jquery'], CHAMELEARN_VERSION, true);
}

add_action('admin_menu', 'chamelearn_admin_menu');
function chamelearn_admin_menu() {
    add_menu_page(
        __('ChameFlow AI', 'chameflow-ai'),
        __('ChameFlow AI', 'chameflow-ai'),
        'edit_posts',
        'chameflow-ai',
        'chamelearn_profile_redirect_callback',
        'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZD0iTTMgNC41QTIuNSAyLjUgMCAwIDEgNS41IDJoOUEyLjUgMi41IDAgMCAxIDE3IDQuNXY2QTIuNSAyLjUgMCAwIDEgMTQuNSAxM0gxMWwtMy43IDN2LTNINS41QTIuNSAyLjUgMCAwIDEgMyAxMC41di02Wm0zLjIgMi4yYTEuMTUgMS4xNSAwIDEgMCAwIDIuMyAxLjE1IDEuMTUgMCAwIDAgMC0yLjNabTUuOCAwYTEuMTUgMS4xNSAwIDEgMCAwIDIuMyAxLjE1IDEuMTUgMCAwIDAgMC0yLjNaTTkuMSA0LjkgNy43IDMuOGMtLjM1LS4yNy0uODQtLjItMS4xLjE1LS4yNy4zNS0uMi44NC4xNSAxLjFsMS4xLjg1Yy40LS4zNS44Mi0uNjggMS4yNS0xWm0xLjggMGMuNC4yNy44My42IDEuMjUgMWwxLjEtLjg1Yy4zNS0uMjYuNDItLjc1LjE1LTEuMS0uMjYtLjM1LS43NS0uNDItMS4xLS4xNUwxMC45IDQuOVoiLz48L3N2Zz4=',
        30
    );

    add_submenu_page(
        'chameflow-ai',
        __('Dashboard', 'chameflow-ai'),
        __('Dashboard', 'chameflow-ai'),
        'read',
        'chamelearn-profile-redirect',
        'chamelearn_profile_redirect_callback'
    );

    add_submenu_page(
        'chameflow-ai',
        __('My Plan', 'chameflow-ai'),
        __('My Plan', 'chameflow-ai'),
        'read',
        'chameflow-ai-my-plan',
        'chamelearn_my_plan_page'
    );

    add_submenu_page(
        'chameflow-ai',
        __('Settings', 'chameflow-ai'),
        __('Settings', 'chameflow-ai'),
        'edit_posts',
        'chameflow-ai-settings',
        'chamelearn_settings_page'
    );
}

function chamelearn_profile_redirect_callback() {
    $page = get_page_by_path('chamelearn-dashboard');
    if ($page) {
        wp_safe_redirect(get_permalink($page));
        exit;
    } else {
        $page_id = wp_insert_post([
            'post_title'   => __('ChameFlow AI Dashboard', 'chameflow-ai'),
            'post_name'    => 'chamelearn-dashboard',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => '[chamelearn_profile]',
            'post_author'  => get_current_user_id(),
        ]);
        if ($page_id && !is_wp_error($page_id)) {
            wp_safe_redirect(get_permalink($page_id));
            exit;
        } else {
            echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__('Failed to create dashboard page. Please try again.', 'chameflow-ai') . '</p></div></div>';
        }
    }
}

function chamelearn_my_plan_page() {
    $upgrade_url = 'https://chamelearn.online/';
    if (!current_user_can('read')) wp_die(esc_html__('You do not have permission to access this page.', 'chameflow-ai'));
    ?>
    <div class="wrap chameflow-my-plan">
        <h1><?php esc_html_e('My Plan', 'chameflow-ai'); ?></h1>
        <div style="max-width:780px;margin-top:20px;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:30px;box-shadow:0 8px 25px rgba(15,23,42,.06);">
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
                <img src="<?php echo esc_url(CHAMELEARN_URL . 'assets/icon-128x128.png'); ?>" alt="" width="56" height="56" style="object-fit:contain;">
                <div><h2 style="margin:0;"><?php esc_html_e('Free Plan', 'chameflow-ai'); ?></h2><p style="margin:5px 0 0;color:#64748b;"><?php esc_html_e('Your current ChameFlow AI plan', 'chameflow-ai'); ?></p></div>
            </div>
            <p style="font-size:15px;line-height:1.7;color:#475569;"><?php esc_html_e('This plugin is the free edition: lessons, Multiple Choice and True/False exercises up to ten questions each, and student results, with no licence key. ChameLearn Pro is a separate paid plugin that adds Word Order, Find Error and Matching questions, timers, answer explanations, shuffled order, retakes, adding questions to a saved exercise, mind maps, extra themes, PDF and Word export, and no ten-question cap.', 'chameflow-ai'); ?></p>
            <a href="<?php echo esc_url($upgrade_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="padding:7px 18px;height:auto;"><?php esc_html_e('Upgrade to Pro', 'chameflow-ai'); ?></a>
        </div>
    </div>
    <?php
}

function chamelearn_test_gemini_connection($api_key) {
    if (empty($api_key)) {
        return ['success' => false, 'message' => __('Key is empty.', 'chameflow-ai')];
    }
    
    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- ChameFlow AI's core Gemini integration is user-configured and required for the plugin's AI features.
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite-preview:generateContent?key=' . rawurlencode($api_key);
    
    $response = wp_remote_post($url, [
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode([
            "contents" => [[ "parts" => [["text" => "Hi"]]]],
        ], JSON_UNESCAPED_UNICODE),
        'timeout' => 30
    ]);
    
    if (is_wp_error($response)) {
        return ['success' => false, 'message' => __('Connection failed:', 'chameflow-ai') . ' ' . $response->get_error_message()];
    }
    
    $code = wp_remote_retrieve_response_code($response);
    if ($code === 200) {
        return ['success' => true, 'message' => __('Connection successful! Key is working correctly.', 'chameflow-ai')];
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    $error = $body['error']['message'] ?? __('Error code:', 'chameflow-ai') . ' ' . $code;
    return ['success' => false, 'message' => __('Connection failed:', 'chameflow-ai') . ' ' . $error];
}

function chamelearn_settings_page() {
    wp_enqueue_style('chamelearn-settings', CHAMELEARN_URL . 'assets/css/settings.css', [], CHAMELEARN_VERSION);
    wp_enqueue_script('chamelearn-settings', CHAMELEARN_URL . 'assets/js/settings.js', ['jquery'], CHAMELEARN_VERSION, true);
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'chameflow-ai'));
    }
    
    $settings_nonce = isset($_POST['chamelearn_nonce']) ? sanitize_text_field(wp_unslash($_POST['chamelearn_nonce'])) : '';
    if (isset($_POST['chamelearn_gemini_key']) && !empty($settings_nonce)) {
        if (wp_verify_nonce($settings_nonce, 'chamelearn_save_key')) {
            $new_key = sanitize_text_field(wp_unslash($_POST['chamelearn_gemini_key']));
            update_option('chamelearn_gemini_key', $new_key);
            update_option('chamelearn_gemini_status', time());
            update_option('chamelearn_welcomed', 'done');
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('✅ Google AI key saved successfully.', 'chameflow-ai') . '</p></div>';
        }
    }
    
    if (isset($_POST['chamelearn_test_connection']) && !empty($settings_nonce)) {
        if (wp_verify_nonce($settings_nonce, 'chamelearn_save_key')) {
            $test_key = sanitize_text_field(wp_unslash($_POST['chamelearn_test_key'] ?? get_option('chamelearn_gemini_key')));
            $test_result = chamelearn_test_gemini_connection($test_key);
            $icon = $test_result['success'] ? '✅' : '❌';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<div class="notice notice-' . ($test_result['success'] ? 'success' : 'error') . ' is-dismissible"><p>' . $icon . ' ' . esc_html($test_result['message']) . '</p></div>';
        }
    }
    
    $gemini_key = get_option('chamelearn_gemini_key');
    $is_connected = !empty($gemini_key);
    $profile_page = get_page_by_path('chamelearn-dashboard');
    ?>
    <div class="wrap chamelearn-settings">
        <div class="chamelearn-settings-header">
            <div class="chamelearn-settings-title">
                <span class="chamelearn-logo">🧠</span>
                <div>
                    <h1><?php esc_html_e('ChameFlow AI — AI Settings', 'chameflow-ai'); ?></h1>
                    <p class="chamelearn-subtitle"><?php esc_html_e('Connect the plugin to Google Gemini to enable all smart educational features', 'chameflow-ai'); ?></p>
                </div>
            </div>
            <div class="chamelearn-status <?php echo $is_connected ? 'connected' : 'disconnected'; ?>">
                <span class="status-dot"></span>
                <?php echo $is_connected ? esc_html__('Connected', 'chameflow-ai') : esc_html__('Disconnected', 'chameflow-ai'); ?>
            </div>
        </div>

        <?php if (!$is_connected): ?>
        <div class="chamelearn-welcome-banner">
            <div class="welcome-icon">👋</div>
            <div class="welcome-content">
                <h2><?php esc_html_e('Welcome to ChameFlow AI!', 'chameflow-ai'); ?></h2>
                <p><?php esc_html_e('To enable smart features, you need to connect the plugin to a free Google AI key. The process is simple and takes less than two minutes.', 'chameflow-ai'); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <div class="chamelearn-steps">
            <div class="chamelearn-step active">
                <div class="step-number">1</div>
                <div class="step-content">
                    <h3><?php esc_html_e('Create a Google AI Key (Free)', 'chameflow-ai'); ?></h3>
                    <p><?php esc_html_e('Click the button to go directly to the key creation page in Google AI Studio.', 'chameflow-ai'); ?></p>
                    <a href="https://aistudio.google.com/app/apikey?authuser=0&hl=ar" 
                       target="_blank" rel="noopener noreferrer"
                       class="chamelearn-primary-btn">
                        <span class="btn-icon">🔑</span>
                        <?php esc_html_e('Get API Key from Google AI Studio', 'chameflow-ai'); ?>
                        <span class="btn-arrow">↗</span>
                    </a>
                    <div class="step-tips">
                        <div class="tip"><span>💡</span> <?php esc_html_e('Just click "Create API Key" on the page that opens.', 'chameflow-ai'); ?></div>
                        <div class="tip"><span>🌍</span> <?php esc_html_e('If the link doesn\'t work, open', 'chameflow-ai'); ?> <a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com/app/apikey</a>.</div>
                    </div>
                </div>
            </div>

            <div class="chamelearn-step">
                <div class="step-number">2</div>
                <div class="step-content">
                    <h3><?php esc_html_e('Copy and paste the key here', 'chameflow-ai'); ?></h3>
                    <p><?php
/* translators: %s: placeholder values */
 printf(esc_html__('The key starts with %s. Do not share it with anyone.', 'chameflow-ai'), '<code>AIzaSy...</code>'); ?></p>
                    <form method="post" class="chamelearn-key-form">
                        <?php wp_nonce_field('chamelearn_save_key', 'chamelearn_nonce'); ?>
                        <div class="input-wrapper">
                            <span class="input-icon">🔐</span>
                            <input type="password" name="chamelearn_gemini_key" id="chamelearn-gemini-key"
                                   value="<?php echo esc_attr($gemini_key); ?>" 
                                   placeholder="<?php echo esc_attr__('Paste key here, e.g.: AIzaSyB...', 'chameflow-ai'); ?>" 
                                   autocomplete="off" spellcheck="false" />
                            <button type="button" class="toggle-visibility" id="toggle-key" title="<?php echo esc_attr__('Show/Hide', 'chameflow-ai'); ?>">👁️</button>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="chamelearn-primary-btn">
                                <span class="btn-icon">💾</span> <?php esc_html_e('Save Key', 'chameflow-ai'); ?>
                            </button>
                            <?php if ($is_connected): ?>
                            <input type="hidden" name="chamelearn_test_key" value="<?php echo esc_attr($gemini_key); ?>">
                            <button type="submit" name="chamelearn_test_connection" value="1" class="chamelearn-secondary-btn">
                                <span class="btn-icon">🧪</span> <?php esc_html_e('Test Connection', 'chameflow-ai'); ?>
                            </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <div class="chamelearn-step">
                <div class="step-number">3</div>
                <div class="step-content">
                    <h3><?php esc_html_e('Ready! Start using smart features', 'chameflow-ai'); ?></h3>
                    <p><?php esc_html_e('After saving, teachers and students will be able to:', 'chameflow-ai'); ?></p>
                    <ul class="features-list">
                        <li><span class="feature-check"></span> <?php esc_html_e('Create and manage interactive lessons with full editing control', 'chameflow-ai'); ?></li>
                        <li><span class="feature-check"></span> <?php esc_html_e('Generate exercises and assessments automatically (2 question types)', 'chameflow-ai'); ?></li>
                        <li><span class="feature-check"></span> <?php esc_html_e('Get smart explanations, summaries, and concepts for lessons', 'chameflow-ai'); ?></li>
                        <li><span class="feature-check"></span> <?php esc_html_e('Convert text to speech and vice versa for better accessibility', 'chameflow-ai'); ?></li>
                        <li><span class="feature-check"></span> <?php esc_html_e('Track basic student progress and interaction reports', 'chameflow-ai'); ?></li>
                    </ul>
                </div>
            </div>
        </div>

        <?php if ($profile_page): ?>
        <div class="chamelearn-info-card" style="border-right: 4px solid #10b981;">
            <h2><?php esc_html_e('Dashboard Page', 'chameflow-ai'); ?></h2>
            <p><?php esc_html_e('Page was created automatically when the plugin was activated:', 'chameflow-ai'); ?></p>
            <div class="site-key-display">
                <code><?php echo esc_url(get_permalink($profile_page)); ?></code>
                <a href="<?php echo esc_url(get_permalink($profile_page)); ?>" target="_blank" class="copy-key" title="<?php echo esc_attr__('Open', 'chameflow-ai'); ?>">🚀</a>
            </div>
            <p class="info-note"><?php
/* translators: %s: placeholder values */
 printf(esc_html__('Contains shortcode %s and appears in the plugin sidebar menu.', 'chameflow-ai'), '<code>[chamelearn_profile]</code>'); ?></p>
        </div>
        <?php endif; ?>

        <div class="chamelearn-security-card">
            <h3><?php esc_html_e('Security Notes', 'chameflow-ai'); ?></h3>
            <ul>
                <li><strong><?php esc_html_e('Do not share your Gemini key', 'chameflow-ai'); ?></strong> <?php esc_html_e('with anyone.', 'chameflow-ai'); ?></li>
                <li><?php esc_html_e('You can delete it from', 'chameflow-ai'); ?> <a href="https://console.cloud.google.com/apis/credentials" target="_blank"><?php esc_html_e('Google Cloud Console', 'chameflow-ai'); ?></a> <?php esc_html_e('at any time.', 'chameflow-ai'); ?></li>
                <li><?php esc_html_e('The free tier is sufficient for most classrooms.', 'chameflow-ai'); ?></li>
            </ul>
        </div>
    </div>

    


    

    <?php
}

add_action('admin_notices', 'chamelearn_welcome_notice');
function chamelearn_welcome_notice() {
    if (!current_user_can('manage_options')) return;
    if (get_option('chamelearn_welcomed') === 'done') return;
    
    if (get_option('chamelearn_gemini_key')) {
        update_option('chamelearn_welcomed', 'done');
        return;
    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selector.
    if (isset($_GET['page']) && sanitize_key(wp_unslash($_GET['page'])) === 'chameflow-ai') return;
    
    $settings_url = admin_url('admin.php?page=chameflow-ai');
    ?>
    <div class="notice notice-info is-dismissible" style="border-right-color: #7c3aed;">
        <div style="display: flex; align-items: center; gap: 16px; padding: 8px 0;">
            <span style="font-size: 36px;">🧠</span>
            <div style="flex: 1;">
                <p style="margin: 0 0 6px; font-size: 15px;"><strong><?php esc_html_e('Welcome to ChameFlow AI!', 'chameflow-ai'); ?></strong></p>
                <p style="margin: 0; color: #6b7280;"><?php esc_html_e('To enable smart educational features, connect the plugin to a free Google Gemini key.', 'chameflow-ai'); ?></p>
            </div>
            <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary" style="background: #7c3aed; border-color: #7c3aed;"><?php esc_html_e('Start Setup ←', 'chameflow-ai'); ?></a>
        </div>
    </div>
    <?php
}

add_action('wp_dashboard_setup', 'chamelearn_register_dashboard_widget');
function chamelearn_register_dashboard_widget() {
    if (current_user_can('manage_options')) {
        wp_add_dashboard_widget(
            'chamelearn_dashboard_widget',
            __('ChameFlow AI — Today Summary', 'chameflow-ai'),
            'chamelearn_dashboard_widget_content'
        );
    }
}

function chamelearn_dashboard_widget_content() {
    wp_enqueue_style('chamelearn-dashboard-widget', CHAMELEARN_URL . 'assets/css/dashboard-widget.css', [], CHAMELEARN_VERSION);
    $gemini_key = get_option('chamelearn_gemini_key');
    $is_connected = !empty($gemini_key);
    
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight aggregate on a plugin-owned table.
    $sm_lessons_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . $wpdb->prefix . "sm_lessons WHERE status = 'published'");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight aggregate on a plugin-owned table.
    $sm_subjects_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . $wpdb->prefix . "sm_subjects");
    
    $profile_page = get_page_by_path('chamelearn-dashboard');
    ?>
    

    <div class="sm-widget">
        <div class="sm-status <?php echo $is_connected ? 'ok' : 'warn'; ?>">
            <span class="dot"></span>
            <?php echo $is_connected ? esc_html__('Connected to Gemini AI', 'chameflow-ai') : esc_html__('Gemini not connected', 'chameflow-ai'); ?>
        </div>
        
        <div class="sm-stats">
            <div class="sm-stat">
                <div class="sm-stat-value"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $sm_lessons_count; ?></div>
                <div class="sm-stat-label"><?php esc_html_e('Published Lessons', 'chameflow-ai'); ?></div>
            </div>
            <div class="sm-stat">
                <div class="sm-stat-value"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $sm_subjects_count; ?></div>
                <div class="sm-stat-label"><?php esc_html_e('Subjects', 'chameflow-ai'); ?></div>
            </div>
        </div>
        
        <div class="sm-actions">
            <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url( admin_url('admin.php?page=chameflow-ai') ); ?>">
                <?php echo $is_connected ? esc_html__('Settings', 'chameflow-ai') : esc_html__('Connect Gemini', 'chameflow-ai'); ?>
            </a>
            <?php if ($profile_page): ?>
                <a href="<?php echo esc_url(get_permalink($profile_page)); ?>" class="secondary" target="_blank"><?php esc_html_e('Dashboard', 'chameflow-ai'); ?></a>
            <?php endif; ?>
        </div>
    </div>
    <?php
}


// Additional products are referenced only as optional external information.

function chamelearn_get_type_label($type) {
    $labels = [
        'mcq' => __('Multiple Choice', 'chameflow-ai'),
        'true_false' => __('True/False', 'chameflow-ai'),
    ];
    
    return $labels[$type] ?? $type;
}
function chamelearn_enqueue_assets() {
    // Core assets are enqueued by chamelearn_load_core_scripts() with the correct dependencies.
    // Keep this hook for the shared stylesheet only to avoid loading main.js a second time.
    wp_enqueue_style( 'chamelearn-style', CHAMELEARN_URL . 'assets/css/chame-learn.css', array(), CHAMELEARN_VERSION );
}
add_action( 'wp_enqueue_scripts', 'chamelearn_enqueue_assets' );

// ===== FA unique handle (avoid conflicts) =====
function chamelearn_fa_assets() {
    wp_enqueue_style('chamelearn-fa', plugins_url('assets/vendor/fontawesome/css/all.min.css', CHAMELEARN_FILE), array(), '6.5.2');
}
add_action('wp_enqueue_scripts', 'chamelearn_fa_assets', 1);
add_action('admin_enqueue_scripts', 'chamelearn_fa_assets', 1);

/**
 * Register ChameFlow AI privacy information and personal-data tools.
 */
function chamelearn_register_privacy_tools() {
    if (function_exists('wp_add_privacy_policy_content')) {
        $content  = '<p>' . esc_html__('ChameFlow AI stores lesson content, exercise results, progress records, and selected user preferences in this WordPress site. When a user explicitly asks ChameFlow AI to generate content with Google Gemini, the lesson content or uploaded file is sent to Google Gemini for processing.', 'chameflow-ai') . '</p>';
        $content .= '<p>' . wp_kses_post(__('Google Gemini: <a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener noreferrer">Terms</a> and <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.', 'chameflow-ai')) . '</p>';
        wp_add_privacy_policy_content('ChameFlow AI', $content);
    }
}
add_action('admin_init', 'chamelearn_register_privacy_tools');

/**
 * Check whether a plugin-owned table exists.
 *
 * @param string $table Table name.
 * @return bool
 */
function chamelearn_privacy_table_exists($table) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Used only to detect whether an optional ChameFlow AI privacy table exists.
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    return $found === $table;
}

/**
 * Export ChameFlow AI personal data for a WordPress user.
 *
 * @param string $email_address User email address.
 * @param int    $page         Export page.
 * @return array{data:array,done:bool}
 */
function chamelearn_privacy_exporter($email_address, $page = 1) {
    $user = get_user_by('email', $email_address);
    if (!$user) {
        return ['data' => [], 'done' => true];
    }

    global $wpdb;
    $user_id = (int) $user->ID;
    $items = [];

    $progress_table = esc_sql($wpdb->prefix . 'sm_student_progress');
    if (chamelearn_privacy_table_exists($progress_table)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to export records from ChameFlow AI's custom privacy table.
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The table name is an internal, esc_sql()-protected identifier; %i would require WordPress 6.2+.
            "SELECT lesson_id, subject_id, completed_sections, section_scores, last_accessed FROM " . $progress_table . " WHERE user_id = %d ORDER BY last_accessed DESC",
            $user_id
        ), ARRAY_A);
        foreach ($rows as $index => $row) {
            $items[] = [
                'group_id' => 'chamelearn_progress',
                'group_label' => __('ChameFlow AI Progress', 'chameflow-ai'),
                'item_id' => 'progress-' . $user_id . '-' . $index,
                'data' => [
                    ['name' => __('Lesson ID', 'chameflow-ai'), 'value' => (string) $row['lesson_id']],
                    ['name' => __('Subject ID', 'chameflow-ai'), 'value' => (string) $row['subject_id']],
                    ['name' => __('Completed Sections', 'chameflow-ai'), 'value' => (string) $row['completed_sections']],
                    ['name' => __('Section Scores', 'chameflow-ai'), 'value' => (string) $row['section_scores']],
                    ['name' => __('Last Accessed', 'chameflow-ai'), 'value' => (string) $row['last_accessed']],
                ],
            ];
        }
    }

    $scores_table = esc_sql($wpdb->prefix . 'sm_exercise_scores');
    if (chamelearn_privacy_table_exists($scores_table)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to export records from ChameFlow AI's custom privacy table.
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The table name is an internal, esc_sql()-protected identifier; %i would require WordPress 6.2+.
            "SELECT lesson_id, subject_id, exercise_title, score_correct, score_total, score_percentage, xp_earned, answers, completed_at FROM " . $scores_table . " WHERE user_id = %d ORDER BY completed_at DESC",
            $user_id
        ), ARRAY_A);
        foreach ($rows as $index => $row) {
            $items[] = [
                'group_id' => 'chamelearn_scores',
                'group_label' => __('ChameFlow AI Exercise Results', 'chameflow-ai'),
                'item_id' => 'score-' . $user_id . '-' . $index,
                'data' => [
                    ['name' => __('Lesson ID', 'chameflow-ai'), 'value' => (string) $row['lesson_id']],
                    ['name' => __('Subject ID', 'chameflow-ai'), 'value' => (string) $row['subject_id']],
                    ['name' => __('Exercise', 'chameflow-ai'), 'value' => (string) $row['exercise_title']],
                    ['name' => __('Score', 'chameflow-ai'), 'value' => (string) $row['score_percentage']],
                    ['name' => __('XP Earned', 'chameflow-ai'), 'value' => (string) $row['xp_earned']],
                    ['name' => __('Answers', 'chameflow-ai'), 'value' => (string) $row['answers']],
                    ['name' => __('Completed At', 'chameflow-ai'), 'value' => (string) $row['completed_at']],
                ],
            ];
        }
    }

    $reports_table = esc_sql($wpdb->prefix . 'sm_lesson_reports');
    if (chamelearn_privacy_table_exists($reports_table)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to export records from ChameFlow AI's custom privacy table.
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The table name is an internal, esc_sql()-protected identifier; %i would require WordPress 6.2+.
            "SELECT lesson_id, subject_id, issue, created_at FROM " . $reports_table . " WHERE user_id = %d ORDER BY created_at DESC",
            $user_id
        ), ARRAY_A);
        foreach ($rows as $index => $row) {
            $items[] = [
                'group_id' => 'sm_lesson_reports',
                'group_label' => __('ChameFlow AI Lesson Reports', 'chameflow-ai'),
                'item_id' => 'report-' . $user_id . '-' . $index,
                'data' => [
                    ['name' => __('Lesson ID', 'chameflow-ai'), 'value' => (string) $row['lesson_id']],
                    ['name' => __('Subject ID', 'chameflow-ai'), 'value' => (string) $row['subject_id']],
                    ['name' => __('Report', 'chameflow-ai'), 'value' => (string) $row['issue']],
                    ['name' => __('Created At', 'chameflow-ai'), 'value' => (string) $row['created_at']],
                ],
            ];
        }
    }

    $meta_keys = [
        'chamelearn_theme_mode',
        'chamelearn_profile_initialized',
        '_chamelearn_enrolled_courses',
    ];
    foreach ($meta_keys as $meta_key) {
        $value = get_user_meta($user_id, $meta_key, true);
        if ($value !== '' && $value !== []) {
            $items[] = [
                'group_id' => 'chamelearn_preferences',
                'group_label' => __('ChameFlow AI Preferences', 'chameflow-ai'),
                'item_id' => 'preference-' . sanitize_key($meta_key),
                'data' => [[
                    'name' => $meta_key,
                    'value' => is_scalar($value) ? (string) $value : wp_json_encode($value),
                ]],
            ];
        }
    }

    return ['data' => $items, 'done' => true];
}
add_filter('wp_privacy_personal_data_exporters', static function ($exporters) {
    $exporters['chameflow-ai'] = [
        'exporter_friendly_name' => __('ChameFlow AI', 'chameflow-ai'),
        'callback' => 'chamelearn_privacy_exporter',
    ];
    return $exporters;
});

/**
 * Erase ChameFlow AI personal data for a WordPress user.
 *
 * @param string $email_address User email address.
 * @param int    $page         Erasure page.
 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
 */
function chamelearn_privacy_eraser($email_address, $page = 1) {
    $user = get_user_by('email', $email_address);
    if (!$user) {
        return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    global $wpdb;
    $user_id = (int) $user->ID;
    $removed = false;
    $tables = [
        $wpdb->prefix . 'sm_student_progress',
        $wpdb->prefix . 'sm_exercise_scores',
        $wpdb->prefix . 'sm_lesson_reports',
    ];

    foreach ($tables as $table) {
        if (chamelearn_privacy_table_exists($table)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to erase ChameFlow AI personal data from its custom tables.
            $result = $wpdb->delete($table, ['user_id' => $user_id], ['%d']);
            if ($result) {
                $removed = true;
            }
        }
    }

    foreach ([
        'chamelearn_theme_mode',
        'chamelearn_profile_initialized',
        '_chamelearn_enrolled_courses',
        'chamelearn_plan_type',
        'chamelearn_ai_file_reference',
    ] as $meta_key) {
        if (delete_user_meta($user_id, $meta_key)) {
            $removed = true;
        }
    }

    if (function_exists('chamelearn_delete_user_ai_files')) {
        chamelearn_delete_user_ai_files($user_id);
    }

    return [
        'items_removed' => $removed,
        'items_retained' => false,
        'messages' => $removed ? [__('ChameFlow AI personal data was erased from the plugin tables and temporary AI file storage.', 'chameflow-ai')] : [],
        'done' => true,
    ];
}
add_filter('wp_privacy_personal_data_erasers', static function ($erasers) {
    $erasers['chameflow-ai'] = [
        'eraser_friendly_name' => __('ChameFlow AI', 'chameflow-ai'),
        'callback' => 'chamelearn_privacy_eraser',
    ];
    return $erasers;
});
