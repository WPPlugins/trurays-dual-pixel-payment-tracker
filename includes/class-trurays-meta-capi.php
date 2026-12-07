<?php
/**
 * TruRays Meta Conversions API (CAPI) Integration Engine
 *
 * Dispatches server-to-server conversion events directly to Meta Graph API v20.0
 * with SHA-256 hashed customer parameters and dual-pixel routing.
 *
 * @package TruRays_Dual_Meta_Pixel_Tracker
 */

if (!defined('ABSPATH')) {
    exit;
}

class TruRays_Meta_CAPI {

    const GRAPH_API_VERSION = 'v20.0';

    /**
     * Send event to the specified Meta Pixel account (1 or 2)
     */
    public static function send_event_to_account($target_account, $event_name, $event_id, $user_raw, $custom_data, $source_url = '') {
        $results = [
            'account1' => ['enabled' => false, 'success' => false, 'message' => 'Skipped'],
            'account2' => ['enabled' => false, 'success' => false, 'message' => 'Skipped'],
        ];

        $user_data = self::prepare_user_data($user_raw);

        if (intval($target_account) === 2) {
            $pixel_2_id    = trim(get_option('trurays_meta_pixel_2_id', ''));
            $pixel_2_token = trim(get_option('trurays_meta_pixel_2_token', ''));
            $test_code_2   = trim(get_option('trurays_meta_pixel_2_test_code', ''));

            if (!empty($pixel_2_id) && !empty($pixel_2_token)) {
                $results['account2'] = self::dispatch_to_meta(
                    $pixel_2_id,
                    $pixel_2_token,
                    $event_name,
                    $event_id,
                    $user_data,
                    $custom_data,
                    $source_url,
                    $test_code_2
                );
            } else {
                $results['account2']['message'] = empty($pixel_2_id) ? 'Pixel 2 ID missing' : 'Pixel 2 Access Token missing';
            }
        } else {
            $pixel_1_id    = trim(get_option('trurays_meta_pixel_1_id', ''));
            $pixel_1_token = trim(get_option('trurays_meta_pixel_1_token', ''));
            $test_code_1   = trim(get_option('trurays_meta_pixel_1_test_code', ''));

            if (!empty($pixel_1_id) && !empty($pixel_1_token)) {
                $results['account1'] = self::dispatch_to_meta(
                    $pixel_1_id,
                    $pixel_1_token,
                    $event_name,
                    $event_id,
                    $user_data,
                    $custom_data,
                    $source_url,
                    $test_code_1
                );
            } else {
                $results['account1']['message'] = empty($pixel_1_id) ? 'Pixel ID missing' : 'CAPI Access Token missing';
            }
        }

        return $results;
    }

    /**
     * Send event to both configured Meta Pixel accounts (Used for Diagnostic Tool)
     */
    public static function send_event_to_both_accounts($event_name, $event_id, $user_raw, $custom_data, $source_url = '') {
        $results = [
            'account1' => ['enabled' => false, 'success' => false, 'message' => 'Not configured'],
            'account2' => ['enabled' => false, 'success' => false, 'message' => 'Not configured'],
        ];

        $user_data = self::prepare_user_data($user_raw);

        // Account 1.
        $pixel_1_id    = trim(get_option('trurays_meta_pixel_1_id', ''));
        $pixel_1_token = trim(get_option('trurays_meta_pixel_1_token', ''));
        $test_code_1   = trim(get_option('trurays_meta_pixel_1_test_code', ''));

        if (!empty($pixel_1_id) && !empty($pixel_1_token)) {
            $results['account1'] = self::dispatch_to_meta(
                $pixel_1_id,
                $pixel_1_token,
                $event_name,
                $event_id,
                $user_data,
                $custom_data,
                $source_url,
                $test_code_1
            );
        } else {
            $results['account1']['message'] = empty($pixel_1_id) ? 'Pixel ID missing' : 'CAPI Access Token missing';
        }

        // Account 2.
        $pixel_2_id    = trim(get_option('trurays_meta_pixel_2_id', ''));
        $pixel_2_token = trim(get_option('trurays_meta_pixel_2_token', ''));
        $test_code_2   = trim(get_option('trurays_meta_pixel_2_test_code', ''));

        if (!empty($pixel_2_id) && !empty($pixel_2_token)) {
            $results['account2'] = self::dispatch_to_meta(
                $pixel_2_id,
                $pixel_2_token,
                $event_name,
                $event_id,
                $user_data,
                $custom_data,
                $source_url,
                $test_code_2
            );
        } else {
            $results['account2']['message'] = empty($pixel_2_id) ? 'Pixel 2 ID missing' : 'Pixel 2 Access Token missing';
        }

        return $results;
    }

