/**
 * TruRays Universal Frontend Tracker
 * Tracks Meta Ad parameters, Dual Pixels, Page Analytics,
 * and Payment / Checkout button clicks across all industries.
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        if (typeof window.truraysTrackerData === 'undefined') {
            return;
        }

        var pixel1 = truraysTrackerData.pixel1_id || '';
        var pixel2 = truraysTrackerData.pixel2_id || '';
        var currency = truraysTrackerData.currency || 'INR';
        var keywords = truraysTrackerData.checkout_keywords || ['razorpay.com', 'checkout', 'pay', 'buy', 'order', 'donate'];
        var currentPath = window.location.pathname || '/';
        var lastFiredAt = 0;

        // 1. Detect Real-Time Ad Parameters from URL query parameters.
        var urlParams = new URLSearchParams(window.location.search);

        var activePixel = 0;
        var campaign = urlParams.get('utm_campaign') || urlParams.get('campaign') || '';
        var adName   = urlParams.get('utm_content') || urlParams.get('ad_name') || urlParams.get('ad') || '';
        var source   = urlParams.get('utm_source') || urlParams.get('src') || '';
        var fbclid   = urlParams.get('fbclid') || '';

        // Check explicit pixel parameter or UTM source.
        if (urlParams.get('pixel') === '2' || (source && source.toLowerCase().indexOf('meta2') !== -1) || (source && source.toLowerCase().indexOf('pixel2') !== -1)) {
            activePixel = 2;
        } else if (urlParams.get('pixel') === '1' || (source && source.toLowerCase().indexOf('meta1') !== -1) || (source && source.toLowerCase().indexOf('pixel1') !== -1)) {
            activePixel = 1;
        } else {
            var storedPixel = localStorage.getItem('trurays_attributed_pixel');
            if (storedPixel === '1' || storedPixel === '2') {
                activePixel = parseInt(storedPixel, 10);
            } else if (truraysTrackerData.attributed_pixel) {
                activePixel = parseInt(truraysTrackerData.attributed_pixel, 10);
            } else {
                activePixel = 1;
            }
        }

        if (!campaign) {
            campaign = localStorage.getItem('trurays_utm_campaign') || truraysTrackerData.campaign || '';
        }
        if (!adName) {
            adName = localStorage.getItem('trurays_ad_name') || truraysTrackerData.ad_name || '';
        }
        if (!fbclid) {
            fbclid = localStorage.getItem('trurays_fbclid') || truraysTrackerData.fbclid || '';
        }

        // Persist in localStorage and 30-day cookies.
        localStorage.setItem('trurays_attributed_pixel', activePixel);
        document.cookie = "trurays_attributed_pixel=" + activePixel + ";path=/;max-age=" + (30 * 86400) + ";SameSite=Lax";

        if (campaign) {
            localStorage.setItem('trurays_utm_campaign', campaign);
            document.cookie = "trurays_utm_campaign=" + encodeURIComponent(campaign) + ";path=/;max-age=" + (30 * 86400) + ";SameSite=Lax";
        }
        if (adName) {
            localStorage.setItem('trurays_ad_name', adName);
            document.cookie = "trurays_ad_name=" + encodeURIComponent(adName) + ";path=/;max-age=" + (30 * 86400) + ";SameSite=Lax";
        }
        if (fbclid) {
            localStorage.setItem('trurays_fbclid', fbclid);
            document.cookie = "trurays_fbclid=" + encodeURIComponent(fbclid) + ";path=/;max-age=" + (30 * 86400) + ";SameSite=Lax";
        }

        // 2. Real-Time Page View Tracking for this exact URL.
        if (truraysTrackerData.ajax_url && truraysTrackerData.nonce) {
            var trackerNonce = truraysTrackerData.nonce;
            $.post(truraysTrackerData.ajax_url, {
                action: 'trurays_track_page_view',
                nonce: trackerNonce,
                page_url: currentPath,
                page_title: document.title || '',
                referrer: document.referrer || '',
                pixel: activePixel,
                campaign: campaign
            }).catch(function() {});

            $.post(truraysTrackerData.ajax_url, {
                action: 'trurays_log_attribution',
                nonce: trackerNonce,
                pixel: activePixel,
                campaign: campaign,
                ad_name: adName,
                source: source || 'direct',
                fbclid: fbclid,
                landing_page: currentPath
            }).catch(function() {});
        }

        // Helper: Fire InitiateCheckout strictly on the attributed configured pixel.
        function fireInitiateCheckout(destinationUrl) {
            var now = Date.now();
            if (now - lastFiredAt < 800) {
                return;
            }
            lastFiredAt = now;

            if (typeof window.fbq !== 'function') {
                return;
            }

            var targetPixelId = (activePixel === 2 && pixel2) ? pixel2 : pixel1;
            if (!targetPixelId) {
                return;
            }

            var eventParams = {
                currency: currency,
                content_name: campaign ? ('Ad Campaign: ' + campaign) : 'Payment Checkout',
                destination_url: destinationUrl || window.location.href,
                attributed_account: 'Meta Account ' + activePixel,
                ad_campaign: campaign,
                ad_name: adName,
                landing_page: currentPath
            };

            try {
                fbq('trackSingle', targetPixelId, 'InitiateCheckout', eventParams);
            } catch (e) {
                fbq('track', 'InitiateCheckout', eventParams);
            }

            try {
                sessionStorage.setItem('trurays_last_checkout_time', now);
                sessionStorage.setItem('trurays_last_destination', destinationUrl);
                sessionStorage.setItem('trurays_attributed_pixel', activePixel);
                sessionStorage.setItem('trurays_campaign', campaign);
                sessionStorage.setItem('trurays_ad_name', adName);
                sessionStorage.setItem('trurays_landing_page', currentPath);
            } catch (e) {}
        }

        // Helper: Append tracking parameters to external payment URL.
        function appendTrackingParams(originalUrl) {
            if (!originalUrl || originalUrl.indexOf('javascript:') === 0 || originalUrl.indexOf('#') === 0) {
                return originalUrl;
            }
            try {
                var urlObj = new URL(originalUrl, window.location.origin);
                urlObj.searchParams.set('notes[pixel]', activePixel);
                urlObj.searchParams.set('pixel', activePixel);

                if (campaign) {
                    urlObj.searchParams.set('notes[campaign]', campaign);
                }
                if (adName) {
                    urlObj.searchParams.set('notes[ad_name]', adName);
                }
                if (source) {
                    urlObj.searchParams.set('notes[source]', source);
                }
                if (fbclid) {
                    urlObj.searchParams.set('notes[fbclid]', fbclid);
                }
                urlObj.searchParams.set('notes[landing_page]', currentPath);

                return urlObj.toString();
            } catch (e) {
                var separator = originalUrl.indexOf('?') !== -1 ? '&' : '?';
                var query = 'notes%5Bpixel%5D=' + activePixel + '&pixel=' + activePixel;
                if (campaign) query += '&notes%5Bcampaign%5D=' + encodeURIComponent(campaign);
                if (adName) query += '&notes%5Bad_name%5D=' + encodeURIComponent(adName);
                if (fbclid) query += '&notes%5Bfbclid%5D=' + encodeURIComponent(fbclid);
                query += '&notes%5Blanding_page%5D=' + encodeURIComponent(currentPath);
                return originalUrl + separator + query;
            }
        }

        // 3. Multi-Industry Click Detection for all Payment / Buy / Checkout / Donate buttons.
        $(document).on('click', 'a, button, input[type="submit"], [role="button"]', function() {
            var $el = $(this);
            var $link = $el.is('a') ? $el : $el.closest('a');
            var rawHref = ($link.length ? $link.attr('href') : $el.attr('href')) || '';
            var href = rawHref.toLowerCase();
            var text = ($el.text() || $el.val() || '').toLowerCase().trim();

            var matchesPaymentUrl = false;
            for (var i = 0; i < keywords.length; i++) {
                var kw = String(keywords[i]).toLowerCase().trim();
                if (kw && href.indexOf(kw) !== -1) {
                    matchesPaymentUrl = true;
                    break;
                }
            }

            var isPayButton = (
                text === 'buy now' || text === 'pay now' ||
                text === 'order now' || text === 'checkout' ||
                text === 'enroll now' || text === 'subscribe' ||
                text === 'donate' || text === 'donate now' ||
                text === 'book now' || text === 'get now' ||
                text.indexOf('pay') !== -1 || text.indexOf('buy') !== -1 ||
                text.indexOf('order') !== -1 || text.indexOf('checkout') !== -1 ||
                text.indexOf('enroll') !== -1 || text.indexOf('donate') !== -1
            );

            if (matchesPaymentUrl || isPayButton) {
                if (truraysTrackerData.ajax_url && truraysTrackerData.nonce) {
                    $.post(truraysTrackerData.ajax_url, {
                        action: 'trurays_track_page_click',
                        nonce: truraysTrackerData.nonce,
                        page_url: currentPath,
                        button_text: text || 'Checkout Button',
                        pixel: activePixel
                    }).catch(function() {});
                }

                if ($link.length && matchesPaymentUrl && rawHref) {
                    var updatedHref = appendTrackingParams(rawHref);
                    $link.attr('href', updatedHref);
                }

                fireInitiateCheckout(rawHref || window.location.href);
            }
        });
    });
})(jQuery);
