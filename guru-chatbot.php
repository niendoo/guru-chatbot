<?php
/**
 * Plugin Name: Guru ChatBot
 * Description: Self-hosted AI chatbot trained on your WordPress content (RAG) using OpenAI or Gemini.
 * Version: 0.1.1
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: <a href="https://guruseoservices.com/">Guru SEO Services</a>, <a href="https://profiles.wordpress.org/niendoo2">Abdul Rauf Abdul Rahaman</a>
 * Author URI: https://guruseoservices.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: guru-chatbot
 */

if (!defined('ABSPATH')) {
	exit;
}

define('GURU_CB_VERSION', '0.1.1');
define('GURU_CB_PLUGIN_FILE', __FILE__);
define('GURU_CB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GURU_CB_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-activator.php';
require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-plugin.php';

register_activation_hook(__FILE__, array('Guru_CB_Activator', 'activate'));

add_action('plugins_loaded', function () {
	Guru_CB_Plugin::instance()->init();
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function (array $links): array {
	$custom_links = array(
		'<a href="' . esc_url(admin_url('admin.php?page=guru-chatbot')) . '">' . esc_html__('Settings', 'guru-chatbot') . '</a>',
	);
	return array_merge($custom_links, $links);
});
