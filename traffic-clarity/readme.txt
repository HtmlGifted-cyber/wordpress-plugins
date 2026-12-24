=== Traffic Clarity ===
Contributors: htmlgifted-cyber
Tags: analytics, bot traffic, privacy, traffic quality, seo
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local traffic-quality signals: distinguish claimed crawler and automation requests from unclassified requests; separately view browser loads, engagement and optional intent clicks.

== Description ==
Traffic Clarity separates origin request signals from browser interaction signals. It stores only daily aggregate counts by broad source category. It is disabled by default and does not claim to distinguish all humans from bots, record unique visitors, block bots, or prove sales. Browser engagement can be simulated by automation. First-party processing only; no external analytics, no tracking cookies or persistent browser storage.

== Installation ==
Upload Traffic-Clarity-1.0.0.zip from Plugins > Add New > Upload Plugin, activate, and open Tools > Traffic Clarity. Choose public pages, retention, and enable collection. Select the optional goal-click feature and mark desired public CTA elements using the CSS class traffic-clarity-goal. These events are page-level intent only, not conversions.

== Privacy ==
DNT/GPC and logged-in requests excluded. Pages with unexpected query keys, sensitive common slugs, WooCommerce account/checkout/cart, and password protection are excluded. No tracking on sites that discourage indexing. Retains aggregate dates, metrics, broad source category and totals only. No raw referrer, raw UA, IP or account identifier stored. External hosting/server logs are outside this plugin's control. Consider consent obligations and use the hg_traffic_clarity_allow_tracking filter when integrating a consent manager.

== Changelog ==
= 1.0.0 =
Initial release by Jeremy A. Henry / HtmlGifted-cyber.
