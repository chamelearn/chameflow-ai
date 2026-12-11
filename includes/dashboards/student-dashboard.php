<?php
/**
 * ChameFlow AI - Student Dashboard
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

if (!function_exists('chamelearn_render_student_dashboard')) {
    function chamelearn_render_student_dashboard($user) {
        $user_id = $user->ID;
        
        $total_xp = function_exists('chamelearn_get_user_total_xp') ? chamelearn_get_user_total_xp($user_id) : 0;
        $stats = function_exists('chamelearn_get_user_stats') ? chamelearn_get_user_stats($user_id) : array();
        $subject_performance = function_exists('chamelearn_get_student_subject_performance') ? chamelearn_get_student_subject_performance($user_id) : array();
        $recent_scores = function_exists('chamelearn_get_user_scores') ? chamelearn_get_user_scores($user_id, null, 10) : array();
        $active_lms = function_exists('chamelearn_get_active_lms_name') ? chamelearn_get_active_lms_name() : 'WordPress';
        $lms_icon = function_exists('chamelearn_get_active_lms_icon') ? chamelearn_get_active_lms_icon() : 'fa-folder';
        
        $accessible_subjects = function_exists('chamelearn_get_student_accessible_subjects') ? chamelearn_get_student_accessible_subjects($user_id) : array();
        
        $unique_subjects = array(); $seen_ids = array();
        foreach ($accessible_subjects as $subject) {
            if (!in_array($subject['id'], $seen_ids)) { $unique_subjects[] = $subject; $seen_ids[] = $subject['id']; }
        }
        $accessible_subjects = $unique_subjects;
        
        $top_subjects = function_exists('chamelearn_get_student_top_subjects') ? chamelearn_get_student_top_subjects($user_id, 3) : array();
        $focus_subjects = function_exists('chamelearn_get_student_focus_subjects') ? chamelearn_get_student_focus_subjects($user_id) : array();
        
        $overall_grade = __('Not started', 'chameflow-ai'); $overall_color = 'var(--clds-ink-3)'; $overall_icon = 'fa-play'; $overall_class = 'grade-not-started';
        $avg = isset($stats['average_percentage']) ? (float)$stats['average_percentage'] : 0;
        
        if ($avg >= 90) { $overall_grade = __('Excellent', 'chameflow-ai'); $overall_color = 'var(--clds-ok-text)'; $overall_icon = 'fa-trophy'; $overall_class = 'grade-excellent'; }
        elseif ($avg >= 80) { $overall_grade = __('Very Good', 'chameflow-ai'); $overall_color = 'var(--clds-violet)'; $overall_icon = 'fa-star'; $overall_class = 'grade-very-good'; }
        elseif ($avg >= 70) { $overall_grade = __('Good', 'chameflow-ai'); $overall_color = 'var(--clds-violet)'; $overall_icon = 'fa-award'; $overall_class = 'grade-good'; }
        elseif ($avg >= 60) { $overall_grade = __('Pass', 'chameflow-ai'); $overall_color = '#f59e0b'; $overall_icon = 'fa-check'; $overall_class = 'grade-pass'; }
        elseif ($avg > 0) { $overall_grade = __('Needs improvement', 'chameflow-ai'); $overall_color = 'var(--clds-bad-text)'; $overall_icon = 'fa-arrow-up'; $overall_class = 'grade-needs-work'; }
        ?>
        <div class="chamelearn-dashboard sm-student-dashboard clds">
            <div class="chamelearn-dashboard-header">
                <div class="chamelearn-header-content">
                    <h1><i class="fa-solid fa-graduation-cap"></i> <?php esc_html_e('Student Dashboard', 'chameflow-ai'); ?></h1>
                    <p><?php
/* translators: %s: placeholder values */
 printf(esc_html__('Welcome, %s', 'chameflow-ai'), esc_html($user->display_name)); ?></p>
                </div>
                <div class="sm-lms-status-badge sm-lms-badge-student">
                    <i class="fa-solid <?php echo esc_attr($lms_icon); ?>"></i>
                    <span><?php esc_html_e('Your lessons via:', 'chameflow-ai'); ?> <strong><?php echo esc_html($active_lms); ?></strong></span>
                </div>
                <div class="chamelearn-header-stats">
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-star"></i></div>
                        <div class="sm-stat-info"><div class="sm-stat-number"><?php echo intval($total_xp); ?></div><div class="sm-stat-label"><?php esc_html_e('XP Points', 'chameflow-ai'); ?></div></div>
                    </div>
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-file-lines"></i></div>
                        <div class="sm-stat-info"><div class="sm-stat-number"><?php echo intval($stats['total_exercises'] ?? 0); ?></div><div class="sm-stat-label"><?php esc_html_e('Exercises Solved', 'chameflow-ai'); ?></div></div>
                    </div>
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-chart-line"></i></div>
                        <div class="sm-stat-info"><div class="sm-stat-number"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo round($avg); ?>%</div><div class="sm-stat-label"><?php esc_html_e('Overall Average', 'chameflow-ai'); ?></div></div>
                    </div>
                    <div class="sm-stat-card" style="border: 2px solid <?php echo esc_attr($overall_color); ?>;">
                        <div class="sm-stat-icon" style="color: <?php echo esc_attr($overall_color); ?>;"><i class="fa-solid <?php echo esc_attr($overall_icon); ?>"></i></div>
                        <div class="sm-stat-info"><div class="sm-stat-value" style="color: <?php echo esc_attr($overall_color); ?>;"><?php echo esc_html($overall_grade); ?></div><div class="sm-stat-label"><?php esc_html_e('Overall Grade', 'chameflow-ai'); ?></div></div>
                    </div>
                </div>
            </div>
            
            <div class="chamelearn-dashboard-content">
                <?php if (!empty($top_subjects)): ?>
                <div class="sm-section sm-top-section">
                    <h2><i class="fa-solid fa-trophy" style="color: var(--clds-ok-text);"></i> <?php esc_html_e('Top Subjects You Excelled In', 'chameflow-ai'); ?></h2>
                    <div class="sm-top-subjects-grid">
                        <?php foreach ($top_subjects as $index => $subject): ?>
                            <div class="sm-top-subject-card">
                                <div class="sm-top-rank" style="background: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $index === 0 ? '#fbbf24' : ($index === 1 ? '#9ca3af' : '#cd7f32'); ?>;">#<?php echo $index + 1; ?></div>
                                <div class="sm-top-info">
                                    <h3><?php echo esc_html($subject['subject_name']); ?></h3>
                                    <div class="sm-top-stats">
                                        <span class="sm-grade-inline" style="color: <?php echo esc_attr($subject['grade_color']); ?>;"><?php echo esc_html($subject['grade']); ?></span>
                                        <span><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 esc_html_e('Average:', 'chameflow-ai'); ?> <strong><?php echo round($subject['average_score'] ?? 0); ?>%</strong></span>
                                        <span><?php esc_html_e('Exercises:', 'chameflow-ai'); ?> <strong><?php echo intval($subject['total_exercises'] ?? 0); ?></strong></span>
                                        <?php if (!empty($subject['rank'])): ?><span><?php esc_html_e('Rank:', 'chameflow-ai'); ?> <strong style="color: var(--clds-violet);">#<?php echo esc_html($subject['rank']); ?></strong></span><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="sm-section">
                    <h2><i class="fa-solid fa-book-open"></i> <?php esc_html_e('My Subjects', 'chameflow-ai'); ?></h2>
                    <?php if (empty($subject_performance)): ?>
                        <div class="sm-empty-state"><i class="fa-solid fa-user-graduate"></i><h3><?php
