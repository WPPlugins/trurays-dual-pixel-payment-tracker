<?php
/**
 * TruRays Admin Dashboard & UI Handler
 *
 * Handles Admin Menus, Settings, Payments Ledger, Page Analytics,
 * Payment Gateways, Webhook Logs, Setup Guide, and CSV Exports.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

class TruRays_Admin {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);

        // AJAX handlers (strictly prefixed with trurays_).
        add_action('wp_ajax_trurays_send_test_event', [__CLASS__, 'ajax_send_test_event']);
        add_action('wp_ajax_trurays_get_payment_details', [__CLASS__, 'ajax_get_payment_details']);
        add_action('wp_ajax_trurays_get_log_details', [__CLASS__, 'ajax_get_log_details']);
        add_action('wp_ajax_trurays_switch_payment_pixel', [__CLASS__, 'ajax_switch_payment_pixel']);
    }

    /**
     * Register Admin Menu & Submenus
     */
    public static function register_admin_menu() {
        add_menu_page(
            __('TruRays Tracking', 'trurays-dual-pixel-payment-tracker'),
            __('TruRays Tracking', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-tracker',
            [__CLASS__, 'render_admin_dashboard'],
            'dashicons-chart-pie',
            56
        );

        add_submenu_page(
            'trurays-tracker',
            __('Dashboard & Settings', 'trurays-dual-pixel-payment-tracker'),
            __('Settings', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-tracker',
            [__CLASS__, 'render_admin_dashboard']
        );

        add_submenu_page(
            'trurays-tracker',
            __('Payments Ledger', 'trurays-dual-pixel-payment-tracker'),
            __('Payments Ledger', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-payments',
            [__CLASS__, 'render_payments_ledger']
        );

        add_submenu_page(
            'trurays-tracker',
            __('Page Analytics & Live Tracking', 'trurays-dual-pixel-payment-tracker'),
            __('Page Analytics', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-page-analytics',
            [__CLASS__, 'render_page_analytics']
        );

        add_submenu_page(
            'trurays-tracker',
            __('Payment Gateways', 'trurays-dual-pixel-payment-tracker'),
            __('Payment Gateways', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-gateways',
            [__CLASS__, 'render_payment_gateways']
        );

        add_submenu_page(
            'trurays-tracker',
            __('Webhook Audit Logs', 'trurays-dual-pixel-payment-tracker'),
            __('Webhook Logs', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-webhook-logs',
            [__CLASS__, 'render_webhook_logs']
        );

        add_submenu_page(
            'trurays-tracker',
            __('Setup Guide', 'trurays-dual-pixel-payment-tracker'),
            __('Setup Guide', 'trurays-dual-pixel-payment-tracker'),
            'manage_options',
            'trurays-setup-guide',
            [__CLASS__, 'render_setup_guide']
        );
    }

    /**
     * Register Plugin Settings with sanitization callbacks
     */
    public static function register_settings() {
        register_setting('trurays_settings_group', 'trurays_meta_pixel_1_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('trurays_settings_group', 'trurays_meta_pixel_1_token', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('trurays_settings_group', 'trurays_meta_pixel_1_test_code', ['sanitize_callback' => 'sanitize_text_field']);

        register_setting('trurays_settings_group', 'trurays_meta_pixel_2_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('trurays_settings_group', 'trurays_meta_pixel_2_token', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('trurays_settings_group', 'trurays_meta_pixel_2_test_code', ['sanitize_callback' => 'sanitize_text_field']);

        register_setting('trurays_settings_group', 'trurays_razorpay_webhook_secret', ['sanitize_callback' => 'sanitize_text_field']);

        register_setting('trurays_settings_group', 'trurays_event_name', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('trurays_settings_group', 'trurays_currency', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('trurays_settings_group', 'trurays_enable_browser_pixel', ['sanitize_callback' => 'intval']);
        register_setting('trurays_settings_group', 'trurays_checkout_keywords', ['sanitize_callback' => 'sanitize_text_field']);
    }

    /**
     * Enqueue Admin Assets strictly on TruRays plugin screens
     */
    public static function enqueue_admin_assets($hook) {
        $allowed_hooks = [
            'toplevel_page_trurays-tracker',
            'trurays-tracking_page_trurays-payments',
            'trurays-tracking_page_trurays-page-analytics',
            'trurays-tracking_page_trurays-gateways',
            'trurays-tracking_page_trurays-webhook-logs',
            'trurays-tracking_page_trurays-setup-guide',
        ];

        if (!in_array($hook, $allowed_hooks, true)) {
            return;
        }

        wp_enqueue_style(
            'trurays-admin-style',
            TRURAYS_TRACKER_URL . 'assets/css/admin-style.css',
            [],
            TRURAYS_TRACKER_VERSION
        );

        wp_enqueue_script(
            'trurays-admin-script',
            TRURAYS_TRACKER_URL . 'assets/js/admin-script.js',
            ['jquery'],
            TRURAYS_TRACKER_VERSION,
            true
        );

        wp_localize_script('trurays-admin-script', 'truraysAdminData', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('trurays_admin_nonce'),
        ]);
    }

    /**
     * Render Settings Page / Main Dashboard
     */
    public static function render_admin_dashboard() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        $webhook_url = get_rest_url(null, 'trurays-tracker/v1/razorpay-webhook');
        $stats       = TruRays_Database::get_stats();
        $currency    = esc_html(get_option('trurays_currency', 'INR'));

        $p1_id = get_option('trurays_meta_pixel_1_id', '');
        $p2_id = get_option('trurays_meta_pixel_2_id', '');
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Dual Meta Pixel & Payment Tracker', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Universal Real-Time Conversion Tracking, Meta CAPI & Multi-Industry Payment Synchronization', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-header-badge">
                    <span class="trurays-pill trurays-pill-active"><?php esc_html_e('Real-Time Tracking Active', 'trurays-dual-pixel-payment-tracker'); ?></span>
                </div>
            </div>

            <!-- Metric Cards -->
            <div class="trurays-stats-grid">
                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-money"><span class="dashicons dashicons-money-alt"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Total Payments Captured', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html($currency . ' ' . number_format($stats['total_amount'], 2)); ?></h2>
                        <small style="color: #646970;"><?php echo esc_html(intval($stats['successful_payments'])); ?> <?php esc_html_e('total payments', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-check"><span class="dashicons dashicons-yes-alt"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Successful Transactions', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value" id="trurays-stat-total-count"><?php echo esc_html(intval($stats['successful_payments'])); ?></h2>
                        <small style="color: #646970;"><?php esc_html_e('All captured transactions', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-meta1"><span class="dashicons dashicons-facebook"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Meta Account 1 (Pixel 1)', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value" id="trurays-stat-p1-amount"><?php echo esc_html($currency . ' ' . number_format($stats['pixel_1_amount'], 2)); ?></h2>
                        <small style="color: #1a73e8; font-weight: 600;">
                            <span id="trurays-stat-p1-count"><?php echo esc_html(intval($stats['pixel_1_success'])); ?></span> <?php esc_html_e('payments', 'trurays-dual-pixel-payment-tracker'); ?> &bull; Pixel: <?php echo esc_html($p1_id ?: __('Not Configured', 'trurays-dual-pixel-payment-tracker')); ?>
                        </small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-meta2"><span class="dashicons dashicons-facebook-alt"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Meta Account 2 (Pixel 2)', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value" id="trurays-stat-p2-amount"><?php echo esc_html($currency . ' ' . number_format($stats['pixel_2_amount'], 2)); ?></h2>
                        <small style="color: #673ab7; font-weight: 600;">
                            <span id="trurays-stat-p2-count"><?php echo esc_html(intval($stats['pixel_2_success'])); ?></span> <?php esc_html_e('payments', 'trurays-dual-pixel-payment-tracker'); ?> &bull; Pixel: <?php echo esc_html($p2_id ?: __('Not Configured', 'trurays-dual-pixel-payment-tracker')); ?>
                        </small>
                    </div>
                </div>
            </div>

            <!-- Real-Time Attribution Summary Banner -->
            <div class="trurays-formula-banner">
                <span class="dashicons dashicons-chart-area"></span>
                <div>
                    <strong><?php esc_html_e('Real-Time Attribution Split:', 'trurays-dual-pixel-payment-tracker'); ?></strong>
                    Total <?php echo esc_html($currency . ' ' . number_format($stats['total_amount'], 2)); ?> (<?php echo esc_html(intval($stats['successful_payments'])); ?> payments) =
                    Pixel 1: <strong><?php echo esc_html($currency . ' ' . number_format($stats['pixel_1_amount'], 2)); ?> (<?php echo esc_html(intval($stats['pixel_1_success'])); ?> payments)</strong> +
                    Pixel 2: <strong><?php echo esc_html($currency . ' ' . number_format($stats['pixel_2_amount'], 2)); ?> (<?php echo esc_html(intval($stats['pixel_2_success'])); ?> payments)</strong>.
                </div>
            </div>

            <!-- Meta Ads Manager Real-Time Tracking Parameters Card -->
            <div class="trurays-card trurays-ad-routing-card">
                <div class="trurays-card-header">
                    <span class="dashicons dashicons-megaphone"></span>
                    <div>
                        <h3><?php esc_html_e('Meta Ads Manager — Real-Time Campaign & Ad Tracking Setup', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p class="trurays-card-sub"><?php esc_html_e('Paste these tracking parameters into your Meta Ads Manager URL Parameters field to track Campaign Name and Ad Name per payment', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-card-body">
                    <div class="trurays-campaign-url-grid">
                        <div class="trurays-campaign-box">
                            <span class="trurays-badge trurays-badge-pixel-1"><?php esc_html_e('Meta Ad Account 1 Ads', 'trurays-dual-pixel-payment-tracker'); ?></span>
                            <p class="trurays-box-desc">Pixel ID: <code><?php echo esc_html($p1_id ?: 'Not Configured'); ?></code></p>
                            <label for="trurays-meta-params-1"><strong><?php esc_html_e('URL Parameters for Account 1 Ads:', 'trurays-dual-pixel-payment-tracker'); ?></strong></label>
                            <div class="trurays-copy-field">
                                <input type="text" readonly id="trurays-meta-params-1" value="pixel=1&amp;utm_source=meta1&amp;utm_medium=paid_social&amp;utm_campaign={{campaign.name}}&amp;utm_content={{ad.name}}" />
                                <button type="button" class="button button-secondary trurays-copy-field-btn" data-target="#trurays-meta-params-1">
                                    <span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Copy Parameters', 'trurays-dual-pixel-payment-tracker'); ?>
                                </button>
                            </div>
                        </div>

                        <div class="trurays-campaign-box">
                            <span class="trurays-badge trurays-badge-pixel-2"><?php esc_html_e('Meta Ad Account 2 Ads', 'trurays-dual-pixel-payment-tracker'); ?></span>
                            <p class="trurays-box-desc">Pixel ID: <code><?php echo esc_html($p2_id ?: 'Not Configured'); ?></code></p>
                            <label for="trurays-meta-params-2"><strong><?php esc_html_e('URL Parameters for Account 2 Ads:', 'trurays-dual-pixel-payment-tracker'); ?></strong></label>
                            <div class="trurays-copy-field">
                                <input type="text" readonly id="trurays-meta-params-2" value="pixel=2&amp;utm_source=meta2&amp;utm_medium=paid_social&amp;utm_campaign={{campaign.name}}&amp;utm_content={{ad.name}}" />
                                <button type="button" class="button button-secondary trurays-copy-field-btn" data-target="#trurays-meta-params-2">
                                    <span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Copy Parameters', 'trurays-dual-pixel-payment-tracker'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Webhook URL Notice Card -->
            <div class="trurays-card trurays-webhook-banner">
                <div class="trurays-banner-content">
                    <div class="trurays-banner-icon"><span class="dashicons dashicons-rest-api"></span></div>
                    <div>
                        <h3><?php esc_html_e('Your Dedicated Razorpay Webhook URL', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p><?php esc_html_e('Copy this URL into Razorpay Dashboard -> Account & Settings -> Webhooks and select the payment.captured event. You must also configure a Webhook Secret below.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                        <div class="trurays-copy-field">
                            <input type="text" readonly id="trurays-webhook-url-input" value="<?php echo esc_url($webhook_url); ?>" />
                            <button type="button" class="button button-primary" id="trurays-copy-webhook-btn">
                                <span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Copy URL', 'trurays-dual-pixel-payment-tracker'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Settings Form -->
            <form method="post" action="options.php">
                <?php settings_fields('trurays_settings_group'); ?>

                <div class="trurays-cards-row">
                    <!-- Column 1: Meta Account 1 -->
                    <div class="trurays-card">
                        <div class="trurays-card-header">
                            <span class="dashicons dashicons-facebook"></span>
                            <div>
                                <h3><?php esc_html_e('Meta Account 1 (Primary Dataset)', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                                <p class="trurays-card-sub"><?php esc_html_e('Primary Meta dataset for website conversion tracking', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>
                        <div class="trurays-card-body">
                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_1_id"><?php esc_html_e('Meta Pixel / Dataset ID', 'trurays-dual-pixel-payment-tracker'); ?> <span class="trurays-req">*</span></label>
                                <input type="text" id="trurays_meta_pixel_1_id" name="trurays_meta_pixel_1_id" class="regular-text" value="<?php echo esc_attr(get_option('trurays_meta_pixel_1_id', '')); ?>" placeholder="<?php esc_attr_e('Enter your Meta Pixel ID', 'trurays-dual-pixel-payment-tracker'); ?>" required />
                                <p class="description"><?php esc_html_e('Your primary Pixel ID.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>

                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_1_token"><?php esc_html_e('Conversions API Access Token', 'trurays-dual-pixel-payment-tracker'); ?> <span class="trurays-req">*</span></label>
                                <textarea id="trurays_meta_pixel_1_token" name="trurays_meta_pixel_1_token" rows="3" class="large-text code" placeholder="<?php esc_attr_e('Paste your Conversions API Access Token', 'trurays-dual-pixel-payment-tracker'); ?>"><?php echo esc_textarea(get_option('trurays_meta_pixel_1_token', '')); ?></textarea>
                                <p class="description"><?php esc_html_e('Server-side CAPI Token for Account 1.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>

                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_1_test_code"><?php esc_html_e('Test Event Code (Optional)', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <input type="text" id="trurays_meta_pixel_1_test_code" name="trurays_meta_pixel_1_test_code" class="regular-text" value="<?php echo esc_attr(get_option('trurays_meta_pixel_1_test_code', '')); ?>" placeholder="<?php esc_attr_e('Enter your Test Event Code (Optional)', 'trurays-dual-pixel-payment-tracker'); ?>" />
                                <p class="description"><?php esc_html_e('Found under Events Manager -> Test Events.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Column 2: Meta Account 2 (Fully Enabled) -->
                    <div class="trurays-card">
                        <div class="trurays-card-header">
                            <span class="dashicons dashicons-facebook-alt"></span>
                            <div>
                                <h3><?php esc_html_e('Meta Account 2 (Second Account)', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                                <p class="trurays-card-sub"><?php esc_html_e('Independent live tracking for your second Meta Ads account (optional)', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>
                        <div class="trurays-card-body">
                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_2_id"><?php esc_html_e('Second Meta Pixel / Dataset ID', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <input type="text" id="trurays_meta_pixel_2_id" name="trurays_meta_pixel_2_id" class="regular-text" value="<?php echo esc_attr(get_option('trurays_meta_pixel_2_id', '')); ?>" placeholder="<?php esc_attr_e('Enter your Second Meta Pixel ID', 'trurays-dual-pixel-payment-tracker'); ?>" />
                                <p class="description"><?php esc_html_e('Pixel ID for your 2nd Meta Business account.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>

                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_2_token"><?php esc_html_e('Second Account CAPI Access Token', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <textarea id="trurays_meta_pixel_2_token" name="trurays_meta_pixel_2_token" rows="3" class="large-text code" placeholder="<?php esc_attr_e('Paste your Second Account CAPI Access Token', 'trurays-dual-pixel-payment-tracker'); ?>"><?php echo esc_textarea(get_option('trurays_meta_pixel_2_token', '')); ?></textarea>
                                <p class="description"><?php esc_html_e('Server-side CAPI Token for Account 2.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>

                            <div class="trurays-form-group">
                                <label for="trurays_meta_pixel_2_test_code"><?php esc_html_e('Second Test Event Code (Optional)', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <input type="text" id="trurays_meta_pixel_2_test_code" name="trurays_meta_pixel_2_test_code" class="regular-text" value="<?php echo esc_attr(get_option('trurays_meta_pixel_2_test_code', '')); ?>" placeholder="<?php esc_attr_e('Enter your Second Test Event Code (Optional)', 'trurays-dual-pixel-payment-tracker'); ?>" />
                                <p class="description"><?php esc_html_e('Test event code for the second account.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Razorpay & General Settings -->
                <div class="trurays-card">
                    <div class="trurays-card-header">
                        <span class="dashicons dashicons-lock"></span>
                        <div>
                            <h3><?php esc_html_e('Razorpay Webhook & Universal Tracking Configuration', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                            <p class="trurays-card-sub"><?php esc_html_e('Security, event triggers, and checkout attribution setup', 'trurays-dual-pixel-payment-tracker'); ?></p>
                        </div>
                    </div>
                    <div class="trurays-card-body">
                        <div class="trurays-form-row">
                            <div class="trurays-form-group trurays-half-width">
                                <label for="trurays_razorpay_webhook_secret"><?php esc_html_e('Razorpay Webhook Secret', 'trurays-dual-pixel-payment-tracker'); ?> <span class="trurays-req">*</span></label>
                                <input type="password" id="trurays_razorpay_webhook_secret" name="trurays_razorpay_webhook_secret" class="regular-text" value="<?php echo esc_attr(get_option('trurays_razorpay_webhook_secret', '')); ?>" placeholder="Enter Webhook Secret configured in Razorpay" />
                                <p class="description"><?php esc_html_e('Required to verify HMAC SHA-256 webhook signatures from Razorpay.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>

                            <div class="trurays-form-group trurays-half-width">
                                <label for="trurays_event_name"><?php esc_html_e('Conversion Event Name', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <select id="trurays_event_name" name="trurays_event_name">
                                    <option value="Purchase" <?php selected(get_option('trurays_event_name', 'Purchase'), 'Purchase'); ?>>Purchase (Standard for E-commerce / Sales)</option>
                                    <option value="Donate" <?php selected(get_option('trurays_event_name', 'Purchase'), 'Donate'); ?>>Donate (Recommended for Trust / Charity)</option>
                                    <option value="Subscribe" <?php selected(get_option('trurays_event_name', 'Purchase'), 'Subscribe'); ?>>Subscribe</option>
                                    <option value="InitiateCheckout" <?php selected(get_option('trurays_event_name', 'Purchase'), 'InitiateCheckout'); ?>>InitiateCheckout</option>
                                </select>
                                <p class="description"><?php esc_html_e('Standard Meta event sent upon captured payment.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>

                        <div class="trurays-form-row">
                            <div class="trurays-form-group trurays-half-width">
                                <label for="trurays_currency"><?php esc_html_e('Currency', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <input type="text" id="trurays_currency" name="trurays_currency" class="small-text" value="<?php echo esc_attr(get_option('trurays_currency', 'INR')); ?>" />
                                <p class="description"><?php esc_html_e('ISO currency code (Default: INR).', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                            <div class="trurays-form-group trurays-half-width">
                                <label for="trurays_checkout_keywords"><?php esc_html_e('Payment Link & Button Keywords', 'trurays-dual-pixel-payment-tracker'); ?></label>
                                <input type="text" id="trurays_checkout_keywords" name="trurays_checkout_keywords" class="regular-text" value="<?php echo esc_attr(get_option('trurays_checkout_keywords', 'razorpay.com, checkout, pay, buy, order, donate, fees-payment')); ?>" placeholder="e.g. razorpay.com, checkout, pay, buy, order, donate" />
                                <p class="description"><?php esc_html_e('Comma-separated keywords to auto-detect payment links or buttons on your website.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                            </div>
                        </div>

                        <div class="trurays-form-group">
                            <label>
                                <input type="checkbox" name="trurays_enable_browser_pixel" value="1" <?php checked(get_option('trurays_enable_browser_pixel', '1'), '1'); ?> />
                                <strong><?php esc_html_e('Enable Dual Browser Pixel injection (Loads Meta Pixel base code cleanly via wp_enqueue_scripts)', 'trurays-dual-pixel-payment-tracker'); ?></strong>
                            </label>
                        </div>
                    </div>
                    <div class="trurays-card-footer">
                        <?php submit_button(__('Save Tracking Settings', 'trurays-dual-pixel-payment-tracker'), 'primary', 'submit', false); ?>
                    </div>
                </div>
            </form>

            <!-- Diagnostic Live Test Tool -->
            <div class="trurays-card trurays-test-tool-card">
                <div class="trurays-card-header">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <div>
                        <h3><?php esc_html_e('Live Diagnostic — Test Event Transmitter', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p class="trurays-card-sub"><?php esc_html_e('Send a sample conversion event directly to Meta Conversions API without a real payment', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-card-body">
                    <div class="trurays-test-form">
                        <label for="trurays-test-amount"><?php esc_html_e('Amount:', 'trurays-dual-pixel-payment-tracker'); ?></label>
                        <input type="number" id="trurays-test-amount" value="500" min="1" step="1" style="width: 100px;" />
                        <button type="button" class="button button-secondary" id="trurays-btn-test-transmitter">
                            <span class="dashicons dashicons-arrow-right-alt"></span> <?php esc_html_e('Send Test Event', 'trurays-dual-pixel-payment-tracker'); ?>
                        </button>
                        <span class="spinner" id="trurays-test-spinner"></span>
                    </div>
                    <div id="trurays-test-response-wrap" style="display:none; margin-top: 15px;">
                        <h4><?php esc_html_e('Meta CAPI Server Response:', 'trurays-dual-pixel-payment-tracker'); ?></h4>
                        <pre id="trurays-test-response-output" class="trurays-code-box"></pre>
                    </div>
                </div>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render Payments Ledger (Fully Enabled) with CSV Export & Pagination
     */
    public static function render_payments_ledger() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        $filter_status = '';
        $filter_pixel  = 0;
        $search        = '';
        $paged         = 1;

        if (
            isset($_GET['trurays_filter_nonce']) &&
            wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['trurays_filter_nonce'])), 'trurays_ledger_filter')
        ) {
            $filter_status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
            $filter_pixel  = isset($_GET['pixel']) ? intval($_GET['pixel']) : 0;
            $search        = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
            $paged         = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        }

        $limit  = 30;
        $offset = ($paged - 1) * $limit;

        $query_args = [
            'limit'   => $limit,
            'offset'  => $offset,
            'status'  => $filter_status,
            'pixel'   => $filter_pixel,
            'search'  => $search,
            'orderby' => 'created_at',
            'order'   => 'DESC',
        ];

        $payments       = TruRays_Database::get_payments($query_args);
        $total_matching = TruRays_Database::get_payments_count($query_args);
        $total_pages    = max(1, intval(ceil($total_matching / $limit)));

        $export_url = wp_nonce_url(
            admin_url('admin-post.php?action=trurays_export_payments_csv' . ($filter_status ? '&status=' . rawurlencode($filter_status) : '') . ($filter_pixel ? '&pixel=' . intval($filter_pixel) : '') . ($search ? '&search=' . rawurlencode($search) : '')),
            'trurays_export_payments_nonce'
        );
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Payments & Conversion Ledger', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Complete audit trail of captured transactions with real-time Meta Pixel & Ad attribution', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-header-badge">
                    <a href="<?php echo esc_url($export_url); ?>" class="button button-primary" style="display: inline-flex; align-items: center; gap: 6px; background: #008a20; border-color: #00701a; font-weight: 600;">
                        <span class="dashicons dashicons-download" style="margin-top: 2px;"></span> <?php esc_html_e('Export Payments (CSV)', 'trurays-dual-pixel-payment-tracker'); ?>
                    </a>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="trurays-card trurays-filter-bar">
                <form method="get" action="">
                    <input type="hidden" name="page" value="trurays-payments" />
                    <?php wp_nonce_field('trurays_ledger_filter', 'trurays_filter_nonce', false); ?>
                    <div class="trurays-filter-row">
                        <select name="status">
                            <option value=""><?php esc_html_e('All Payment Statuses', 'trurays-dual-pixel-payment-tracker'); ?></option>
                            <option value="captured" <?php selected($filter_status, 'captured'); ?>><?php esc_html_e('Captured', 'trurays-dual-pixel-payment-tracker'); ?></option>
                            <option value="failed" <?php selected($filter_status, 'failed'); ?>><?php esc_html_e('Failed', 'trurays-dual-pixel-payment-tracker'); ?></option>
                        </select>

                        <select name="pixel">
                            <option value="0"><?php esc_html_e('All Meta Accounts', 'trurays-dual-pixel-payment-tracker'); ?></option>
                            <option value="1" <?php selected($filter_pixel, 1); ?>><?php esc_html_e('Meta Account 1', 'trurays-dual-pixel-payment-tracker'); ?></option>
                            <option value="2" <?php selected($filter_pixel, 2); ?>><?php esc_html_e('Meta Account 2', 'trurays-dual-pixel-payment-tracker'); ?></option>
                        </select>

                        <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search payment ID, customer, email, campaign...', 'trurays-dual-pixel-payment-tracker'); ?>" class="regular-text" />
                        <button type="submit" class="button button-secondary"><?php esc_html_e('Filter', 'trurays-dual-pixel-payment-tracker'); ?></button>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=trurays-payments')); ?>" class="button button-link"><?php esc_html_e('Reset', 'trurays-dual-pixel-payment-tracker'); ?></a>
                    </div>
                </form>
            </div>

            <!-- Payments Table -->
            <div class="trurays-card">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Payment ID', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Customer / Payer', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Amount', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Attributed Account', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Campaign & Creative', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Landing Page', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Meta CAPI Sync', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Date & Time', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Actions', 'trurays-dual-pixel-payment-tracker'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payments)) : ?>
                            <tr>
                                <td colspan="9" style="text-align:center; padding: 30px; color: #646970;">
                                    <span class="dashicons dashicons-info" style="font-size: 28px; width: 28px; height: 28px; color: #8c8f94;"></span>
                                    <p><?php esc_html_e('No captured payment transactions recorded yet. Payments received via your Razorpay webhook will appear here automatically.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($payments as $p) : ?>
                                <?php $next_pixel = (intval($p->attributed_pixel) === 2) ? 1 : 2; ?>
                                <tr>
                                    <td><strong><code><?php echo esc_html($p->payment_id); ?></code></strong></td>
                                    <td>
                                        <strong><?php echo esc_html($p->customer_name ?: 'Customer'); ?></strong><br />
                                        <small style="color: #646970;"><?php echo esc_html($p->customer_email ?: $p->customer_phone); ?></small>
                                    </td>
                                    <td>
                                        <span class="trurays-amount"><?php echo esc_html(($p->currency ?: 'INR') . ' ' . number_format($p->payment_amount, 2)); ?></span>
                                    </td>
                                    <td>
                                        <div class="trurays-pixel-cell" data-payment="<?php echo esc_attr($p->payment_id); ?>" data-pixel="<?php echo esc_attr(intval($p->attributed_pixel)); ?>">
                                            <span class="trurays-badge trurays-badge-pixel-<?php echo esc_attr(intval($p->attributed_pixel)); ?>">
                                                Meta <?php echo esc_html(intval($p->attributed_pixel)); ?>
                                            </span>
                                            <button type="button" class="button button-small trurays-switch-btn" title="<?php echo esc_attr('Switch to Meta ' . $next_pixel); ?>" data-target="<?php echo esc_attr($next_pixel); ?>">&#8644;</button>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($p->ad_campaign)) : ?>
                                            <strong><?php echo esc_html($p->ad_campaign); ?></strong><br />
                                            <small style="color: #50575e;">
                                                <?php echo esc_html($p->ad_name ?: 'Ad Creative'); ?>
                                                <?php if (!empty($p->fbclid)) : ?>
                                                    &bull; <code><?php echo esc_html(substr($p->fbclid, 0, 14)); ?>...</code>
                                                <?php endif; ?>
                                            </small>
                                        <?php else : ?>
                                            <small style="color: #8c8f94;"><?php esc_html_e('Direct / Organic', 'trurays-dual-pixel-payment-tracker'); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><code><?php echo esc_html($p->landing_page ?: '/'); ?></code></small></td>
                                    <td>
                                        <?php if ($p->meta_pixel_1_synced || $p->meta_pixel_2_synced) : ?>
                                            <span class="trurays-status-pill trurays-status-synced">&#10004; <?php esc_html_e('Synced', 'trurays-dual-pixel-payment-tracker'); ?></span>
                                        <?php else : ?>
                                            <span class="trurays-status-pill trurays-status-pending">&#9679; <?php esc_html_e('Pending', 'trurays-dual-pixel-payment-tracker'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><?php echo esc_html(date_i18n('d M Y, h:i A', strtotime($p->created_at))); ?></small></td>
                                    <td>
                                        <button type="button" class="button button-small trurays-btn-view-payment" data-id="<?php echo esc_attr($p->payment_id); ?>">
                                            <?php esc_html_e('Details', 'trurays-dual-pixel-payment-tracker'); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php if ($total_pages > 1) : ?>
                    <div class="trurays-pagination">
                        <span>
                            <?php
                            printf(
                                /* translators: 1: current page, 2: total pages, 3: total records */
                                esc_html__('Page %1$d of %2$d (%3$d total payments)', 'trurays-dual-pixel-payment-tracker'),
                                intval($paged),
                                intval($total_pages),
                                intval($total_matching)
                            );
                            ?>
                        </span>
                        <div style="display: flex; gap: 8px;">
                            <?php if ($paged > 1) : ?>
                                <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['page' => 'trurays-payments', 'status' => $filter_status, 'pixel' => $filter_pixel, 's' => $search, 'paged' => $paged - 1], admin_url('admin.php')), 'trurays_ledger_filter', 'trurays_filter_nonce')); ?>">&larr; <?php esc_html_e('Previous', 'trurays-dual-pixel-payment-tracker'); ?></a>
                            <?php endif; ?>
                            <?php if ($paged < $total_pages) : ?>
                                <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['page' => 'trurays-payments', 'status' => $filter_status, 'pixel' => $filter_pixel, 's' => $search, 'paged' => $paged + 1], admin_url('admin.php')), 'trurays_ledger_filter', 'trurays_filter_nonce')); ?>"><?php esc_html_e('Next', 'trurays-dual-pixel-payment-tracker'); ?> &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Payment Details Modal -->
            <div id="trurays-details-modal" class="trurays-modal">
                <div class="trurays-modal-content">
                    <div class="trurays-modal-header">
                        <h3><?php esc_html_e('Payment & Attribution Details', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <button type="button" class="trurays-modal-close" aria-label="<?php esc_attr_e('Close', 'trurays-dual-pixel-payment-tracker'); ?>">&times;</button>
                    </div>
                    <div class="trurays-modal-body" id="trurays-modal-body-content"></div>
                </div>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render Page Analytics & Live URL Inspector with CSV Export
     */
    public static function render_page_analytics() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        $summary = TruRays_Database::get_page_analytics_summary();
        $pages   = TruRays_Database::get_page_analytics();
        $visits  = TruRays_Database::get_recent_page_visits(15);
        $currency = esc_html(get_option('trurays_currency', 'INR'));

        $inspect_url = '';
        if (
            isset($_GET['trurays_inspect_nonce']) &&
            wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['trurays_inspect_nonce'])), 'trurays_page_inspect') &&
            isset($_GET['inspect_url'])
        ) {
            $inspect_url = sanitize_text_field(wp_unslash($_GET['inspect_url']));
        }

        $inspected_page = $inspect_url ? TruRays_Database::get_page_analytics($inspect_url) : null;

        $export_url = wp_nonce_url(
            admin_url('admin-post.php?action=trurays_export_pages_csv'),
            'trurays_export_pages_nonce'
        );
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Real-Time Page Analytics & URL Inspector', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Track live page views, unique visitors, payment button click CTR, and conversion value per URL', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-header-badge">
                    <a href="<?php echo esc_url($export_url); ?>" class="button button-primary" style="display: inline-flex; align-items: center; gap: 6px; background: #008a20; border-color: #00701a; font-weight: 600;">
                        <span class="dashicons dashicons-download" style="margin-top: 2px;"></span> <?php esc_html_e('Export Page Analytics (CSV)', 'trurays-dual-pixel-payment-tracker'); ?>
                    </a>
                </div>
            </div>

            <!-- Live URL Inspector Card -->
            <div class="trurays-card trurays-page-inspector-card" style="border-left: 4px solid #005b8e;">
                <div class="trurays-card-header">
                    <span class="dashicons dashicons-search"></span>
                    <div>
                        <h3><?php esc_html_e('Live URL Inspector', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p class="trurays-card-sub"><?php esc_html_e('Paste any landing page URL or path on your website to inspect its real-time traffic, button clicks, CTR, and revenue', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-card-body">
                    <form method="get" action="">
                        <input type="hidden" name="page" value="trurays-page-analytics" />
                        <?php wp_nonce_field('trurays_page_inspect', 'trurays_inspect_nonce', false); ?>
                        <div class="trurays-url-input-wrap" style="display: flex; gap: 10px;">
                            <input type="text" name="inspect_url" value="<?php echo esc_attr($inspect_url); ?>" placeholder="<?php echo esc_attr(home_url('/landing-page/')); ?>" class="large-text trurays-inspect-input" style="padding: 10px; font-size: 14px;" />
                            <button type="submit" class="button button-primary trurays-inspect-btn" style="white-space: nowrap; padding: 0 20px;">
                                <span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Inspect URL Live', 'trurays-dual-pixel-payment-tracker'); ?>
                            </button>
                        </div>
                    </form>

                    <?php if (!empty($inspect_url)) : ?>
                        <div style="margin-top: 16px; padding: 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;">
                            <?php if ($inspected_page) : ?>
                                <?php
                                $ins_views  = intval($inspected_page->page_views);
                                $ins_clicks = intval($inspected_page->donate_clicks);
                                $ins_ctr    = ($ins_views > 0) ? round(($ins_clicks / $ins_views) * 100, 2) : 0.00;
                                ?>
                                <strong><?php esc_html_e('Inspected Page:', 'trurays-dual-pixel-payment-tracker'); ?></strong>
                                <code><?php echo esc_html($inspected_page->page_url); ?></code> &mdash;
                                Views: <strong><?php echo esc_html(number_format($ins_views)); ?></strong> |
                                Visitors: <strong><?php echo esc_html(number_format(intval($inspected_page->unique_visitors))); ?></strong> |
                                Clicks: <strong><?php echo esc_html(number_format($ins_clicks)); ?></strong> (<?php echo esc_html($ins_ctr); ?>%) |
                                Revenue: <strong><?php echo esc_html($currency . ' ' . number_format($inspected_page->total_donated, 2)); ?></strong>
                            <?php else : ?>
                                <span><?php esc_html_e('No analytics recorded yet for that URL.', 'trurays-dual-pixel-payment-tracker'); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Overall Summary Metric Cards -->
            <div class="trurays-stats-grid">
                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-meta1"><span class="dashicons dashicons-visibility"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Total Page Views', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html(number_format($summary['total_views'])); ?></h2>
                        <small style="color: #646970;"><?php esc_html_e('Total page loads', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-check"><span class="dashicons dashicons-groups"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Unique Visitors', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html(number_format($summary['total_visitors'])); ?></h2>
                        <small style="color: #646970;"><?php esc_html_e('Distinct people / IPs', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-meta2"><span class="dashicons dashicons-share-alt"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Payment Button Clicks', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html(number_format($summary['total_clicks'])); ?></h2>
                        <small style="color: #646970;"><?php esc_html_e('Checkout initiated', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-money"><span class="dashicons dashicons-dashboard"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Click CTR Rate', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html(number_format($summary['overall_ctr'], 2)); ?>%</h2>
                        <small style="color: #646970;"><?php esc_html_e('Views -> Checkout clicks %', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>

                <div class="trurays-card trurays-stat-card">
                    <div class="trurays-stat-icon trurays-icon-money"><span class="dashicons dashicons-money-alt"></span></div>
                    <div class="trurays-stat-info">
                        <span class="trurays-stat-label"><?php esc_html_e('Payments Captured', 'trurays-dual-pixel-payment-tracker'); ?></span>
                        <h2 class="trurays-stat-value"><?php echo esc_html($currency . ' ' . number_format($summary['total_amount'], 2)); ?></h2>
                        <small style="color: #646970;"><?php echo esc_html(intval($summary['total_payments'])); ?> <?php esc_html_e('successful payments', 'trurays-dual-pixel-payment-tracker'); ?></small>
                    </div>
                </div>
            </div>

            <!-- All Tracked Pages Performance Table -->
            <div class="trurays-card">
                <div class="trurays-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h3><?php esc_html_e('All Tracked Landing Pages', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p class="trurays-card-sub"><?php esc_html_e('Real-time performance comparison across all pages on your website', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                    <span class="trurays-pill trurays-pill-active">
                        <?php esc_html_e('Total Tracked Pages:', 'trurays-dual-pixel-payment-tracker'); ?> <?php echo esc_html(count($pages)); ?>
                    </span>
                </div>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Page URL & Title', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Views', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Unique Visitors', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Checkout Clicks', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('CTR', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Revenue', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Meta Traffic Split', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Last Activity', 'trurays-dual-pixel-payment-tracker'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pages)) : ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 30px; color: #646970;">
                                    <p><?php esc_html_e('No page visits recorded yet. As soon as visitors open your landing pages, real-time data will populate here.', 'trurays-dual-pixel-payment-tracker'); ?></p>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($pages as $pg) : ?>
                                <?php
                                $views  = intval($pg->page_views);
                                $clicks = intval($pg->donate_clicks);
                                $ctr    = ($views > 0) ? round(($clicks / $views) * 100, 2) : 0.00;
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html($pg->page_title ?: 'Landing Page'); ?></strong>
                                        <a href="<?php echo esc_url(home_url($pg->page_url)); ?>" target="_blank" rel="noopener" style="text-decoration:none;"><span class="dashicons dashicons-external" style="font-size:14px;"></span></a><br />
                                        <small style="color: #646970;"><code><?php echo esc_html($pg->page_url); ?></code></small>
                                    </td>
                                    <td><strong><?php echo esc_html(number_format($views)); ?></strong></td>
                                    <td><?php echo esc_html(number_format(intval($pg->unique_visitors))); ?></td>
                                    <td><strong><?php echo esc_html(number_format($clicks)); ?></strong></td>
                                    <td><span class="trurays-ctr-badge"><?php echo esc_html($ctr); ?>%</span></td>
                                    <td>
                                        <strong style="color: #008a20;"><?php echo esc_html($currency . ' ' . number_format($pg->total_donated, 2)); ?></strong><br />
                                        <small><?php echo esc_html(intval($pg->donations_count)); ?> <?php esc_html_e('payments', 'trurays-dual-pixel-payment-tracker'); ?></small>
                                    </td>
                                    <td>
                                        <span class="trurays-mini-split">
                                            <span style="color:#1a73e8;">P1: <?php echo esc_html(intval($pg->pixel_1_views)); ?></span> &bull;
                                            <span style="color:#673ab7;">P2: <?php echo esc_html(intval($pg->pixel_2_views)); ?></span>
                                        </span>
                                    </td>
                                    <td><small><?php echo $pg->last_visited_at ? esc_html(human_time_diff(strtotime($pg->last_visited_at)) . ' ago') : 'N/A'; ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Recent Live Activity Feed -->
            <div class="trurays-card">
                <div class="trurays-card-header">
                    <span class="dashicons dashicons-clock"></span>
                    <div>
                        <h3><?php esc_html_e('Recent Live Activity Feed (Page Views & Button Clicks)', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <p class="trurays-card-sub"><?php esc_html_e('Real-time log of the latest events recorded across your website', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Action Type', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Page URL', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Meta Account', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Campaign', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Client IP', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Time', 'trurays-dual-pixel-payment-tracker'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($visits)) : ?>
                            <tr><td colspan="6" style="text-align: center; color: #8c8f94;"><?php esc_html_e('No activity recorded yet.', 'trurays-dual-pixel-payment-tracker'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($visits as $v) : ?>
                                <tr>
                                    <td>
                                        <?php if ($v->action_type === 'click') : ?>
                                            <span class="trurays-pill trurays-pill-active" style="background:#e8f0fe; color:#1a73e8; border-color:#1a73e8;"><?php esc_html_e('Button Click', 'trurays-dual-pixel-payment-tracker'); ?></span>
                                        <?php else : ?>
                                            <span class="trurays-pill" style="background:#f1f3f4; color:#3c4043;"><?php esc_html_e('Page View', 'trurays-dual-pixel-payment-tracker'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo esc_html($v->page_url); ?></code></td>
                                    <td><span class="trurays-badge trurays-badge-pixel-<?php echo esc_attr(intval($v->attributed_pixel)); ?>">Meta <?php echo esc_html(intval($v->attributed_pixel)); ?></span></td>
                                    <td><small><?php echo esc_html($v->campaign ?: 'Direct / Organic'); ?></small></td>
                                    <td><small><?php echo esc_html($v->client_ip ?: 'Anonymized'); ?></small></td>
                                    <td><small><?php echo esc_html(human_time_diff(strtotime($v->created_at)) . ' ago'); ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render Payment Gateways Screen
     */
    public static function render_payment_gateways() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Payment Gateways & Integrations', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Built-in Razorpay integration and separate gateway add-ons available on TruRays.com', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
                <div class="trurays-header-badge">
                    <span class="trurays-pill trurays-pill-active"><?php esc_html_e('Razorpay Active', 'trurays-dual-pixel-payment-tracker'); ?></span>
                </div>
            </div>

            <div class="trurays-gateways-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; margin-top: 20px;">
                <!-- 1. Razorpay (Included & Active) -->
                <div class="trurays-card" style="border-top: 4px solid #005b8e;">
                    <div class="trurays-card-header" style="display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <h3 style="margin: 0; font-size: 18px;">Razorpay Gateway</h3>
                            <p class="trurays-card-sub">Instant India &amp; International Payments</p>
                        </div>
                        <span class="trurays-pill trurays-pill-active" style="background: #e7f7ed; color: #008a20; border-color: #008a20; font-weight: 700;">
                            &#10004; <?php esc_html_e('Included & Active', 'trurays-dual-pixel-payment-tracker'); ?>
                        </span>
                    </div>
                    <div class="trurays-card-body">
                        <p>Fully integrated with HMAC SHA-256 webhook verification. Captures UPI, Debit/Credit Cards, NetBanking, and Wallets with automated Meta CAPI delivery.</p>
                        <ul style="list-style: disc; margin-left: 18px; color: #50575e; font-size: 13px; line-height: 1.6;">
                            <li>Webhook Events: <code>payment.captured</code> &amp; <code>order.paid</code></li>
                            <li>Duplicate webhook protection</li>
                            <li>Real-time ad attribution (UTM &amp; fbclid)</li>
                        </ul>
                    </div>
                    <div class="trurays-card-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=trurays-tracker')); ?>" class="button button-primary">
                            <?php esc_html_e('Configure Razorpay Settings', 'trurays-dual-pixel-payment-tracker'); ?>
                        </a>
                    </div>
                </div>

                <!-- Separate External Add-on Gateways -->
                <?php
                $external_addons = [
                    [
                        'title' => 'Stripe Gateway Add-on',
                        'sub'   => 'Global Card Payments & Subscriptions',
                        'color' => '#635bff',
                        'desc'  => 'Available as a separate PRO add-on plugin on TruRays.com for Stripe Payment Intents, Apple Pay, and Google Pay webhook sync.',
                    ],
                    [
                        'title' => 'PhonePe Gateway Add-on',
                        'sub'   => 'Direct UPI & App Payments in India',
                        'color' => '#5f259f',
                        'desc'  => 'Available as a separate PRO add-on plugin on TruRays.com for PhonePe V2 webhook confirmation and UPI attribution.',
                    ],
                    [
                        'title' => 'Cashfree Gateway Add-on',
                        'sub'   => 'Auto-Collect UPI, Cards & NetBanking',
                        'color' => '#002970',
                        'desc'  => 'Available as a separate PRO add-on plugin on TruRays.com for Cashfree PG webhook synchronization.',
                    ],
                    [
                        'title' => 'PayPal Express Add-on',
                        'sub'   => 'Worldwide PayPal & Cross-Border Checkouts',
                        'color' => '#0079c1',
                        'desc'  => 'Available as a separate PRO add-on plugin on TruRays.com for PayPal webhook synchronization.',
                    ],
                ];
                foreach ($external_addons as $addon) :
                ?>
                    <div class="trurays-card" style="border-top: 4px solid <?php echo esc_attr($addon['color']); ?>;">
                        <div class="trurays-card-header" style="display: flex; justify-content: space-between; align-items: flex-start;">
                            <div>
                                <h3 style="margin: 0; font-size: 18px;"><?php echo esc_html($addon['title']); ?></h3>
                                <p class="trurays-card-sub"><?php echo esc_html($addon['sub']); ?></p>
                            </div>
                            <span class="trurays-pill" style="background: #f0f6fc; color: #005b8e; border: 1px solid #c2e0ff; font-weight: 700;">
                                <?php esc_html_e('Separate Add-on', 'trurays-dual-pixel-payment-tracker'); ?>
                            </span>
                        </div>
                        <div class="trurays-card-body">
                            <p><?php echo esc_html($addon['desc']); ?></p>
                        </div>
                        <div class="trurays-card-footer">
                            <a href="https://trurays.com/" target="_blank" rel="noopener" class="button button-secondary" style="font-weight: 600;">
                                <?php esc_html_e('Learn More at TruRays.com', 'trurays-dual-pixel-payment-tracker'); ?> &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render Webhook Audit Logs
     */
    public static function render_webhook_logs() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB
        $logs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}trurays_webhook_logs ORDER BY created_at DESC LIMIT 50");
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Webhook Audit Logs', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Diagnostic inspector for incoming Razorpay webhook transmissions and CAPI dispatches', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
            </div>

            <div class="trurays-card">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Log ID', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Event Type', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Payment ID', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Status', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('IP Address', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Received At', 'trurays-dual-pixel-payment-tracker'); ?></th>
                            <th><?php esc_html_e('Actions', 'trurays-dual-pixel-payment-tracker'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)) : ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding: 30px; color: #646970;">
                                    <?php esc_html_e('No webhook events logged yet. Once you set up the Webhook in Razorpay, incoming requests will appear here.', 'trurays-dual-pixel-payment-tracker'); ?>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($logs as $l) : ?>
                                <tr>
                                    <td>#<?php echo esc_html($l->id); ?></td>
                                    <td><code><?php echo esc_html($l->event_type); ?></code></td>
                                    <td><strong><?php echo esc_html($l->payment_id ?: 'N/A'); ?></strong></td>
                                    <td>
                                        <span class="trurays-status-pill trurays-status-<?php echo esc_attr($l->status); ?>">
                                            <?php echo esc_html(strtoupper($l->status)); ?>
                                        </span>
                                    </td>
                                    <td><small><?php echo esc_html($l->ip_address ?: 'N/A'); ?></small></td>
                                    <td><small><?php echo esc_html(date_i18n('d M Y, h:i:s A', strtotime($l->created_at))); ?></small></td>
                                    <td>
                                        <button type="button" class="button button-small trurays-btn-view-log" data-id="<?php echo esc_attr($l->id); ?>">
                                            <?php esc_html_e('View JSON', 'trurays-dual-pixel-payment-tracker'); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Webhook Log Details Modal -->
            <div id="trurays-log-modal" class="trurays-modal">
                <div class="trurays-modal-content">
                    <div class="trurays-modal-header">
                        <h3><?php esc_html_e('Webhook Raw Payload Inspector', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                        <button type="button" class="trurays-modal-close" aria-label="<?php esc_attr_e('Close', 'trurays-dual-pixel-payment-tracker'); ?>">&times;</button>
                    </div>
                    <div class="trurays-modal-body" id="trurays-log-modal-content"></div>
                </div>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render Setup Guide
     */
    public static function render_setup_guide() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        $webhook_url = get_rest_url(null, 'trurays-tracker/v1/razorpay-webhook');
        ?>
        <div class="wrap trurays-admin-wrap">
            <div class="trurays-header">
                <div class="trurays-header-title">
                    <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" class="trurays-brand-header-logo" />
                    <div>
                        <h1><?php esc_html_e('TruRays — Quick Setup & Verification Guide', 'trurays-dual-pixel-payment-tracker'); ?></h1>
                        <p class="trurays-subtitle"><?php esc_html_e('Step-by-step instructions to configure Razorpay Webhooks and Dual Meta Conversions API', 'trurays-dual-pixel-payment-tracker'); ?></p>
                    </div>
                </div>
            </div>

            <div class="trurays-guide-grid">
                <div class="trurays-card trurays-guide-step">
                    <div class="trurays-step-badge">1</div>
                    <h3><?php esc_html_e('Configure Dedicated Razorpay Webhook', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                    <ol>
                        <li>Log in to your <strong>Razorpay Dashboard</strong> (<a href="https://dashboard.razorpay.com/" target="_blank" rel="noopener">dashboard.razorpay.com</a>).</li>
                        <li>Navigate to <strong>Account &amp; Settings &rarr; Webhooks</strong> and click <strong>+ Add New Webhook</strong>.</li>
                        <li>Paste your dedicated Webhook URL:
                            <div class="trurays-code-box"><code><?php echo esc_url($webhook_url); ?></code></div>
                        </li>
                        <li>Create a strong Webhook Secret and select <code>payment.captured</code> (and optionally <code>order.paid</code>).</li>
                        <li>Save the webhook in Razorpay, then paste the exact same Webhook Secret in <strong>TruRays Tracking &rarr; Settings</strong>.</li>
                    </ol>
                </div>

                <div class="trurays-card trurays-guide-step">
                    <div class="trurays-step-badge">2</div>
                    <h3><?php esc_html_e('Real-Time Ad Tracking in Meta Ads Manager', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                    <ol>
                        <li>In Meta Ads Manager, edit your ad and scroll down to <strong>Tracking &rarr; URL Parameters</strong>.</li>
                        <li>For ads in <strong>Account 1</strong>, paste:
                            <div class="trurays-code-box"><code>pixel=1&amp;utm_source=meta1&amp;utm_medium=paid&amp;utm_campaign={{campaign.name}}&amp;utm_content={{ad.name}}</code></div>
                        </li>
                        <li>For ads in <strong>Account 2</strong>, paste:
                            <div class="trurays-code-box"><code>pixel=2&amp;utm_source=meta2&amp;utm_medium=paid&amp;utm_campaign={{campaign.name}}&amp;utm_content={{ad.name}}</code></div>
                        </li>
                    </ol>
                </div>

                <div class="trurays-card trurays-guide-step">
                    <div class="trurays-step-badge">3</div>
                    <h3><?php esc_html_e('Generate Meta CAPI Access Tokens', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                    <ol>
                        <li>Log in to <a href="https://business.facebook.com/events_manager2/" target="_blank" rel="noopener">Meta Events Manager</a>.</li>
                        <li>Select your dataset, open <strong>Settings &rarr; Conversions API</strong>, and click <strong>Generate access token</strong>.</li>
                        <li>Paste the token into your Account 1 (and optionally Account 2) field in <strong>TruRays Tracking &rarr; Settings</strong>.</li>
                    </ol>
                </div>

                <div class="trurays-card trurays-guide-step">
                    <div class="trurays-step-badge">4</div>
                    <h3><?php esc_html_e('Duplicate Prevention & Attribution', 'trurays-dual-pixel-payment-tracker'); ?></h3>
                    <ul>
                        <li><strong>Real-Time Attribution:</strong> Each payment is tracked back to the campaign, ad creative, and Facebook Click ID (<code>fbclid</code>) captured on the landing page.</li>
                        <li><strong>Account Isolation:</strong> Transactions are routed strictly to their attributed Meta Ad Account.</li>
                        <li><strong>Duplicate Prevention:</strong> Incoming webhooks check the Razorpay Payment ID against the local ledger so retried webhooks do not send duplicate server CAPI events. Each server event passes the Payment ID as <code>event_id</code> (Meta deduplication pairs events that share both matching <code>event_name</code> and <code>event_id</code>).</li>
                    </ul>
                </div>
            </div>

            <?php self::render_footer(); ?>
        </div>
        <?php
    }

    /**
     * Render TruRays Branding Footer
     */
    public static function render_footer() {
        ?>
        <div class="trurays-admin-footer">
            <div class="trurays-footer-left">
                <img src="<?php echo esc_url(TRURAYS_TRACKER_URL . 'assets/images/trurays-logo.png'); ?>" alt="TruRays" style="height: 38px; width: auto; object-fit: contain;" />
                <div class="trurays-footer-brand-info">
                    <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: #1d2327;">TruRays</h4>
                    <span style="font-size: 12px; color: #646970;">Official Company: <a href="https://trurays.com/" target="_blank" rel="noopener" style="color: #005b8e; font-weight: 700; text-decoration: none;">TruRays</a></span>
                </div>
            </div>
            <div class="trurays-footer-right">
                <ul class="trurays-footer-meta">
                    <li><span class="dashicons dashicons-admin-site" style="color: #005b8e;"></span> <strong>Website:</strong> <a href="https://trurays.com" target="_blank" rel="noopener">www.trurays.com</a></li>
                    <li><span class="dashicons dashicons-email" style="color: #005b8e;"></span> <strong>Support:</strong> <a href="mailto:help@trurays.com">help@trurays.com</a></li>
                </ul>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Send Test Event via Diagnostic Transmitter
     */
    public static function ajax_send_test_event() {
        check_ajax_referer('trurays_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $amount   = isset($_POST['amount']) ? floatval($_POST['amount']) : 500.00;
        $event_id = 'test_trurays_' . time();

        $user_data = [
            'email'      => 'test@example.com',
            'phone'      => '+910000000000',
            'first_name' => 'Test',
            'last_name'  => 'Buyer',
        ];

        $custom_data = [
            'currency'     => get_option('trurays_currency', 'INR'),
            'value'        => $amount,
            'content_name' => 'TruRays Diagnostic Test Event',
        ];

        $results = TruRays_Meta_CAPI::send_event_to_both_accounts(
            get_option('trurays_event_name', 'Purchase'),
            $event_id,
            $user_data,
            $custom_data,
            home_url()
        );

        wp_send_json_success([
            'event_id' => $event_id,
            'amount'   => $amount,
            'results'  => $results,
        ]);
    }

    /**
     * AJAX: Get Payment Details Modal
     */
    public static function ajax_get_payment_details() {
        check_ajax_referer('trurays_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $payment_id = isset($_POST['payment_id']) ? sanitize_text_field(wp_unslash($_POST['payment_id'])) : '';
        $payment    = TruRays_Database::get_payment_by_id($payment_id);

        if (!$payment) {
            wp_send_json_error(['message' => 'Payment not found']);
        }

        wp_send_json_success([
            'payment' => $payment,
        ]);
    }

    /**
     * AJAX: Get Log Details Modal
     */
    public static function ajax_get_log_details() {
        check_ajax_referer('trurays_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        global $wpdb;
        $log_id = isset($_POST['log_id']) ? intval($_POST['log_id']) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB
        $log = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}trurays_webhook_logs WHERE id = %d", $log_id));

        if (!$log) {
            wp_send_json_error(['message' => 'Log not found']);
        }

        wp_send_json_success([
            'log' => $log,
        ]);
    }

    /**
     * AJAX: Switch Payment Pixel Attribution
     */
    public static function ajax_switch_payment_pixel() {
        check_ajax_referer('trurays_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $payment_id = isset($_POST['payment_id']) ? sanitize_text_field(wp_unslash($_POST['payment_id'])) : '';
        $new_pixel  = isset($_POST['target_pixel']) ? intval($_POST['target_pixel']) : 1;

        if (!in_array($new_pixel, [1, 2], true)) {
            wp_send_json_error(['message' => 'Invalid pixel account']);
        }

        TruRays_Database::switch_payment_pixel($payment_id, $new_pixel);
        wp_send_json_success([
            'message'   => 'Pixel attribution updated successfully',
            'new_pixel' => $new_pixel,
            'stats'     => TruRays_Database::get_stats(),
        ]);
    }
}
