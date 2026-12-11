<?php
// phpcs:ignoreFile
/**
 * ChameFlow AI LMS Bridge
 *
 * Provides a unified adapter interface for integrating with multiple
 * LMS platforms (Tutor LMS, Sensei LMS, LearnPress, LifterLMS, MasterStudy LMS, Masteriyo LMS, Academy LMS)
 * and a native WordPress fallback.
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

if (!interface_exists('ChameLearn_LMS_Adapter_Interface')) {
    interface ChameLearn_LMS_Adapter_Interface {
        public function is_active(): bool;
        public function get_enrolled_course_ids(int $user_id): array;
        public function get_course_details(int $course_id): ?array;
        public function is_user_enrolled(int $user_id, int $course_id): bool;
        public function get_all_courses(): array;
        public function get_name(): string;
        public function get_course_post_type(): string;
        public function detect_current_course_id(): int;
        public function get_course_students(int $course_id): array;
        public function get_course_stats(int $course_id): array;
    }
}

if (!class_exists('ChameLearn_TutorLMS_Adapter')) {
    /**
     * Tutor LMS 4.x. Enrolment is a `tutor_enrolled` post (post_parent = course, post_author = user),
     * not the `_tutor_enrolled_courses` usermeta the older bridge read. Lesson completion is
     * usermeta `_tutor_completed_lesson_id_{id}`, and lessons hang off topics, so a course's
     * lessons are its direct children plus the children of its topics.
     */
    class ChameLearn_TutorLMS_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const ENROLL_POST_TYPE = 'tutor_enrolled';
        const COMPLETED_META_PREFIX = '_tutor_completed_lesson_id_';

        public function is_active(): bool {
            return function_exists('tutor') || class_exists('TUTOR\Course') || defined('TUTOR_VERSION');
        }

        /** Lesson ids that belong to a course: direct children and children of its topics. */
        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT l.ID FROM {$wpdb->posts} l
                 LEFT JOIN {$wpdb->posts} t ON t.ID = l.post_parent
                 WHERE l.post_type = 'lesson' AND l.post_status = 'publish'
                   AND (l.post_parent = %d OR (t.post_type = 'topics' AND t.post_parent = %d))",
                $course_id, $course_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_parent FROM {$wpdb->posts}
                 WHERE post_type = %s AND post_author = %d AND post_parent > 0
                   AND post_status IN ('completed', 'publish')",
                self::ENROLL_POST_TYPE, $user_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== 'courses') return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            if (function_exists('tutor_utils')) {
                try {
                    $utils = tutor_utils();
                    if (is_object($utils) && method_exists($utils, 'is_enrolled')) {
                        return (bool) $utils->is_enrolled($course_id, $user_id);
                    }
                } catch (\Throwable $e) {
                    error_log('[ChameLearn Bridge] Tutor is_enrolled: ' . $e->getMessage());
                }
            }
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_type = %s AND post_parent = %d AND post_author = %d
                   AND post_status IN ('completed', 'publish')",
                self::ENROLL_POST_TYPE, $course_id, $user_id
            ));
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => 'courses',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'Tutor LMS'; }

        public function get_course_post_type(): string { return 'courses'; }

        public function detect_current_course_id(): int {
            if (function_exists('get_post_type') && get_post_type() === 'courses') {
                return get_the_ID() ? (int)get_the_ID() : 0;
            }
            if (function_exists('get_post_type') && in_array(get_post_type(), ['lesson', 'tutor_lesson', 'tutor_quiz', 'quiz'])) {
                $post_id = get_the_ID();
                if (function_exists('tutor_utils')) {
                    $utils = tutor_utils();
                    if (is_object($utils) && method_exists($utils, 'get_course_id_by')) {
                        $cid = $utils->get_course_id_by('any', $post_id);
                        if ($cid) return (int)$cid;
                    }
                    if (is_object($utils) && method_exists($utils, 'get_course_id_by_lesson')) {
                        $cid = $utils->get_course_id_by_lesson($post_id);
                        if ($cid) return (int)$cid;
                    }
                }
                $cid = get_post_meta($post_id, '_tutor_course_id', true);
                if ($cid) return (int)$cid;
                $parent = (int)get_post_field('post_parent', $post_id);
                if ($parent) {
                    if (get_post_type($parent) === 'courses') return $parent;
                    $grand = (int)get_post_field('post_parent', $parent);
                    if ($grand && get_post_type($grand) === 'courses') return $grand;
                }
            }
            $request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
            if (preg_match('#/courses/([^/]+)/lessons/([^/]+)/?#', $request_uri, $matches)) {
                $course = get_page_by_path(urldecode($matches[1]), OBJECT, 'courses');
                if ($course && isset($course->ID)) return (int)$course->ID;
            }
            if (preg_match('#/courses/([^/]+)/?$#', $request_uri, $matches)) {
                $course = get_page_by_path(urldecode($matches[1]), OBJECT, 'courses');
                if ($course && isset($course->ID)) return (int)$course->ID;
            }
            return 0;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered
                 FROM {$wpdb->posts} e
                 INNER JOIN {$wpdb->users} u ON u.ID = e.post_author
                 WHERE e.post_type = %s AND e.post_parent = %d
                   AND e.post_status IN ('completed', 'publish')
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                self::ENROLL_POST_TYPE, $course_id
            ), ARRAY_A) ?: [];
            if (!$rows) return [];
            $prefix = self::COMPLETED_META_PREFIX;
            $prefix_len = strlen($prefix) + 1; // 1-based SUBSTRING position
            foreach ($rows as $i => $row) {
                $completed = 0;
                $last = '';
                if ($lesson_ids) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge([(int)$row['ID'], $prefix . '%', $prefix_len], $lesson_ids);
                    $meta = $wpdb->get_results($wpdb->prepare(
                        "SELECT meta_key, meta_value FROM {$wpdb->usermeta}
                         WHERE user_id = %d AND meta_key LIKE %s
                           AND CAST(SUBSTRING(meta_key, %d) AS UNSIGNED) IN ({$placeholders})",
                        $args
                    ), ARRAY_A) ?: [];
                    $completed = count($meta);
                    foreach ($meta as $m) { if ($m['meta_value'] > $last) $last = $m['meta_value']; }
                }
                $rows[$i]['lessons_completed'] = $completed;
                $rows[$i]['last_activity'] = $last;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed
            ];
        }
    }
}

if (!class_exists('ChameLearn_Sensei_Adapter')) {
    /**
     * Sensei LMS 4.x. Enrolment is a `sensei_course_status` comment on the course post, and a
     * lesson belongs to a course either through post_parent or through the `_lesson_course` meta
     * (Sensei 4.29 creates lessons with post_parent 0 and the link in meta), so both are read.
     * `Sensei_Course::get_user_courses()` no longer exists in 4.29.
     */
    class ChameLearn_Sensei_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const COURSE_POST_TYPE = 'course';
        const STATUS_COMMENT = 'sensei_course_status';
        const LESSON_STATUS_COMMENT = 'sensei_lesson_status';

        public function is_active(): bool {
            return class_exists('Sensei_Main') || defined('SENSEI_VERSION');
        }

        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT l.ID FROM {$wpdb->posts} l
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = l.ID AND pm.meta_key = '_lesson_course'
                 WHERE l.post_type = 'lesson' AND l.post_status = 'publish'
                   AND (l.post_parent = %d OR pm.meta_value = %s)",
                $course_id, (string)$course_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT comment_post_ID FROM {$wpdb->comments}
                 WHERE comment_type = %s AND user_id = %d
                   AND comment_approved IN ('in-progress', 'complete')",
                self::STATUS_COMMENT, $user_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::COURSE_POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            if (class_exists('Sensei_Utils') && method_exists('Sensei_Utils', 'user_started_course')) {
                try {
                    return (bool) Sensei_Utils::user_started_course($course_id, $user_id);
                } catch (\Throwable $e) {
                    error_log('[ChameLearn Bridge] Sensei user_started_course: ' . $e->getMessage());
                }
            }
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->comments}
                 WHERE comment_type = %s AND user_id = %d AND comment_post_ID = %d
                   AND comment_approved IN ('in-progress', 'complete')",
                self::STATUS_COMMENT, $user_id, $course_id
            ));
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => self::COURSE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'Sensei LMS'; }

        public function get_course_post_type(): string { return 'course'; }

        public function detect_current_course_id(): int {
            if (!function_exists('get_post_type')) return 0;
            if (get_post_type() === self::COURSE_POST_TYPE) {
                return get_the_ID() ? (int)get_the_ID() : 0;
            }
            if (get_post_type() === 'lesson') {
                if (function_exists('Sensei') && isset(Sensei()->lesson) && method_exists(Sensei()->lesson, 'get_course_id')) {
                    $cid = Sensei()->lesson->get_course_id(get_the_ID());
                    if ($cid) return (int)$cid;
                }
                $cid = get_post_meta(get_the_ID(), '_lesson_course', true);
                if ($cid) return (int)$cid;
            }
            return 0;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered,
                        MAX(c.comment_date) AS last_activity
                 FROM {$wpdb->comments} c
                 INNER JOIN {$wpdb->users} u ON u.ID = c.user_id
                 WHERE c.comment_type = %s AND c.comment_post_ID = %d
                   AND c.comment_approved IN ('in-progress', 'complete')
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                self::STATUS_COMMENT, $course_id
            ), ARRAY_A) ?: [];
            if (!$rows) return [];
            foreach ($rows as $i => $row) {
                $completed = 0;
                if ($lesson_ids) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge([self::LESSON_STATUS_COMMENT, (int)$row['ID']], $lesson_ids);
                    $completed = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT comment_post_ID) FROM {$wpdb->comments}
                         WHERE comment_type = %s AND user_id = %d
                           AND comment_approved IN ('complete', 'passed')
                           AND comment_post_ID IN ({$placeholders})",
                        $args
                    ));
                }
                $rows[$i]['lessons_completed'] = $completed;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $finished = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->comments}
                 WHERE comment_type = %s AND comment_post_ID = %d AND comment_approved = 'complete'",
                self::STATUS_COMMENT, $course_id
            ));
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed,
                'students_finished' => $finished
            ];
        }
    }
}

