<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Profile Settings Template
 *
 * Displays user profile information and subject management for teachers.
 *
 * @package ChameFlow AI
 * @since 1.0.5
 */

if ( ! defined( 'ABSPATH' ) || ! is_user_logged_in() ) {
    return;
}

$chamelearn_user_id      = get_current_user_id();
$current_user = wp_get_current_user();
$chamelearn_avatar       = get_avatar( $current_user->ID, 80 );
$chamelearn_display_name = $current_user->display_name;
$chamelearn_email        = $current_user->user_email;
$chamelearn_is_teacher   = current_user_can( 'edit_posts' );

$chamelearn_user_subjects = array();
if ( $chamelearn_is_teacher && function_exists( 'chamelearn_get_user_subjects' ) ) {
    $chamelearn_user_subjects = chamelearn_get_user_subjects( $chamelearn_user_id );
}

$chamelearn_nonce_value = wp_create_nonce( 'chamelearn_profile_nonce' );
?>

<div class="chamelearn-profile-wrap">

    <div class="chamelearn-profile-section">
        <h3 class="chamelearn-section-title">
            <span class="dashicons dashicons-admin-users"></span>
            <?php esc_html_e( 'Your Profile', 'chameflow-ai' ); ?>
        </h3>

        <div class="chamelearn-profile-info">
            <div class="chamelearn-profile-avatar">
                <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $chamelearn_avatar; ?>
            </div>
            <div class="chamelearn-profile-details">
                <h4 class="chamelearn-profile-name"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html( $chamelearn_display_name ); ?></h4>
                <p class="chamelearn-profile-email">
                    <span class="dashicons dashicons-email-alt"></span>
                    <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html( $chamelearn_email ); ?>
                </p>
                <p class="chamelearn-profile-role">
                    <span class="dashicons dashicons-shield-alt"></span>
                    <?php
                    echo $chamelearn_is_teacher
                        ? esc_html__( 'Teacher Account', 'chameflow-ai' )
                        : esc_html__( 'Student Account', 'chameflow-ai' );
                    ?>
                </p>
            </div>
        </div>

        <div class="chamelearn-profile-actions">
            <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url( admin_url( 'profile.php' ) ); ?>" class="chamelearn-btn-link">
                <?php esc_html_e( 'Edit WordPress Profile', 'chameflow-ai' ); ?>
                <span class="dashicons dashicons-external"></span>
            </a>
        </div>
    </div>

    <?php if ( $chamelearn_is_teacher ) : ?>
    <div class="chamelearn-profile-section">
        <h3 class="chamelearn-section-title">
            <span class="dashicons dashicons-category"></span>
            <?php esc_html_e( 'Manage Subjects', 'chameflow-ai' ); ?>
        </h3>
        <p class="chamelearn-section-desc">
            <?php esc_html_e( 'Add the subjects you teach. Each lesson will be linked to one of these subjects.', 'chameflow-ai' ); ?>
        </p>

        <form id="chamelearn-add-subject-form" class="chamelearn-subject-form">
            <input type="hidden" name="nonce" value="<?php echo esc_attr( $chamelearn_nonce_value ); ?>" />
            <div class="chamelearn-subject-form-row">
                <div class="chamelearn-subject-input-wrap">
                    <input
                        type="text"
                        name="subject_name"
                        placeholder="<?php echo esc_attr__( 'e.g., Mathematics, Physics, Biology...', 'chameflow-ai' ); ?>"
                        required
                    />
                </div>
                <button type="submit" class="chamelearn-btn chamelearn-btn-primary">
                    <span class="dashicons dashicons-plus-alt"></span>
                    <?php esc_html_e( 'Add Subject', 'chameflow-ai' ); ?>
                </button>
            </div>
        </form>

        <div id="chamelearn-subjects-list" class="chamelearn-subjects-list">
            <h4><?php esc_html_e( 'Your Subjects:', 'chameflow-ai' ); ?></h4>
            <?php if ( ! empty( $chamelearn_user_subjects ) ) : ?>
                <ul class="chamelearn-subjects-ul">
                    <?php foreach ( $chamelearn_user_subjects as $chamelearn_subject ) : ?>
                        <li class="chamelearn-subject-item">
                            <span class="chamelearn-subject-name"><?php echo esc_html( $chamelearn_subject['name'] ); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p class="chamelearn-empty-text">
                    <?php esc_html_e( 'No subjects added yet. Add your first subject above.', 'chameflow-ai' ); ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>