/* translators: %s: placeholder values */
 esc_html_e('No enrolled subjects', 'chameflow-ai'); ?></h3><p><?php printf(esc_html__('Enroll in a subject from %s to see its interactive lessons here', 'chameflow-ai'), '<strong>' . esc_html($active_lms) . '</strong>'); ?></p></div>
                    <?php else: ?>
                        <div class="sm-subjects-grid sm-student-subjects">
                            <?php foreach ($subject_performance as $perf): ?>
                                <div class="sm-subject-card sm-student-subject-card">
                                    <div class="sm-subject-header">
                                        <h3><?php echo esc_html($perf['subject_name']); ?></h3>
                                        <span class="sm-grade-badge <?php echo esc_attr($perf['grade_class']); ?>"><?php echo esc_html($perf['grade']); ?></span>
                                    </div>
                                    <?php if (!empty($perf['subject_thumbnail'])): ?>
                                        <div class="sm-subject-thumbnail"><img src="<?php echo esc_url($perf['subject_thumbnail']); ?>" alt="<?php echo esc_attr($perf['subject_name']); ?>"></div>
                                    <?php endif; ?>
                                    
                                    <div class="sm-progress-section">
                                        <div class="sm-progress-label"><span><i class="fa-solid fa-chart-line"></i> <?php esc_html_e('Overall Subject Progress', 'chameflow-ai'); ?></span><span style="color: <?php echo esc_attr($perf['grade_color']); ?>; font-weight: 700;"><?php echo intval($perf['overall_progress'] ?? 0); ?>%</span></div>
                                        <div class="sm-progress-bar" style="height: 14px;"><div class="sm-progress-fill overall-progress" style="width: <?php echo intval($perf['overall_progress'] ?? 0); ?>%;"></div></div>
                                    </div>
                                    
                                    <div class="sm-progress-section" style="margin-top: 15px;">
                                        <div class="sm-progress-label"><span><i class="fa-solid fa-book"></i> <?php esc_html_e('Lesson Completion', 'chameflow-ai'); ?></span><span style="color: var(--clds-violet-edge); font-weight: 600;"><?php echo intval($perf['lesson_progress_percentage'] ?? 0); ?>%</span></div>
                                        <div class="sm-progress-bar" style="height: 10px;"><div class="sm-progress-fill lesson-progress" style="width: <?php echo intval($perf['lesson_progress_percentage'] ?? 0); ?>%;"></div></div>
                                        <div style="font-size: var(--clds-fs-sm); color: var(--clds-ink-3); margin-top: 5px;"><i class="fa-solid fa-info-circle"></i> <?php