/* ============================================================
 * NEW: LearnPress Adapter
 * ============================================================ */
if (!class_exists('ChameLearn_LearnPress_Adapter')) {
    /**
     * LearnPress 4.5.1. Courses are `lp_course`, lessons `lp_lesson`, and a course's lessons are
     * the items in its sections (`learnpress_sections` / `learnpress_section_items` with
     * item_type `lp_lesson`). Enrolment is a row in `learnpress_user_items` whose item_type is
     * `lp_course` (the older adapter compared it to `course` and read a `course_id` column that
     * does not exist).
     */
    class ChameLearn_LearnPress_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const COURSE_POST_TYPE = 'lp_course';
        const LESSON_POST_TYPE = 'lp_lesson';
        const ENROLLED_STATUSES = "'enrolled','finished'";

        public function is_active(): bool {
            return defined('LEARNPRESS_VERSION') || class_exists('LearnPress');
        }

        private function items_table(): string {
            global $wpdb;
            return $wpdb->prefix . 'learnpress_user_items';
        }

        private function table_exists(string $table): bool {
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        }

        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            global $wpdb;
            $sections = $wpdb->prefix . 'learnpress_sections';
            $items = $wpdb->prefix . 'learnpress_section_items';
            if (!$this->table_exists($sections) || !$this->table_exists($items)) return [];
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT si.item_id FROM {$items} si
                 INNER JOIN {$sections} s ON s.section_id = si.section_id
                 WHERE s.section_course_id = %d AND si.item_type = %s",
                $course_id, self::LESSON_POST_TYPE
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $t = $this->items_table();
            if (!$this->table_exists($t)) return [];
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT item_id FROM {$t}
                 WHERE user_id = %d AND item_type = %s AND status IN (" . self::ENROLLED_STATUSES . ")",
                $user_id, self::COURSE_POST_TYPE
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::COURSE_POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            global $wpdb;
            $t = $this->items_table();
            if (!$this->table_exists($t)) return false;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$t}
                 WHERE user_id = %d AND item_id = %d AND item_type = %s
                   AND status IN (" . self::ENROLLED_STATUSES . ")",
                $user_id, $course_id, self::COURSE_POST_TYPE
            ));
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => self::COURSE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'LearnPress'; }

        public function get_course_post_type(): string { return 'lp_course'; }

        public function detect_current_course_id(): int {
            if (!function_exists('get_post_type')) return 0;
            if (get_post_type() === self::COURSE_POST_TYPE) {
                return get_the_ID() ? (int)get_the_ID() : 0;
            }
            if (get_post_type() === self::LESSON_POST_TYPE) {
                global $wpdb;
                $sections = $wpdb->prefix . 'learnpress_sections';
                $items = $wpdb->prefix . 'learnpress_section_items';
                if ($this->table_exists($sections) && $this->table_exists($items)) {
                    $cid = $wpdb->get_var($wpdb->prepare(
                        "SELECT s.section_course_id FROM {$items} si
                         INNER JOIN {$sections} s ON s.section_id = si.section_id
                         WHERE si.item_id = %d LIMIT 1",
                        get_the_ID()
                    ));
                    if ($cid) return (int)$cid;
                }
                $cid = get_post_meta(get_the_ID(), '_lp_course_id', true);
                if ($cid) return (int)$cid;
            }
            return 0;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $t = $this->items_table();
            if (!$this->table_exists($t)) return [];
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, MAX(ui.start_time) AS last_activity
                 FROM {$t} ui
                 INNER JOIN {$wpdb->users} u ON u.ID = ui.user_id
                 WHERE ui.item_id = %d AND ui.item_type = %s AND ui.status IN (" . self::ENROLLED_STATUSES . ")
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                $course_id, self::COURSE_POST_TYPE
            ), ARRAY_A) ?: [];
            if (!$rows) return [];
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            foreach ($rows as $i => $row) {
                $completed = 0;
                if ($lesson_ids) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge([(int)$row['ID'], self::LESSON_POST_TYPE], $lesson_ids);
                    $completed = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT item_id) FROM {$t}
                         WHERE user_id = %d AND item_type = %s
                           AND status IN ('completed','finished','passed')
                           AND item_id IN ({$placeholders})",
                        $args
                    ));
                }
                $rows[$i]['lessons_completed'] = $completed;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed
            ];
        }
    }
}

/* ============================================================
 * NEW: LifterLMS Adapter
 * ============================================================ */
if (!class_exists('ChameLearn_LifterLMS_Adapter')) {
    /**
     * LifterLMS 11.x. Enrolment is not usermeta: it is a row in `{prefix}lifterlms_user_postmeta`
     * with post_id = course, meta_key `_status` and meta_value `enrolled` (the older adapter read
     * usermeta key `_enrollment_status`, which LifterLMS does not write). Lessons hang off
     * sections, and a section hangs off the course.
     */
    class ChameLearn_LifterLMS_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const COURSE_POST_TYPE = 'course';
        const LESSON_POST_TYPE = 'lesson';
        const SECTION_POST_TYPE = 'section';

        public function is_active(): bool {
            return defined('LLMS_VERSION') || class_exists('LifterLMS');
        }

        private function upm_table(): string {
            global $wpdb;
            return $wpdb->prefix . 'lifterlms_user_postmeta';
        }

        private function table_exists(string $table): bool {
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        }

        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT l.ID FROM {$wpdb->posts} l
                 LEFT JOIN {$wpdb->posts} s ON s.ID = l.post_parent
                 WHERE l.post_type = %s AND l.post_status = 'publish'
                   AND (l.post_parent = %d OR (s.post_type = %s AND s.post_parent = %d))",
                self::LESSON_POST_TYPE, $course_id, self::SECTION_POST_TYPE, $course_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $t = $this->upm_table();
            if (!$this->table_exists($t)) return [];
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$t}
                 WHERE user_id = %d AND meta_key = '_status' AND meta_value = 'enrolled'",
                $user_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::COURSE_POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            if (function_exists('llms_get_student')) {
                try {
                    $student = llms_get_student($user_id);
                    if (is_object($student) && method_exists($student, 'is_enrolled')) {
                        return (bool) $student->is_enrolled($course_id);
                    }
                } catch (\Throwable $e) {
                    error_log('[ChameLearn Bridge] LifterLMS is_enrolled: ' . $e->getMessage());
                }
            }
            global $wpdb;
            $t = $this->upm_table();
            if (!$this->table_exists($t)) return false;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$t}
                 WHERE user_id = %d AND post_id = %d AND meta_key = '_status' AND meta_value = 'enrolled'",
                $user_id, $course_id
            ));
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => self::COURSE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'LifterLMS'; }

        public function get_course_post_type(): string { return 'course'; }

        public function detect_current_course_id(): int {
            if (!function_exists('get_post_type')) return 0;
            if (get_post_type() === self::COURSE_POST_TYPE) {
                return get_the_ID() ? (int)get_the_ID() : 0;
            }
            if (get_post_type() === self::LESSON_POST_TYPE) {
                if (function_exists('llms_get_lesson')) {
                    try {
                        $lesson = llms_get_lesson(get_the_ID());
                        if (is_object($lesson) && method_exists($lesson, 'get_course')) {
                            $course = $lesson->get_course();
                            if (is_object($course) && method_exists($course, 'get')) {
                                return (int)$course->get('id');
                            }
                        }
                    } catch (\Throwable $e) {
                        error_log('[ChameLearn Bridge] LifterLMS get_course: ' . $e->getMessage());
                    }
                }
                $section_id = (int)get_post_field('post_parent', get_the_ID());
                if ($section_id) {
                    return (int)get_post_field('post_parent', $section_id);
                }
            }
            return 0;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $t = $this->upm_table();
            if (!$this->table_exists($t)) return [];
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, MAX(upm.updated_date) AS last_activity
                 FROM {$t} upm
                 INNER JOIN {$wpdb->users} u ON u.ID = upm.user_id
                 WHERE upm.post_id = %d AND upm.meta_key = '_status' AND upm.meta_value = 'enrolled'
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                $course_id
            ), ARRAY_A) ?: [];
            if (!$rows) return [];
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            foreach ($rows as $i => $row) {
                $completed = 0;
                if ($lesson_ids) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge([(int)$row['ID']], $lesson_ids);
                    $completed = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT post_id) FROM {$t}
                         WHERE user_id = %d AND meta_key = '_status' AND meta_value = 'completed'
                           AND post_id IN ({$placeholders})",
                        $args
                    ));
                }
                $rows[$i]['lessons_completed'] = $completed;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed
            ];
        }
    }
}

