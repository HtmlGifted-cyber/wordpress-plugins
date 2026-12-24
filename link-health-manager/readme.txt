=== Link Health Manager ===
Contributors: htmlgifted-cyber
Tags: seo, broken links, internal links, redirects, site health
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Find broken internal links and redirect chains in published WordPress pages and posts.

== Installation ==
Upload the installable ZIP in Plugins > Add New > Upload Plugin, activate, then open Tools > Link Health. Set custom sensitive URL path exclusions, click Run scan to advance through bounded batches with visible progress and pause/resume controls; manual discovery/check controls are available too. Review the report before any manual edits. Clear the saved report at any time.

== Description ==
No automatic link changes, scheduled scans or external APIs. Public same-origin path URLs only, no login, account, checkout or private paths. The report shows exact source pages, original links, HTTP status, confirmed final URLs and redirect hops. Only HTTP 404/410 responses are labeled broken; ambiguous responses remain unverified. Limited to stored published post/page links (200 posts, 128 KiB per post, 500 distinct source/target pairs), with safety exclusions and a public DNS hostname requirement. Menus, external links, dynamic markup, query URLs and anchor-only links are not scanned. Manual review is necessary for replacement URLs.

== Changelog ==
= 1.0.0 =
Initial release: bounded manual scanning, path exclusions, redirect chain verification, and administrator-only report.

Original project: Jeremy A. Henry (HtmlGifted-cyber).
Source: https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/link-health-manager
