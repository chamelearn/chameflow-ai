<?php
/**
 * ChameFlow AI configuration.
 *
 * @package ChameFlow AI
 * @since 1.0.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class ChameLearn_Config {

    /**
     * Exercise defaults and supported built-in types.
     * There is no license, plan, quota, or usage gate in this WordPress.org build.
     */
    private static $exercise_defaults = [
        'default_questions' => 10,
        'max_questions'     => 10,
        'question_types'    => ['mcq', 'true_false'],
    ];

    /**
     * Plan shape mirrors the Pro plan object so both builds run the same code
     * paths. Pro-only capabilities are false here and no Pro code ships.
     */
    public static function get_plan() {
        return [
            'id'                    => 'free',
            'label'                 => __('Free', 'chameflow-ai'),
            'questions_per_exercise'=> self::$exercise_defaults['max_questions'],
            'types'                 => self::$exercise_defaults['question_types'],
            'mindmap'               => false,
            'companion'             => false,
            'timer'                 => false,
            'shuffle'               => false,
            'explanations'          => false,
            'retake'                => false,
            'addMore'               => false,
        ];
    }

    public static function get_current_version() {
        return 'free';
    }

    public static function validate_exercise_request($request_data) {
        $requested_count = isset($request_data['exercise_count']) ? absint($request_data['exercise_count']) : self::$exercise_defaults['default_questions'];

        $requested_count = min($requested_count, self::$exercise_defaults['max_questions']);

        if ($requested_count < 1) {
            return new WP_Error(
                'invalid_exercise_count',
                __('Please choose at least one question per exercise.', 'chameflow-ai')
            );
        }

        if (isset($request_data['allowed_types'])) {
            $requested_types = is_string($request_data['allowed_types'])
                ? json_decode(wp_unslash($request_data['allowed_types']), true)
                : $request_data['allowed_types'];

            if (is_array($requested_types)) {
                foreach ($requested_types as $type) {
                    if (!in_array(sanitize_key($type), self::$exercise_defaults['question_types'], true)) {
                        return new WP_Error(
                            'invalid_type',
                            sprintf(
                                /* translators: %s: question type name */
                                __('Question type "%s" is not supported by this plugin.', 'chameflow-ai'),
                                sanitize_key($type)
                            )
                        );
                    }
                }
            }
        }

        return true;
    }


}
