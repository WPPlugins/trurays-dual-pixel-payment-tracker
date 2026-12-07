=== TruRays – Dual Pixel & Payment Tracker for Meta & Razorpay ===
Contributors: dparinshi
Donate link: https://trurays.com/trurays-dual-pixel-payment-tracker
Tags: meta pixel, conversions api, capi, razorpay, tracking
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Real-time payment & conversion tracking for WordPress with Meta Pixel, Conversions API (CAPI), Razorpay webhooks, and live page analytics.

== Description ==

**TruRays – Dual Pixel & Payment Tracker for Meta & Razorpay** is a conversion tracking and ad attribution plugin built for businesses, e-commerce stores, educators, SaaS platforms, consultants, and organizations running Meta Ads with Razorpay payment processing.

Browser-only pixels often miss conversion events due to browser ad blockers, Safari ITP, iOS privacy restrictions, and network dropouts. TruRays pairs **Browser Meta Pixels** (`PageView` and `InitiateCheckout`) with **Server-Side Meta Conversions API (CAPI)** triggered instantaneously upon cryptographically verified Razorpay payment capture webhooks.

### Key Features

* **Multi-Industry Universal Tracking:** Tracks payments for E-commerce, Digital Products, Online Courses, Subscriptions, Services, and Donations.
* **Dual Meta Pixel & Dataset Support:** Configure up to two independent Meta Pixel IDs and CAPI Access Tokens on a single website, with 1-to-1 traffic and payment attribution per ad account.
* **Server-Side Meta Conversions API (CAPI):** Sends server-to-server conversion events (`Purchase`, `Donate`, `Subscribe`, or `InitiateCheckout`) to Meta Graph API when Razorpay captures a payment.
* **Razorpay Webhook Integration:** Real-time REST API webhook listener (`payment.captured` and `order.paid`) with mandatory HMAC SHA-256 signature verification (`X-Razorpay-Signature`).
* **Real-Time Ad Attribution:** Automatically captures URL tracking parameters (`pixel`, `utm_campaign`, `utm_content`, `utm_source`, and `fbclid`) and carries them through checkout links to payment attribution.
* **Real-Time Page Analytics & Live URL Inspector:** Inspect any landing page URL in real-time to monitor Page Views, Unique Visitors, Checkout Button Clicks, Click-Through Rate (CTR), and captured payment totals.
* **Duplicate Prevention:** Checks Razorpay Payment IDs against the local payment ledger to avoid duplicate CAPI transmissions on retried webhooks, and sends the Payment ID as `event_id`.
* **One-Click CSV Export:** Export full Payments Ledger and Page Analytics reports to Excel-compatible UTF-8 CSV files.
* **Privacy Conscious:** Customer email, phone, first name, and last name are normalized and hashed with SHA-256 before transmission to Meta CAPI.

*Disclaimer: TruRays is an independent plugin developed by Dhruvaanshi P (trurays.com) and is not affiliated with, endorsed by, or officially connected to Meta Platforms, Inc. or Razorpay Software Private Limited.*

== Installation ==

### Automatic Installation
1. Log in to your WordPress Dashboard.
2. Go to **Plugins &rarr; Add New**.
3. Search for **TruRays – Dual Pixel & Payment Tracker for Meta & Razorpay**.
4. Click **Install Now** and then **Activate**.

### Manual Installation
1. Download the `trurays-dual-pixel-payment-tracker.zip` file.
2. In your WordPress admin, go to **Plugins &rarr; Add New &rarr; Upload Plugin**.
3. Choose the ZIP file and click **Install Now**.
4. Click **Activate Plugin**.

### Configuration (Quick Setup)
1. In your WordPress dashboard, navigate to **TruRays Tracking &rarr; Settings**.
2. Enter your **Meta Pixel / Dataset ID** and **Conversions API Access Token** for Account 1 (and optionally Account 2).
3. Copy your **Dedicated Razorpay Webhook URL** displayed on the Settings page.
4. Log in to your **Razorpay Dashboard &rarr; Account & Settings &rarr; Webhooks**, add a new webhook with your URL, create a Webhook Secret, and select **`payment.captured`** (and optionally **`order.paid`**).
5. Enter that exact **Razorpay Webhook Secret** in the plugin settings and click **Save Tracking Settings**. (For security, incoming webhooks require a configured secret and valid HMAC signature.)
6. Optionally copy the Meta Ads Manager URL Parameters shown on the dashboard into your Meta Ads tracking setup.

