<?php
/**
 * TruRays Database Handler
 *
 * Manages database tables, payment logging, real-time attribution,
 * and page analytics for TruRays Dual Meta Pixel & Payment Tracker.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB

class TruRays_Database {

    const DB_VERSION = '1.0.0';

    public static function init() {
        // Run any dynamic hooks if needed.
    }

    /**
     * Create all plugin database tables using dbDelta-compliant SQL.
     */
    public static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // 1. Payments table (Generalized for all industries).
        $table_payments = $wpdb->prefix . 'trurays_payments';
        $sql_payments = "CREATE TABLE {$table_payments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            payment_id varchar(100) NOT NULL,
            order_id varchar(100) DEFAULT NULL,
            customer_name varchar(255) DEFAULT NULL,
            customer_email varchar(255) DEFAULT NULL,
            customer_phone varchar(50) DEFAULT NULL,
            payment_amount decimal(10,2) NOT NULL DEFAULT '0.00',
            currency varchar(10) NOT NULL DEFAULT 'INR',
            status varchar(50) NOT NULL DEFAULT 'captured',
            payment_method varchar(50) DEFAULT 'razorpay',
            attributed_pixel tinyint(1) NOT NULL DEFAULT 1,
            ad_campaign varchar(255) DEFAULT NULL,
            ad_name varchar(255) DEFAULT NULL,
            ad_source varchar(100) DEFAULT NULL,
            fbclid varchar(255) DEFAULT NULL,
            landing_page varchar(500) DEFAULT NULL,
            meta_pixel_1_synced tinyint(1) NOT NULL DEFAULT 0,
            meta_pixel_2_synced tinyint(1) NOT NULL DEFAULT 0,
            meta_response_1 longtext DEFAULT NULL,
            meta_response_2 longtext DEFAULT NULL,
            raw_payload longtext DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY payment_id (payment_id),
            KEY order_id (order_id),
            KEY customer_email (customer_email(191)),
            KEY status (status),
            KEY created_at (created_at),
            KEY attributed_pixel (attributed_pixel)
        ) {$charset_collate};";

        // 2. Webhook Logs table.
        $table_webhooks = $wpdb->prefix . 'trurays_webhook_logs';
        $sql_webhooks = "CREATE TABLE {$table_webhooks} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_type varchar(100) NOT NULL,
            payment_id varchar(100) DEFAULT NULL,
            order_id varchar(100) DEFAULT NULL,
            payload longtext NOT NULL,
            headers text DEFAULT NULL,
            status varchar(50) NOT NULL DEFAULT 'received',
            error_message text DEFAULT NULL,
            ip_address varchar(50) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY payment_id (payment_id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        // 3. Visitor Attribution session cache.
        $table_attribs = $wpdb->prefix . 'trurays_visitor_attributions';
        $sql_attribs = "CREATE TABLE {$table_attribs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            client_ip varchar(60) NOT NULL,
            attributed_pixel tinyint(1) NOT NULL DEFAULT 1,
            ad_campaign varchar(255) DEFAULT NULL,
            ad_name varchar(255) DEFAULT NULL,
            ad_source varchar(100) DEFAULT NULL,
            fbclid varchar(255) DEFAULT NULL,
            landing_page varchar(500) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY client_ip (client_ip),
            KEY created_at (created_at)
        ) {$charset_collate};";

        // 4. Page Analytics aggregate metrics table.
        $table_page_analytics = $wpdb->prefix . 'trurays_page_analytics';
        $sql_page_analytics = "CREATE TABLE {$table_page_analytics} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_url varchar(500) NOT NULL,
            page_title varchar(255) DEFAULT NULL,
            page_views bigint(20) unsigned NOT NULL DEFAULT 0,
            unique_visitors bigint(20) unsigned NOT NULL DEFAULT 0,
            donate_clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            donations_count bigint(20) unsigned NOT NULL DEFAULT 0,
            total_donated decimal(12,2) NOT NULL DEFAULT '0.00',
            pixel_1_views bigint(20) unsigned NOT NULL DEFAULT 0,
            pixel_2_views bigint(20) unsigned NOT NULL DEFAULT 0,
            last_visited_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY page_url (page_url(191)),
            KEY page_views (page_views),
            KEY total_donated (total_donated)
        ) {$charset_collate};";

        // 5. Page Visits Log table.
        $table_visits = $wpdb->prefix . 'trurays_page_visits_log';
        $sql_visits = "CREATE TABLE {$table_visits} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_url varchar(500) NOT NULL,
            client_ip varchar(60) DEFAULT NULL,
            user_agent varchar(500) DEFAULT NULL,
            referrer varchar(500) DEFAULT NULL,
            attributed_pixel tinyint(1) NOT NULL DEFAULT 1,
            campaign varchar(255) DEFAULT NULL,
            action_type varchar(50) NOT NULL DEFAULT 'view',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY page_url (page_url(191)),
            KEY client_ip (client_ip),
            KEY action_type (action_type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_payments);
        dbDelta($sql_webhooks);
        dbDelta($sql_attribs);
        dbDelta($sql_page_analytics);
        dbDelta($sql_visits);

        // Verify all tables were created before recording DB version.
        $required_tables = [
            $table_payments,
            $table_webhooks,
            $table_attribs,
            $table_page_analytics,
            $table_visits,
        ];

        $all_created = true;
        foreach ($required_tables as $table_name) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
            if ($found !== $table_name) {
                $all_created = false;
                break;
            }
        }

        if ($all_created) {
            update_option('trurays_db_version', self::DB_VERSION);
        }
    }

    /**
     * Record a captured payment
     */
    public static function record_payment($data) {
        global $wpdb;
        $table = $wpdb->prefix . 'trurays_payments';

        $defaults = [
            'payment_id'          => '',
            'order_id'            => null,
            'customer_name'       => '',
            'customer_email'      => '',
            'customer_phone'      => '',
            'payment_amount'      => 0.00,
            'currency'            => 'INR',
            'status'              => 'captured',
            'payment_method'      => 'razorpay',
            'attributed_pixel'    => 1,
            'ad_campaign'         => null,
            'ad_name'             => null,
            'ad_source'           => null,
            'fbclid'              => null,
            'landing_page'        => null,
            'meta_pixel_1_synced' => 0,
            'meta_pixel_2_synced' => 0,
            'meta_response_1'     => null,
            'meta_response_2'     => null,
            'raw_payload'         => null,
            'created_at'          => current_time('mysql'),
        ];

        $insert_data = wp_parse_args($data, $defaults);

        $existing = self::get_payment_by_id($insert_data['payment_id']);
        if ($existing) {
            $wpdb->update(
                $table,
                $insert_data,
                ['payment_id' => $insert_data['payment_id']]
            );
            return $existing->id;
        }

        $result = $wpdb->insert($table, $insert_data);
        return $result ? $wpdb->insert_id : false;
    }

    /**
     * Get payment by Payment ID
     */
    public static function get_payment_by_id($payment_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}trurays_payments WHERE payment_id = %s",
            $payment_id
        ));
    }

    /**
     * Build WHERE clause and params for payment queries
     */
    private static function build_payments_where($args) {
        global $wpdb;
        $where = ['1=1'];
        $params = [];

        if (!empty($args['status'])) {
            $where[] = 'status = %s';
            $params[] = $args['status'];
        }

        if (!empty($args['pixel'])) {
            $where[] = 'attributed_pixel = %d';
            $params[] = intval($args['pixel']);
        }

        if (!empty($args['search'])) {
            $search_like = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[] = '(payment_id LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s OR customer_phone LIKE %s OR ad_campaign LIKE %s)';
            $params[] = $search_like;
            $params[] = $search_like;
            $params[] = $search_like;
            $params[] = $search_like;
            $params[] = $search_like;
        }

        return [
            'clause' => implode(' AND ', $where),
            'params' => $params,
        ];
    }

    /**
     * Get all payments with optional filtering and pagination
     */
    public static function get_payments($args = []) {
        global $wpdb;

        $defaults = [
            'limit'   => 30,
            'offset'  => 0,
            'status'  => '',
            'search'  => '',
            'pixel'   => 0,
            'orderby' => 'created_at',
            'order'   => 'DESC',
        ];

        $args = wp_parse_args($args, $defaults);
        $where_data = self::build_payments_where($args);
        $where_clause = $where_data['clause'];
        $params = $where_data['params'];

        $allowed_orderby = ['id', 'created_at', 'payment_amount', 'status', 'attributed_pixel'];
        $orderby_col = in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'created_at';
        $order_dir = strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sql = "SELECT * FROM {$wpdb->prefix}trurays_payments WHERE {$where_clause} ORDER BY {$orderby_col} {$order_dir}";

        if (intval($args['limit']) > 0) {
            $sql .= ' LIMIT %d OFFSET %d';
            $params[] = intval($args['limit']);
            $params[] = intval($args['offset']);
        }

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            return $wpdb->get_results($wpdb->prepare($sql, $params));
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results($sql);
    }

    /**
     * Get count of payments matching optional filters
     */
    public static function get_payments_count($args = []) {
        global $wpdb;

        $where_data = self::build_payments_where($args);
        $where_clause = $where_data['clause'];
        $params = $where_data['params'];

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sql = "SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE {$where_clause}";

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            return intval($wpdb->get_var($wpdb->prepare($sql, $params)));
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return intval($wpdb->get_var($sql));
    }

    /**
     * Get aggregate statistics
     */
    public static function get_stats() {
        global $wpdb;

        $total_amount = $wpdb->get_var("SELECT COALESCE(SUM(payment_amount), 0) FROM {$wpdb->prefix}trurays_payments WHERE status = 'captured'");
        $total_count  = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE status = 'captured'");

        $p1_count  = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE attributed_pixel = 1 AND status = 'captured'");
        $p1_amount = $wpdb->get_var("SELECT COALESCE(SUM(payment_amount), 0) FROM {$wpdb->prefix}trurays_payments WHERE attributed_pixel = 1 AND status = 'captured'");

        $p2_count  = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE attributed_pixel = 2 AND status = 'captured'");
        $p2_amount = $wpdb->get_var("SELECT COALESCE(SUM(payment_amount), 0) FROM {$wpdb->prefix}trurays_payments WHERE attributed_pixel = 2 AND status = 'captured'");

        $p1_synced = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE meta_pixel_1_synced = 1");
        $p2_synced = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_payments WHERE meta_pixel_2_synced = 1");

        return [
            'total_amount'        => floatval($total_amount),
            'successful_payments' => intval($total_count),
            'pixel_1_amount'      => floatval($p1_amount),
            'pixel_1_success'     => intval($p1_count),
            'pixel_2_amount'      => floatval($p2_amount),
            'pixel_2_success'     => intval($p2_count),
            'pixel_1_synced'      => intval($p1_synced),
            'pixel_2_synced'      => intval($p2_synced),
        ];
    }

    /**
     * Switch attributed pixel for a payment
     */
    public static function switch_payment_pixel($payment_id, $new_pixel) {
        global $wpdb;
        $table = $wpdb->prefix . 'trurays_payments';
        return $wpdb->update(
            $table,
            ['attributed_pixel' => intval($new_pixel)],
            ['payment_id' => $payment_id]
        );
    }

    /**
     * Track live page view
     */
    public static function track_page_view($url, $title = '', $ip = '', $ua = '', $referrer = '', $pixel = 1, $campaign = '') {
        global $wpdb;
        $url = self::normalize_page_url($url);
        if (empty($url)) {
            return false;
        }

        $analytics_table = $wpdb->prefix . 'trurays_page_analytics';
        $visits_table    = $wpdb->prefix . 'trurays_page_visits_log';
        $now             = current_time('mysql');

        // Log the visit event.
        $wpdb->insert($visits_table, [
            'page_url'         => $url,
            'client_ip'        => $ip,
            'user_agent'       => substr($ua, 0, 500),
            'referrer'         => substr($referrer, 0, 500),
            'attributed_pixel' => intval($pixel) === 2 ? 2 : 1,
            'campaign'         => substr($campaign, 0, 255),
            'action_type'      => 'view',
            'created_at'       => $now,
        ]);

        // Check if unique visitor today.
        $is_unique = true;
        if (!empty($ip)) {
            $prior_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}trurays_page_visits_log WHERE page_url = %s AND client_ip = %s AND action_type = 'view' AND created_at >= DATE_SUB(%s, INTERVAL 24 HOUR) AND id != %d",
                $url,
                $ip,
                $now,
                $wpdb->insert_id
            ));
            if (intval($prior_count) > 0) {
                $is_unique = false;
            }
        }

        $p1_inc     = (intval($pixel) === 1) ? 1 : 0;
        $p2_inc     = (intval($pixel) === 2) ? 1 : 0;
        $unique_inc = $is_unique ? 1 : 0;

        $existing = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}trurays_page_analytics WHERE page_url = %s", $url));
        if ($existing) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}trurays_page_analytics SET
                    page_views = page_views + 1,
                    unique_visitors = unique_visitors + %d,
                    pixel_1_views = pixel_1_views + %d,
                    pixel_2_views = pixel_2_views + %d,
                    last_visited_at = %s,
                    page_title = CASE WHEN %s != '' THEN %s ELSE page_title END
                WHERE id = %d",
                $unique_inc,
                $p1_inc,
                $p2_inc,
                $now,
                $title,
                $title,
                $existing->id
            ));
        } else {
            $wpdb->insert($analytics_table, [
                'page_url'        => $url,
                'page_title'      => $title,
                'page_views'      => 1,
                'unique_visitors' => 1,
                'pixel_1_views'   => $p1_inc,
                'pixel_2_views'   => $p2_inc,
                'last_visited_at' => $now,
                'created_at'      => $now,
            ]);
        }

        return true;
    }

    /**
     * Track live checkout/button click
     */
    public static function track_page_click($url, $button_text = '', $ip = '', $pixel = 1) {
        global $wpdb;
        $url = self::normalize_page_url($url);
        if (empty($url)) {
            return false;
        }

        $visits_table = $wpdb->prefix . 'trurays_page_visits_log';
        $now          = current_time('mysql');

        $wpdb->insert($visits_table, [
            'page_url'         => $url,
            'client_ip'        => $ip,
            'user_agent'       => substr($button_text, 0, 500),
            'attributed_pixel' => intval($pixel) === 2 ? 2 : 1,
            'action_type'      => 'click',
            'created_at'       => $now,
        ]);

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}trurays_page_analytics SET donate_clicks = donate_clicks + 1 WHERE page_url = %s",
            $url
        ));

        return true;
    }

    /**
     * Track successful payment from a landing page
     */
    public static function track_page_payment($url, $amount = 0.00) {
        global $wpdb;
        $url = self::normalize_page_url($url);
        if (empty($url)) {
            return false;
        }

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}trurays_page_analytics SET
                donations_count = donations_count + 1,
                total_donated = total_donated + %f
            WHERE page_url = %s",
            floatval($amount),
            $url
        ));

        return true;
    }

    /**
     * Get Page Analytics data
     */
    public static function get_page_analytics($url = '') {
        global $wpdb;

        if (!empty($url)) {
            $norm = self::normalize_page_url($url);
            return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}trurays_page_analytics WHERE page_url = %s", $norm));
        }

        return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}trurays_page_analytics ORDER BY page_views DESC");
    }

    /**
     * Get total count of all tracked pages
     */
    public static function get_total_tracked_pages_count() {
        global $wpdb;
        return intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}trurays_page_analytics"));
    }

    /**
     * Get summary metrics for Page Analytics
     */
    public static function get_page_analytics_summary() {
        global $wpdb;

        $row = $wpdb->get_row("SELECT
            COALESCE(SUM(page_views), 0) AS total_views,
            COALESCE(SUM(unique_visitors), 0) AS total_visitors,
            COALESCE(SUM(donate_clicks), 0) AS total_clicks,
            COALESCE(SUM(donations_count), 0) AS total_payments,
            COALESCE(SUM(total_donated), 0) AS total_amount,
            COUNT(*) AS total_pages
        FROM {$wpdb->prefix}trurays_page_analytics");

        if (!$row) {
            return [
                'total_views'    => 0,
                'total_visitors' => 0,
                'total_clicks'   => 0,
                'total_payments' => 0,
                'total_amount'   => 0.00,
                'total_pages'    => 0,
                'overall_ctr'    => 0.00,
            ];
        }

        $views  = intval($row->total_views);
        $clicks = intval($row->total_clicks);
        $ctr    = ($views > 0) ? round(($clicks / $views) * 100, 2) : 0.00;

        return [
            'total_views'    => $views,
            'total_visitors' => intval($row->total_visitors),
            'total_clicks'   => $clicks,
            'total_payments' => intval($row->total_payments),
            'total_amount'   => floatval($row->total_amount),
            'total_pages'    => intval($row->total_pages),
            'overall_ctr'    => $ctr,
        ];
    }

    /**
     * Get recent page activity feed
     */
    public static function get_recent_page_visits($limit = 15) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}trurays_page_visits_log ORDER BY created_at DESC LIMIT %d",
            intval($limit)
        ));
    }

    /**
     * Log webhook payload
     */
    public static function log_webhook($event_type, $payload, $status = 'received', $payment_id = null, $order_id = null, $error_msg = null) {
        global $wpdb;
        $table = $wpdb->prefix . 'trurays_webhook_logs';

        $headers = function_exists('getallheaders') ? getallheaders() : [];

        return $wpdb->insert($table, [
            'event_type'    => $event_type,
            'payment_id'    => $payment_id,
            'order_id'      => $order_id,
            'payload'       => is_array($payload) ? wp_json_encode($payload) : $payload,
            'headers'       => wp_json_encode($headers),
            'status'        => $status,
            'error_message' => $error_msg,
            'ip_address'    => sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')),
            'created_at'    => current_time('mysql'),
        ]);
    }

    /**
     * Normalize page URLs
     */
    public static function normalize_page_url($raw_url) {
        if (empty($raw_url)) {
            return '';
        }
        $parsed = wp_parse_url($raw_url);
        $path = !empty($parsed['path']) ? $parsed['path'] : $raw_url;
        $path = '/' . ltrim($path, '/');
        if (strlen($path) > 1) {
            $path = rtrim($path, '/') . '/';
        }
        return sanitize_text_field($path);
    }
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB
