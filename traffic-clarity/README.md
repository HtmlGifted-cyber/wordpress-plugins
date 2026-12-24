# Traffic Clarity 1.0.0
A standalone WordPress plugin by **Jeremy A. Henry / HtmlGifted-cyber**. [Source repository](https://github.com/HtmlGifted-cyber/wordpress-plugins). GPL-2.0-or-later.

Traffic Clarity measures **traffic signals**, not people. It separates claimed crawler and automation requests from unclassified origin requests, and separately reports browser loads, likely-human engagement and optional goal clicks. It complements, rather than replaces, SEO analysis and analytics.

## Install and configure
1. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload the installable Traffic-Clarity-1.0.0.zip (or place the `traffic-clarity` folder inside `wp-content/plugins`).
2. Activate and open **Tools → Traffic Clarity**. It starts **paused**.
3. Review the site's privacy/consent requirements, select additional published public pages to measure, choose retention (default 90 days), and enable collection. Public regular posts and homepage are included by default when enabled.
4. Optional: enable goal clicks and use WordPress's Additional CSS Class(es) field to mark specific calls to action with `traffic-clarity-goal`. One goal signal per page load; this does not measure completed sales, payment, or cross-page attribution.
5. See totals and source-category breakdown over 7 or 30 UTC days. Use the settings to pause collection anytime.

Requires WordPress 6.4+, PHP 7.4+. Tested WordPress 7.2 / PHP 8.3.37 in isolated WordPress Playground. Activate per site, not network-wide.

## What the dashboard means
**Origin request signals** count eligible page GET requests seen by WordPress:
- **Claimed crawler:** recognized, self-reported crawler user-agent signature (e.g. GPTBot, ClaudeBot, Googlebot).
- **Claimed automation:** recognized automation signature (e.g. curl, headless-browser user agent, uptime monitor).
- **Unclassified origin:** no recognized signature. This category can include people, bots, and other unknowns.

**Browser interaction signals** are an independent series collected by small first-party JavaScript:
- **Browser loads:** page became visible; does not establish a person.
- **Likely-human engagement:** first visible, trusted pointer, keyboard, touch or click event per page load. Programmatic synthetic events and navigator.webdriver are ignored. Sophisticated automation can still simulate trusted input.
- **Goal clicks:** first trusted click on an explicitly marked element per page load; optional proxy for interest or intent, not a conversion, purchase or proof of human identity.

Do not add or subtract these independent series or infer unique visitors. Origin counts miss HTML served directly from caches/CDNs, while browser events may be blocked, opted out, or sent from cached pages. A known crawler user-agent can be forged. This is not a bot blocker, fraud detection, or verified sales tracker. Each event is counted against the **current page's** broad source category; not a multi-page marketing attribution system. Traffic source heuristics use a finite list of known referrer domains and recognized UTM medium/source categories; unrecognized or suppressed referrers may be grouped as other/direct. The daily aggregate for each metric/source caps at 1,000,000.

## Privacy and operational details
- No external APIs/account/services. No cookies set, no local/session storage, no IP, raw user-agent, page URL, full referrer, campaign string, account ID or individual event persisted by this plugin. Only date (UTC), metric, broad source category and aggregate total.
- No data payload includes any URL or raw referrer; fetch uses `referrerPolicy: no-referrer`. Normal web server/CDN/security logs are outside this plugin and may retain request metadata.
- DNT and Sec-GPC headers, browser Global Privacy Control/DNT and logged-in requests are excluded. Collection pauses when WordPress discourages indexing. The public REST endpoint only accepts bounded two-field JSON POSTs from same-origin browser requests; no read route. Nonbrowser clients can forge origins or submit fake signals; the fixed aggregate schema and cap bound data cardinality, not malicious network request volume. Apply host-level abuse protection if needed.
- Private/unpublished/password-protected posts and ancestors, nonpublic content types, searches, previews, REST, admin, checkout, account, cart, common sensitive slugs, and unexpected query keys are excluded from page collection. Custom sensitive routes may have unusual names: choose only appropriate public pages and use the consent filter to exclude other contexts.
- For consent integration, a site plugin can use `add_filter('hg_traffic_clarity_allow_tracking', ...)` to return false when tracking must not occur. The filter runs for both origin recording and REST ingestion; ensure a consent provider handles cached pages correctly. This plugin is not a legal compliance guarantee.
- Daily WP-Cron cleanup removes data older than the selected 7–365 day retention; reporting excludes out-of-range data even if WP-Cron is late. Deactivation stops collection and scheduled cleanup but retains aggregate history. Uninstall removes the table and settings. Clear any page/CDN caches after toggling collection or page visibility. 
- Access to reports and settings requires `manage_options`. WordPress Settings API enforces nonce/capability. The aggregate table uses a fixed composite key and atomic bounded increments, with no tracking identifiers.

## Developer checks
`node tests/browser.test.cjs` runs browser-collector fixture tests (trusted events simulated with a stub; not proof of actual human visitors). The guarded `tests/sandbox-integration.php` requires an isolated WordPress Playground blueprint defining `HG_TC_TEST_SANDBOX` as true before including the test file. It creates fictional content and may overwrite the plugin's test settings; never run on an actual site. Package excludes tests. 