if (!class_exists('ChameLearn_MasterStudy_Adapter')) {
    /**
     * MasterStudy LMS. Courses are the 'stm-courses' post type. Enrollment is read from
     * {prefix}stm_lms_user_courses. This adapter never writes to MasterStudy's tables: a teacher's
     * manual enrollment goes to the plugin's own store (ChameLearn_LMS_Bridge::enroll), and
     * is_user_enrolled() accepts either source.
     */
    class ChameLearn_MasterStudy_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const POST_TYPE = 'stm-courses';
        const LESSON_TYPES = array('stm-lessons', 'stm-quizzes', 'stm-assignments');

        public function is_active(): bool {
            return defined('STM_LMS_VERSION') && function_exists('stm_lms_get_user_course');
        }

        private function table(): string {
            global $wpdb;
            return function_exists('stm_lms_user_courses_name') ? stm_lms_user_courses_name($wpdb) : $wpdb->prefix . 'stm_lms_user_courses';
        }

        /** Any of MasterStudy's own tables by short name, e.g. 'user_lessons'. */
        private function table_for(string $name): string {
            global $wpdb;
            return $wpdb->prefix . 'stm_lms_' . $name;
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$user_id || !$this->is_active()) return [];
            global $wpdb;
            $t = $this->table();
            $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT course_id FROM {$t} WHERE user_id = %d", $user_id));
            return array_values(array_unique(array_map('intval', (array) $ids)));
        }

        public function get_course_details(int $course_id): ?array {
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int) $post->post_author,
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$user_id || !$course_id || !$this->is_active()) return false;
            $row = stm_lms_get_user_course($user_id, $course_id, array('user_course_id'));
            return !empty($row);
        }

        public function get_all_courses(): array {
            $posts = get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC']);
            return array_map(function ($p) {
                return ['id' => $p->ID, 'title' => $p->post_title, 'thumbnail' => get_the_post_thumbnail_url($p->ID, 'medium') ?: '', 'permalink' => get_permalink($p->ID)];
            }, $posts);
        }

        public function get_name(): string { return 'MasterStudy LMS'; }

        public function get_course_post_type(): string { return 'stm-courses'; }

        /** A course page, or a lesson page whose URL is /<courses-slug>/<course-slug>/<lesson-id>/. */
        public function detect_current_course_id(): int {
            if (function_exists('get_post_type') && get_post_type() === self::POST_TYPE) return (int) get_the_ID();
            $qv = function_exists('get_query_var') ? get_query_var('course', '') : '';
            if (is_string($qv) && $qv !== '') {
                $c = get_page_by_path(urldecode($qv), OBJECT, self::POST_TYPE);
                if ($c) return (int) $c->ID;
            }
            $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
            $parts = array_values(array_filter(explode('/', trim($path, '/'))));
            foreach ($parts as $seg) {
                $c = get_page_by_path(urldecode($seg), OBJECT, self::POST_TYPE);
                if ($c) return (int) $c->ID;
            }
            if (function_exists('get_post_type') && in_array(get_post_type(), self::LESSON_TYPES, true) && class_exists('MasterStudy\Lms\Repositories\CurriculumRepository')) {
                $ids = (new MasterStudy\Lms\Repositories\CurriculumRepository())->get_lesson_course_ids((int) get_the_ID());
                if (!empty($ids)) return (int) reset($ids);
            }
            return 0;
        }

        /** Lesson ids in the course, from MasterStudy's own curriculum tables. */
        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id || !$this->is_active()) return [];
            global $wpdb;
            $m = $this->table_for('curriculum_materials');
            $s = $this->table_for('curriculum_sections');
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT mat.post_id FROM {$m} mat INNER JOIN {$s} sec ON sec.id = mat.section_id
                 WHERE sec.course_id = %d AND mat.post_type = %s ORDER BY sec.`order` ASC, mat.`order` ASC",
                $course_id, 'stm-lessons'
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active()) return [];
            global $wpdb;
            $t = $this->table();
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered
                 FROM {$wpdb->users} u INNER JOIN {$t} uc ON u.ID = uc.user_id
                 WHERE uc.course_id = %d ORDER BY u.display_name ASC", $course_id), ARRAY_A) ?: [];
            if (!$rows) return [];
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            $ul = $this->table_for('user_lessons');
            foreach ($rows as $i => $row) {
                $completed = 0;
                if ($lesson_ids) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge(array((int) $row['ID']), $lesson_ids);
                    $completed = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT lesson_id) FROM {$ul}
                         WHERE user_id = %d AND lesson_id IN ({$placeholders})",
                        $args
                    ));
                }
                $rows[$i]['lessons_completed'] = $completed;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            global $wpdb;
            // chamelearn_bridge_table() resolves at runtime: the free build's tables are sm_*, and this
            // file is byte-identical in both builds, so a literal prefix reads nothing on a free site.
            $lessons_table = chamelearn_bridge_table('lessons');
            $scores_table = chamelearn_bridge_table('exercise_scores');
            $total_lessons = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$lessons_table} WHERE subject_id = %d AND status = 'published'", $course_id));
            $active = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM {$scores_table} WHERE subject_id = %d AND is_first_attempt = 1", $course_id));
            return ['total_students' => $active, 'total_lessons' => $total_lessons, 'avg_completion_rate' => 0, 'total_completions' => $active];
        }
    }
}

if (!class_exists('ChameLearn_Masteriyo_Adapter')) {
    /**
     * Masteriyo LMS. Courses are the 'mto-course' post type and lessons 'mto-lesson'.
     * Enrollment lives in {prefix}masteriyo_user_items (item_type 'user_course'),
     * lesson completion in {prefix}masteriyo_user_activities. This adapter never writes
     * to Masteriyo's tables: a teacher's manual enrollment goes to the plugin's own store.
     *
     * Do not call Masteriyo's complete_course_items() to complete a lesson for a student: it takes
     * a $student object and calls $student->get_id(), but Masteriyo ships no student model with
     * get_id(), so the call silently writes activity rows with user_id 0. Complete through the
     * course-progress-item model instead (user_id, item_id, item_type 'lesson', completed).
     */
    class ChameLearn_Masteriyo_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const COURSE_POST_TYPE = 'mto-course';
        const LESSON_POST_TYPE = 'mto-lesson';

        public function is_active(): bool {
            return defined('MASTERIYO_VERSION') || post_type_exists(self::COURSE_POST_TYPE);
        }

        private function items_table(): string { global $wpdb; return $wpdb->prefix . 'masteriyo_user_items'; }
        private function activities_table(): string { global $wpdb; return $wpdb->prefix . 'masteriyo_user_activities'; }

        private function table_exists(string $table): bool {
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        }

        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 WHERE p.post_type = %s AND p.post_status = 'publish'
                   AND (p.post_parent = %d
                        OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_course_id' AND m.meta_value = %d))",
                self::LESSON_POST_TYPE, $course_id, $course_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $t = $this->items_table();
            if (!$this->table_exists($t)) return [];
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT item_id FROM {$t}
                 WHERE user_id = %s AND item_type IN ('user_course', 'course') AND status IN ('active', 'completed')",
                (string)$user_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::COURSE_POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            if (function_exists('masteriyo_get_user_course_by_user_and_course')) {
                try {
                    $row = masteriyo_get_user_course_by_user_and_course($user_id, $course_id);
                    if (!empty($row)) return true;
                } catch (\Throwable $e) {
                    error_log('[ChameLearn Bridge] Masteriyo user course: ' . $e->getMessage());
                }
            }
            return in_array($course_id, $this->get_enrolled_course_ids($user_id), true);
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => self::COURSE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'Masteriyo LMS'; }

        public function get_course_post_type(): string { return 'mto-course'; }

        public function detect_current_course_id(): int {
            if (!function_exists('get_post_type')) return 0;
            $type = get_post_type();
            $id = get_the_ID() ? (int)get_the_ID() : 0;
            if ($type === self::COURSE_POST_TYPE) return $id;
            if ($type === self::LESSON_POST_TYPE && $id) {
                $course_id = (int)get_post_meta($id, '_course_id', true);
                if ($course_id) return $course_id;
                return (int)get_post_field('post_parent', $id);
            }
            return 0;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $items = $this->items_table();
            $acts = $this->activities_table();
            if (!$this->table_exists($items)) return [];
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, MAX(i.date_modified) AS last_activity
                 FROM {$items} i
                 INNER JOIN {$wpdb->users} u ON u.ID = CAST(i.user_id AS UNSIGNED)
                 WHERE i.item_id = %d AND i.item_type IN ('user_course', 'course') AND i.status IN ('active', 'completed')
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                $course_id
            ), ARRAY_A) ?: [];
            if (!$rows) return [];
            $lesson_ids = $this->get_course_lesson_ids($course_id);
            $has_acts = $this->table_exists($acts);
            foreach ($rows as $i => $row) {
                $completed = 0;
                if ($lesson_ids && $has_acts) {
                    $placeholders = implode(',', array_fill(0, count($lesson_ids), '%d'));
                    $args = array_merge([(string)$row['ID']], $lesson_ids);
                    $completed = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT item_id) FROM {$acts}
                         WHERE user_id = %s AND activity_type = 'lesson' AND activity_status = 'completed'
                           AND item_id IN ({$placeholders})",
                        $args
                    ));
                }
                $rows[$i]['lessons_completed'] = $completed;
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed
            ];
        }
    }
}

