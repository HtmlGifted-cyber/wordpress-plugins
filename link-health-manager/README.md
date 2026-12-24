# Link Health Manager 1.0.0

A free WordPress administration tool by Jeremy A. Henry (HtmlGifted-cyber). Find broken same-origin internal links and redirect chains in published pages and posts, review original source locations, and see verified final destinations without automatically changing any content or redirects.

## Install and run
1. Upload the plugin ZIP in **Plugins → Add New → Upload Plugin**, then activate.
2. Open **Tools → Link Health**. Add any custom sensitive URL path prefixes that should not be requested (for example `/customers`). Built-in exclusions cover common protected paths, WordPress administration/API, WooCommerce account/cart/checkout, query URLs and known private or protected posts.
3. Click **Run scan** to advance automatically through bounded sequential batches of up to 10 published posts and 3 links, with visible progress and a Pause option. Keep the page open while running. Manual Start/Next controls also work without JavaScript. Each check is limited to 3 redirects and a 2-second timeout per hop. The plugin never schedules or starts requests until the administrator starts or resumes a scan.
4. Review the source page, original target, HTTP status, verified final URL and redirect hops. Edit a page only after reviewing the report. Use **Clear report** to remove the report.

## What results mean
- **OK:** a successful 2xx HTTP response on the original target.
- **Redirect:** one allowed redirect to a verified successful destination.
- **Redirect chain:** two or more allowed redirects to a verified successful destination; consider updating the original link directly.
- **Redirect loop:** a repeated URL in the checked chain.
- **Broken:** HTTP 404 or 410 received from the original or allowed redirect target. Review the linked content and select a correct replacement; the plugin does not guess a replacement for a missing page.
- **Unverified:** network failure, authentication/access restriction, error response other than 404/410, scope violation, or excessive redirects. Never counted as broken automatically.

## Scope, privacy and limits
Administrator-only local report and explicit actions protected by capabilities and nonces. No service keys, telemetry, third-party APIs, automatic changes, or site-wide crawling. Public-only same-origin HTTP requests use WordPress's safe HTTP API without supplied credentials or automatic redirects; the target is validated again at every hop. The site must have a public DNS hostname and public IPs; local/private/dev hosts are intentionally unverified. Use the custom path exclusions for membership/account routes specific to your site. Do not assume this is a security scanner or a replacement for access controls. DNS and HTTP checks are conservative scope safeguards, not a guarantee against DNS rebinding or compromised site infrastructure; the only permitted origin is the configured site origin.

The bounded scanner reads stored published page/post anchor markup (up to 200 posts, 128 KiB per post, 500 distinct source/target pairs). It does not execute shortcodes or third-party rendering logic, inspect external links, menu/header/footer links, non-ASCII/encoded URLs, query URLs, or anchor-only links. It does not detect soft 404 pages (HTTP 200 with missing-content text). Results are point-in-time signals and may differ from the site as subsequently changed. Protected or custom routes may be skipped; a custom visibility plugin may require additional exclusions. For safety, a scan with failed DNS or unavailable HTTP records unverified and does not retry automatically. No live checkout or account requests are intended. If a site is not publicly reachable, reports will not establish public availability.

Report is stored in the WordPress options table with autoload disabled; clear the report from the dashboard. No visitor or account data is collected. WordPress site-hosting and cache/security layers may affect requests. This release is designed for single-site installations; multisite network-wide workflows are not covered.

Original project by [Jeremy A. Henry / HtmlGifted-cyber](https://github.com/HtmlGifted-cyber). [Source](https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/link-health-manager). GPL-2.0-or-later.

## Verification

The isolated integration fixture in `tests/integration.php` passed 46 assertions in WordPress 7.2 / PHP 8.3.37. It checks WordPress activation, real post discovery and report persistence, private and sensitive link exclusion, bounded batches, redirect/failure classification, unchanged source content, admin rendering, authenticated AJAX entry points, capability/nonce rejection and report clearing. HTTP classification is tested using controlled fictional responses, not a live production crawl. The public DNS/IP guard is verified with address classification fixtures; live DNS and HTTP reachability depend on the eventual host. A Node.js DOM/AJAX fixture (`node tests/admin.test.js`) passed 10 assertions for sequential automatic batches, authenticated same-origin requests, pause/resume, completion and failure behavior. JavaScript syntax also checked. These tests are not a full browser or production security audit.
