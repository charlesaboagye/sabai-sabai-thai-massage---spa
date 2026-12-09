<?php
/**
 * Plugin Name: Sabai Studio
 * Description: Booking, customer and staff dashboards, inventory and studio operations for Sabai Sabai Thai Massage & Spa.
 * Version: 1.6.0
 * Requires PHP: 7.4
 * Text Domain: sabai-studio
 */

if (!defined('ABSPATH')) {
	exit;
}

define('SABAI_STUDIO_VERSION', '1.6.0');
define('SABAI_STUDIO_FILE', __FILE__);
define('SABAI_STUDIO_DIR', plugin_dir_path(__FILE__));
define('SABAI_STUDIO_URL', plugin_dir_url(__FILE__));

require_once SABAI_STUDIO_DIR . 'includes/class-sabai-studio.php';
if (defined('WP_CLI') && WP_CLI) {
	require_once SABAI_STUDIO_DIR . 'includes/class-sabai-studio-migrate.php';
}

register_activation_hook(__FILE__, array('Sabai_Studio', 'activate'));
add_action('plugins_loaded', array('Sabai_Studio', 'boot'));
