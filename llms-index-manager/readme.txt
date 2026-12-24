=== LLMS Index Manager ===
Contributors: htmlgifted-cyber
Tags: llms.txt, seo, crawler, ai, discovery
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Create a lightweight, cached llms.txt with your public description, offer, and curated public links.

== Installation ==
Upload the plugin ZIP via Plugins > Add New > Upload Plugin, activate, then open Settings > LLMS Index. Enter About and Main offer, select public informational pages, enable the public index, and click Save and generate index. The preview shows the indexed text. With automatic refresh enabled, content edits invalidate the previous snapshot and schedule a new one. New eligible pages are automatically included only when the administrator enables automatic discovery; otherwise check them manually. Refresh the offer text when it changes.

== Compatibility and limits ==
The endpoint uses WordPress rewrite rules and stored options, not physical file writes or an external crawler. On a normal WordPress permalink configuration it is served at your site's /llms.txt. An existing physical llms.txt may be served by the host ahead of WordPress; move it only after reviewing it. If the endpoint cannot be reached after activation, check WordPress Permalinks and host rewrite configuration. Existing sitemaps, robots.txt, SEO configuration and payment/account routes are not modified. A site with search indexing discouraged does not serve the index. The plugin does not claim to block bots, enforce robots.txt, or guarantee ranking. Always review the public index, especially on sites with membership or custom visibility plugins. Automatic refresh uses WP-Cron, which depends on your WordPress scheduler; an invalidated snapshot may briefly return 404 until refresh. The manual regenerate control works even when auto refresh is disabled. Only same-origin eligible published titles and deliberately public excerpts are used; no full post content or private account records, no outbound requests or paid APIs.

== Changelog ==
= 1.0.0 =
Initial release: curated public index, automatic invalidation and refresh, manual generation, preview, optional discovery, and ETag/Last-Modified on lightweight text.
