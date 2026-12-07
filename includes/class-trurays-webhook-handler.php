<?php
/**
 * TruRays Razorpay Webhook Handler
 *
 * Listens for incoming Razorpay webhooks, enforces HMAC SHA-256 signature verification,
 * logs transactions, and triggers automated Meta CAPI dispatches.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

class TruRays_Webhook_Handler {

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_webhook_routes']);
    }

    /**
     * Register REST API routes
     */
    public static function register_webhook_routes() {
        register_rest_route('trurays-tracker/v1', '/razorpay-webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_razorpay_webhook'],
            'permission_callback' => [__CLASS__, 'verify_webhook_signature'],
        ]);
    }

    /**
     * Fail-closed permission callback verifying Razorpay HMAC SHA-256 webhook signature.
     *
     * Rejects all requests when the webhook secret is unconfigured or the signature is missing/invalid.
     *
     * @param WP_REST_Request $request Incoming REST request.
     * @return true|WP_Error
     */
    public static function verify_webhook_signature(WP_REST_Request $request) {
        $secret = trim(strval(get_option('trurays_razorpay_webhook_secret', '')));
        if (empty($secret)) {
            TruRays_Database::log_webhook('error', $request->get_body(), 'failed', null, null, 'Webhook secret is not configured.');
            return new WP_Error(
                'trurays_webhook_unconfigured',
                __('Razorpay webhook secret is not configured.', 'trurays-dual-pixel-payment-tracker'),
                ['status' => 403]
            );
        }

        $signature = $request->get_header('x_razorpay_signature');
        if (empty($signature)) {
            TruRays_Database::log_webhook('error', $request->get_body(), 'failed', null, null, 'Missing X-Razorpay-Signature header.');
            return new WP_Error(
                'trurays_missing_signature',
                __('Missing X-Razorpay-Signature header.', 'trurays-dual-pixel-payment-tracker'),
                ['status' => 403]
            );
        }

        $expected_sig = hash_hmac('sha256', $request->get_body(), $secret);
        if (!hash_equals($expected_sig, $signature)) {
            TruRays_Database::log_webhook('error', $request->get_body(), 'failed', null, null, 'Invalid X-Razorpay-Signature.');
            return new WP_Error(
                'trurays_invalid_signature',
                __('Invalid webhook signature.', 'trurays-dual-pixel-payment-tracker'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Handle incoming verified Razorpay webhook request
     */
    public static function handle_razorpay_webhook(WP_REST_Request $request) {
        $raw_body = $request->get_body();
        $payload  = json_decode($raw_body, true);

        if (!is_array($payload) || empty($payload['event'])) {
            return new WP_REST_Response(['message' => 'Invalid JSON payload'], 400);
        }

        $event = sanitize_text_field($payload['event']);

        // Process payment.captured or order.paid.
        if ($event === 'payment.captured' || $event === 'order.paid') {
            return self::process_captured_payment($payload, $raw_body);
        }

        TruRays_Database::log_webhook($event, $raw_body, 'ignored');
        return new WP_REST_Response(['message' => 'Event received and ignored'], 200);
    }

    /**
     * Process captured payment payload
     */
    private static function process_captured_payment($payload, $raw_body) {
        $entity = $payload['payload']['payment']['entity'] ?? [];
        if (empty($entity) || empty($entity['id'])) {
            return new WP_REST_Response(['message' => 'Payment entity missing'], 400);
        }

        $payment_id     = sanitize_text_field($entity['id']);
        $order_id       = sanitize_text_field($entity['order_id'] ?? '');
        $amount_paise   = intval($entity['amount'] ?? 0);
        $amount_rupees  = round($amount_paise / 100, 2);
        $currency       = sanitize_text_field($entity['currency'] ?? 'INR');
        $customer_email = sanitize_email($entity['email'] ?? '');
        $customer_phone = sanitize_text_field($entity['contact'] ?? '');
        $notes          = is_array($entity['notes'] ?? null) ? $entity['notes'] : [];
        $method         = sanitize_text_field($entity['method'] ?? 'razorpay');

        $customer_name = '';
        if (!empty($notes['name'])) {
            $customer_name = sanitize_text_field($notes['name']);
        } elseif (!empty($notes['customer_name'])) {
            $customer_name = sanitize_text_field($notes['customer_name']);
        } elseif (!empty($entity['description'])) {
            $customer_name = sanitize_text_field($entity['description']);
        }

        // Attribution variables.
        $attributed_pixel = 1;
        $ad_campaign      = '';
        $ad_name          = '';
        $ad_source        = '';
        $fbclid           = !empty($notes['fbclid']) ? sanitize_text_field($notes['fbclid']) : '';
        $landing_page     = !empty($notes['landing_page']) ? sanitize_text_field($notes['landing_page']) : '/';

        if (!empty($notes)) {
            if (!empty($notes['pixel'])) {
                $attributed_pixel = intval($notes['pixel']) === 2 ? 2 : 1;
            } elseif (!empty($notes['pixel_id'])) {
                $saved_p2 = trim(get_option('trurays_meta_pixel_2_id', ''));
                if ($saved_p2 && strpos(strval($notes['pixel_id']), $saved_p2) !== false) {
                    $attributed_pixel = 2;
                }
            }

            if (!empty($notes['campaign'])) {
                $ad_campaign = sanitize_text_field($notes['campaign']);
            }
            if (!empty($notes['ad_name'])) {
                $ad_name = sanitize_text_field($notes['ad_name']);
            }
            if (!empty($notes['source'])) {
                $ad_source = sanitize_text_field($notes['source']);
            }
        }

        // Duplicate prevention check for the attributed pixel.
        $existing = TruRays_Database::get_payment_by_id($payment_id);
        $already_synced = $existing && $existing->status === 'captured' && (
            ($attributed_pixel === 1 && intval($existing->meta_pixel_1_synced) === 1) ||
            ($attributed_pixel === 2 && intval($existing->meta_pixel_2_synced) === 1)
        );
        if ($already_synced) {
            return new WP_REST_Response(['message' => 'Payment already processed and deduplicated'], 200);
        }

        // Send Server CAPI Event.
        $event_name = get_option('trurays_event_name', 'Purchase');
        $user_raw = [
            'email' => $customer_email,
            'phone' => $customer_phone,
            'name'  => $customer_name,
        ];

        $custom_data = [
            'currency'         => $currency,
            'value'            => $amount_rupees,
            'content_name'     => $ad_campaign ? ('Campaign: ' . $ad_campaign) : 'Online Payment',
            'attributed_pixel' => 'Meta Account ' . $attributed_pixel,
            'payment_id'       => $payment_id,
        ];

        $capi_results = TruRays_Meta_CAPI::send_event_to_account(
            $attributed_pixel,
            $event_name,
            $payment_id,
            $user_raw,
            $custom_data,
            home_url($landing_page)
        );

        $p1_synced = ($attributed_pixel === 1 && !empty($capi_results['account1']['success'])) ? 1 : 0;
        $p2_synced = ($attributed_pixel === 2 && !empty($capi_results['account2']['success'])) ? 1 : 0;

        // Record in Database.
        TruRays_Database::record_payment([
            'payment_id'          => $payment_id,
            'order_id'            => $order_id,
            'customer_name'       => $customer_name,
            'customer_email'      => $customer_email,
            'customer_phone'      => $customer_phone,
            'payment_amount'      => $amount_rupees,
            'currency'            => $currency,
            'status'              => 'captured',
            'payment_method'      => $method,
            'attributed_pixel'    => $attributed_pixel,
            'ad_campaign'         => $ad_campaign,
            'ad_name'             => $ad_name,
            'ad_source'           => $ad_source,
            'fbclid'              => $fbclid,
            'landing_page'        => $landing_page,
            'meta_pixel_1_synced' => $p1_synced,
            'meta_pixel_2_synced' => $p2_synced,
            'meta_response_1'     => wp_json_encode($capi_results['account1']),
            'meta_response_2'     => wp_json_encode($capi_results['account2']),
            'raw_payload'         => $raw_body,
        ]);

        // Track page payment in Page Analytics.
        TruRays_Database::track_page_payment($landing_page, $amount_rupees);

        // Log webhook audit.
        TruRays_Database::log_webhook('payment.captured', $raw_body, 'processed', $payment_id, $order_id);

        return new WP_REST_Response([
            'status'     => 'success',
            'payment_id' => $payment_id,
            'amount'     => $amount_rupees,
            'pixel'      => $attributed_pixel,
            'capi_sync'  => $capi_results,
        ], 200);
    }
}