    /**
     * Dispatch HTTP POST to Meta Graph API
     */
    private static function dispatch_to_meta($pixel_id, $token, $event_name, $event_id, $user_data, $custom_data, $source_url, $test_code = '') {
        $endpoint = sprintf('https://graph.facebook.com/%s/%s/events', self::GRAPH_API_VERSION, rawurlencode($pixel_id));

        $event = [
            'event_name'    => $event_name,
            'event_time'    => time(),
            'event_id'      => $event_id,
            'action_source' => 'website',
            'user_data'     => $user_data,
            'custom_data'   => $custom_data,
        ];

        if (!empty($source_url)) {
            $event['event_source_url'] = esc_url_raw($source_url);
        }

        $payload = [
            'data'         => [$event],
            'access_token' => $token,
        ];

        if (!empty($test_code)) {
            $payload['test_event_code'] = $test_code;
        }

        $response = wp_remote_post($endpoint, [
            'timeout' => 15,
            'headers' => [
                'Content-Type' => 'application/json',
                'User-Agent'   => 'TruRays-Tracker/' . TRURAYS_TRACKER_VERSION,
            ],
            'body'    => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            return [
                'enabled' => true,
                'success' => false,
                'message' => $response->get_error_message(),
                'code'    => 0,
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        return [
            'enabled'         => true,
            'success'         => ($code === 200 && !empty($json['events_received'])),
            'message'         => ($code === 200) ? 'Event dispatched successfully' : ($json['error']['message'] ?? 'API Error'),
            'code'            => $code,
            'events_received' => $json['events_received'] ?? 0,
            'fbtrace_id'      => $json['fbtrace_id'] ?? '',
            'response'        => $json,
        ];
    }

    /**
     * Prepare user parameters hashed per Meta requirements
     */
    private static function prepare_user_data($raw) {
        $prepared = [];

        if (!empty($raw['email'])) {
            $clean = strtolower(trim($raw['email']));
            $prepared['em'] = [hash('sha256', $clean)];
        }

        if (!empty($raw['phone'])) {
            $clean = preg_replace('/[^0-9]/', '', $raw['phone']);
            if (strlen($clean) === 10) {
                $clean = '91' . $clean;
            }
            $prepared['ph'] = [hash('sha256', $clean)];
        }

        if (!empty($raw['first_name'])) {
            $prepared['fn'] = [hash('sha256', strtolower(trim($raw['first_name'])))];
        }

        if (!empty($raw['last_name'])) {
            $prepared['ln'] = [hash('sha256', strtolower(trim($raw['last_name'])))];
        }

        if (!empty($raw['client_ip'])) {
            $prepared['client_ip_address'] = sanitize_text_field($raw['client_ip']);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $prepared['client_ip_address'] = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }

        if (!empty($raw['client_user_agent'])) {
            $prepared['client_user_agent'] = sanitize_text_field($raw['client_user_agent']);
        } elseif (!empty($_SERVER['HTTP_USER_AGENT'])) {
            $prepared['client_user_agent'] = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']));
        }

        if (!empty($raw['fbp'])) {
            $prepared['fbp'] = sanitize_text_field($raw['fbp']);
        }

        if (!empty($raw['fbc'])) {
            $prepared['fbc'] = sanitize_text_field($raw['fbc']);
        }

        return $prepared;
    }
}