if (!class_exists('ChameLearn_Academy_Adapter')) {
    /**
     * Academy LMS. Courses are the 'academy_courses' post type and lessons 'academy_lessons'.
     * An enrollment is an 'academy_enrolled' post whose parent is the course, whose author is
     * the student and whose status is 'completed'. Topic completion lives in the
     * academy_course_{id}_completed_topics user meta as JSON keyed by topic type.
     *
     * Do not use \Academy\Helper::is_enrolled() here: it gates on is_user_logged_in() rather than
     * on the $user_id it is given, so it reports false for any user who is not the current one
     * (a teacher reading another student's enrolment, a cron job, an admin screen). This adapter
     * queries the academy_enrolled post directly instead.
     */
    class ChameLearn_Academy_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const COURSE_POST_TYPE = 'academy_courses';
        const LESSON_POST_TYPE = 'academy_lessons';
        const ENROLLED_POST_TYPE = 'academy_enrolled';

        public function is_active(): bool {
            return post_type_exists(self::COURSE_POST_TYPE) || class_exists('Academy\Helper');
        }

        public function get_course_lesson_ids(int $course_id): array {
            if (!$course_id) return [];
            $ids = [];
            if (class_exists('Academy\Helper') && method_exists('Academy\Helper', 'get_course_curriculum_array')) {
                try {
                    foreach ((array)\Academy\Helper::get_course_curriculum_array($course_id) as $topic) {
                        if (isset($topic['id'])) $ids[] = (int)$topic['id'];
                    }
                } catch (\Throwable $e) {
                    error_log('[ChameLearn Bridge] Academy curriculum: ' . $e->getMessage());
                }
            }
            if (!$ids) {
                $curriculum = get_post_meta($course_id, 'academy_course_curriculum', true);
                if (is_array($curriculum)) {
                    foreach ($curriculum as $section) {
                        if (!empty($section['topics']) && is_array($section['topics'])) {
                            foreach ($section['topics'] as $topic) {
                                if (isset($topic['id'])) $ids[] = (int)$topic['id'];
                            }
                        }
                    }
                }
            }
            if (!$ids) {
                global $wpdb;
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_parent = %d",
                    self::LESSON_POST_TYPE, $course_id
                ));
                $ids = array_map('intval', $ids ?: []);
            }
            return array_values(array_unique($ids));
        }

        public function get_enrolled_course_ids(int $user_id): array {
            if (!$this->is_active() || !$user_id) return [];
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_parent FROM {$wpdb->posts}
                 WHERE post_type = %s AND post_status = 'completed' AND post_author = %d",
                self::ENROLLED_POST_TYPE, $user_id
            ));
            return array_map('intval', $ids ?: []);
        }

        public function get_course_details(int $course_id): ?array {
            if (!$this->is_active()) return null;
            $post = get_post($course_id);
            if (!$post || $post->post_type !== self::COURSE_POST_TYPE) return null;
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                'permalink' => get_permalink($post->ID),
                'author_id' => (int)$post->post_author
            ];
        }

        public function is_user_enrolled(int $user_id, int $course_id): bool {
            if (!$this->is_active() || !$user_id || !$course_id) return false;
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_type = %s AND post_parent = %d AND post_author = %d AND post_status = 'completed'",
                self::ENROLLED_POST_TYPE, $course_id, $user_id
            ));
        }

        public function get_all_courses(): array {
            if (!$this->is_active()) return [];
            $courses = get_posts([
                'post_type' => self::COURSE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC'
            ]);
            return array_map(function ($post) {
                return [
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '',
                    'permalink' => get_permalink($post->ID)
                ];
            }, $courses);
        }

        public function get_name(): string { return 'Academy LMS'; }

        public function get_course_post_type(): string { return 'academy_courses'; }

        public function detect_current_course_id(): int {
            if (!function_exists('get_post_type')) return 0;
            $type = get_post_type();
            $id = get_the_ID() ? (int)get_the_ID() : 0;
            if ($type === self::COURSE_POST_TYPE) return $id;
            if ($type === self::LESSON_POST_TYPE && $id) {
                $course_id = (int)get_post_meta($id, 'academy_course_id', true);
                if ($course_id) return $course_id;
                return (int)get_post_field('post_parent', $id);
            }
            return 0;
        }

        private function completed_topics(int $user_id, int $course_id): int {
            $raw = get_user_meta($user_id, 'academy_course_' . $course_id . '_completed_topics', true);
            $data = is_array($raw) ? $raw : json_decode((string)$raw, true);
            if (!is_array($data)) return 0;
            $count = 0;
            foreach ($data as $group) {
                if (is_array($group)) $count += count($group);
            }
            return $count;
        }

        public function get_course_students(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            global $wpdb;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, MAX(p.post_date) AS last_activity
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->users} u ON u.ID = p.post_author
                 WHERE p.post_type = %s AND p.post_parent = %d AND p.post_status = 'completed'
                 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered
                 ORDER BY u.display_name ASC",
                self::ENROLLED_POST_TYPE, $course_id
            ), ARRAY_A) ?: [];
            foreach ($rows as $i => $row) {
                $rows[$i]['lessons_completed'] = $this->completed_topics((int)$row['ID'], $course_id);
            }
            return $rows;
        }

        public function get_course_stats(int $course_id): array {
            if (!$this->is_active() || !$course_id) return [];
            $students = $this->get_course_students($course_id);
            $total_lessons = count($this->get_course_lesson_ids($course_id));
            $total_completed = 0;
            foreach ($students as $s) { $total_completed += (int)($s['lessons_completed'] ?? 0); }
            $denom = count($students) * max(1, $total_lessons);
            return [
                'total_students' => count($students),
                'total_lessons' => $total_lessons,
                'avg_completion_rate' => $denom > 0 ? (int)round($total_completed / $denom * 100) : 0,
                'total_completions' => $total_completed
            ];
        }
    }
}

if (!class_exists('ChameLearn_NativeWP_Adapter')) {
    class ChameLearn_NativeWP_Adapter implements ChameLearn_LMS_Adapter_Interface {
        const META_KEY = '_chamelearn_enrolled_courses';
        
        public function is_active(): bool { 
            return true; 
        }
        
        public function get_enrolled_course_ids(int $user_id): array {
            if (!$user_id) return [];
            $courses = get_user_meta($user_id, self::META_KEY, true);
            return is_array($courses) ? array_map('intval', array_filter($courses)) : [];
        }
        
        public function get_course_details(int $course_id): ?array {
            // Courses on a site with no LMS are rows in the subjects table, and their ids live in a
            // different sequence from post ids. Ask the subjects table first so a course called
            // Biology is never reported under the title of an unrelated post that happens to share
            // its number.
            global $wpdb;
            $table = chamelearn_bridge_table('subjects');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $row = $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$table} WHERE id = %d", $course_id), ARRAY_A);
                if ($row) {
                    return [
                        'id' => (int)$row['id'],
                        'title' => $row['name'],
                        'thumbnail' => '',
                        'permalink' => '',
                        'author_id' => 0
                    ];
                }
            }
            $post = get_post($course_id);
            if ($post) {
                return [
                    'id' => $post->ID, 
                    'title' => $post->post_title, 
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'medium') ?: '', 
                    'permalink' => get_permalink($post->ID), 
                    'author_id' => (int)$post->post_author
                ];
            }
            return null;
        }
        
        public function is_user_enrolled(int $user_id, int $course_id): bool { 
            return in_array($course_id, $this->get_enrolled_course_ids($user_id), true); 
        }
        
        public function get_all_courses(): array {
            global $wpdb;
            $subjects = $wpdb->get_results(
                "SELECT id, name FROM " . chamelearn_bridge_table('subjects') . " ORDER BY name ASC", 
                ARRAY_A
            );
            return array_map(function($s) { 
                return [
                    'id' => (int)$s['id'], 
                    'title' => $s['name'], 
                    'thumbnail' => '', 
                    'permalink' => ''
                ]; 
            }, $subjects ?: []);
        }
        
        public function get_name(): string { 
            return 'WordPress'; 
        }

        public function get_course_post_type(): string { return 'post'; }
        
        public function detect_current_course_id(): int { 
            return is_singular() ? (int)get_the_ID() : 0; 
        }
        
        public function get_course_students(int $course_id): array {
            global $wpdb;
            return $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered 
                 FROM {$wpdb->users} u 
                 INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id 
                 WHERE um.meta_key = %s 
                    AND um.meta_value LIKE %s 
                    AND u.ID != 0 
                 ORDER BY u.display_name ASC", 
                self::META_KEY, 
                '%' . $wpdb->esc_like((string)$course_id) . '%'
            ), ARRAY_A) ?: [];
        }
        
        public function get_course_stats(int $course_id): array {
            global $wpdb;
            $total_lessons = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM " . chamelearn_bridge_table('lessons') . " WHERE subject_id = %d AND status = 'published'", 
                $course_id
            ));
            $active_students = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM " . chamelearn_bridge_table('exercise_scores') . " WHERE subject_id = %d AND is_first_attempt = 1", 
                $course_id
            ));
            return [
                'total_students' => $active_students, 
                'total_lessons' => $total_lessons, 
                'avg_completion_rate' => 0, 
                'total_completions' => $active_students
            ];
        }
        
        public function enroll_user(int $user_id, int $course_id): bool {
            $enrolled = $this->get_enrolled_course_ids($user_id);
            if (in_array($course_id, $enrolled, true)) return true;
            $enrolled[] = $course_id;
            return (bool) update_user_meta($user_id, self::META_KEY, array_unique($enrolled));
        }
        
        public function unenroll_user(int $user_id, int $course_id): bool {
            $enrolled = array_filter($this->get_enrolled_course_ids($user_id), function($id) use ($course_id) { 
                return $id !== $course_id; 
            });
            return update_user_meta($user_id, self::META_KEY, array_values($enrolled));
        }
    }
}