/* translators: %s: placeholder values */
 printf(esc_html__('Completed %1$d out of %2$d lessons', 'chameflow-ai'), intval($perf['completed_lessons'] ?? 0), intval($perf['total_lessons'] ?? 0)); ?></div>
                                    </div>
                                    
                                    <div class="sm-progress-section" style="margin-top: 10px;">
                                        <div class="sm-progress-label"><span><i class="fa-solid fa-trophy"></i> <?php esc_html_e('Exercise Success Rate', 'chameflow-ai'); ?></span><span style="color: var(--clds-ok-text); font-weight: 600;"><?php echo intval($perf['average_score'] ?? 0); ?>%</span></div>
                                        <div class="sm-progress-bar" style="height: 10px;"><div class="sm-progress-fill exercise-progress" style="width: <?php echo intval($perf['average_score'] ?? 0); ?>%;"></div></div>
                                        <div style="font-size: var(--clds-fs-sm); color: var(--clds-ink-3); margin-top: 5px;"><i class="fa-solid fa-info-circle"></i> <?php
/* translators: %s: placeholder values */
 printf(esc_html__('Your average score in %d exercises', 'chameflow-ai'), intval($perf['total_exercises'] ?? 0)); ?></div>
                                    </div>
                                    
                                    <div class="sm-subject-details" style="margin-top: 20px;">
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-video"></i> <?php esc_html_e('Lessons', 'chameflow-ai'); ?></span><span class="sm-detail-value"><?php echo intval($perf['completed_lessons'] ?? 0); ?>/<?php echo intval($perf['total_lessons'] ?? 0); ?></span></div>
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-percent"></i> <?php esc_html_e('Achievement', 'chameflow-ai'); ?></span><span class="sm-detail-value"><?php echo intval($perf['completion_rate'] ?? 0); ?>%</span></div>
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-check-circle"></i> <?php esc_html_e('Success', 'chameflow-ai'); ?></span><span class="sm-detail-value" style="color: <?php echo esc_attr($perf['grade_color']); ?>;"><?php echo intval($perf['success_rate'] ?? 0); ?>%</span></div>
                                    </div>
                                    
                                    <button class="chamelearn-btn chamelearn-btn-primary chamelearn-btn-full sm-view-subject-lessons" data-subject-id="<?php echo intval($perf['subject_id']); ?>" data-subject-name="<?php echo esc_attr($perf['subject_name']); ?>" style="margin-top: 20px;">
                                        <i class="fa-solid fa-play"></i> <?php echo intval($perf['completed_lessons'] ?? 0) > 0 ? esc_html__('Continue Lessons', 'chameflow-ai') : esc_html__('Start Lessons', 'chameflow-ai'); ?>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($focus_subjects)): ?>
                <div class="sm-section sm-focus-section">
                    <h2><i class="fa-solid fa-bullseye"></i> <?php esc_html_e('Subjects Needing More Focus', 'chameflow-ai'); ?></h2>
                    <p class="sm-focus-description"><?php esc_html_e('These subjects need more focus and practice. Don\'t give up!', 'chameflow-ai'); ?></p>
                    <div class="sm-focus-cards">
                        <?php foreach ($focus_subjects as $subject): ?>
                            <div class="sm-focus-card">
                                <div class="sm-focus-icon"><i class="fa-solid fa-lightbulb"></i></div>
                                <div class="sm-focus-info">
                                    <h3><?php echo esc_html($subject['subject_name']); ?></h3>
                                    <p><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 esc_html_e('Your average score:', 'chameflow-ai'); ?> <strong style="color: var(--clds-bad-text);"><?php echo round($subject['average_score'] ?? 0); ?>%</strong></p>
                                    <p><?php esc_html_e('Completed exercises:', 'chameflow-ai'); ?> <strong><?php echo intval($subject['total_exercises'] ?? 0); ?></strong></p>
                                    <p><?php esc_html_e('Completed lessons:', 'chameflow-ai'); ?> <strong><?php echo intval($subject['completed_lessons'] ?? 0); ?>/<?php echo intval($subject['total_lessons'] ?? 0); ?></strong></p>
                                    <?php if (!empty($subject['rank'])): ?><p><?php esc_html_e('Your rank in subject:', 'chameflow-ai'); ?> <strong style="color: var(--clds-violet);">#<?php echo esc_html($subject['rank']); ?></strong></p><?php endif; ?>
                                    
                                    <div style="margin: 15px 0; padding: 12px; background: var(--clds-track); border-radius: 10px;">
                                        <div style="margin-bottom: 8px;">
                                            <div style="display: flex; justify-content: space-between; font-size: var(--clds-fs-sm); margin-bottom: 4px;"><span><?php esc_html_e('Lesson progress', 'chameflow-ai'); ?></span><span style="color: var(--clds-violet-edge); font-weight: 600;"><?php echo intval($subject['lesson_progress_percentage'] ?? 0); ?>%</span></div>
                                            <div class="sm-progress-bar" style="height: 6px;"><div class="sm-progress-fill" style="width: <?php echo intval($subject['lesson_progress_percentage'] ?? 0); ?>%; background: linear-gradient(90deg, var(--clds-violet-edge) 0%, #2575fc 100%);"></div></div>
                                        </div>
                                        <div>
                                            <div style="display: flex; justify-content: space-between; font-size: var(--clds-fs-sm); margin-bottom: 4px;"><span><?php esc_html_e('Success rate', 'chameflow-ai'); ?></span><span style="color: var(--clds-ok-text); font-weight: 600;"><?php echo intval($subject['average_score'] ?? 0); ?>%</span></div>
                                            <div class="sm-progress-bar" style="height: 6px;"><div class="sm-progress-fill" style="width: <?php echo intval($subject['average_score'] ?? 0); ?>%; background: linear-gradient(90deg, var(--clds-ok-text) 0%, #0ea5e9 100%);"></div></div>
                                        </div>
                                    </div>
                                    
                                    <?php
                                    if ($subject['overall_progress'] < 50) {
                                        $encouragement = __('Start from the basics! Review the lessons and try again.', 'chameflow-ai');
                                    } elseif ($subject['overall_progress'] < 60) {
                                        $encouragement = __('You are on the right track! Review the difficult concepts.', 'chameflow-ai');
                                    } else {
                                        $encouragement = __('Very close to excelling! Focus on the exercises you got wrong.', 'chameflow-ai');
                                    }
                                    ?>
                                    <p class="sm-encouragement"><i class="fa-solid fa-arrow-up"></i> <?php echo esc_html($encouragement); ?></p>
                                    <button class="chamelearn-btn chamelearn-btn-primary sm-view-subject-lessons" data-subject-id="<?php echo intval($subject['subject_id']); ?>" data-subject-name="<?php echo esc_attr($subject['subject_name']); ?>" style="margin-top: 15px;"><i class="fa-solid fa-play"></i> <?php esc_html_e('Start Review', 'chameflow-ai'); ?></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="sm-section">
                    <h2><i class="fa-solid fa-chart-line"></i> <?php esc_html_e('Recent Results', 'chameflow-ai'); ?></h2>
                    <div class="sm-recent-scores">
                        <?php if (empty($recent_scores)): ?>
                            <p class="sm-empty"><?php esc_html_e('No results yet. Start solving exercises!', 'chameflow-ai'); ?></p>
                        <?php else: ?>
                            <?php foreach ($recent_scores as $score): ?>
                                <div class="sm-score-card">
                                    <div class="sm-score-header">
                                        <h4><?php echo esc_html($score['exercise_title']); ?></h4>
                                        <span class="sm-score-date"><i class="fa-solid fa-calendar"></i> <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo gmdate('d/m/Y', strtotime($score['completed_at'])); ?></span>
                                    </div>
                                    <div class="sm-score-details">
                                        <div class="sm-score-subject"><?php echo esc_html($score['subject_name'] ?? __('Unspecified', 'chameflow-ai')); ?></div>
                                        <div class="sm-score-result <?php echo $score['score_percentage'] >= 80 ? 'excellent' : ($score['score_percentage'] >= 60 ? 'good' : 'needs-work'); ?>">
                                            <?php echo intval($score['score_correct']); ?>/<?php echo intval($score['score_total']); ?> (<?php echo intval($score['score_percentage']); ?>%)
                                        </div>
                                    </div>
                                    <div class="sm-progress-bar"><div class="sm-progress-fill" style="width: <?php echo intval($score['score_percentage']); ?>%"></div></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                </div>
            </div>
        </div>
        
        <div id="smStudentLessonsModal" class="chamelearn-modal chamelearn-modal-large">
            <div class="chamelearn-modal-content">
                <div class="chamelearn-modal-header"><h3 id="smStudentLessonsTitle"><?php esc_html_e('Subject Lessons', 'chameflow-ai'); ?></h3><button class="sm-close" onclick="smCloseModal('smStudentLessonsModal')">&times;</button></div>
                <div id="smStudentLessonsContent" class="chamelearn-modal-body"></div>
            </div>
        </div>
        <?php
    }
}