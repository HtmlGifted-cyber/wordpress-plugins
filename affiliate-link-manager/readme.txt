=== Affiliate Link Manager ===
Contributors: htmlgifted-cyber
Tags: affiliate links, disclosure, shortcode, privacy, link management
Requires at least: 6.4
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage actual affiliate links and display prominent, adjacent commission disclosures with optional anonymous aggregate click counts.

== Description ==
A standalone, local WordPress catalog by Jeremy A. Henry / HtmlGifted-cyber. Add your actual merchant links through Tools > Affiliate Links, confirm the affiliate relationship, and copy their individual shortcodes into approved content. No automatic insertions, link rewriting, affiliate code creation, redirects, recommendations, external libraries, destination lookups, paid services or remote APIs. Links go directly to the specified merchant. The plugin applies sponsored nofollow noopener noreferrer and displays a clear adjacent commission disclosure; site owners remain responsible for applicable advertising and disclosure requirements.

Measurement starts disabled. If enabled by an administrator, visitors must explicitly check the optional consent box at each rendered link. The browser then submits only managed link ID and consent to a same-origin endpoint. The database stores only link ID, UTC day and aggregate count. No plugin-stored IP, cookies, user agent, referrer, user identifier, or personal details. DNT and GPC disable measurement. Existing site/server logs and merchant tracking are independent of this plugin. Counts are imperfect signals, not unique people, sales, commissions or revenue. Deactivation stops the scheduled cleanup; reactivation and each recorded click clean old data. Data is retained a maximum of 90 UTC days while WP cron runs and/or click measurement occurs. Owners can clear data, disable measurement (clears aggregates), disable individual links, or delete links and their aggregates. Uninstall removes plugin data. 

== Installation ==
1. Upload affiliate-link-manager ZIP through Plugins > Add New > Upload Plugin and activate.
2. Open Tools > Affiliate Links and enter a real public HTTP(S) merchant affiliate URL, label and merchant. Confirm your relationship.
3. Copy the displayed shortcode into content you choose.
4. Optional: enable aggregate click measurement. The visitor checkbox is unchecked by default. Verify cached pages after configuration changes.

== Frequently Asked Questions ==
= Does this create affiliate accounts or infer sales? =
No. It uses only URLs you supply. No network validation or sales/commission reporting is performed.
= Does it block automated clicks? =
No. The origin, input and browser checks filter ordinary invalid events but cannot identify every bot or prevent forged requests. Counts must be treated as directional.
= Does disabling measurement affect navigation? =
No. Actual links remain usable, and measurement failures do not prevent navigation.

== Changelog ==
= 1.0.0 =
Initial standalone catalog, disclosure shortcodes, and opt-in anonymous click signals.