if (!class_exists('ChameLearn_LMS_Bridge')) {
    class ChameLearn_LMS_Bridge {
        private static $adapter = null;
        public const NATIVE_META = '_chamelearn_enrolled_courses';
        private const ADAPTER_PRIORITY = [
            'tutor' => 'ChameLearn_TutorLMS_Adapter', 
            'sensei' => 'ChameLearn_Sensei_Adapter', 
            'learnpress' => 'ChameLearn_LearnPress_Adapter', 
            'lifterlms' => 'ChameLearn_LifterLMS_Adapter', 
            'masterstudy' => 'ChameLearn_MasterStudy_Adapter',
            'masteriyo' => 'ChameLearn_Masteriyo_Adapter',
            'academy' => 'ChameLearn_Academy_Adapter',
            'native' => 'ChameLearn_NativeWP_Adapter'
        ];
        
        public static function get_adapter(): ChameLearn_LMS_Adapter_Interface {
            if (self::$adapter !== null) return self::$adapter;
            foreach (self::ADAPTER_PRIORITY as $class) {
                if (!class_exists($class)) continue;
                $instance = new $class();
                if ($instance->is_active()) { 
                    self::$adapter = $instance; 
                    return self::$adapter; 
                }
            }
            self::$adapter = new ChameLearn_NativeWP_Adapter();
            return self::$adapter;
        }
        
        public static function reset_adapter(): void { 
            self::$adapter = null; 
        }

        public static function native_enrolled_ids(int $user_id): array {
            if (!$user_id) return [];
            $ids = get_user_meta($user_id, self::NATIVE_META, true);
            return is_array($ids) ? array_values(array_unique(array_map('intval', array_filter($ids)))) : [];
        }

        /* Manual enrollment by a teacher. $force is for scripts and tests only. */
        public static function enroll(int $user_id, int $subject_id, bool $force = false): bool {
            $user_id = (int) $user_id; $subject_id = (int) $subject_id;
            if (!$user_id || !$subject_id) return false;
            if (!$force && !current_user_can('edit_posts')) return false;
            $ids = self::native_enrolled_ids($user_id);
            if (in_array($subject_id, $ids, true)) return true;
            $ids[] = $subject_id;
            sort($ids);
            update_user_meta($user_id, self::NATIVE_META, $ids);
            return in_array($subject_id, self::native_enrolled_ids($user_id), true);
        }

        public static function unenroll(int $user_id, int $subject_id, bool $force = false): bool {
            $user_id = (int) $user_id; $subject_id = (int) $subject_id;
            if (!$user_id || !$subject_id) return false;
            if (!$force && !current_user_can('edit_posts')) return false;
            $ids = array_values(array_diff(self::native_enrolled_ids($user_id), [$subject_id]));
            update_user_meta($user_id, self::NATIVE_META, $ids);
            return !in_array($subject_id, self::native_enrolled_ids($user_id), true);
        }
        
        public static function get_enrolled_courses(int $user_id = 0): array {
            if (!$user_id) $user_id = get_current_user_id();
            static $cache = [];
            $cache_key = $user_id . '_' . self::get_adapter()->get_name();
            if (!isset($cache[$cache_key])) {
                $cache[$cache_key] = self::get_adapter()->get_enrolled_course_ids($user_id);
            }
            return $cache[$cache_key];
        }
        
        public static function is_user_enrolled(int $user_id, int $course_id): bool { 
            if (self::get_adapter()->is_user_enrolled($user_id, $course_id)) return true;
            return in_array((int) $course_id, self::native_enrolled_ids((int) $user_id), true);
        }

    /**
         * The teacher dashboard's student list for one subject.
         *
         * The plugin only knows the students who have done a ChameLearn exercise. A teacher also needs
         * the students the LMS itself has enrolled, including the ones who have not touched a
         * ChameLearn lesson yet, so they are added here with empty scores instead of being hidden.
         *
         * A student who appears in both lists keeps one row: the ChameLearn row, because it carries the
         * scores. It is marked lms_enrolled so a caller can tell the two apart. A row that comes from
         * the LMS alone carries source = 'lms' and has_chamelearn_data = false, and its LMS progress is
         * in lms_lessons_completed / lms_lessons_total / lms_progress.
         */
        public static function merge_course_students(int $subject_id, array $chamelearn_rows): array {
            $rows = array();
            foreach ($chamelearn_rows as $row) {
                if (!isset($row['ID'])) continue;
                $row['source'] = 'chamelearn';
                $row['has_chamelearn_data'] = true;
                $row['lms_enrolled'] = false;
                $rows[(int)$row['ID']] = $row;
            }

            if (!class_exists('ChameLearn_LMS_Access')) return array_values($rows);
            $course_id = ChameLearn_LMS_Access::course_for_subject((int)$subject_id);
            if ($course_id <= 0) return array_values($rows);

            $adapter = self::get_adapter();
            if ($adapter instanceof ChameLearn_NativeWP_Adapter) return array_values($rows);

            $lms_rows = $adapter->get_course_students($course_id);
            if (!$lms_rows) return array_values($rows);
            // Not every adapter declares get_course_lesson_ids() (the MasterStudy adapter in the other
            // patch does not), so ask only if it is there and treat a missing list as "unknown", not 0.
            $lesson_ids = method_exists($adapter, 'get_course_lesson_ids') ? $adapter->get_course_lesson_ids($course_id) : array();
            $lesson_total = is_array($lesson_ids) ? count($lesson_ids) : 0;
            $domain = (defined('CHAMELEARN_IS_PRO') && CHAMELEARN_IS_PRO) ? 'chamelearn' : 'chameflow-ai';

            foreach ($lms_rows as $lms_row) {
                $user_id = (int)(isset($lms_row['ID']) ? $lms_row['ID'] : 0);
                if (!$user_id) continue;
                $completed = (int)(isset($lms_row['lessons_completed']) ? $lms_row['lessons_completed'] : 0);
                if (isset($rows[$user_id])) {
                    // Enrolled in the LMS and already known here: one row, and the ChameLearn row wins
                    // because it is the one that carries the scores. The LMS's own progress travels
                    // with it so the row can show both.
                    $rows[$user_id]['lms_enrolled'] = true;
                    $rows[$user_id]['lms_lessons_completed'] = $completed;
                    $rows[$user_id]['lms_lessons_total'] = $lesson_total;
                    $rows[$user_id]['lms_progress'] = $lesson_total > 0 ? (int)round(($completed / $lesson_total) * 100) : 0;
                    continue;
                }
                $lms_progress = $lesson_total > 0 ? (int)round(($completed / $lesson_total) * 100) : 0;
                $rows[$user_id] = array(
                    'ID' => $user_id,
                    'display_name' => (string)(isset($lms_row['display_name']) ? $lms_row['display_name'] : ''),
                    'user_email' => (string)(isset($lms_row['user_email']) ? $lms_row['user_email'] : ''),
                    'exercise_count' => 0,
                    'average_score' => 0,
                    'best_score' => 0,
                    'total_xp' => 0,
                    'lessons_completed_exercises' => 0,
                    'completed_lessons_progress' => 0,
                    // A student who has worked through the course is not "Not started", even with no
                    // ChameLearn score yet: the LMS's own progress decides which of the two it is.
                    'grade' => $lms_progress > 0 ? __('In progress', $domain) : __('Not started', $domain),
                    'grade_color' => $lms_progress > 0 ? '#3b82f6' : '#94a3b8',
                    'grade_class' => $lms_progress > 0 ? 'grade-in-progress' : 'grade-not-started',
                    'source' => 'lms',
                    'has_chamelearn_data' => false,
                    'lms_enrolled' => true,
                    'lms_lessons_completed' => $completed,
                    'lms_lessons_total' => $lesson_total,
                    'lms_progress' => $lms_progress,
                );
            }
            return array_values($rows);
        }
        
        public static function get_course_details(int $course_id): ?array { 
            return self::get_adapter()->get_course_details($course_id); 
        }
        
        public static function get_all_courses(): array { 
            return self::get_adapter()->get_all_courses(); 
        }
        
        public static function get_active_lms_name(): string { 
            return self::get_adapter()->get_name(); 
        }
        
        public static function detect_current_subject_id(): int {
            $url_params = ['subject_id', 'course_id', 'sm_subject', 'lesson_course', 'course'];
            foreach ($url_params as $param) {
                if (isset($_GET[$param]) && is_numeric($_GET[$param]) && (int)$_GET[$param] > 0) {
                    return (int)$_GET[$param];
                }
            }
            if (isset($_POST['subject_id']) && is_numeric($_POST['subject_id'])) {
                return (int)$_POST['subject_id'];
            }
            $detected = self::get_adapter()->detect_current_course_id();
            if ($detected > 0) return $detected;
            return is_singular() ? (int)get_the_ID() : 0;
        }
        
        /**
         * Get subjects accessible by the current user.
         * 
         * Uses a two-step query to prevent duplicate subjects:
         * 1. Fetch distinct subject_ids first
         * 2. Filter by enrollment status
         */
        public static function get_accessible_subjects(int $user_id = 0): array {
            if (!$user_id) $user_id = get_current_user_id();
            if (!$user_id) return [];
            global $wpdb;

            // Same data flow as Pro, using the accepted Free schema.
            $subject_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT subject_id FROM " . chamelearn_bridge_table('lessons') . " WHERE status = %s ORDER BY subject_id ASC",
                'published'
            ));
            if (empty($subject_ids)) return [];

            $accessible = [];
            $adapter = self::get_adapter();
            foreach ($subject_ids as $subject_id) {
                $subject_id = (int) $subject_id;
                if (!$subject_id) continue;
                $is_enrolled = $adapter->is_user_enrolled($user_id, $subject_id);
                if (user_can($user_id, 'edit_posts')) $is_enrolled = true;
                if (!$is_enrolled) continue;

                $course_details = self::get_course_details($subject_id);
                if (!$course_details) continue;

                $lessons_count = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM " . chamelearn_bridge_table('lessons') . " WHERE subject_id = %d AND status = 'published'",
                    $subject_id
                ));
                if ($lessons_count < 1) continue;

                $students_count = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT user_id) FROM " . chamelearn_bridge_table('exercise_scores') . " WHERE subject_id = %d AND is_first_attempt = 1",
                    $subject_id
                ));
                $avg_score = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(score_percentage) FROM " . chamelearn_bridge_table('exercise_scores') . " WHERE subject_id = %d AND is_first_attempt = 1",
                    $subject_id
                ));

                $accessible[] = [
                    'id' => $subject_id,
                    'name' => $course_details['title'],
                    'thumbnail' => $course_details['thumbnail'] ?: '',
                    'permalink' => $course_details['permalink'],
                    'lessons_count' => $lessons_count,
                    'students_count' => $students_count,
                    'average_score' => $avg_score ? round((float) $avg_score) : 0,
                ];
            }
            return $accessible;
        }

        public static function is_subject_accessible_to_user(int $user_id, int $subject_id): bool {
            if (!$user_id || !$subject_id) return false;
            if (user_can($user_id, 'edit_posts')) return true;

            $adapter = self::get_adapter();
            if ($adapter->is_user_enrolled($user_id, $subject_id)) return true;

            $course_id = self::get_associated_course_id($subject_id);
            return $course_id > 0 && $adapter->is_user_enrolled($user_id, $course_id);
        }

        public static function get_course_students(int $course_id): array { 
            return self::get_adapter()->get_course_students($course_id); 
        }
        
        public static function get_course_stats(int $course_id): array { 
            return self::get_adapter()->get_course_stats($course_id); 
        }
        
        public static function associate_subject_with_course(int $subject_id, int $course_id): bool {
            return $subject_id > 0 && $course_id > 0 && $subject_id === $course_id;
        }
        
        public static function get_associated_course_id(int $subject_id): int {
            return (int) $subject_id;
        }
        
        public static function get_course_post_type(): string {
            return self::get_adapter()->get_course_post_type();
        }

        /**
         * Every course post type the installed adapters know about, so a course deleted while its
         * LMS plugin is deactivated still gets its bridge rows cleaned up. The native fallback's
         * 'post' is excluded: on an LMS site it would make every blog post deletion run the
         * cleanup queries, including the usermeta DELETE with a post-id LIKE pattern.
         */
        public static function all_course_post_types(): array {
            $types = [];
            foreach (self::ADAPTER_PRIORITY as $class) {
                if (!class_exists($class)) continue;
                try {
                    $adapter = new $class();
                    $type = $adapter->get_course_post_type();
                } catch (\Throwable $e) {
                    continue;
                }
                if ($type && $type !== 'post') $types[] = $type;
            }
            return array_values(array_unique($types));
        }
        
        public static function debug_info(): array {
            $adapter = self::get_adapter();
            return [
                'active_lms' => $adapter->get_name(), 
                'adapter_class' => get_class($adapter), 
                'is_active' => $adapter->is_active(), 
                'current_subject_id' => self::detect_current_subject_id(), 
                'current_user_id' => get_current_user_id(), 
                'enrolled_courses' => self::get_enrolled_courses(), 
                'total_courses' => count(self::get_all_courses()), 
                'current_post_type' => function_exists('get_post_type') ? get_post_type() : 'N/A', 
                'request_uri' => isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : 'N/A'
            ];
        }
    }
}

