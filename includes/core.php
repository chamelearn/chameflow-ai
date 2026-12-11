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
        remove_all_actions('wp_footer');
        // Only the theme's enqueue hook is removed. The print hooks (wp_print_styles,
        // wp_print_head_scripts, wp_print_footer_scripts) are what actually emit the
        // tags; removing them left the plugin's own queue with nothing to print.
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
    <?php
    // The embed route removes wp_enqueue_scripts so the theme cannot load, which
    // also removed the plugin's own queue: the page rendered an empty root div.
    // Queue the plugin assets here and print them in this head.
    if (function_exists('chamelearn_load_core_scripts')) {
        chamelearn_load_core_scripts();
    }
    wp_print_styles();
    wp_print_head_scripts();
}

function chamelearn_embed_footer() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed URL parameters are used only to select the lesson view.
    $lesson_id = absint(wp_unslash($_GET['sm_lesson_id'] ?? 0));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed URL parameter.
    $subject_id = absint(wp_unslash($_GET['subject'] ?? 0));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter controls the display mode only.
    $mode = (isset($_GET['sm_edit_mode']) && sanitize_text_field(wp_unslash($_GET['sm_edit_mode'])) === 'true') ? 'teacher' : 'student';
    ?>
    

    <div id="chamelearn-root" class="chamelearn-container clds" 
         data-lesson-id="<?php echo esc_attr($lesson_id); ?>" 
         data-subject-id="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_attr($subject_id); ?>"
         data-mode="<?php echo esc_attr($mode); ?>"></div>
    <?php
    // Footer scripts were removed with the theme's hooks; print the plugin's own.
    wp_print_footer_scripts();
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

    $bar = function_exists('chamelearn_render_learner_bar') ? chamelearn_render_learner_bar() : '';
    return $bar . sprintf('<div id="chamelearn-root" class="chamelearn-container clds" data-lesson-id="%d" data-subject-id="%d"></div>', $lesson_id, $subject_id);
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
    if (empty($_GET['sm_lesson_id'])) return;
    // A site with no LMS delivers lessons to signed-out students; anywhere else a guest gets nothing.
    if (!is_user_logged_in() && !(function_exists('chamelearn_standalone_active') && chamelearn_standalone_active())) return;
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

    if (function_exists('chamelearn_render_learner_bar')) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is built and escaped in chamelearn_render_learner_bar().
        echo chamelearn_render_learner_bar();
    }
    echo '<div id="chamelearn-root" class="chamelearn-container clds" 
              data-lesson-id="' . esc_attr($lesson_id) . '" 
              data-subject-id="' . esc_attr($subject_id) . '"
              data-mode="' . esc_attr($mode) . '"></div>';
    if ($mode === 'teacher' && function_exists('chamelearn_render_share_panel')) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is built and escaped in chamelearn_render_share_panel().
        echo chamelearn_render_share_panel((int) $lesson_id, (int) $subject_id);
    }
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
    wp_enqueue_style('chamelearn-clds-tokens', CHAMELEARN_URL . 'assets/clds/clds-tokens.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-clds-components', CHAMELEARN_URL . 'assets/clds/clds-components.css', ['chamelearn-clds-tokens'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-dashboard');
    wp_add_inline_style('chamelearn-dashboard', chamelearn_get_dashboard_css());
    wp_enqueue_script('chamelearn-dashboard');
    wp_add_inline_script('chamelearn-dashboard', chamelearn_get_dashboard_js());
    wp_enqueue_style('chamelearn-clds-bridge', CHAMELEARN_URL . 'assets/clds/cl-free-bridge.css', ['chamelearn-clds-components','chamelearn-dashboard'], CHAMELEARN_VERSION);
    wp_enqueue_script('chamelearn-dashboard-create', CHAMELEARN_URL . 'assets/js/dashboard-create-lesson.js', ['chamelearn-dashboard'], CHAMELEARN_VERSION, true);
}

function chamelearn_load_core_scripts() {
    $is_teacher = is_user_logged_in() && current_user_can('edit_posts');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter used only to select the frontend view.
    $is_dashboard = (is_page() || is_singular('page')) && !isset($_GET['sm_lesson_id']);

    // Design system: tokens, components and the free build's bridge to them.
    wp_enqueue_style('chamelearn-clds-tokens', CHAMELEARN_URL . 'assets/clds/clds-tokens.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-clds-components', CHAMELEARN_URL . 'assets/clds/clds-components.css', ['chamelearn-clds-tokens'], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-clds-bridge', CHAMELEARN_URL . 'assets/clds/cl-free-bridge.css', ['chamelearn-clds-components'], CHAMELEARN_VERSION);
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
function chamelearn_build_smart_prompt($section, $text, $user_context = '', $exercise_count = null, $allowed_types_input = null) {
    $base_instruction = "You are an expert educational assistant creating a comprehensive, real-world educational experience.

### 🎯 Core Directives (Apply to ALL outputs):
1. **Auto-Detect & Adapt**: Automatically detect the subject matter, language, difficulty level, and target audience (age group/grade) from the provided text.
2. **Language Matching**: You MUST generate the output in the EXACT SAME LANGUAGE as the input text.
3. **Content Correction**: Silently fix any typos, spelling errors, cognitive gaps, or logical inconsistencies present in the source material while preserving the original intent and educational value.
4. **Comprehensive Coverage**: Do NOT truncate, summarize excessively, or omit any critical aspect of the text. The depth and length of your output MUST dynamically scale to cover ALL aspects of the provided content thoroughly based on its length.
5. **Pedagogical Excellence**: Ensure the output is educationally rich, logically structured, and provides a complete learning experience tailored to the detected difficulty and audience.
6. **No Meta-Text**: Provide ONLY the requested educational content. Do NOT include any introductory greetings, internal analysis phases, titles (unless requested), or conclusions.

Now, execute the specific task for the section requested below with maximum depth and coverage:";

    $prompts = [
        "summary" => "{$base_instruction}

Acting as an expert educational summarizer, extract the core ideas from the following text.
• Dynamically adjust the number of bullet points based on the length and depth of the content (do not restrict to a fixed number).
• Ensure EVERY major aspect of the text is covered without omission.
• Each point must be a complete sentence derived from the text.
• Fix any logical gaps or typos internally before summarizing.
• List all points one below the other, each starting with • (bullet).

Input text:
{$text}",

        "explanation" => "{$base_instruction}

Acting as a master teacher, explain the key ideas of the following text in clear, self-contained paragraphs.
• The number of explanations must scale dynamically to cover the ENTIRE content comprehensively based on its length.
• Each point must be presented as a bullet point (•) without numbering.
• Ensure deep pedagogical coverage, addressing all concepts and correcting any source inaccuracies.
• List all points one below the other, each starting with •.

Input text:
{$text}",

        "concepts" => "{$base_instruction}

Acting as a conceptual analyst, identify and define the essential concepts present in the following text.
• Extract ALL essential concepts. The number of concepts must scale with the text length to ensure no critical concept is missed.
• For each concept, write a comprehensive definition using the context of the text, correcting any cognitive gaps.
• List all concepts as a clean bullet-point list, each starting with •.

Input text:
{$text}",

        "examples" => "{$base_instruction}

Acting as an applied learning specialist, extract and elaborate on the examples that appear in the following text.
• Include ALL explicit examples, and if the text implies practical applications, structure them clearly to provide a complete learning experience.
• Present each example as a complete sentence or short paragraph in a bullet-point list, each starting with •.

Input text:
{$text}",

        "questions" => "{$base_instruction}

Acting as an assessment expert, generate comprehensive comprehension questions based strictly on the content of the following text.
• The number of questions MUST scale dynamically with the text length to cover EVERY aspect of the material.
• Each question must be answerable using the text (after internally correcting any factual/logical errors in the source).
• Immediately after each question, provide its exact answer in one or two sentences.
• Format: • [question] [answer] — one point per line, each starting with •.

Input text:
{$text}",
        "exercises" => "{$base_instruction}

You are an exercise design engine for a digital educational system.
Generate exactly {exercise_count} deterministic exercises from the provided material using ONLY these two types:
- mcq
- true_false

Rules:
- MCQ must contain exactly four options and one correct answer.
- True/false answers must be exactly true or false.
- Vary difficulty and cover the source material accurately.
- Return JSON only.

Output format:
{\"exercises\": [{\"type\": \"mcq|true_false\", \"question\": \"Question text\", \"options\": [\"A\", \"B\", \"C\", \"D\"], \"correct_answer\": \"answer\"}], \"estimated_time_minutes\": 10}

Start directly with JSON.

Input text:
{$text}"
    ];

    if (!isset($prompts[$section])) {
        return ["ok" => false, "error" => __("Unknown section", "chameflow-ai")];
    }

    $full_prompt = $prompts[$section];
    
    if ($section === 'exercises') {
        // Free plan: at most 10 questions per generation.
        $count = null !== $exercise_count ? absint($exercise_count) : 10;
        $count = max(1, min(10, $count));
        $full_prompt = str_replace('{exercise_count}', $count, $full_prompt);
        
        $allowed_types = null !== $allowed_types_input
            ? (is_array($allowed_types_input) ? $allowed_types_input : json_decode((string) $allowed_types_input, true))
            : ['mcq', 'true_false'];
        if (is_array($allowed_types)) {
            $allowed_types = array_values(array_filter(array_map('sanitize_key', $allowed_types)));
        }
        if (!is_array($allowed_types) || empty($allowed_types)) {
            $allowed_types = ['mcq', 'true_false'];
        }
        $allowed_types_str = implode(', ', array_map(fn($t) => "\"{$t}\"", $allowed_types));
        $full_prompt = str_replace('{allowed_types}', $allowed_types_str, $full_prompt);
    } else {
        $full_prompt = str_replace('{exercise_count}', 10, $full_prompt);
        $full_prompt = str_replace('{allowed_types}', '"mcq", "true_false"', $full_prompt);
    }

    return $full_prompt;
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
        $clean_json = ['exercises' => chamelearn_normalize_exercises($items)];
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
     */
    function chamelearn_normalize_exercises($items, $max = 10) {
        $out = array();
        $seen = array();
        foreach ((array) $items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = sanitize_key((string) ($item['type'] ?? $item['exercise_type'] ?? ''));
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
    $base_instruction = "You are an expert educational assistant creating a comprehensive, real-world educational experience from the attached file.

### 🎯 Core Directives (Apply to ALL outputs):
1. **Auto-Detect & Adapt**: Automatically detect the subject matter, language, difficulty level, and target audience from the attached file (PDF, image, document, etc.).
2. **Language Matching**: You MUST generate the output in the EXACT SAME LANGUAGE as the content in the file.
3. **Content Correction**: Silently fix any typos, spelling errors, cognitive gaps, OCR artifacts, or logical inconsistencies present in the file while preserving the original intent and educational value.
4. **Comprehensive Coverage**: Do NOT truncate, summarize excessively, or omit any critical aspect of the file. The depth and length of your output MUST dynamically scale to cover ALL aspects of the provided content thoroughly.
5. **Pedagogical Excellence**: Ensure the output is educationally rich, logically structured, and provides a complete learning experience tailored to the detected difficulty and audience.
6. **No Meta-Text**: Provide ONLY the requested educational content. Do NOT include any introductory greetings, internal analysis phases, or meta-commentary about the file itself.

Now, execute the specific task for the section requested below with maximum depth and coverage:";

    $prompts = [
        "summary" => $base_instruction . "
Extract the core ideas from the file content.
• Dynamically adjust the number of bullet points based on the length and depth of the file content.
• Ensure EVERY major aspect is covered without omission.
• Each point must be a complete sentence.
• List all points one below the other, each starting with • (bullet).

Output:",

        "explanation" => $base_instruction . "
Explain the key ideas from the file content in clear, self-contained paragraphs.
• The number of explanations must scale dynamically to cover the ENTIRE content comprehensively.
• Each point must be presented as a bullet point (•) without numbering.
• Ensure deep pedagogical coverage, addressing all concepts and correcting any source inaccuracies.
• List all points one below the other, each starting with •.

Output:",

        "concepts" => $base_instruction . "
Identify and define the essential concepts present in the file content.
• Extract ALL essential concepts. The number of concepts must scale with the content length.
• For each concept, write a comprehensive definition using the context of the file, correcting any cognitive gaps.
• List all concepts as a clean bullet-point list, each starting with •.

Output:",

        "examples" => $base_instruction . "
Extract and elaborate on the examples that appear in the file content.
• Include ALL explicit examples, and structure implied practical applications clearly.
• Present each example as a complete sentence or short paragraph in a bullet-point list, each starting with •.

Output:",

        "questions" => $base_instruction . "
Generate comprehensive comprehension questions based strictly on the file content.
• The number of questions MUST scale dynamically with the content length to cover EVERY aspect.
• Each question must be answerable using the file content (after internally correcting any factual/logical errors).
• Immediately after each question, provide its exact answer.
• Format: • [question] [answer] — one point per line, each starting with •.

Output:",
        "exercises" => $base_instruction . "
You are an exercise design engine. Generate exactly {exercise_count} exercises from the file content using ONLY true_false and mcq.
- MCQ: exactly four options and one correct answer.
- True/false: correct_answer is true or false.
- Return strict JSON only.

{\"exercises\": [{\"type\": \"mcq|true_false\", \"question\": \"Question text\", \"options\": [\"A\", \"B\", \"C\", \"D\"], \"correct_answer\": \"answer\"}], \"estimated_time_minutes\": 10}

Output:"
    ];

    $prompt = $prompts[$section] ?? $prompts['summary'];
    if ($section === 'exercises') {
        $count = max(1, min(10, absint($exercise_count)));
        $allowed_types = ['mcq', 'true_false'];
        if (is_string($allowed_types_input) && '' !== $allowed_types_input) {
            $decoded = json_decode(wp_unslash($allowed_types_input), true);
            if (is_array($decoded)) {
                $requested = array_values(array_filter(array_map('sanitize_key', $decoded)));
                $allowed_types = array_values(array_intersect($requested, ['mcq', 'true_false'])) ?: $allowed_types;
            }
        } elseif (is_array($allowed_types_input)) {
            $requested = array_values(array_filter(array_map('sanitize_key', $allowed_types_input)));
            $allowed_types = array_values(array_intersect($requested, ['mcq', 'true_false'])) ?: $allowed_types;
        }
        $prompt = str_replace('{exercise_count}', $count, $prompt);
        $prompt = str_replace('true_false and mcq', implode(' and ', $allowed_types), $prompt);
    }
    return $prompt;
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

/**
 * Send the plugin's menu entry to the dashboard page before any admin output is printed.
 *
 * The callback on the page itself cannot redirect: wp-admin has already printed its header by the
 * time a page callback runs, so wp_safe_redirect() is a no-op and the teacher is left staring at a
 * blank admin screen on the very first click after activation. The load- hooks fire earlier.
 */
function chamelearn_redirect_menu_to_dashboard() {
    $page = get_page_by_path('chamelearn-dashboard');
    if (!$page) {
        $page_id = wp_insert_post([
            'post_title'   => __('ChameFlow AI Dashboard', 'chameflow-ai'),
            'post_name'    => 'chamelearn-dashboard',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => '[chamelearn_profile]',
            'post_author'  => get_current_user_id(),
        ]);
        if (!$page_id || is_wp_error($page_id)) return;
        $page = get_post($page_id);
    }
    if ($page && !headers_sent()) {
        wp_safe_redirect(get_permalink($page));
        exit;
    }
}
add_action('load-toplevel_page_chameflow-ai', 'chamelearn_redirect_menu_to_dashboard');
add_action('load-chameflow-ai_page_chamelearn-profile-redirect', 'chamelearn_redirect_menu_to_dashboard');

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
    // The settings screen styles its header with --cl-primary-600, but the token
    // layer was never enqueued here, so the gradient fell back to transparent and
    // the white heading sat on a white page. Load the tokens first.
    wp_enqueue_style('chamelearn-cl-tokens', CHAMELEARN_URL . 'assets/css/cl-tokens.css', [], CHAMELEARN_VERSION);
    wp_enqueue_style('chamelearn-settings', CHAMELEARN_URL . 'assets/css/settings.css', ['chamelearn-cl-tokens'], CHAMELEARN_VERSION);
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

        <?php
        // The full student roster lives here, where the site is managed, not on the
        // dashboard a teacher opens every day.
        if (function_exists('chamelearn_render_standalone_panel')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The panel escapes its own output.
            echo chamelearn_render_standalone_panel();
        }
        ?>
    </div>

    


    

    <?php
}

/**
 * The first-run notice: shown until the teacher connects a key or dismisses it.
 *
 * The dismissal used to be cosmetic. WordPress's dismiss cross hides a notice for that
 * page view only, and nothing here recorded the choice, so every reload brought the card
 * back and there was no way to decline it. Both routes now record it on the user.
 */
add_action('admin_notices', 'chamelearn_welcome_notice');
function chamelearn_welcome_notice() {
    if (!current_user_can('manage_options')) return;
    if (get_option('chamelearn_welcomed') === 'done') return;
    if (get_user_meta(get_current_user_id(), 'chamelearn_welcome_dismissed', true)) return;
    
    if (get_option('chamelearn_gemini_key')) {
        update_option('chamelearn_welcomed', 'done');
        return;
    }
    
    // The settings screen prints its own welcome banner, so the admin notice would
    // only duplicate it (and it rendered on top of the settings header).
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selector.
    if (isset($_GET['page']) && in_array(sanitize_key(wp_unslash($_GET['page'])), array('chameflow-ai', 'chameflow-ai-settings'), true)) return;
    
    $settings_url  = admin_url('admin.php?page=chameflow-ai');
    $skip_url      = wp_nonce_url(add_query_arg('chamelearn_skip_welcome', '1'), 'chamelearn_skip_welcome');
    ?>
    <div class="notice notice-info chamelearn-welcome-notice" style="border-right-color: #7c3aed; position: relative;">
        <a href="<?php echo esc_url($skip_url); ?>" class="chamelearn-welcome-close" aria-label="<?php echo esc_attr__('Dismiss this notice', 'chameflow-ai'); ?>" title="<?php echo esc_attr__('Dismiss this notice', 'chameflow-ai'); ?>" style="position: absolute; top: 4px; right: 4px; width: 32px; height: 32px; line-height: 30px; text-align: center; text-decoration: none; color: #787c82; font-size: 18px;">&times;</a>
        <div style="display: flex; align-items: center; gap: 16px; padding: 8px 24px 8px 0; flex-wrap: wrap;">
            <span style="font-size: 36px;">🧠</span>
            <div style="flex: 1; min-width: 220px;">
                <p style="margin: 0 0 6px; font-size: 15px;"><strong><?php esc_html_e('Welcome to ChameFlow AI!', 'chameflow-ai'); ?></strong></p>
                <p style="margin: 0; color: #6b7280;"><?php esc_html_e('To enable smart educational features, connect the plugin to a free Google Gemini key.', 'chameflow-ai'); ?></p>
            </div>
            <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary" style="background: #7c3aed; border-color: #7c3aed;"><?php esc_html_e('Start Setup ←', 'chameflow-ai'); ?></a>
            <a href="<?php echo esc_url($skip_url); ?>" class="button chamelearn-welcome-skip"><?php esc_html_e('Skip', 'chameflow-ai'); ?></a>
        </div>
    </div>
    <?php
}

/**
 * Record the dismissal, from either the Skip button or the close cross.
 *
 * Both are plain links to this handler, so the choice sticks without JavaScript and
 * without depending on WordPress's own dismiss behaviour, which only hides the card.
 */
add_action('admin_init', 'chamelearn_maybe_skip_welcome');
function chamelearn_maybe_skip_welcome() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is verified on the line below, before anything is written.
    if (empty($_GET['chamelearn_skip_welcome'])) return;
    if (!current_user_can('manage_options')) return;
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'chamelearn_skip_welcome')) return;
    update_user_meta(get_current_user_id(), 'chamelearn_welcome_dismissed', '1');
    wp_safe_redirect(remove_query_arg(array('chamelearn_skip_welcome', '_wpnonce')));
    exit;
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
