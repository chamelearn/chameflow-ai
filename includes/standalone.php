<?php
/**
 * Standalone delivery: sharing a lesson and identifying a learner on a site with no LMS.
 *
 * Nothing here runs when an LMS is active. With any LMS present the shortcode hands off to
 * the course and no cookie is issued, so the LMS paths are untouched.
 *
 * @package ChameFlow AI
 */

if (!defined('ABSPATH')) exit;

if (!defined('CHAMELEARN_LEARNER_COOKIE')) {
    define('CHAMELEARN_LEARNER_COOKIE', 'chamelearn_learner');
}

/** True only when the plugin is running on its own, with no LMS behind it. */
function chamelearn_standalone_active(): bool {
    if (!class_exists('ChameLearn_LMS_Bridge')) return false;
    return ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter;
}

function chamelearn_learners_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'sm_learners';
}

function chamelearn_create_learners_table(): void {
    global $wpdb;
    $table = chamelearn_learners_table();
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        token_hash char(64) NOT NULL,
        name varchar(100) DEFAULT NULL,
        created_at datetime DEFAULT NULL,
        last_seen_at datetime DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY token_hash (token_hash)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

/** Build the table once per plugin version rather than on every request. */
function chamelearn_maybe_create_learners_table(): void {
    if (get_option('chamelearn_learners_db') === CHAMELEARN_VERSION) return;
    chamelearn_create_learners_table();
    update_option('chamelearn_learners_db', CHAMELEARN_VERSION);
}
add_action('init', 'chamelearn_maybe_create_learners_table', 4);

function chamelearn_learner_cookie_path(): string {
    return defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
}

function chamelearn_learner_hash(string $token): string {
    return hash('sha256', $token);
}

function chamelearn_learner_set_cookie(string $token): void {
    if (headers_sent()) return;
    setcookie(CHAMELEARN_LEARNER_COOKIE, $token, [
        'expires' => time() + YEAR_IN_SECONDS,
        'path' => chamelearn_learner_cookie_path(),
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[CHAMELEARN_LEARNER_COOKIE] = $token;
}

/** The learner row this browser already has, 0 when there is none. */
function chamelearn_learner_from_cookie(): int {
    $raw_cookie = isset($_COOKIE[CHAMELEARN_LEARNER_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[CHAMELEARN_LEARNER_COOKIE])) : '';
    if ('' === $raw_cookie) return 0;
    $token = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $raw_cookie));
    if (strlen($token) !== 32) return 0;
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table with no core API; the name is built from $wpdb->prefix.
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sm_learners WHERE token_hash = %s", chamelearn_learner_hash($token)));
    if ($id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional write to a ChameFlow AI-owned table.
        $wpdb->update($table, ['last_seen_at' => current_time('mysql')], ['id' => $id], ['%s'], ['%d']);
    }
    return $id;
}

/** Create a learner, hand this browser its cookie, and return the row id. */
function chamelearn_learner_create(string $name = ''): int {
    global $wpdb;
    $token = bin2hex(random_bytes(16)); // 32 hex characters
    $table = chamelearn_learners_table();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional write to a ChameFlow AI-owned table.
    $ok = $wpdb->insert($table, [
        'token_hash' => chamelearn_learner_hash($token),
        'name' => $name !== '' ? substr($name, 0, 100) : null,
        'created_at' => current_time('mysql'),
        'last_seen_at' => current_time('mysql'),
    ], ['%s', '%s', '%s', '%s']);
    if (!$ok) return 0;
    $id = (int) $wpdb->insert_id;
    chamelearn_learner_set_cookie($token);
    return $id;
}

/**
 * The learner behind the current request: 0 for a signed-in user or when an LMS is active,
 * the learner row id for a signed-out visitor on a standalone site.
 */
function chamelearn_current_learner_id(bool $create = true): int {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_user_logged_in() || !chamelearn_standalone_active()) {
        $cached = 0;
        return 0;
    }
    $id = chamelearn_learner_from_cookie();
    if (!$id && $create) {
        $id = chamelearn_learner_create();
    }
    $cached = $id;
    return $id;
}

