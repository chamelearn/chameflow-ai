<?php
/**
 * ChameFlow AI - Teacher Dashboard
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

if (!function_exists('chamelearn_render_teacher_dashboard')) {
    function chamelearn_render_teacher_dashboard($user) {
        $user_id = $user->ID;
        
        $stats = function_exists('chamelearn_get_teacher_dashboard_stats') ? chamelearn_get_teacher_dashboard_stats() : array();
        $subjects = isset($stats['subject_stats']) ? $stats['subject_stats'] : array();
        $categories = function_exists('chamelearn_get_lms_categories') ? chamelearn_get_lms_categories() : array();
        $active_lms = function_exists('chamelearn_get_active_lms_name') ? chamelearn_get_active_lms_name() : 'WordPress';
        $lms_icon = function_exists('chamelearn_get_active_lms_icon') ? chamelearn_get_active_lms_icon() : 'fa-folder';
        // No LMS on this site: courses are rows this plugin owns, not posts in another plugin.
        $is_native_lms = class_exists('ChameLearn_LMS_Bridge') && (ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter);
        
        // Final protection layer: prevent duplicate subjects in array before display
        $unique_subjects = array();
        $seen_subject_ids = array();
        foreach ($subjects as $subject) {
            if (!in_array($subject['id'], $seen_subject_ids)) {
                $unique_subjects[] = $subject;
                $seen_subject_ids[] = $subject['id'];
            }
        }
        $subjects = $unique_subjects;
        
        $subjects_detailed = array();
        foreach ($subjects as $subject) {
            $subject_id = $subject['id'];
            $students = function_exists('chamelearn_get_subject_students') ? chamelearn_get_subject_students($subject_id) : array();
            
            $avg_lesson_progress = 0;
            $avg_exercise_success_rate = 0;
            $student_avgs = array();
            $total_sections_all = 0;
            $completed_sections_all = 0;
            $lessons = array();
            
            // The published lessons of this subject are needed for every kind of student, so this
            // query runs whether or not there are WordPress users on the roster.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional dashboard query on plugin-owned tables.
            $lessons = $wpdb->get_results($wpdb->prepare(
                "SELECT l.id, COUNT(DISTINCT i.logical_key) as total_sections
                 FROM {$wpdb->prefix}sm_lessons l
                 LEFT JOIN {$wpdb->prefix}sm_interactions i ON l.id = i.lesson_id
                 WHERE l.subject_id = %d AND l.status = 'published'
                 GROUP BY l.id",
                $subject_id
            ), ARRAY_A);

            if (!empty($students)) {
                $total_student_scores = 0;
                $total_student_attempts = 0;
                
                $student_avgs = array();
                foreach ($students as $student) {
                    // Every student on the roster is in the denominator of the completion rate, so the
                    // number matches the rows a teacher can see: a student who has not started yet
                    // counts as 0 of their lessons rather than being dropped from the sum.
                    foreach ($lessons as $lesson) {
                        $total_sections = max(1, (int)$lesson['total_sections']);
                        $total_sections_all += $total_sections;
                        
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional dashboard query on plugin-owned tables.
                        $progress = $wpdb->get_row($wpdb->prepare(
                            "SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress 
                             WHERE user_id = %d AND lesson_id = %d AND subject_id = %d",
                            $student['ID'], $lesson['id'], $subject_id
                        ), ARRAY_A);
                        
                        if ($progress && !empty($progress['completed_sections'])) {
                            $completed_list = json_decode($progress['completed_sections'], true);
                            if (is_array($completed_list)) {
                                $completed_sections_all += min(count($completed_list), $total_sections);
                            }
                        }
                    }
                    
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional dashboard query on plugin-owned tables.
                    $student_scores = $wpdb->get_row($wpdb->prepare(
                        "SELECT AVG(score_percentage) as avg_score, COUNT(*) as attempt_count
                         FROM {$wpdb->prefix}sm_exercise_scores 
                         WHERE user_id = %d AND subject_id = %d AND is_first_attempt = 1",
                        $student['ID'], $subject_id
                    ), ARRAY_A);
                    
                    if ($student_scores && $student_scores['attempt_count'] > 0) {
                        $student_avgs[] = (float)$student_scores['avg_score'];
                        $total_student_scores += (float)$student_scores['avg_score'] * $student_scores['attempt_count'];
                        $total_student_attempts += $student_scores['attempt_count'];
                    }
                }
                
                $subject['scored_students'] = count($student_avgs);
                $subject['average_score_scored'] = count($student_avgs) > 0 ? (int)round(array_sum($student_avgs) / count($student_avgs)) : 0;
            }
            
            // Standalone learners are students of this subject too: their scores feed the same
            // average, or the card reads "no student has scored" beside rows that did.
            if (function_exists('chamelearn_standalone_active') && chamelearn_standalone_active()) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional read on ChameFlow AI-owned tables.
                $learner_avgs = $wpdb->get_col($wpdb->prepare(
                    "SELECT AVG(score_percentage) FROM {$wpdb->prefix}sm_exercise_scores
                     WHERE subject_id = %d AND learner_id > 0 AND is_first_attempt = 1
                     GROUP BY learner_id",
                    $subject_id
                ));
                foreach ((array) $learner_avgs as $learner_avg) {
                    $student_avgs[] = (float) $learner_avg;
                }
                if (!empty($student_avgs)) {
                    $subject['scored_students'] = count($student_avgs);
                    $subject['average_score_scored'] = (int) round(array_sum($student_avgs) / count($student_avgs));
                }

                /*
                 * Signed-out learners write their section progress against learner_id, so the loop above
                 * over WordPress users never saw them and the card said 0% section completion next to a
                 * table where those same learners had finished exercises. Same denominators, same lessons,
                 * one extra reader of the progress table.
                 */
                if (!empty($lessons)) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional read on ChameFlow AI-owned tables.
                    $learner_ids = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT learner_id FROM (
                            SELECT learner_id FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND learner_id > 0
                            UNION
                            SELECT learner_id FROM {$wpdb->prefix}sm_student_progress WHERE subject_id = %d AND learner_id > 0
                        ) AS standalone_learners",
                        $subject_id, $subject_id
                    ));
                    foreach ((array) $learner_ids as $learner_id) {
                        foreach ($lessons as $lesson) {
                            $total_sections = max(1, (int)$lesson['total_sections']);
                            $total_sections_all += $total_sections;
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional dashboard query on plugin-owned tables.
                            $progress = $wpdb->get_row($wpdb->prepare(
                                "SELECT completed_sections FROM {$wpdb->prefix}sm_student_progress
                                 WHERE learner_id = %d AND lesson_id = %d AND subject_id = %d",
                                (int)$learner_id, $lesson['id'], $subject_id
                            ), ARRAY_A);
                            if ($progress && !empty($progress['completed_sections'])) {
                                $completed_list = json_decode($progress['completed_sections'], true);
                                if (is_array($completed_list)) {
                                    $completed_sections_all += min(count($completed_list), $total_sections);
                                }
                            }
                        }
                    }
                }
            }

            // Both aggregates are computed once, after every kind of student has been counted, so the
            // strip cannot disagree with the table underneath it.
            $avg_lesson_progress = $total_sections_all > 0 ? round(($completed_sections_all / $total_sections_all) * 100) : 0;
            $avg_exercise_success_rate = count($student_avgs) > 0 ? round(array_sum($student_avgs) / count($student_avgs)) : 0;
            $subject['students'] = $students;
            $subject['students_count'] = count($students);
            // On a site with no LMS the students are this plugin's own learners, so the card must
            // count them too or it says zero next to a panel listing three.
            if (function_exists('chamelearn_standalone_active') && chamelearn_standalone_active()) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional read on ChameFlow AI-owned tables.
                $subject['students_count'] += (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT learner_id) FROM (
                        SELECT learner_id FROM {$wpdb->prefix}sm_exercise_scores WHERE subject_id = %d AND learner_id > 0
                        UNION
                        SELECT learner_id FROM {$wpdb->prefix}sm_student_progress WHERE subject_id = %d AND learner_id > 0
                    ) AS standalone_learners",
                    $subject_id, $subject_id
                ));
            }
            $subject['avg_lesson_progress'] = min(100, $avg_lesson_progress);
            $subject['avg_exercise_success_rate'] = min(100, $avg_exercise_success_rate);
            
            $subjects_detailed[] = $subject;
        }
        ?>
        <div class="chamelearn-dashboard sm-teacher-dashboard clds" data-intensity="quiet">
            <div class="chamelearn-dashboard-header">
                <div class="chamelearn-header-content">
                    <h1><i class="fa-solid fa-chalkboard-user"></i> <?php esc_html_e('Teacher Dashboard', 'chameflow-ai'); ?></h1>
                    <p><?php
