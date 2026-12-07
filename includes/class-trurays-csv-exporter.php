<?php
/**
 * TruRays CSV & Excel Exporter
 *
 * Handles 1-click export of Payments Ledger and Page Analytics
 * into Excel-ready CSV files with UTF-8 BOM and formula-injection protection.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

class TruRays_CSV_Exporter {

    public static function init() {
        add_action('admin_post_trurays_export_payments_csv', [__CLASS__, 'export_payments_csv']);
        add_action('admin_post_trurays_export_pages_csv', [__CLASS__, 'export_pages_csv']);
    }

    /**
     * Prevent spreadsheet formula injection (=, +, -, @, tab, CR) on CSV cell values.
     *
     * @param mixed $field Raw cell value.
     * @return string Safe CSV-escaped string.
     */
    private static function sanitize_csv_cell($field) {
        $str = strval($field);

        // Prefix formula-trigger characters (including leading whitespace variants) with a single quote.
        if (preg_match('/^[\x00-\x20]*[=+\-@]/', $str) || strpos($str, "\t") === 0 || strpos($str, "\r") === 0) {
            $str = "'" . $str;
        }

        $str = str_replace('"', '""', $str);
        return '"' . $str . '"';
    }

    /**
     * Send CSV content to browser without direct filesystem calls.
     */
    private static function output_csv_download($filename, array $headers, array $rows) {
        if (ob_get_level()) {
            ob_end_clean();
        }

        $safe_filename = sanitize_file_name($filename);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safe_filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // UTF-8 BOM for Microsoft Excel compatibility.
        $csv = chr(0xEF) . chr(0xBB) . chr(0xBF);

        $format_row = function(array $fields) {
            return implode(',', array_map([__CLASS__, 'sanitize_csv_cell'], $fields)) . "\r\n";
        };

        $csv .= $format_row($headers);
        foreach ($rows as $row) {
            $csv .= $format_row($row);
        }

        // Output CSV string directly to HTTP response (each cell is quoted & formula-neutralized).
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $csv;
        exit;
    }

    /**
     * Export Payments Ledger to CSV
     */
    public static function export_payments_csv() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        check_admin_referer('trurays_export_payments_nonce');

        $status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
        $pixel  = isset($_GET['pixel']) ? intval($_GET['pixel']) : 0;
        $search = isset($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : '';

        $payments = TruRays_Database::get_payments([
            'limit'  => 0,
            'status' => $status,
            'pixel'  => $pixel,
            'search' => $search,
        ]);

        $filename = 'trurays-payments-ledger-' . gmdate('Y-m-d-His') . '.csv';

        $headers = [
            'ID',
            'Payment ID',
            'Order ID',
            'Date & Time',
            'Customer Name',
            'Customer Email',
            'Customer Phone',
            'Amount',
            'Currency',
            'Status',
            'Payment Gateway',
            'Attributed Meta Pixel',
            'Ad Campaign Name',
            'Ad Creative Name',
            'Source',
            'FB Click ID (fbclid)',
            'Landing Page URL',
            'Pixel 1 CAPI Synced',
            'Pixel 2 CAPI Synced',
        ];

        $rows = [];
        if (!empty($payments)) {
            foreach ($payments as $p) {
                $rows[] = [
                    $p->id,
                    $p->payment_id,
                    $p->order_id ?: 'N/A',
                    $p->created_at,
                    $p->customer_name ?: 'Anonymous',
                    $p->customer_email ?: 'N/A',
                    $p->customer_phone ?: 'N/A',
                    number_format($p->payment_amount, 2, '.', ''),
                    $p->currency,
                    strtoupper($p->status),
                    strtoupper($p->payment_method),
                    'Meta Account ' . $p->attributed_pixel,
                    $p->ad_campaign ?: 'Direct / Organic',
                    $p->ad_name ?: 'N/A',
                    $p->ad_source ?: 'N/A',
                    $p->fbclid ?: 'N/A',
                    $p->landing_page ?: '/',
                    $p->meta_pixel_1_synced ? 'YES' : 'NO',
                    $p->meta_pixel_2_synced ? 'YES' : 'NO',
                ];
            }
        }

        self::output_csv_download($filename, $headers, $rows);
    }

    /**
     * Export Page Analytics to CSV
     */
    public static function export_pages_csv() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'trurays-dual-pixel-payment-tracker'));
        }

        check_admin_referer('trurays_export_pages_nonce');

        $pages    = TruRays_Database::get_page_analytics();
        $filename = 'trurays-page-analytics-' . gmdate('Y-m-d-His') . '.csv';

        $headers = [
            'Page URL',
            'Page Title',
            'Total Page Views',
            'Unique Visitors',
            'Payment / Checkout Clicks',
            'Click CTR (%)',
            'Total Captured Payments Count',
            'Total Payment Amount',
            'Meta Account 1 Views',
            'Meta Account 2 Views',
            'Last Visited At',
        ];

        $rows = [];
        if (!empty($pages)) {
            foreach ($pages as $pg) {
                $views  = intval($pg->page_views);
                $clicks = intval($pg->donate_clicks);
                $ctr    = ($views > 0) ? round(($clicks / $views) * 100, 2) : 0.00;

                $rows[] = [
                    $pg->page_url,
                    $pg->page_title ?: 'Untitled Page',
                    $views,
                    intval($pg->unique_visitors),
                    $clicks,
                    $ctr . '%',
                    intval($pg->donations_count),
                    number_format($pg->total_donated, 2, '.', ''),
                    intval($pg->pixel_1_views),
                    intval($pg->pixel_2_views),
                    $pg->last_visited_at ?: 'N/A',
                ];
            }
        }

        self::output_csv_download($filename, $headers, $rows);
    }
}
