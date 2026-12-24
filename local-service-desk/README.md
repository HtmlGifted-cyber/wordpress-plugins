=== Local Service Desk ===
Contributors: htmlgifted-cyber
Tags: service business, quote, leads, service area, follow-up
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local service listings and private opt-in quote inquiries with manual follow-up.

== Description ==
List public service areas and services and accept a minimal name, contact method and brief. No payments, uploads, automated outreach, tracking or third-party service. This plugin is intended for ordinary non-medical local services, not sensitive submissions.

== Installation ==
Upload the plugin ZIP, activate, visit Service Desk, fill public service area and services, then enable. Place [local_service_desk] on a page. Configure a site privacy policy and use HTTPS. Exclude the form page from full-page caching if it makes WordPress nonces expire. The owner must handle customer communication manually.

== Privacy ==
Quote information is held in a separate private WordPress table accessible from the admin menu only to users with manage_options permission. The form has no public retrieval endpoint. Explicit opt-in required; avoid addresses, health details, payment or other sensitive information. Retention is configurable from 7–365 days (default 90), with daily WP-Cron expiry and manual purge, plus individual deletion. WordPress privacy export/erase tools support email contacts; phone-only requests require manual lookup/deletion. Deactivation keeps records, uninstall removes this site's table and settings. Backups may retain data independently. A short-lived keyed hash of the server-observed IP may be used for rate limiting; no raw IP is stored by this plugin. The honeypot/nonce/approximate rate limit do not guarantee exclusion of bots. Host logs and page analytics are outside plugin control.

== Changelog ==
= 1.0.0 =
Initial release by Jeremy A. Henry / HtmlGifted-cyber.