/* translators: %s: placeholder values */
 printf(esc_html__('Welcome, %s', 'chameflow-ai'), esc_html($user->display_name)); ?></p>
                </div>
                <div class="sm-lms-status-badge">
                    <i class="fa-solid <?php echo esc_attr($lms_icon); ?>"></i>
                    <span><?php esc_html_e('Connected to:', 'chameflow-ai'); ?> <strong><?php echo esc_html($active_lms); ?></strong></span>
                </div>
                <div class="chamelearn-header-stats">
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-users"></i></div>
                        <div class="sm-stat-info">
                            <div class="sm-stat-number"><?php echo intval($stats['total_students'] ?? 0); ?></div>
                            <div class="sm-stat-label"><?php esc_html_e('Total Students', 'chameflow-ai'); ?></div>
                        </div>
                    </div>
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-user-check"></i></div>
                        <div class="sm-stat-info">
                            <div class="sm-stat-number"><?php echo intval($stats['total_students_active'] ?? 0); ?></div>
                            <div class="sm-stat-label"><?php esc_html_e('Active Students', 'chameflow-ai'); ?></div>
                        </div>
                    </div>
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-book"></i></div>
                        <div class="sm-stat-info">
                            <div class="sm-stat-number"><?php echo intval($stats['total_lessons'] ?? 0); ?></div>
                            <div class="sm-stat-label"><?php esc_html_e('ChameFlow AI Lessons', 'chameflow-ai'); ?></div>
                        </div>
                    </div>
                    <div class="sm-stat-card">
                        <div class="sm-stat-icon"><i class="fa-solid fa-chart-line"></i></div>
                        <div class="sm-stat-info">
                            <div class="sm-stat-number"><?php echo intval($stats['scored_students'] ?? 0) > 0 ? esc_html(round($stats['average_score'] ?? 0) . '%') : '&ndash;'; ?></div>
                            <div class="sm-stat-label"><?php /* translators: %d: number of students who have scored */ echo intval($stats['scored_students'] ?? 0) > 0 ? esc_html(sprintf(_n('Average Score (%d student)', 'Average Score (%d students)', intval($stats['scored_students']), 'chameflow-ai'), intval($stats['scored_students']))) : esc_html__('Average Score (nobody scored yet)', 'chameflow-ai'); ?></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="chamelearn-dashboard-content">
                <div class="sm-notice sm-notice-info">
                    <i class="fa-solid fa-info-circle"></i>
                    <div>
                        <strong><?php
/* translators: %s: placeholder values */
 esc_html_e('Note:', 'chameflow-ai'); ?></strong> <?php if ($is_native_lms) { esc_html_e('Courses and their lessons live in ChameFlow AI. Create your first course from New Lesson.', 'chameflow-ai'); } else { printf(esc_html__('Subjects are managed via %s. Add subjects there, then come back here to add interactive ChameFlow AI lessons inside them.', 'chameflow-ai'), '<strong>' . esc_html($active_lms) . '</strong>'); } ?>
                    </div>
                </div>
                
                <div class="sm-section">
                    <div class="sm-section-header">
                        <h2><i class="fa-solid fa-book-open"></i> <?php esc_html_e('Subjects with ChameFlow AI Lessons', 'chameflow-ai'); ?></h2>
                        <div class="sm-section-actions">
                            <?php if (!$is_native_lms): ?>
                            <a href="<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_url(admin_url('post-new.php?post_type=' . (function_exists('chamelearn_get_course_post_type') ? chamelearn_get_course_post_type() : 'post'))); ?>" class="chamelearn-btn chamelearn-btn-secondary" target="_blank">
                                <i class="fa-solid fa-plus"></i> <?php
/* translators: %s: placeholder values */
 printf(esc_html__('Create Subject in %s', 'chameflow-ai'), esc_html($active_lms)); ?>
                            </a>
                            <?php endif; ?>
                            <button type="button" class="chamelearn-btn chamelearn-btn-primary" onclick="smOpenCreateLessonModal()"><i class="fa-solid fa-plus"></i> <?php esc_html_e('New Lesson', 'chameflow-ai'); ?></button>
                        </div>
                    </div>
                    
                    <?php if (!empty($categories)): ?>
                    <div class="sm-categories-filter">
                        <button class="sm-filter-chip active" data-category="all"><i class="fa-solid fa-layer-group"></i> <?php esc_html_e('All', 'chameflow-ai'); ?> (<?php echo count($subjects_detailed); ?>)</button>
                        <?php foreach ($categories as $cat): ?>
                            <button class="sm-filter-chip" data-category="<?php echo intval($cat['id']); ?>"><i class="fa-solid fa-tag"></i> <?php echo esc_html($cat['name']); ?> (<?php echo intval($cat['count']); ?>)</button>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="sm-subjects-grid">
                        <?php if (empty($subjects_detailed)): ?>
                            <div class="sm-empty-state"><i class="fa-solid fa-inbox"></i><h3><?php