/** True for a request that is about a lesson, and so needs a learner behind it. */
function chamelearn_standalone_is_lesson_request(): bool {
    foreach (array('sm_lesson_id', 'lesson_id', 'subject_id', 'score') as $key) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for a lesson request; nothing is stored or changed here.
        if (!empty($_REQUEST[$key])) return true;
    }
    return false;
}

/**
 * Settle the learner before anything is printed, so the cookie travels with the page itself.
 * Rendering happens in the footer, where headers are already sent and a cookie set there is
 * dropped, which is how one visitor ended up with a new learner on every request.
 */
function chamelearn_standalone_prime_learner(): void {
    if (!chamelearn_standalone_active() || is_user_logged_in()) return;
    if (!chamelearn_standalone_is_lesson_request()) return;
    chamelearn_current_learner_id();
}
add_action('init', 'chamelearn_standalone_prime_learner', 6);

/** Drop this browser's learner and start a new one, so two people on one device stay apart. */
function chamelearn_handle_start_fresh(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The action is verified with a nonce on the next line.
    if (!isset($_GET['chamelearn_new_learner'])) return;
    if (!chamelearn_standalone_active() || is_user_logged_in()) return;
    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!wp_verify_nonce($nonce, 'chamelearn_new_learner')) return;
    setcookie(CHAMELEARN_LEARNER_COOKIE, '', [
        'expires' => time() - HOUR_IN_SECONDS,
        'path' => chamelearn_learner_cookie_path(),
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[CHAMELEARN_LEARNER_COOKIE]);
    chamelearn_learner_create();
    $url = remove_query_arg(['chamelearn_new_learner', '_wpnonce']);
    wp_safe_redirect($url ? $url : home_url('/'));
    exit;
}
add_action('template_redirect', 'chamelearn_handle_start_fresh', 1);

/**
 * On a site with no LMS the bridge's access gate has nothing to gate: there is no course and no
 * enrolment, so its only effect is to refuse every signed-out student. Release its hooks for the
 * standalone case only; with any LMS active they stay exactly as they are.
 */
function chamelearn_standalone_release_lms_gate(): void {
    if (!chamelearn_standalone_active() || !class_exists('ChameLearn_LMS_Access')) return;
    remove_action('template_redirect', array('ChameLearn_LMS_Access', 'maybe_block_request'), 0);
    remove_filter('pre_do_shortcode_tag', array('ChameLearn_LMS_Access', 'filter_shortcode'), 10);
    $actions = defined('ChameLearn_LMS_Access::LESSON_ACTIONS')
        ? ChameLearn_LMS_Access::LESSON_ACTIONS
        : array('chamelearn_save_exercise_score', 'chamelearn_mark_section_completed', 'chamelearn_get_student_progress');
    foreach ($actions as $action) {
        remove_action('wp_ajax_' . $action, array('ChameLearn_LMS_Access', 'guard_ajax'), 1);
        remove_action('wp_ajax_nopriv_' . $action, array('ChameLearn_LMS_Access', 'guard_ajax'), 1);
    }
}
add_action('init', 'chamelearn_standalone_release_lms_gate', 20);

/** A small bar above the lesson for a signed-out visitor: who they are, and how to stop being them. */
function chamelearn_render_learner_bar(): string {
    if (!chamelearn_standalone_active() || is_user_logged_in()) return '';
    $learner_id = chamelearn_current_learner_id();
    if (!$learner_id) return '';
    $fresh = wp_nonce_url(add_query_arg('chamelearn_new_learner', '1'), 'chamelearn_new_learner');
    // Fixed, because the lesson itself opens as a full-screen overlay and would hide the switch.
    return '<div class="chamelearn-learner-bar" style="position:fixed;top:12px;right:12px;z-index:1000001;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;max-width:min(460px,calc(100vw - 24px));padding:10px 14px;border:1px solid #e5e7eb;border-radius:12px;background:#fff;box-shadow:0 6px 18px rgba(15,23,42,.12);font:13px/1.4 system-ui,-apple-system,Segoe UI,sans-serif;color:#374151;">'
        . '<span>' . esc_html(sprintf(
            /* translators: %d: the learner number shown to a signed-out visitor */
            __('Learning as Learner #%d on this device.', 'chameflow-ai'),
            $learner_id
        )) . '</span>'
        . '<a href="' . esc_url($fresh) . '" style="color:#7c3aed;font-weight:600;text-decoration:none;">' . esc_html__('Not you? Start fresh', 'chameflow-ai') . '</a>'
        . '</div>';
}

