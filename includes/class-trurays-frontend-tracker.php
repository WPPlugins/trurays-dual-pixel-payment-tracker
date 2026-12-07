<?php
/**
 * TruRays Frontend Real-Time Tracker
 *
 * Enqueues Dual Browser Meta Pixels cleanly, tracks real-time landing page views,
 * detects payment button clicks across all industries, and stores UTM parameters.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

class TruRays_Frontend_Tracker {

    public static function init() {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_tracking_scripts']);
        add_action('wp_footer', [__CLASS__, 'render_noscript_pixel']);

        // AJAX handlers for real-time frontend tracking.
        add_action('wp_ajax_trurays_track_page_view', [__CLASS__, 'ajax_track_page_view']);
        add_action('wp_ajax_nopriv_trurays_track_page_view', [__CLASS__, 'ajax_track_page_view']);

        add_action('wp_ajax_trurays_track_page_click', [__CLASS__, 'ajax_track_page_click']);
        add_action('wp_ajax_nopriv_trurays_track_page_click', [__CLASS__, 'ajax_track_page_click']);

        add_action('wp_ajax_trurays_log_attribution', [__CLASS__, 'ajax_log_attribution']);
        add_action('wp_ajax_nopriv_trurays_log_attribution', [__CLASS__, 'ajax_log_attribution']);
    }

    /**
     * AJAX: Track live page view
     */
    public static function ajax_track_page_view() {
        check_ajax_referer('trurays_frontend_nonce', 'nonce');

        $url      = !empty($_POST['page_url']) ? sanitize_text_field(wp_unslash($_POST['page_url'])) : '';
        $title    = !empty($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
        $referrer = !empty($_POST['referrer']) ? sanitize_text_field(wp_unslash($_POST['referrer'])) : '';
        $pixel    = !empty($_POST['pixel']) ? intval($_POST['pixel']) : 1;
        $campaign = !empty($_POST['campaign']) ? sanitize_text_field(wp_unslash($_POST['campaign'])) : '';

        $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
        $ua = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''));

        TruRays_Database::track_page_view($url, $title, $ip, $ua, $referrer, $pixel, $campaign);
        wp_send_json_success(['tracked' => true]);
    }

    /**
     * AJAX: Track live checkout / payment button click
     */
    public static function ajax_track_page_click() {
        check_ajax_referer('trurays_frontend_nonce', 'nonce');

        $url         = !empty($_POST['page_url']) ? sanitize_text_field(wp_unslash($_POST['page_url'])) : '';
        $button_text = !empty($_POST['button_text']) ? sanitize_text_field(wp_unslash($_POST['button_text'])) : '';
        $pixel       = !empty($_POST['pixel']) ? intval($_POST['pixel']) : 1;
        $ip          = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));

        TruRays_Database::track_page_click($url, $button_text, $ip, $pixel);
        wp_send_json_success(['clicked' => true]);
    }

    /**
     * AJAX: Log visitor attribution
     */
    public static function ajax_log_attribution() {
        check_ajax_referer('trurays_frontend_nonce', 'nonce');

        global $wpdb;
        $table = $wpdb->prefix . 'trurays_visitor_attributions';

        $ip           = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
        $pixel        = !empty($_POST['pixel']) ? intval($_POST['pixel']) : 1;
        $campaign     = !empty($_POST['campaign']) ? sanitize_text_field(wp_unslash($_POST['campaign'])) : null;
        $ad_name      = !empty($_POST['ad_name']) ? sanitize_text_field(wp_unslash($_POST['ad_name'])) : null;
        $source       = !empty($_POST['source']) ? sanitize_text_field(wp_unslash($_POST['source'])) : null;
        $fbclid       = !empty($_POST['fbclid']) ? sanitize_text_field(wp_unslash($_POST['fbclid'])) : null;
        $landing_page = !empty($_POST['landing_page']) ? sanitize_text_field(wp_unslash($_POST['landing_page'])) : null;

        if (!empty($ip)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}trurays_visitor_attributions WHERE client_ip = %s ORDER BY created_at DESC LIMIT 1",
                $ip
            ));
            if ($existing) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB
                $wpdb->update($table, [
                    'attributed_pixel' => $pixel,
                    'ad_campaign'      => $campaign,
                    'ad_name'          => $ad_name,
                    'ad_source'        => $source,
                    'fbclid'           => $fbclid,
                    'landing_page'     => $landing_page,
                ], ['id' => $existing]);
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB
                $wpdb->insert($table, [
                    'client_ip'        => $ip,
                    'attributed_pixel' => $pixel,
                    'ad_campaign'      => $campaign,
                    'ad_name'          => $ad_name,
                    'ad_source'        => $source,
                    'fbclid'           => $fbclid,
                    'landing_page'     => $landing_page,
                ]);
            }
        }

        wp_send_json_success(['logged' => true]);
    }

    /**
     * Enqueue Dual Meta Pixel inline script cleanly via wp_add_inline_script() and frontend JS.
     */
    public static function enqueue_tracking_scripts() {
        if (!get_option('trurays_enable_browser_pixel', '1')) {
            return;
        }

        $pixel_1_id = trim(strval(get_option('trurays_meta_pixel_1_id', '')));
        $pixel_2_id = trim(strval(get_option('trurays_meta_pixel_2_id', '')));

        if (!empty($pixel_1_id) || !empty($pixel_2_id)) {
            $inline_js  = "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?";
            $inline_js .= "n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;";
            $inline_js .= "n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;";
            $inline_js .= "t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');\n";

            if (!empty($pixel_1_id)) {
                $inline_js .= "fbq('init', '" . esc_js($pixel_1_id) . "');\n";
            }
            if (!empty($pixel_2_id)) {
                $inline_js .= "fbq('init', '" . esc_js($pixel_2_id) . "');\n";
            }
            $inline_js .= "fbq('track', 'PageView');";

            wp_register_script('trurays-meta-pixel', '', [], TRURAYS_TRACKER_VERSION, false);
            wp_enqueue_script('trurays-meta-pixel');
            wp_add_inline_script('trurays-meta-pixel', $inline_js);
        }

        $raw_keywords = get_option('trurays_checkout_keywords', 'razorpay.com, checkout, pay, buy, order, donate, fees-payment');
        $keywords     = array_values(array_filter(array_map('trim', explode(',', $raw_keywords))));

        $cookie_pixel = isset($_COOKIE['trurays_attributed_pixel']) ? intval(wp_unslash($_COOKIE['trurays_attributed_pixel'])) : 0;
        $campaign     = isset($_COOKIE['trurays_utm_campaign']) ? sanitize_text_field(wp_unslash($_COOKIE['trurays_utm_campaign'])) : '';
        $ad_name      = isset($_COOKIE['trurays_ad_name']) ? sanitize_text_field(wp_unslash($_COOKIE['trurays_ad_name'])) : '';
        $fbclid       = isset($_COOKIE['trurays_fbclid']) ? sanitize_text_field(wp_unslash($_COOKIE['trurays_fbclid'])) : '';

        wp_enqueue_script(
            'trurays-frontend-tracker',
            TRURAYS_TRACKER_URL . 'assets/js/frontend-tracker.js',
            ['jquery'],
            TRURAYS_TRACKER_VERSION,
            true
        );

        wp_localize_script('trurays-frontend-tracker', 'truraysTrackerData', [
            'pixel1_id'         => $pixel_1_id,
            'pixel2_id'         => $pixel_2_id,
            'attributed_pixel'  => $cookie_pixel ? $cookie_pixel : 1,
            'campaign'          => $campaign,
            'ad_name'           => $ad_name,
            'fbclid'            => $fbclid,
            'current_page_url'  => !empty($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '',
            'checkout_keywords' => $keywords,
            'currency'          => get_option('trurays_currency', 'INR'),
            'ajax_url'          => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('trurays_frontend_nonce'),
        ]);
    }

    /**
     * Output non-script fallback pixel images in footer when browser pixel is enabled.
     */
    public static function render_noscript_pixel() {
        if (!get_option('trurays_enable_browser_pixel', '1')) {
            return;
        }

        $pixel_1_id = trim(strval(get_option('trurays_meta_pixel_1_id', '')));
        $pixel_2_id = trim(strval(get_option('trurays_meta_pixel_2_id', '')));

        if (empty($pixel_1_id) && empty($pixel_2_id)) {
            return;
        }
        ?>
        <noscript>
            <?php if (!empty($pixel_1_id)) : ?>
                <img height="1" width="1" hidden alt="" src="<?php echo esc_url('https://www.facebook.com/tr?id=' . rawurlencode($pixel_1_id) . '&ev=PageView&noscript=1'); ?>" />
            <?php endif; ?>
            <?php if (!empty($pixel_2_id)) : ?>
                <img height="1" width="1" hidden alt="" src="<?php echo esc_url('https://www.facebook.com/tr?id=' . rawurlencode($pixel_2_id) . '&ev=PageView&noscript=1'); ?>" />
            <?php endif; ?>
        </noscript>
        <?php
    }
}