/* translators: %s: placeholder values */
 esc_html_e('No subjects yet', 'chameflow-ai'); ?></h3><p><?php if ($is_native_lms) { esc_html_e('Choose New Lesson, name your first course there, and your lessons will appear here.', 'chameflow-ai'); } else { printf(esc_html__('Create a new subject in %s then add ChameFlow AI lessons to it', 'chameflow-ai'), '<strong>' . esc_html($active_lms) . '</strong>'); } ?></p></div>
                        <?php else: ?>
                            <?php foreach ($subjects_detailed as $subject): 
                                $subject_categories = function_exists('chamelearn_get_subject_categories') ? chamelearn_get_subject_categories($subject['id']) : '';
                            ?>
                                <div class="sm-subject-card" data-category="<?php echo esc_attr($subject_categories); ?>" onclick="smOpenSubjectDetails(<?php echo intval($subject['id']); ?>)">
                                    <div class="sm-subject-header">
                                        <h3><?php echo esc_html($subject['name']); ?></h3>
                                        <div class="sm-subject-actions">
                                            <button class="sm-icon-btn sm-add-lesson-btn" onclick="event.stopPropagation(); smOpenAddLessonModal(<?php echo intval($subject['id']); ?>, '<?php echo esc_js($subject['name']); ?>')" title="<?php echo esc_attr__('Add new ChameFlow AI lesson', 'chameflow-ai'); ?>"><i class="fa-solid fa-plus"></i></button>
                                            <a href="<?php
