/**
 * TruRays Tracker Admin Script
 */
(function($) {
    'use strict';

    function escapeHtml(text) {
        if (text === null || text === undefined) {
            return '';
        }
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function copyInputValue($input, $btn, doneHtml) {
        var val = $input.val() || '';
        var origHtml = $btn.html();

        function showCopied() {
            $btn.html(doneHtml);
            setTimeout(function() {
                $btn.html(origHtml);
            }, 2200);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(val).then(showCopied).catch(function() {
                $input.trigger('select');
                document.execCommand('copy');
                showCopied();
            });
        } else {
            $input.trigger('select');
            document.execCommand('copy');
            showCopied();
        }
    }

    $(document).ready(function() {
        if (typeof window.truraysAdminData === 'undefined') {
            return;
        }

        var ajaxUrl = truraysAdminData.ajax_url;
        var nonce   = truraysAdminData.nonce;

        // 1. Copy Webhook URL to Clipboard.
        $('#trurays-copy-webhook-btn').on('click', function(e) {
            e.preventDefault();
            copyInputValue($('#trurays-webhook-url-input'), $(this), '<span class="dashicons dashicons-yes"></span> Copied to Clipboard!');
        });

        // 2. Generic Copy Field Button (for Campaign URLs).
        $('.trurays-copy-field-btn').on('click', function(e) {
            e.preventDefault();
            var targetSelector = $(this).data('target');
            var $target = $(targetSelector);
            if ($target.length) {
                copyInputValue($target, $(this), '<span class="dashicons dashicons-yes"></span> Copied!');
            }
        });

        // 3. 1-Click Switch Attributed Pixel (Pixel 1 <-> Pixel 2).
        $(document).on('click', '.trurays-switch-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $cell = $btn.closest('.trurays-pixel-cell');
            var paymentId = $cell.data('payment');
            var targetPixel = parseInt($btn.data('target'), 10);

            $btn.prop('disabled', true).text('Updating...');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'trurays_switch_payment_pixel',
                    nonce: nonce,
                    payment_id: paymentId,
                    target_pixel: targetPixel
                },
                success: function(res) {
                    $btn.prop('disabled', false);
                    if (res.success) {
                        var newPixel = parseInt(res.data.new_pixel, 10);
                        $cell.data('pixel', newPixel);

                        if (newPixel === 2) {
                            $cell.html(
                                '<span class="trurays-badge trurays-badge-pixel-2">Meta 2</span> ' +
                                '<button type="button" class="button button-small trurays-switch-btn" title="Switch this payment to Meta 1" data-target="1">&#8644;</button>'
                            );
                        } else {
                            $cell.html(
                                '<span class="trurays-badge trurays-badge-pixel-1">Meta 1</span> ' +
                                '<button type="button" class="button button-small trurays-switch-btn" title="Switch this payment to Meta 2" data-target="2">&#8644;</button>'
                            );
                        }
                    } else {
                        alert('Could not update pixel attribution: ' + (res.data ? res.data.message : 'Unknown error'));
                        $btn.text('⇄');
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text('⇄');
                    alert('Connection error. Please try again.');
                }
            });
        });

        // 4. Live Diagnostic Test Event Transmitter.
        $('#trurays-btn-test-transmitter').on('click', function(e) {
            e.preventDefault();
            var $btn     = $(this);
            var $wrap    = $('#trurays-test-response-wrap');
            var $output  = $('#trurays-test-response-output');
            var $spinner = $('#trurays-test-spinner');
            var amount   = $('#trurays-test-amount').val() || 500;

            $btn.prop('disabled', true);
            $spinner.addClass('is-active');
            $wrap.show();
            $output.text('Connecting to Meta Graph API for Account 1 and Account 2...');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'trurays_send_test_event',
                    nonce: nonce,
                    amount: amount
                },
                success: function(res) {
                    $btn.prop('disabled', false);
                    $spinner.removeClass('is-active');
                    if (res.success) {
                        var html = "=== TRURAYS TEST DISPATCH COMPLETE ===\n\n";
                        html += "Test Event ID: " + res.data.event_id + "\n";
                        html += "Amount: " + res.data.amount + "\n\n";

                        var acc1 = res.data.results.account1 || {};
                        html += "--- META ACCOUNT 1 ---\n";
                        html += "Configured: " + (acc1.enabled ? "Yes" : "No") + "\n";
                        html += "Status: " + (acc1.success ? "SUCCESS (200 OK)" : "FAILED / NOT CONFIGURED") + "\n";
                        if (acc1.fbtrace_id) html += "Meta fbtrace_id: " + acc1.fbtrace_id + "\n";
                        if (acc1.events_received) html += "Events Received: " + acc1.events_received + "\n";
                        if (acc1.response) html += "API Response: " + JSON.stringify(acc1.response) + "\n\n";
                        else if (acc1.message) html += "Notice: " + acc1.message + "\n\n";

                        var acc2 = res.data.results.account2 || {};
                        html += "--- META ACCOUNT 2 ---\n";
                        html += "Configured: " + (acc2.enabled ? "Yes" : "No") + "\n";
                        html += "Status: " + (acc2.success ? "SUCCESS (200 OK)" : "FAILED / NOT CONFIGURED") + "\n";
                        if (acc2.fbtrace_id) html += "Meta fbtrace_id: " + acc2.fbtrace_id + "\n";
                        if (acc2.events_received) html += "Events Received: " + acc2.events_received + "\n";
                        if (acc2.response) html += "API Response: " + JSON.stringify(acc2.response) + "\n";
                        else if (acc2.message) html += "Notice: " + acc2.message + "\n";

                        $output.text(html);
                    } else {
                        $output.text("Error: " + (res.data && res.data.message ? res.data.message : "Request failed"));
                    }
                },
                error: function(xhr, status, error) {
                    $btn.prop('disabled', false);
                    $spinner.removeClass('is-active');
                    $output.text("AJAX Error: " + error);
                }
            });
        });

        // 5. Payment Details Modal.
        $(document).on('click', '.trurays-btn-view-payment', function(e) {
            e.preventDefault();
            var paymentId = $(this).data('id');
            var $modal = $('#trurays-details-modal');
            var $body = $('#trurays-modal-body-content');

            $body.html('<p>Loading details for payment <code>' + escapeHtml(paymentId) + '</code>...</p>');
            $modal.css('display', 'flex').hide().fadeIn(150);

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'trurays_get_payment_details',
                    nonce: nonce,
                    payment_id: paymentId
                },
                success: function(res) {
                    if (res.success && res.data.payment) {
                        var p = res.data.payment;
                        var p1Status = parseInt(p.meta_pixel_1_synced, 10) === 1 ? 'Synced' : 'Not Synced';
                        var p2Status = parseInt(p.meta_pixel_2_synced, 10) === 1 ? 'Synced' : 'Not Synced';
                        var content = '<div class="trurays-details-view">';
                        content += '<p><strong>Payment ID:</strong> <code>' + escapeHtml(p.payment_id) + '</code></p>';
                        content += '<p><strong>Order ID:</strong> ' + escapeHtml(p.order_id || '—') + '</p>';
                        content += '<p><strong>Amount:</strong> ' + escapeHtml(p.payment_amount) + ' (' + escapeHtml(p.currency || 'INR') + ')</p>';
                        content += '<p><strong>Customer Name:</strong> ' + escapeHtml(p.customer_name || 'Customer') + '</p>';
                        content += '<p><strong>Customer Contact:</strong> ' + escapeHtml(p.customer_email || '—') + ' | ' + escapeHtml(p.customer_phone || '—') + '</p>';
                        content += '<p><strong>Payment Method:</strong> ' + escapeHtml(p.payment_method || '—') + '</p>';
                        content += '<p><strong>Attributed Meta Account:</strong> Meta Account ' + escapeHtml(p.attributed_pixel || 1) + '</p>';
                        content += '<p><strong>Ad Campaign:</strong> ' + escapeHtml(p.ad_campaign || 'Direct / Organic') + '</p>';
                        content += '<p><strong>Ad Creative / Content:</strong> ' + escapeHtml(p.ad_name || '—') + '</p>';
                        content += '<p><strong>Traffic Source:</strong> ' + escapeHtml(p.ad_source || '—') + '</p>';
                        if (p.fbclid) {
                            content += '<p><strong>Facebook Click ID (fbclid):</strong> <code>' + escapeHtml(p.fbclid) + '</code></p>';
                        }
                        content += '<p><strong>Landing Page:</strong> <code>' + escapeHtml(p.landing_page || '/') + '</code></p>';
                        content += '<hr/>';
                        content += '<h4>Meta Conversions API (CAPI) Transmission Audit</h4>';
                        content += '<p><strong>Pixel 1 Status:</strong> ' + escapeHtml(p1Status) + '</p>';
                        content += '<div class="trurays-json-dump"><pre>' + escapeHtml(p.meta_response_1 || 'No response recorded') + '</pre></div>';
                        content += '<p><strong>Pixel 2 Status:</strong> ' + escapeHtml(p2Status) + '</p>';
                        content += '<div class="trurays-json-dump"><pre>' + escapeHtml(p.meta_response_2 || 'No response recorded') + '</pre></div>';
                        content += '</div>';
                        $body.html(content);
                    } else {
                        $body.html('<p class="trurays-req">Failed to load details.</p>');
                    }
                },
                error: function() {
                    $body.html('<p class="trurays-req">Error connecting to server.</p>');
                }
            });
        });

        // 6. Webhook Log Details Modal.
        $(document).on('click', '.trurays-btn-view-log', function(e) {
            e.preventDefault();
            var logId = $(this).data('id');
            var $modal = $('#trurays-log-modal');
            var $body = $('#trurays-log-modal-content');

            $body.html('<p>Loading log #' + escapeHtml(logId) + '...</p>');
            $modal.css('display', 'flex').hide().fadeIn(150);

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'trurays_get_log_details',
                    nonce: nonce,
                    log_id: logId
                },
                success: function(res) {
                    if (res.success && res.data.log) {
                        var log = res.data.log;
                        var formattedPayload = log.payload || '';
                        try {
                            formattedPayload = JSON.stringify(JSON.parse(log.payload), null, 2);
                        } catch (err) {}

                        var content = '<div class="trurays-details-view">';
                        content += '<p><strong>Event:</strong> <code>' + escapeHtml(log.event_type) + '</code></p>';
                        content += '<p><strong>Payment ID:</strong> <code>' + escapeHtml(log.payment_id || '—') + '</code></p>';
                        content += '<p><strong>Status:</strong> ' + escapeHtml(String(log.status || '').toUpperCase()) + '</p>';
                        content += '<p><strong>IP Address:</strong> ' + escapeHtml(log.ip_address || 'N/A') + '</p>';
                        if (log.error_message) {
                            content += '<p><strong>Message:</strong> ' + escapeHtml(log.error_message) + '</p>';
                        }
                        content += '<h4>Raw Payload</h4>';
                        content += '<div class="trurays-json-dump"><pre>' + escapeHtml(formattedPayload) + '</pre></div>';
                        content += '</div>';
                        $body.html(content);
                    } else {
                        $body.html('<p class="trurays-req">Failed to load log.</p>');
                    }
                },
                error: function() {
                    $body.html('<p class="trurays-req">Error connecting to server.</p>');
                }
            });
        });

        // Modal close buttons.
        $(document).on('click', '.trurays-modal-close', function() {
            $('.trurays-modal').fadeOut(150);
        });

        // Close on outside click.
        $(window).on('click', function(e) {
            if ($(e.target).hasClass('trurays-modal')) {
                $('.trurays-modal').fadeOut(150);
            }
        });
    });
})(jQuery);
