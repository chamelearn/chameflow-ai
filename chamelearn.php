<?php
/**
 * Plugin Name: ChameFlow AI
 * Description: Turn educational content into interactive lessons with AI-powered summaries, explanations, concepts, questions, and quizzes.
 * Version: 1.2.1
 * Author: Mostafa Khalid
 * Author URI: https://chamelearn.online/
 * Plugin URI: https://chamelearn.online/chameflow-ai-free/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: chameflow-ai
 * Domain Path: /languages
 *
 * @package ChameFlow AI
 * @since 1.0.5
 */

if (!defined('ABSPATH')) exit;

/*
 * Collision guard: another ChameLearn build (for example the premium plugin) uses the same
 * function and constant names. If it is already loaded, do not load this plugin's code.
 */
if (defined('CHAMELEARN_VERSION') || function_exists('chamelearn_process')) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__('ChameFlow AI was not loaded because another ChameLearn plugin is already active. Deactivate one of them.', 'chameflow-ai') . '</p></div>';
    });
    return;
}

define('CHAMELEARN_FILE', __FILE__);
define('CHAMELEARN_PATH', plugin_dir_path(__FILE__));
define('CHAMELEARN_URL', plugin_dir_url(__FILE__));
define('CHAMELEARN_VERSION', '1.2.1');

/*
 * Free-first order: if this plugin is already loaded and another ChameLearn build is being
 * activated from the Plugins screen, stop that request before WordPress includes the other
 * plugin file, so PHP never hits a "cannot redeclare" fatal error.
 */
add_action('admin_init', function () {
    global $pagenow;
    if ($pagenow !== 'plugins.php' || !current_user_can('activate_plugins')) {
        return;
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Read-only check that only blocks a request; no state is changed.
    $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
    if ($action === '' && isset($_REQUEST['action2'])) {
        $action = sanitize_key(wp_unslash($_REQUEST['action2']));
    }
    $targets = array();
    if ($action === 'activate' && isset($_REQUEST['plugin'])) {
        $targets[] = sanitize_text_field(wp_unslash($_REQUEST['plugin']));
    } elseif ($action === 'activate-selected' && isset($_POST['checked']) && is_array($_POST['checked'])) {
        $targets = array_map('sanitize_text_field', wp_unslash($_POST['checked']));
    }
    // phpcs:enable
    foreach ($targets as $plugin) {
        if ($plugin === plugin_basename(CHAMELEARN_FILE) || validate_file($plugin) !== 0) {
            continue;
        }
        $file = WP_PLUGIN_DIR . '/' . $plugin;
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the start of a local plugin file only.
        $head = (string) file_get_contents($file, false, null, 0, 20000);
        if (strpos($head, 'CHAMELEARN_VERSION') !== false || strpos($head, 'chamelearn_process') !== false) {
            wp_die(
                esc_html__('Another ChameLearn plugin cannot be activated while ChameFlow AI is active. Deactivate ChameFlow AI first, then activate the other plugin.', 'chameflow-ai'),
                '',
                array('back_link' => true)
            );
        }
    }
}, 1);

require_once CHAMELEARN_PATH . 'includes/standalone.php';
require_once CHAMELEARN_PATH . 'includes/core.php';
