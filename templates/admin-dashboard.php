<?php
/**
 * Admin Dashboard Template
 *
 * Displays the teacher dashboard with lesson statistics,
 * recent lessons, and quick actions.
 *
 * @package ChameFlow AI
 * @since 1.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! is_user_logged_in() ) {
    return;
}

$chamelearn_user_id     = get_current_user_id();
$chamelearn_is_teacher  = current_user_can( 'edit_posts' );

if ( ! $chamelearn_is_teacher ) {
    echo '<div class="chamelearn-notice"><p>' . esc_html__( 'You do not have permission to view this dashboard.', 'chameflow-ai' ) . '</p></div>';
    return;
}

global $wpdb;
$chamelearn_lessons_table    = $wpdb->prefix . 'sm_lessons';
$chamelearn_subjects_table   = $wpdb->prefix . 'sm_subjects';
$chamelearn_interactions_table = $wpdb->prefix . 'sm_interactions';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregates use plugin-owned tables.
$chamelearn_total_lessons = (int) $wpdb->get_var( $wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE teacher_id = %d",
    $chamelearn_user_id
) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregates use plugin-owned tables.
$chamelearn_published_lessons = (int) $wpdb->get_var( $wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE teacher_id = %d AND status = 'published'",
    $chamelearn_user_id
) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregates use plugin-owned tables.
$chamelearn_draft_lessons = (int) $wpdb->get_var( $wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}sm_lessons WHERE teacher_id = %d AND status = 'draft'",
    $chamelearn_user_id
) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregates use plugin-owned tables.
$chamelearn_total_subjects = (int) $wpdb->get_var( $wpdb->prepare(
    "SELECT COUNT(DISTINCT subject_id) FROM {$wpdb->prefix}sm_lessons WHERE teacher_id = %d",
    $chamelearn_user_id
) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregates use plugin-owned tables.
$chamelearn_recent_lessons = $wpdb->get_results( $wpdb->prepare(
    "SELECT l.id, l.title, l.status, l.created_at, s.name AS subject_name
     FROM {$wpdb->prefix}sm_lessons l
     LEFT JOIN {$wpdb->prefix}sm_subjects s ON l.subject_id = s.id
     WHERE l.teacher_id = %d
     ORDER BY l.created_at DESC
     LIMIT 5",
    $chamelearn_user_id
) );
?>

<div class="chamelearn-dashboard-wrap">

    <div class="chamelearn-dashboard-header">
        <div>
            <h1><?php esc_html_e( 'Teacher Dashboard', 'chameflow-ai' ); ?></h1>
            <p class="chamelearn-dashboard-subtitle">
                <?php esc_html_e( 'Welcome back! Here is an overview of your lessons and activity.', 'chameflow-ai' ); ?>
            </p>
        </div>
        <div class="chamelearn-dashboard-actions">
            <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url( admin_url( 'admin.php?page=chameflow-ai' ) ); ?>" class="chamelearn-btn chamelearn-btn-primary">
                <span class="dashicons dashicons-admin-settings"></span>
                <?php esc_html_e( 'Plugin Settings', 'chameflow-ai' ); ?>
            </a>
        </div>
    </div>

    <div class="chamelearn-stats-grid">
        <div class="chamelearn-stat-card">
            <div class="chamelearn-stat-icon stat-icon-blue">
                <span class="dashicons dashicons-book-alt"></span>
            </div>
            <div class="chamelearn-stat-info">
                <div class="chamelearn-stat-value"><?php echo esc_html( number_format_i18n( $chamelearn_total_lessons ) ); ?></div>
                <div class="chamelearn-stat-label"><?php esc_html_e( 'Total Lessons', 'chameflow-ai' ); ?></div>
            </div>
        </div>

        <div class="chamelearn-stat-card">
            <div class="chamelearn-stat-icon stat-icon-green">
                <span class="dashicons dashicons-visibility"></span>
            </div>
            <div class="chamelearn-stat-info">
                <div class="chamelearn-stat-value"><?php echo esc_html( number_format_i18n( $chamelearn_published_lessons ) ); ?></div>
                <div class="chamelearn-stat-label"><?php esc_html_e( 'Published', 'chameflow-ai' ); ?></div>
            </div>
        </div>

        <div class="chamelearn-stat-card">
            <div class="chamelearn-stat-icon stat-icon-yellow">
                <span class="dashicons dashicons-edit-page"></span>
            </div>
            <div class="chamelearn-stat-info">
                <div class="chamelearn-stat-value"><?php echo esc_html( number_format_i18n( $chamelearn_draft_lessons ) ); ?></div>
                <div class="chamelearn-stat-label"><?php esc_html_e( 'Drafts', 'chameflow-ai' ); ?></div>
            </div>
        </div>

        <div class="chamelearn-stat-card">
            <div class="chamelearn-stat-icon stat-icon-purple">
                <span class="dashicons dashicons-category"></span>
            </div>
            <div class="chamelearn-stat-info">
                <div class="chamelearn-stat-value"><?php echo esc_html( number_format_i18n( $chamelearn_total_subjects ) ); ?></div>
                <div class="chamelearn-stat-label"><?php esc_html_e( 'Subjects', 'chameflow-ai' ); ?></div>
            </div>
        </div>
    </div>

    <div class="chamelearn-dashboard-grid">

        <div class="chamelearn-dashboard-card chamelearn-card-recent">
            <div class="chamelearn-card-header">
                <h2>
                    <span class="dashicons dashicons-clock"></span>
                    <?php esc_html_e( 'Recent Lessons', 'chameflow-ai' ); ?>
                </h2>
            </div>
            <div class="chamelearn-card-body">
                <?php if ( ! empty( $chamelearn_recent_lessons ) ) : ?>
                    <table class="chamelearn-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Title', 'chameflow-ai' ); ?></th>
                                <th><?php esc_html_e( 'Subject', 'chameflow-ai' ); ?></th>
                                <th><?php esc_html_e( 'Status', 'chameflow-ai' ); ?></th>
                                <th><?php esc_html_e( 'Date', 'chameflow-ai' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $chamelearn_recent_lessons as $chamelearn_lesson ) : ?>
                                <tr>
                                    <td class="chamelearn-lesson-title">
                                        <?php
                                        $chamelearn_lesson_url = add_query_arg(
                                            array(
                                                'chamelearn_lesson_id' => $chamelearn_lesson->id,
                                                'subject'      => $chamelearn_lesson->subject_id ?? 0,
                                            ),
                                            home_url( '/' )
                                        );
                                        ?>
                                        <a href="<?php echo esc_url( $chamelearn_lesson_url ); ?>">
                                            <?php echo esc_html( $chamelearn_lesson->title ?: __( '(Untitled)', 'chameflow-ai' ) ); ?>
                                        </a>
                                    </td>
                                    <td><?php echo esc_html( $chamelearn_lesson->subject_name ?: '—' ); ?></td>
                                    <td>
                                        <span class="chamelearn-status-badge chamelearn-status-<?php echo esc_attr( $chamelearn_lesson->status ); ?>">
                                            <?php echo esc_html( ucfirst( $chamelearn_lesson->status ) ); ?>
                                        </span>
                                    </td>
                                    <td class="chamelearn-date-cell">
                                        <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $chamelearn_lesson->created_at ) ) ); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <div class="chamelearn-empty-state">
                        <span class="dashicons dashicons-welcome-learn-more"></span>
                        <p><?php esc_html_e( 'You have not created any lessons yet.', 'chameflow-ai' ); ?></p>
                        <p class="chamelearn-empty-hint">
                            <?php esc_html_e( 'Visit any YouTube video on your site to start creating interactive lessons.', 'chameflow-ai' ); ?>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="chamelearn-dashboard-card chamelearn-card-quick">
            <div class="chamelearn-card-header">
                <h2>
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e( 'Quick Actions', 'chameflow-ai' ); ?>
                </h2>
            </div>
            <div class="chamelearn-card-body">
                <div class="chamelearn-quick-actions">
                    <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url( admin_url( 'admin.php?page=chameflow-ai' ) ); ?>" class="chamelearn-quick-action">
                        <span class="dashicons dashicons-admin-network"></span>
                        <span><?php esc_html_e( 'API Settings', 'chameflow-ai' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( home_url( '/study-profile/' ) ); ?>" class="chamelearn-quick-action">
                        <span class="dashicons dashicons-admin-users"></span>
                        <span><?php esc_html_e( 'My Profile', 'chameflow-ai' ); ?></span>
                    </a>
                    <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url( admin_url( 'profile.php' ) ); ?>" class="chamelearn-quick-action">
                        <span class="dashicons dashicons-id"></span>
                        <span><?php esc_html_e( 'WordPress Profile', 'chameflow-ai' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="chamelearn-quick-action" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-external"></span>
                        <span><?php esc_html_e( 'View Site', 'chameflow-ai' ); ?></span>
                    </a>
                </div>

                <div class="chamelearn-card-section">
                    <h3><?php esc_html_e( 'Getting Started', 'chameflow-ai' ); ?></h3>
                    <ol class="chamelearn-steps-list">
                        <li><?php esc_html_e( 'Configure your Google Gemini API key in settings.', 'chameflow-ai' ); ?></li>
                        <li><?php esc_html_e( 'Add subjects you teach in your profile.', 'chameflow-ai' ); ?></li>
                        <li><?php esc_html_e( 'Visit a page with a video to create your first lesson.', 'chameflow-ai' ); ?></li>
                        <li><?php esc_html_e( 'Generate summaries, explanations, and exercises automatically.', 'chameflow-ai' ); ?></li>
                        <li><?php esc_html_e( 'Publish and share the lesson with your students.', 'chameflow-ai' ); ?></li>
                    </ol>
                </div>
            </div>
        </div>

    </div>

</div>