add_action('save_post', 'chamelearn_bridge_clear_cache', 10, 3);
add_action('delete_post', 'chamelearn_bridge_clear_cache');
if (!function_exists('chamelearn_bridge_clear_cache')) {
    function chamelearn_bridge_clear_cache($post_id = 0, $post = null, $update = false) {
        delete_transient('chamelearn_active_lms');
        delete_transient('chamelearn_all_courses');
        ChameLearn_LMS_Bridge::reset_adapter();
    }
}

if (!function_exists('chamelearn_bridge_ajax_get_user_enrolled')) {
    function chamelearn_bridge_ajax_get_user_enrolled() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        $user_id = get_current_user_id();
        wp_send_json_success([
            'enrolled_course_ids' => ChameLearn_LMS_Bridge::get_enrolled_courses($user_id), 
            'accessible_subjects' => ChameLearn_LMS_Bridge::get_accessible_subjects($user_id), 
            'active_lms' => ChameLearn_LMS_Bridge::get_active_lms_name(), 
            'current_subject_id' => ChameLearn_LMS_Bridge::detect_current_subject_id()
        ]);
    }
    add_action('wp_ajax_chamelearn_bridge_get_user_enrolled', 'chamelearn_bridge_ajax_get_user_enrolled');
}

if (!function_exists('chamelearn_bridge_ajax_get_courses')) {
    function chamelearn_bridge_ajax_get_courses() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        wp_send_json_success([
            'courses' => ChameLearn_LMS_Bridge::get_all_courses(), 
            'active_lms' => ChameLearn_LMS_Bridge::get_active_lms_name(),
            'can_create_native' => (ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter)
        ]);
    }
    add_action('wp_ajax_chamelearn_bridge_get_courses', 'chamelearn_bridge_ajax_get_courses');
}
if (!function_exists('chamelearn_bridge_ajax_create_native_subject')) {
    /**
     * Create a course in the plugin's own subjects table. Only reachable when no LMS is
     * active: with an LMS present the course list belongs to the LMS and this refuses.
     */
    function chamelearn_bridge_ajax_create_native_subject() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('You must be logged in.', 'chameflow-ai')]);
        }
        if (!(ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter)) {
            wp_send_json_error(['message' => __('Courses are managed by your LMS.', 'chameflow-ai')]);
        }
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $name = trim($name);
        if ($name === '') {
            wp_send_json_error(['message' => __('Enter a course name.', 'chameflow-ai')]);
        }
        if (function_exists('mb_strlen') && mb_strlen($name) > 100) {
            $name = mb_substr($name, 0, 100);
        } elseif (strlen($name) > 100) {
            $name = substr($name, 0, 100);
        }
        global $wpdb;
        $table = chamelearn_bridge_table('subjects');
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE name = %s", $name));
        if ($existing) {
            wp_send_json_success(['id' => (int)$existing, 'name' => $name, 'existing' => true]);
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional CRUD against ChameFlow AI-owned tables.
        $inserted = $wpdb->insert($table, ['name' => $name]);
        if (!$inserted) {
            wp_send_json_error(['message' => __('Could not create the course.', 'chameflow-ai')]);
        }
        wp_send_json_success(['id' => (int)$wpdb->insert_id, 'name' => $name, 'existing' => false]);
    }
    add_action('wp_ajax_chamelearn_create_native_subject', 'chamelearn_bridge_ajax_create_native_subject');
}