== External Services ==

This plugin relies on external third-party services to deliver browser pixel tracking, server-side conversion tracking, and payment webhook processing:

1. **Meta Pixel & Meta Graph API (Meta Platforms, Inc.)**
* **Service URLs:** https://graph.facebook.com/ and https://connect.facebook.net/en_US/fbevents.js (and https://www.facebook.com/tr for `<noscript>` pixel fallback)
* **Purpose:** Loads the browser Meta Pixel (when enabled in settings) for `PageView` and `InitiateCheckout` tracking, and sends server-to-server conversion events (`Purchase`, `Donate`, `Subscribe`, or `InitiateCheckout`) via Meta Conversions API (CAPI) when payments are captured.
* **Data Transmitted:** Event timestamp, event name, payment value, currency, `event_id`, source URL, SHA-256 hashed customer parameters (email, phone, first name, last name, if available), client IP address, user agent, and Facebook Click ID (`fbclid`).
* **Meta Terms of Service:** https://www.facebook.com/legal/terms
* **Meta Data Policy:** https://www.facebook.com/about/privacy

2. **Razorpay Payment Gateway (Razorpay Software Private Limited)**
* **Service URL:** https://razorpay.com/
* **Purpose:** Receives real-time payment webhook notifications (`payment.captured`, `order.paid`) to record captured payments and verify cryptographic HMAC SHA-256 signatures.
* **Data Processed:** Razorpay payment ID, order ID, payment amount, currency, customer contact details, custom notes (`pixel`, `campaign`, `ad_name`, `source`, `fbclid`, `landing_page`), and payment status.
* **Razorpay Terms:** https://razorpay.com/terms/
* **Razorpay Privacy Policy:** https://razorpay.com/privacy/

== Frequently Asked Questions ==

= Does this support single Meta Pixel setups? =
Yes. If you only have one Meta Ad account, simply fill in the Account 1 fields and leave Account 2 blank.

= Can I export my payments and page analytics to CSV? =
Yes, one-click CSV export is included for both the Payments Ledger and Page Analytics tables.

= Is this plugin compatible with WooCommerce, Elementor, and custom buttons? =
Yes. It automatically detects and binds to WooCommerce checkout links, Elementor buttons, Razorpay Payment Buttons, and standard HTML buttons matching your configured checkout keywords.

= How does event deduplication work? =
First, the plugin checks each incoming Razorpay `payment_id` against the local database ledger so duplicate webhook deliveries never send duplicate CAPI conversion events to Meta. Second, every server-side CAPI event includes the unique Razorpay `payment_id` as its `event_id`. In Meta Conversions API, deduplication matches events that share **both the same `event_name` and the same `event_id`** — therefore the browser `InitiateCheckout` event and the server `Purchase` event are tracked as distinct funnel steps (`InitiateCheckout` -> `Purchase`), while duplicate `Purchase` deliveries are prevented by `event_id` and local ledger checks.

= Why does my Razorpay webhook return a 403 error? =
For security, the webhook endpoint rejects requests unless a **Razorpay Webhook Secret** is saved in **TruRays Tracking &rarr; Settings** and the incoming `X-Razorpay-Signature` header matches the HMAC SHA-256 signature of the payload.

== Screenshots ==

1. **TruRays Dashboard:** Overview showing total captured conversions, real-time sync rates for Pixel 1 & Pixel 2, and dedicated Razorpay Webhook URL.
2. **Payments & Conversion Ledger:** Complete audit trail with attributed ad campaigns and CSV export.
3. **Real-Time Page Analytics:** Live URL Inspector tracking page views, unique visitors, and button click CTR.
4. **Payment Gateways Screen:** Razorpay integration overview and separate add-on ecosystem information.
5. **Webhook Inspector:** Raw JSON payload viewer for troubleshooting webhook transmissions.

== Changelog ==

= 1.0.0 =
* Initial public release on WordPress.org by Dhruvaanshi P.
* Universal multi-industry payment tracking for Razorpay.
* Dual Meta Pixel & Conversions API (CAPI) real-time synchronization.
* Real-time campaign, ad creative, and fbclid attribution tracking.
* Built-in Live Page Analytics, URL Inspector, and CSV exports.
* Fail-closed HMAC SHA-256 webhook verification and diagnostic test transmitter.