/* translators: %s: placeholder values */
 echo esc_url($subject['permalink']); ?>" class="sm-icon-btn" onclick="event.stopPropagation();" target="_blank" title="<?php printf(esc_attr__('View subject in %s', 'chameflow-ai'), esc_attr($active_lms)); ?>"><i class="fa-solid fa-external-link-alt"></i></a>
                                        </div>
                                    </div>
                                    <?php if (!empty($subject['thumbnail'])): ?>
                                        <div class="sm-subject-thumbnail"><img src="<?php echo esc_url($subject['thumbnail']); ?>" alt="<?php echo esc_attr($subject['name']); ?>"></div>
                                    <?php endif; ?>
                                    
                                    <div class="sm-subject-details" style="margin-bottom: 15px;">
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-users"></i> <?php esc_html_e('Students', 'chameflow-ai'); ?></span><span class="sm-detail-value" style="color: var(--clds-violet-edge); font-weight: 700;"><?php echo intval($subject['students_count']); ?></span></div>
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-video"></i> <?php esc_html_e('Lessons', 'chameflow-ai'); ?></span><span class="sm-detail-value"><?php echo intval($subject['lessons_count'] ?? 0); ?></span></div>
                                        <div class="sm-detail"><span class="sm-detail-label"><i class="fa-solid fa-chart-line"></i> <?php esc_html_e('Average', 'chameflow-ai'); ?></span><span class="sm-detail-value"><?php echo intval($subject['scored_students'] ?? 0) > 0 ? intval($subject['average_score_scored'] ?? 0) . '%' : '&ndash;'; ?></span></div>
                                    </div>
                                    <div style="font-size: var(--clds-fs-xs); color: var(--cl-ink-3); margin-top: -4px; margin-bottom: 12px;"><i class="fa-solid fa-info-circle"></i> <?php /* translators: %d: number of students who have scored in this subject */ echo intval($subject['scored_students'] ?? 0) > 0 ? esc_html(sprintf(_n('Average is the mean of the %d student who has scored', 'Average is the mean of the %d students who have scored', intval($subject['scored_students']), 'chameflow-ai'), intval($subject['scored_students']))) : esc_html__('Average is empty: no student has scored in this subject yet', 'chameflow-ai'); ?></div>
                                    
                                    <div style="margin-bottom: 10px;">
                                        <div style="display: flex; justify-content: space-between; font-size: var(--clds-fs-sm); margin-bottom: 5px; color: var(--clds-ink-2);">
                                            <span><i class="fa-solid fa-book"></i> <?php esc_html_e('Student Lesson Completion', 'chameflow-ai'); ?></span>
                                            <span style="color: var(--clds-violet-edge); font-weight: 600;"><?php echo intval($subject['avg_lesson_progress']); ?>%</span>
                                        </div>
                                        <div class="sm-progress-bar" style="height: 8px;"><div class="sm-progress-fill lesson-progress" style="width: <?php echo intval($subject['avg_lesson_progress']); ?>%;"></div></div>
                                        <div style="font-size: var(--clds-fs-xs); color: var(--clds-ink-3); margin-top: 3px;"><i class="fa-solid fa-info-circle"></i> <?php /* translators: %d: number of students on this subject */ echo esc_html(sprintf(_n('ChameLearn section completion across all %d student on this subject', 'ChameLearn section completion across all %d students on this subject', intval($subject['students_count'] ?? count($students)), 'chameflow-ai'), intval($subject['students_count'] ?? count($students)))); ?></div>
                                    </div>
                                    
                                    <div style="margin-bottom: 10px;">
                                        <div style="display: flex; justify-content: space-between; font-size: var(--clds-fs-sm); margin-bottom: 5px; color: var(--clds-ink-2);">
                                            <span><i class="fa-solid fa-trophy"></i> <?php esc_html_e('Student Exercise Success Rate', 'chameflow-ai'); ?></span>
                                            <span style="color: var(--clds-ok-text); font-weight: 600;"><?php echo intval($subject['avg_exercise_success_rate']); ?>%</span>
                                        </div>
                                        <div class="sm-progress-bar" style="height: 8px;"><div class="sm-progress-fill exercise-progress" style="width: <?php echo intval($subject['avg_exercise_success_rate']); ?>%;"></div></div>
                                        <div style="font-size: var(--clds-fs-xs); color: var(--clds-ink-3); margin-top: 3px;"><i class="fa-solid fa-info-circle"></i> <?php esc_html_e('Average student scores', 'chameflow-ai'); ?></div>
                                    </div>
                                    
                                    <?php if (!empty($subject['students']) && count($subject['students']) > 0): ?>
                                    <div style="margin-top: 15px; padding: 10px; background: var(--clds-track); border-radius: 10px; border: 1px solid var(--clds-line);">
                                        <div style="font-size: var(--clds-fs-sm); font-weight: 600; color: var(--clds-ink-2); margin-bottom: 8px;"><i class="fa-solid fa-trophy" style="color: #fbbf24;"></i> <?php esc_html_e('Top Students', 'chameflow-ai'); ?></div>
                                        <?php 
                                        $top_students = array_slice($subject['students'], 0, 3);
                                        foreach ($top_students as $idx => $top_student): 
                                        ?>
                                            <div style="display: flex; justify-content: space-between; align-items: center; font-size: var(--clds-fs-xs); margin-bottom: 4px;">
                                                <span style="color: #2d3748;"><strong style="color: var(--clds-violet);">#<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $idx + 1; ?></strong> <?php echo esc_html($top_student['display_name']); ?></span>
                                                <span style="color: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_attr($top_student['grade_color']); ?>; font-weight: 600;"><?php echo intval($top_student['exercise_count'] ?? 0) > 0 ? round($top_student['average_score']) . '%' : esc_html__('Not scored', 'chameflow-ai'); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="sm-subject-footer"><?php esc_html_e('Click to view lessons and students', 'chameflow-ai'); ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php // The student roster moved to the plugin's settings screen; the dashboard keeps the numbers and the subject cards. ?>
                
                <div class="sm-section">
                    <h2><i class="fa-solid fa-diagram-project"></i> <?php esc_html_e('Mind Maps', 'chameflow-ai'); ?></h2>
                    <div class="sm-mindmap-teaser" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:18px 20px;background:var(--clds-track);border:2px dashed #cbd5e1;border-radius:16px;">
                        <div>
                            <p style="margin:0 0 6px;font-weight:700;color:#0f172a;"><?php esc_html_e('Turn a lesson into a visual mind map', 'chameflow-ai'); ?></p>
                            <p style="margin:0;font-size:13px;color:#64748b;"><?php esc_html_e('Mind maps are available in ChameLearn Pro.', 'chameflow-ai'); ?></p>
                        </div>
                        <a href="https://chamelearn.online/" target="_blank" rel="noopener noreferrer" class="chamelearn-btn chamelearn-btn-primary" style="text-decoration:none;padding:10px 18px;border-radius:12px;"><?php esc_html_e('See ChameLearn Pro', 'chameflow-ai'); ?></a>
                    </div>
                </div>
                
                <div class="sm-section">
                    <h2><i class="fa-solid fa-trophy"></i> <?php esc_html_e('Top Students in ChameFlow AI Lessons', 'chameflow-ai'); ?></h2>
                    <div class="sm-top-students">
                        <?php if (empty($stats['top_students'])): ?>
                            <p class="sm-empty"><?php esc_html_e('No active students yet', 'chameflow-ai'); ?></p>
                        <?php else: ?>
                            <?php foreach ($stats['top_students'] as $index => $student): 
                                $completion_rate = intval($student['lesson_completion_rate'] ?? 0);
                                $avg = (float)($student['average_score'] ?? 0);
                                
                                $grade = __('Not scored', 'chameflow-ai'); $grade_color = 'var(--clds-ink-3)';
                                if ($avg >= 90) { $grade = __('Excellent', 'chameflow-ai'); $grade_color = 'var(--clds-ok-text)'; }
                                elseif ($avg >= 80) { $grade = __('Very Good', 'chameflow-ai'); $grade_color = 'var(--clds-violet)'; }
                                elseif ($avg >= 70) { $grade = __('Good', 'chameflow-ai'); $grade_color = 'var(--clds-violet)'; }
                                elseif ($avg >= 60) { $grade = __('Pass', 'chameflow-ai'); $grade_color = '#f59e0b'; }
                                elseif ($avg > 0) { $grade = __('Needs improvement', 'chameflow-ai'); $grade_color = 'var(--clds-bad-text)'; }
                            ?>
                                <div class="sm-student-card" style="border-right: 4px solid <?php echo esc_attr($grade_color); ?>;">
                                    <div class="sm-rank" style="background: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_attr($grade_color); ?>;">#<?php echo $index + 1; ?></div>
                                    <div class="sm-student-info">
                                        <div class="sm-student-name"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html($student['display_name']); ?></div>
                                        <div class="sm-student-email"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_html($student['user_email']); ?></div>
                                        <div style="margin-top: 8px;">
                                            <span style="background: <?php echo esc_attr($grade_color); ?>20; color: <?php echo esc_attr($grade_color); ?>; padding: 4px 10px; border-radius: 12px; font-size: var(--clds-fs-xs); font-weight: 600;"><?php echo esc_html($grade); ?></span>
                                        </div>
                                    </div>
                                    <div class="sm-student-stats">
                                        <div class="sm-stat"><span class="sm-stat-value" style="color: <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo esc_attr($grade_color); ?>;"><?php echo intval($student['total_exercises']) > 0 ? round($student['average_score']) . '%' : '&ndash;'; ?></span><span class="sm-stat-label"><?php esc_html_e('Average', 'chameflow-ai'); ?></span></div>
                                        <div class="sm-stat"><span class="sm-stat-value"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($student['total_exercises']); ?></span><span class="sm-stat-label"><?php echo _n('Exercise', 'Exercises', intval($student['total_exercises']), 'chameflow-ai'); ?></span></div>
                                        <div class="sm-stat"><span class="sm-stat-value"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo intval($student['total_xp']); ?></span><span class="sm-stat-label">XP</span></div>
                                        <div class="sm-stat"><span class="sm-stat-value" style="color: var(--clds-violet-edge);"><?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 echo $completion_rate; ?>%</span><span class="sm-stat-label"><?php esc_html_e('Lesson Progress', 'chameflow-ai'); ?></span></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                </div>
            </div>
        </div>
        
        <div id="smAddLessonModal" class="chamelearn-modal clds">
            <div class="chamelearn-modal-content">
                <h3><i class="fa-solid fa-video"></i> <?php esc_html_e('Add New ChameFlow AI Lesson', 'chameflow-ai'); ?></h3>
                <input type="hidden" id="smLessonSubjectId">
                <p class="chamelearn-modal-subject-name" id="smLessonSubjectName"></p>
                <div class="sm-form-group" id="smLessonCourseGroup">
                    <label for="smLessonSubjectSelect"><?php esc_html_e('Course', 'chameflow-ai'); ?> *</label>
                    <select id="smLessonSubjectSelect" class="sm-input"><option value=""><?php esc_html_e('Loading courses...', 'chameflow-ai'); ?></option></select>
                    <p class="sm-hint" id="smLessonCourseHint" style="display:none;"></p>
                </div>
                <div class="sm-form-group" id="smNewCourseGroup" style="display:none;">
                    <label for="smNewCourseName"><?php esc_html_e('Course name', 'chameflow-ai'); ?> *</label>
                    <input type="text" id="smNewCourseName" class="sm-input" placeholder="<?php echo esc_attr__('e.g. Biology 101', 'chameflow-ai'); ?>">
                    <p class="sm-hint" id="smNewCourseHint"><?php esc_html_e('You have no courses yet. Name one here and ChameFlow AI will create it, no other plugin needed.', 'chameflow-ai'); ?></p>
                    <button type="button" class="chamelearn-btn chamelearn-btn-ghost" id="smNewCourseCreate" onclick="smCreateNativeCourse(this)"><i class="fa-solid fa-plus"></i> <?php esc_html_e('Create course', 'chameflow-ai'); ?></button>
                </div>
                <div class="sm-form-group"><label><?php esc_html_e('Lesson Title', 'chameflow-ai'); ?> *</label><input type="text" id="smNewLessonTitle" placeholder="<?php echo esc_attr__('Enter lesson title', 'chameflow-ai'); ?>" class="sm-input"></div>
                <div class="sm-form-group"><label><?php esc_html_e('Video URL (YouTube / Vimeo / Local) - Optional', 'chameflow-ai'); ?></label><input type="url" id="smNewLessonVideo" placeholder="https://youtube.com/watch?v=..." class="sm-input"></div>
                <div class="chamelearn-modal-actions">
                    <button class="chamelearn-btn chamelearn-btn-ghost" onclick="smCloseModal('smAddLessonModal')"><?php esc_html_e('Cancel', 'chameflow-ai'); ?></button>
                    <button class="chamelearn-btn chamelearn-btn-primary" onclick="smCreateLesson(this)"><i class="fa-solid fa-plus"></i> <?php esc_html_e('Create Lesson', 'chameflow-ai'); ?></button>
                </div>
            </div>
        </div>
        
        <div id="smSubjectDetailsModal" class="chamelearn-modal chamelearn-modal-large">
            <div class="chamelearn-modal-content">
                <div class="chamelearn-modal-header">
                    <h3 id="smSubjectDetailsTitle"><?php esc_html_e('Subject Details', 'chameflow-ai'); ?></h3>
                    <button class="sm-close" onclick="smCloseModal('smSubjectDetailsModal')">&times;</button>
                </div>
                <div id="smSubjectDetailsContent" class="chamelearn-modal-body"></div>
            </div>
        </div>
        <?php
    }
}