if (!function_exists('chamelearn_bridge_ajax_get_course_students')) {
    function chamelearn_bridge_ajax_get_course_students() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'chameflow-ai')]);
        }
        $course_id = intval($_POST['course_id'] ?? 0);
        if (!$course_id) {
            wp_send_json_error(['message' => __('Subject ID is required.', 'chameflow-ai')]);
        }
        wp_send_json_success([
            'students' => ChameLearn_LMS_Bridge::get_course_students($course_id), 
            'stats' => ChameLearn_LMS_Bridge::get_course_stats($course_id)
        ]);
    }
    add_action('wp_ajax_chamelearn_bridge_get_course_students', 'chamelearn_bridge_ajax_get_course_students');
}

if (!function_exists('chamelearn_bridge_ajax_associate_subject')) {
    function chamelearn_bridge_ajax_associate_subject() {
        check_ajax_referer('chamelearn_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'chameflow-ai')]);
        }
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $course_id = intval($_POST['course_id'] ?? 0);
        if (!$subject_id) {
            wp_send_json_error(['message' => __('Subject ID is required.', 'chameflow-ai')]);
        }
        if (ChameLearn_LMS_Bridge::associate_subject_with_course($subject_id, $course_id)) {
            wp_send_json_success(['message' => __('Subject linked successfully.', 'chameflow-ai')]);
        } else {
            wp_send_json_error(['message' => __('Linking failed.', 'chameflow-ai')]);
        }
    }
    add_action('wp_ajax_chamelearn_bridge_associate_subject', 'chamelearn_bridge_ajax_associate_subject');
}

add_action('before_delete_post', 'chamelearn_sync_lms_deletion', 10, 2);
add_action('wp_trash_post', 'chamelearn_sync_lms_deletion', 10, 2);
add_action('delete_post', 'chamelearn_sync_lms_deletion', 10, 2);

if (!function_exists('chamelearn_sync_lms_deletion')) {
    function chamelearn_sync_lms_deletion($post_id, $post = null) {
        if (!$post) $post = get_post($post_id);
        if (!$post) return;
        $course_post_types = ChameLearn_LMS_Bridge::all_course_post_types();
        if (ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter) {
            $course_post_types[] = 'post';
        }
        if (!$course_post_types || !in_array($post->post_type, $course_post_types, true)) return;
        
        global $wpdb;
        
        $lessons = $wpdb->get_results($wpdb->prepare(
            "SELECT id FROM " . chamelearn_bridge_table('lessons') . " WHERE subject_id = %d", 
            $post_id
        ));
        foreach ($lessons as $lesson) {
            $wpdb->delete(chamelearn_bridge_table('student_progress'), ['lesson_id' => $lesson->id], ['%d']);
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 
                $lesson->id . '_completed_sections'
            ));
        }
        $wpdb->delete(chamelearn_bridge_table('lessons'), ['subject_id' => $post_id], ['%d']);
        $wpdb->delete(chamelearn_bridge_table('exercise_scores'), ['subject_id' => $post_id], ['%d']);
        $wpdb->delete(chamelearn_bridge_table('interactions'), ['subject_id' => $post_id], ['%d']);
        $wpdb->delete(chamelearn_bridge_table('student_progress'), ['subject_id' => $post_id], ['%d']);
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 
            '%_' . $post_id . '_%'
        ));
        $wpdb->delete(chamelearn_bridge_table('subjects'), ['id' => $post_id], ['%d']);
        
        delete_transient('chamelearn_active_lms');
        delete_transient('chamelearn_all_courses');
        ChameLearn_LMS_Bridge::reset_adapter();
    }
}

add_action('untrashed_post', 'chamelearn_sync_lms_restore', 10, 2);
if (!function_exists('chamelearn_sync_lms_restore')) {
    function chamelearn_sync_lms_restore($post_id, $post = null) {
        if (!$post) $post = get_post($post_id);
        if (!$post) return;
        $course_post_types = ChameLearn_LMS_Bridge::all_course_post_types();
        if (ChameLearn_LMS_Bridge::get_adapter() instanceof ChameLearn_NativeWP_Adapter) {
            $course_post_types[] = 'post';
        }
        if (!$course_post_types || !in_array($post->post_type, $course_post_types, true)) return;
        delete_transient('chamelearn_active_lms');
        delete_transient('chamelearn_all_courses');
        ChameLearn_LMS_Bridge::reset_adapter();
    }
}

if (!function_exists('chamelearn_detect_current_subject_id')) { 
    function chamelearn_detect_current_subject_id(): int { 
        return ChameLearn_LMS_Bridge::detect_current_subject_id(); 
    } 
}

if (!function_exists('chamelearn_get_active_lms_name')) { 
    function chamelearn_get_active_lms_name(): string { 
        return ChameLearn_LMS_Bridge::get_active_lms_name(); 
    } 
}

if (!function_exists('chamelearn_is_user_enrolled_current')) {
    function chamelearn_is_user_enrolled_current($course_id = 0, $user_id = 0): bool {
        if (!$course_id) $course_id = ChameLearn_LMS_Bridge::detect_current_subject_id();
        if (!$course_id || !$user_id) return false;
        if (user_can($user_id, 'edit_posts')) return true;
        return ChameLearn_LMS_Bridge::is_user_enrolled($user_id, $course_id);
    }
}

if (!function_exists('chamelearn_get_student_accessible_subjects')) { 
    function chamelearn_get_student_accessible_subjects($user_id = 0): array { 
        return ChameLearn_LMS_Bridge::get_accessible_subjects($user_id); 
    } 
}

if (!function_exists('chamelearn_get_all_lms_courses')) { 
    function chamelearn_get_all_lms_courses(): array { 
        return ChameLearn_LMS_Bridge::get_all_courses(); 
    } 
}

if (!function_exists('chamelearn_get_course_post_type')) { 
    function chamelearn_get_course_post_type(): string { 
        return ChameLearn_LMS_Bridge::get_course_post_type(); 
    } 
}

if (!function_exists('chamelearn_lms_debug_info')) { 
    function chamelearn_lms_debug_info(): array { 
        return ChameLearn_LMS_Bridge::debug_info(); 
    } 
}

if (!function_exists('chamelearn_get_course_students')) { 
    function chamelearn_get_course_students($course_id): array { 
        return ChameLearn_LMS_Bridge::get_course_students($course_id); 
    } 
}

if (!function_exists('chamelearn_get_course_stats')) { 
    function chamelearn_get_course_stats($course_id): array { 
        return ChameLearn_LMS_Bridge::get_course_stats($course_id); 
    } 
}

/* ============================================================
 * Entitlement gate
 * ============================================================ */
if (!function_exists('chamelearn_bridge_table')) {
    /**
     * The Pro build names its tables chamelearn_*, the WordPress.org build names them sm_*.
     * This file is byte-identical in both trees, so it resolves the name at runtime.
     */
    function chamelearn_bridge_table(string $name): string {
        global $wpdb;
        static $cache = array();
        if (isset($cache[$name])) return $cache[$name];
        foreach (array('chamelearn_' . $name, 'sm_' . $name) as $candidate) {
            $table = $wpdb->prefix . $candidate;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $cache[$name] = $table;
                return $cache[$name];
            }
        }
        $cache[$name] = $wpdb->prefix . 'chamelearn_' . $name;
        return $cache[$name];
    }
}

