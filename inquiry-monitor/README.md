# Inquiry Monitor 1.0.0

A free WordPress administrative monitor for local mail health and selected contact-form inquiry outcomes. Original project by [Jeremy A. Henry / HtmlGifted-cyber](https://github.com/HtmlGifted-cyber). GPL-2.0-or-later.

## Install and use

1. Upload the plugin ZIP through **Plugins → Add New → Upload Plugin** and activate it.
2. Open **Tools → Inquiry Monitor**. Both monitoring streams are off by default. Enable only the streams you want.
3. To track inquiries from Contact Form 7, enable its checkbox and enter the numeric WordPress post IDs of the actual business inquiry forms (open Edit in Contact Form 7 and check its URL for `post=123`; do not enter an alphanumeric shortcode hash). Other forms are ignored. No new contact form is created.
4. Review native mail failures and selected form outcomes separately. The inquiry queue places failure outcomes first, then oldest unreviewed items. Set a useful overdue review threshold and retention period.
5. Identify a corresponding record in your actual mailbox, SMTP logs or separately authorized contact-form storage using approximate time and form ID. **Mark reviewed** acknowledges the monitor item, not delivery or a reply. Reopen recently reviewed items if needed.
6. Disable either stream whenever desired. Manually remove expired or all retained records from the dashboard. Deactivation stops scheduled cleanup and capture; reactivation retains settings/data. Explicit plugin deletion/uninstall removes its own table and settings.

## What it records

- **Native `wp_mail_succeeded` / `wp_mail_failed`:** WordPress's own mail library reported local acceptance/failure, for all site mail when enabled. These events are not identified as inquiries. Other sending systems, short-circuited/overridden `wp_mail` implementations, and asynchronous delivery events may not fire these hooks.
- **Selected Contact Form 7 `wpcf7_mail_sent` / `wpcf7_mail_failed`:** terminal form outcomes eligible only for the explicitly allowlisted numeric contact-form IDs. Contact Form 7's success can include intentional skipped mail, and is not recipient delivery. It may not reflect secondary mail template outcomes. Aborted, invalid and spam submissions that do not reach these terminal hooks are not tracked. Forms setting CF7's `do_not_store` are excluded. Other form plugins are not claimed to be supported.
- The two streams can overlap: a single inquiry may produce native mail events too. Never add the counts together or infer unique visitors, leads, revenue, confirmed inbox delivery, or responses.

Only fixed stream and outcome codes, approximate minute-level timestamps, numeric form ID (when relevant), internal event ID and review timestamp are stored. No visitor details, name, subject, recipient/sender address, message body, URL, IP, submitted field values, attachments, raw failure text or error payload are stored or requested. Monitoring never sends mail, performs SMTP tests, creates forms, alters submissions or reads inboxes. No external service, telemetry, paid integration or API key. Approximate time and form ID can be operationally sensitive; treat the administrator-only report accordingly and configure your site's privacy policy/consent as appropriate.

Review states are local workflow reminders, not a CRM or guaranteed archive. The retention window is 7–90 days (default 30), with a separate 2,000-record cap for each stream; oldest rows expire even if unreviewed. Capture and viewing enforce retention; an hourly WP-Cron cleanup runs while activated (depends on site cron availability). Pending records can therefore expire if not reviewed. The plugin is intended for small sites; very high volume can exceed retained coverage. Report counts describe retained, observed hook events only, not all activity. No live test mail is required.

Administrator-only page and POST operations use WordPress capabilities and nonces. Intended for per-site activation; network-wide multisite activation is not supported. Uninstall only affects this plugin's local records.

## Upstream references

- [WordPress wp_mail_succeeded](https://developer.wordpress.org/reference/hooks/wp_mail_succeeded/) (local success does not verify receipt)
- [WordPress wp_mail_failed](https://developer.wordpress.org/reference/hooks/wp_mail_failed/)
- [Contact Form 7 upstream submission implementation](https://github.com/rocklobster-in/contact-form-7/blob/trunk/includes/submission.php) (terminal PHP hooks and skipped-mail behavior)
- [Contact Form 7 hook documentation](https://contactform7.com/2013/12/12/contact-form-7-36/) (submission lifecycle)

[Repository](https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/inquiry-monitor).

## Verification

An isolated WordPress Playground 7.2 / PHP 8.3.37 test passed **44 assertions**: activation/table creation, scheduled retention, disabled defaults, native WordPress mail-hook fixtures with fictional payloads, documented CF7 terminal-hook fixtures, selected numeric IDs, do-not-store, duplicate protection, privacy, minute timestamps, event classification/ordering/age, review/reopen, per-stream cap, retention, rendered admin dashboard, subscriber and nonce denial, valid administrator POST review/reopen/clear confirmation, and uninstall isolation. No actual mail was sent. Contact Form 7's primary upstream PHP hooks were inspected but the CF7 plugin itself was not installed or exercised; integration coverage uses matching documented fixture objects. This is not an SMTP delivery test, browser walkthrough, or production security audit. To reproduce with a local Playground CLI, run `bash tests/run-integration.sh` (set `WP_PLAYGROUND_CLI` to the executable if necessary).
