<?php
/**
 * Plugin Name: TruRays – Dual Pixel & Payment Tracker for Meta & Razorpay
 * Description: Real-time payment & conversion tracking for WordPress with Meta Pixel, Conversions API (CAPI), Razorpay webhooks, and live page analytics.
 * Version: 1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Dhruvaanshi P
 * Author URI: https://trurays.com/
 * Text Domain: trurays-dual-pixel-payment-tracker
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

define('TRURAYS_TRACKER_VERSION', '1.0.0');
define('TRURAYS_TRACKER_FILE', __FILE__);
define('TRURAYS_TRACKER_PATH', plugin_dir_path(__FILE__));
define('TRURAYS_TRACKER_URL', plugin_dir_url(__FILE__));
define('TRURAYS_TRACKER_BASENAME', plugin_basename(__FILE__));

// Autoload include classes.
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-database.php';
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-meta-capi.php';
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-webhook-handler.php';
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-frontend-tracker.php';
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-admin.php';
require_once TRURAYS_TRACKER_PATH . 'includes/class-trurays-csv-exporter.php';

/**
 * Plugin Activation
 */
register_activation_hook(__FILE__, function () {
    TruRays_Database::create_tables();

    // Default configuration (no credentials inserted into DB).
    if (get_option('trurays_event_name') === false) {
        update_option('trurays_event_name', 'Purchase');
    }
    if (get_option('trurays_currency') === false) {
        update_option('trurays_currency', 'INR');
    }
    if (get_option('trurays_enable_browser_pixel') === false) {
        update_option('trurays_enable_browser_pixel', '1');
    }
    if (get_option('trurays_checkout_keywords') === false) {
        update_option('trurays_checkout_keywords', 'razorpay.com, checkout, pay, buy, order, donate, fees-payment');
    }
});

/**
 * Initialize Plugin Components
 */
function trurays_tracker_init() {
    TruRays_Database::init();
    TruRays_Webhook_Handler::init();
    TruRays_Frontend_Tracker::init();
    TruRays_Admin::init();
    TruRays_CSV_Exporter::init();
}
add_action('plugins_loaded', 'trurays_tracker_init');
