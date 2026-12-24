=== Inquiry Monitor ===
Contributors: htmlgifted-cyber
Tags: contact forms, inquiry monitoring, mail health, contact form 7, administration
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Review observed WordPress mail and explicitly selected Contact Form 7 business inquiry outcomes, without storing message contents.

== Installation ==
Upload the ZIP via Plugins > Add New > Upload Plugin and activate. Open Tools > Inquiry Monitor. Enable the desired monitoring streams, select the numeric Contact Form 7 inquiry IDs, and configure retention and review thresholds. Both streams default to off.

== Description ==
Native mail success means local acceptance, not inbox delivery. Native mail events are separate from selected inquiry form outcomes. Contact Form 7 success may include intentionally skipped mail; invalid/spam/aborted submissions that don't reach terminal hooks are not counted. Forms using do-not-store are excluded. Unsupported sending or form systems may not emit observed hooks.

The administrator-only dashboard highlights failures and unreviewed/overdue inquiry outcomes. Mark reviewed does not send a response. Reopen recently reviewed entries as needed. Stores only numeric record/form IDs, fixed outcome codes and coarse timestamps; no names, addresses, message bodies, fields, IPs or raw error text. No sent mail, testing mail, inbox access, external APIs or telemetry.

Retains 7–90 days and at most 2,000 events per stream; hourly WordPress cron and insert/view cleanup remove old records. Limits apply even when rows are unreviewed. Deactivate stops capture; uninstall removes local plugin records. Network-wide activation not supported.

== Changelog ==
= 1.0.0 =
Initial release: opt-in native mail health, selected Contact Form 7 outcome monitoring, review queue, and bounded local retention.

Original project: Jeremy A. Henry (HtmlGifted-cyber).
Source: https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/inquiry-monitor