if (!class_exists('ChameLearn_LMS_Access')) {
    /**
     * Entitlement gate.
     *
     * A lesson belongs to a subject. When that subject is tied to a real course in an active LMS,
     * only a user enrolled in that course may open the lesson or write student data to it.
     * A subject that is not tied to any course keeps the behaviour it had before this gate, so a
     * site that never linked its lessons to a course is not locked out.
     *
     * This class is the only place the gate is written, and it hooks the page, the shortcode and
     * the student-facing AJAX actions from inside the bridge file, so both builds carry the same
     * code.
     */
    class ChameLearn_LMS_Access {

        /** AJAX actions that read or write data for one lesson. */
        const LESSON_ACTIONS = array(
            'chamelearn_save_exercise_score',
            'chamelearn_exercise_status',
            'chamelearn_load_interactions',
            'chamelearn_check_answer',
            'chamelearn_attempt_start',
            'chamelearn_attempt_state',
            'chamelearn_mark_section_completed',
            'chamelearn_get_lesson_student_count',
            'chamelearn_get_lesson_top_students',
            'chamelearn_get_student_progress',
            'chamelearn_get_student_subject_lessons',
        );

        const SHORTCODES = array('chamelearn', 'chameflow-ai');

        private static function domain(): string {
            return (defined('CHAMELEARN_IS_PRO') && CHAMELEARN_IS_PRO) ? 'chamelearn' : 'chameflow-ai';
        }

        private static function t(string $text): string {
            return __($text, self::domain());
        }

        /** The subject a lesson row belongs to, 0 when the lesson does not exist. */
        public static function subject_of_lesson(int $lesson_id): int {
            if (!$lesson_id) return 0;
            global $wpdb;
            $table = chamelearn_bridge_table('lessons');
            return (int)$wpdb->get_var($wpdb->prepare("SELECT subject_id FROM {$table} WHERE id = %d", $lesson_id));
        }

        /**
         * The course a subject is tied to, 0 when it is tied to none.
         * The subject row's course_id wins; otherwise a subject whose id is itself a course in the
         * active LMS (the way lessons are created from the LMS course picker) counts as tied.
         */
        public static function course_for_subject(int $subject_id): int {
            if (!$subject_id) return 0;
            global $wpdb;
            $table = chamelearn_bridge_table('subjects');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                // The WordPress.org build's subjects table has no course_id column; asking for it there
                // is a database error, not an answer.
                static $has_course_column = null;
                if ($has_course_column === null) {
                    $has_course_column = (bool)$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'course_id'));
                }
                if ($has_course_column) {
                    $course_id = (int)$wpdb->get_var($wpdb->prepare("SELECT course_id FROM {$table} WHERE id = %d", $subject_id));
                    if ($course_id > 0) return $course_id;
                }
            }
            $adapter = ChameLearn_LMS_Bridge::get_adapter();
            if (!$adapter instanceof ChameLearn_NativeWP_Adapter && $adapter->get_course_details($subject_id)) {
                return $subject_id;
            }
            return 0;
        }

        /** True when the site uses the plugin's own enrolment list for at least one user. */
        public static function site_uses_native_enrolments(): bool {
            global $wpdb;
            $count = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s",
                ChameLearn_NativeWP_Adapter::META_KEY
            ));
            return $count > 0;
        }

        public static function user_can_access_subject(int $user_id, int $subject_id): bool {
            if (!$user_id) return false;                 // a guest never opens lesson content
            if (user_can($user_id, 'edit_posts')) return true;
            if (!$subject_id) return false;              // no subject row: nothing to open
            $course_id = self::course_for_subject($subject_id);
            if ($course_id <= 0) return true;            // no course attached: open to any logged-in user
            return ChameLearn_LMS_Bridge::is_user_enrolled($user_id, $course_id);
        }

        /**
         * True when this user is the teacher who owns a lesson (or a site admin).
         * The lesson editor has always used this rule (teacher_id match, or manage_options);
         * the reading endpoints that expose student rows now use the same one instead of
         * accepting any user who can edit posts.
         */
        public static function user_teaches_lesson(int $user_id, int $lesson_id): bool {
            if (!$user_id) return false;
            if (user_can($user_id, 'manage_options')) return true;
            if (!user_can($user_id, 'edit_posts')) return false;
            if ($lesson_id <= 0) return false;
            global $wpdb;
            $table = chamelearn_bridge_table('lessons');
            $owner = (int)$wpdb->get_var($wpdb->prepare("SELECT teacher_id FROM {$table} WHERE id = %d", $lesson_id));
            // A lesson row with no recorded owner keeps the older behaviour rather than locking its teacher out.
            if ($owner <= 0) return true;
            return $owner === $user_id;
        }

        public static function user_can_access_lesson(int $user_id, int $lesson_id): bool {
            if (!$lesson_id) return true;
            $subject_id = self::subject_of_lesson($lesson_id);
            if (!$subject_id) return false;
            return self::user_can_access_subject($user_id, $subject_id);
        }

        /** What the refused user is told. Never a blank page. */
        public static function refusal_html(int $subject_id = 0): string {
            $logged_in = is_user_logged_in();
            if ($logged_in) {
                $title = self::t('This lesson is not available to you');
                $body = self::t('This lesson belongs to a course you are not enrolled in. If you think this is a mistake, ask your teacher to enrol you in the course.');
                $action = '';
            } else {
                $title = self::t('Please sign in to open this lesson');
                $body = self::t('This lesson is part of a course. Sign in with the account you use for the course to open it.');
                $action = '<p style="margin:18px 0 0;"><a class="cl-denied-link" href="' . esc_url(wp_login_url()) . '" style="display:inline-block;padding:10px 18px;border-radius:10px;background:#6c4bd8;color:#fff;text-decoration:none;font-weight:600;">' . esc_html(self::t('Sign in')) . '</a></p>';
            }
            return '<div class="chamelearn-denied" style="max-width:560px;margin:40px auto;padding:28px 26px;border-radius:16px;background:#f7f5ff;border:1px solid #e3dcff;color:#241a45;font-family:inherit;line-height:1.6;text-align:center;">'
                . '<h2 style="margin:0 0 10px;font-size:1.35em;">' . esc_html($title) . '</h2>'
                . '<p style="margin:0;font-size:1.02em;color:#4a4066;">' . esc_html($body) . '</p>'
                . $action
                . '</div>';
        }

        /** Page-level gate: the lesson interface, on any URL that asks for one. */
        public static function maybe_block_request(): void {
            $lesson_id = 0;
            // The Pro build asks for a lesson with chamelearn_lesson_id, the WordPress.org build with sm_lesson_id.
            foreach (array('chamelearn_lesson_id', 'sm_lesson_id') as $key) {
                if (isset($_GET[$key]) && is_numeric($_GET[$key])) {
                    $lesson_id = (int)$_GET[$key];
                    break;
                }
            }
            if (!$lesson_id) return;
            $subject_id = isset($_GET['subject']) ? (int)$_GET['subject'] : self::subject_of_lesson($lesson_id);
            if (self::user_can_access_lesson(get_current_user_id(), $lesson_id)) return;
            if (!headers_sent()) {
                status_header(403);
                nocache_headers();
            }
            $embed = (isset($_GET['chamelearn_embed']) && $_GET['chamelearn_embed'] === '1')
                || (isset($_GET['sm_embed']) && $_GET['sm_embed'] === '1');
            if ($embed) {
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#fff;">';
                echo self::refusal_html($subject_id);
                echo '</body></html>';
            } else {
                echo self::refusal_html($subject_id);
            }
            exit;
        }

        /** Shortcode gate: a page that embeds a lesson the visitor may not open. */
        public static function filter_shortcode($output, $tag, $attr) {
            if (!in_array($tag, self::SHORTCODES, true)) return $output;
            $lesson_id = isset($attr['lesson_id']) ? (int)$attr['lesson_id'] : 0;
            $subject_id = isset($attr['subject_id']) ? (int)$attr['subject_id'] : 0;
            if (!$lesson_id) return $output;
            if (!$subject_id) $subject_id = self::subject_of_lesson($lesson_id);
            if (self::user_can_access_lesson(get_current_user_id(), $lesson_id)) return $output;
            return self::refusal_html($subject_id);
        }

        /** AJAX gate: runs before the handler, so an unentitled request never reaches the write. */
        public static function guard_ajax(): void {
            $lesson_id = 0;
            foreach (array('lesson_id', 'chamelearn_lesson_id', 'sm_lesson_id') as $key) {
                if (isset($_REQUEST[$key]) && is_numeric($_REQUEST[$key])) {
                    $lesson_id = (int)$_REQUEST[$key];
                    break;
                }
            }
            if (!$lesson_id && isset($_POST['score'])) {
                $score = json_decode(wp_unslash((string)$_POST['score']), true);
                if (is_array($score) && isset($score['lesson_id'])) $lesson_id = (int)$score['lesson_id'];
            }
            $subject_id = 0;
            if (!$lesson_id && isset($_REQUEST['subject_id']) && is_numeric($_REQUEST['subject_id'])) {
                $subject_id = (int)$_REQUEST['subject_id'];
            }
            if (!$lesson_id && !$subject_id) return;
            $user_id = get_current_user_id();
            $allowed = $lesson_id
                ? self::user_can_access_lesson($user_id, $lesson_id)
                : self::user_can_access_subject($user_id, $subject_id);
            if ($allowed) return;
            $message = $user_id
                ? self::t('This lesson belongs to a course you are not enrolled in, so nothing was saved.')
                : self::t('Please sign in to open this lesson.');
            wp_send_json_error(array('message' => $message, 'code' => 'chamelearn_not_enrolled'), 403);
        }

        public static function register(): void {
            add_action('template_redirect', array(__CLASS__, 'maybe_block_request'), 0);
            add_filter('pre_do_shortcode_tag', array(__CLASS__, 'filter_shortcode'), 10, 3);
            foreach (self::LESSON_ACTIONS as $action) {
                add_action('wp_ajax_' . $action, array(__CLASS__, 'guard_ajax'), 1);
                add_action('wp_ajax_nopriv_' . $action, array(__CLASS__, 'guard_ajax'), 1);
            }
        }
    }
    ChameLearn_LMS_Access::register();
}