/** The teacher's share panel: the shortcode, the plain link, and what to do with them. */
function chamelearn_render_share_panel(int $lesson_id, int $subject_id): string {
    if (!chamelearn_standalone_active() || !current_user_can('edit_posts') || !$lesson_id || !$subject_id) return '';
    $shortcode = '[chameflow-ai lesson_id="' . $lesson_id . '" subject_id="' . $subject_id . '"]';
    $link = add_query_arg(['sm_lesson_id' => $lesson_id, 'subject' => $subject_id], home_url('/'));
    $uid = 'cl-share-' . $lesson_id;
    ob_start();
    ?>
    <div id="<?php echo esc_attr($uid); ?>" style="max-width:960px;margin:16px auto 0;padding:16px 18px;border:1px solid #e5e7eb;border-radius:14px;background:#fff;font:14px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;color:#111827;">
        <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:15px;margin-bottom:4px;">
            <span aria-hidden="true">🔗</span><?php esc_html_e('Share this lesson', 'chameflow-ai'); ?>
        </div>
        <p style="margin:0 0 12px;color:#4b5563;">
            <?php esc_html_e('Paste the shortcode into any page or post, or give students the direct link. They do not need an account, and their results are kept against this device.', 'chameflow-ai'); ?>
        </p>
        <label style="display:block;font-weight:600;margin-bottom:4px;" for="<?php echo esc_attr($uid); ?>-code"><?php esc_html_e('Shortcode', 'chameflow-ai'); ?></label>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
            <input id="<?php echo esc_attr($uid); ?>-code" type="text" readonly value="<?php echo esc_attr($shortcode); ?>" style="flex:1 1 260px;min-width:0;padding:9px 11px;border:1px solid #d1d5db;border-radius:10px;font:13px/1.2 ui-monospace,SFMono-Regular,Menlo,monospace;background:#f9fafb;" onclick="this.select();">
            <button type="button" style="padding:9px 14px;border:0;border-radius:10px;background:#7c3aed;color:#fff;font-weight:600;cursor:pointer;" onclick="var f=document.getElementById('<?php echo esc_js($uid); ?>-code');f.select();if(navigator.clipboard){navigator.clipboard.writeText(f.value);}this.textContent='<?php echo esc_js(__('Copied', 'chameflow-ai')); ?>';"><?php esc_html_e('Copy', 'chameflow-ai'); ?></button>
        </div>
        <label style="display:block;font-weight:600;margin-bottom:4px;" for="<?php echo esc_attr($uid); ?>-link"><?php esc_html_e('Plain link', 'chameflow-ai'); ?></label>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <input id="<?php echo esc_attr($uid); ?>-link" type="text" readonly value="<?php echo esc_url($link); ?>" style="flex:1 1 260px;min-width:0;padding:9px 11px;border:1px solid #d1d5db;border-radius:10px;font:13px/1.2 ui-monospace,SFMono-Regular,Menlo,monospace;background:#f9fafb;" onclick="this.select();">
            <button type="button" style="padding:9px 14px;border:0;border-radius:10px;background:#7c3aed;color:#fff;font-weight:600;cursor:pointer;" onclick="var f=document.getElementById('<?php echo esc_js($uid); ?>-link');f.select();if(navigator.clipboard){navigator.clipboard.writeText(f.value);}this.textContent='<?php echo esc_js(__('Copied', 'chameflow-ai')); ?>';"><?php esc_html_e('Copy', 'chameflow-ai'); ?></button>
            <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener" style="padding:9px 14px;border:1px solid #d1d5db;border-radius:10px;color:#374151;text-decoration:none;font-weight:600;"><?php esc_html_e('Open', 'chameflow-ai'); ?></a>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/** Every learner this site has seen, with their results. Standalone only. */
function chamelearn_get_learners(int $limit = 50): array {
    if (!chamelearn_standalone_active()) return [];
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned tables with no core API; the names are built from $wpdb->prefix.
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT l.id, l.name, l.created_at, l.last_seen_at,
                (SELECT COUNT(*) FROM {$wpdb->prefix}sm_exercise_scores s WHERE s.learner_id = l.id) AS exercises,
                (SELECT ROUND(AVG(s.score_percentage)) FROM {$wpdb->prefix}sm_exercise_scores s WHERE s.learner_id = l.id AND s.is_first_attempt = 1) AS average_score,
                (SELECT COALESCE(SUM(s.xp_earned),0) FROM {$wpdb->prefix}sm_exercise_scores s WHERE s.learner_id = l.id) AS total_xp
         FROM {$wpdb->prefix}sm_learners l
         ORDER BY l.last_seen_at DESC, l.id DESC
         LIMIT %d",
        $limit
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

/** The student list the dashboard cards were counted from, so the table below them lists the same people. */
function chamelearn_set_dashboard_students(array $rows): void {
    $GLOBALS['chamelearn_dashboard_students'] = $rows;
}

function chamelearn_get_dashboard_students(): array {
    return (isset($GLOBALS['chamelearn_dashboard_students']) && is_array($GLOBALS['chamelearn_dashboard_students']))
        ? $GLOBALS['chamelearn_dashboard_students']
        : [];
}

/**
 * The full student roster, rendered on the plugin's settings screen.
 *
 * It used to sit on the teacher dashboard, which is the page a teacher opens every day;
 * the roster belongs where the site is managed. The styles are self-contained so the
 * section looks the same outside the dashboard wrapper.
 */
function chamelearn_render_standalone_panel(): string {
    if (!chamelearn_standalone_active() || !current_user_can('edit_posts')) return '';
    // The same array the Total students card counted: signed-in students and signed-out learners.
    $students = chamelearn_get_dashboard_students();
    if (empty($students)) {
        foreach (chamelearn_get_learners(50) as $row) {
            $students[] = array(
                'display_name' => !empty($row['name']) ? $row['name'] : sprintf(
                    /* translators: %d: learner row id */
                    __('Learner #%d', 'chameflow-ai'),
                    (int) $row['id']
                ),
                'total_exercises' => (int) $row['exercises'],
                'average_score' => $row['average_score'] === null ? null : (float) $row['average_score'],
                'total_xp' => (int) $row['total_xp'],
                'last_seen' => $row['last_seen_at'],
            );
        }
    }
    $total = count($students);
    $scored = 0;
    foreach ($students as $row) {
        if ((int) ($row['total_exercises'] ?? 0) > 0) $scored++;
    }
    $learners = array_slice($students, 0, 50);
    ob_start();
    ?>
    <style>
        .chamelearn-standalone-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px 24px; margin: 28px 0 0; }
        .chamelearn-standalone-panel h2 { margin: 0 0 8px; font-size: 18px; line-height: 1.3; display: flex; align-items: center; gap: 8px; color: #0f172a; }
        .chamelearn-standalone-panel .sm-hint { color: #64748b; font-size: 13px; }
        .chamelearn-standalone-panel table { min-width: 520px; width: 100%; border-collapse: collapse; font-size: 14px; }
        .chamelearn-standalone-panel .sm-empty-state { text-align: center; padding: 40px 20px; border: 2px dashed #cbd5e1; border-radius: 14px; }
        .chamelearn-standalone-panel .sm-empty-state i { font-size: 40px; color: #94a3b8; margin-bottom: 12px; display: block; }
        .chamelearn-standalone-panel .sm-empty-state h3 { margin: 0 0 6px; font-size: 18px; color: #0f172a; }
        .chamelearn-standalone-panel .sm-empty-state p { margin: 0; color: #64748b; font-size: 14px; }
        @media (max-width: 600px) {
            .chamelearn-standalone-panel { padding: 18px 16px; }
            .chamelearn-standalone-panel .cl-hide-sm { display: none; }
            .chamelearn-standalone-panel table { min-width: 0; }
        }
    </style>
    <div class="chamelearn-standalone-panel">
        <h2><i class="fa-solid fa-user-group"></i> <?php esc_html_e('Students on this site', 'chameflow-ai'); ?></h2>
        <p class="sm-hint" style="margin:0 0 12px;">
            <?php
            echo esc_html(sprintf(
                /* translators: 1: number of students, 2: number who have done at least one exercise */
                __('%1$d students on this site, %2$d of them have completed an exercise. A student who is not signed in is counted once per device.', 'chameflow-ai'),
                (int) $total,
                (int) $scored
            ));
            ?>
        </p>
        <?php if (empty($learners)): ?>
            <div class="sm-empty-state">
                <i class="fa-solid fa-inbox"></i>
                <h3><?php esc_html_e('No students yet', 'chameflow-ai'); ?></h3>
                <p><?php esc_html_e('Share a lesson link with a student and they will appear here.', 'chameflow-ai'); ?></p>
            </div>
        <?php else: ?>
            <div class="sm-table-wrap" style="overflow-x:auto;">
                <table class="sm-table" style="width:100%;border-collapse:collapse;font-size:14px;">
                    <thead>
                        <tr>
                            <th style="text-align:start;padding:8px 10px;border-bottom:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e('Student', 'chameflow-ai'); ?></th>
                            <th class="cl-hide-sm" style="text-align:start;padding:8px 10px;border-bottom:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e('Exercises', 'chameflow-ai'); ?></th>
                            <th style="text-align:start;padding:8px 10px;border-bottom:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e('Average', 'chameflow-ai'); ?></th>
                            <th class="cl-hide-sm" style="text-align:start;padding:8px 10px;border-bottom:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e('XP', 'chameflow-ai'); ?></th>
                            <th class="cl-hide-sm" style="text-align:start;padding:8px 10px;border-bottom:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e('Last seen', 'chameflow-ai'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($learners as $row): ?>
                        <tr>
                            <td style="padding:8px 10px;border-bottom:1px solid #f3f4f6;white-space:nowrap;">
                                <?php echo esc_html((string) ($row['display_name'] ?? '')); ?>
                            </td>
                            <td class="cl-hide-sm" style="padding:8px 10px;border-bottom:1px solid #f3f4f6;white-space:nowrap;"><?php echo (int) ($row['total_exercises'] ?? 0); ?></td>
                            <td style="padding:8px 10px;border-bottom:1px solid #f3f4f6;white-space:nowrap;">
                                <?php echo ($row['average_score'] === null || $row['average_score'] === '') ? esc_html__('Not scored', 'chameflow-ai') : esc_html(round((float) $row['average_score']) . '%'); ?>
                            </td>
                            <td class="cl-hide-sm" style="padding:8px 10px;border-bottom:1px solid #f3f4f6;white-space:nowrap;"><?php echo (int) ($row['total_xp'] ?? 0); ?></td>
                            <td class="cl-hide-sm" style="padding:8px 10px;border-bottom:1px solid #f3f4f6;white-space:nowrap;"><?php echo esc_html(!empty($row['last_seen']) ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $row['last_seen']) : '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($total > count($learners)): ?>
                <p class="sm-hint" style="margin:10px 0 0;"><?php
                echo esc_html(sprintf(
                    /* translators: 1: rows shown, 2: total students on the site */
                    __('Showing the %1$d most recently active of %2$d.', 'chameflow-ai'),
                    count($learners),
                    (int) $total
                ));
                ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}
