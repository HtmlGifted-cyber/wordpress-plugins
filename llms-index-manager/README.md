# LLMS Index Manager

A free WordPress plugin by [Jeremy A. Henry / HTMLGifted-cyber](https://github.com/HtmlGifted-cyber) that creates a lightweight, plain-text Markdown index of the site's public information. GPL-2.0-or-later.

## Install and generate

1. Download and unzip the repository; zip just the plugin folder containing `llms-index-manager.php`, or use the prepared installable plugin ZIP.
2. From WordPress, choose **Plugins → Add New → Upload Plugin**, upload the ZIP and activate.
3. Open **Settings → LLMS Index**. Enter an accurate public About description and main offer. Select only informational pages, posts, or products genuinely available to the public.
4. Enable the public index and choose **Save and generate index**. Inspect the preview and visit your-site.example/llms.txt.

Each content change invalidates the old snapshot. When automatic refresh is enabled, a WordPress scheduled event rebuilds it from the current published records. Changed URLs and unpublished items are reflected in the next snapshot. For manual-only mode or if WP-Cron is delayed, use **Save and generate index**. The optional auto-discovery setting adds eligible new public titles/links; review it before enabling, particularly for restricted membership sites. Only explicitly approved excerpts are included. Refresh the administrator-written About and Offer when those facts change.

## Scope and safety

- No external AI, paid APIs, page scraping, checkout changes, physical root file writes, or analytics collection.
- Excludes drafts, private/password-protected content, common sensitive paths, recognized SEO noindex flags and WooCommerce cart/checkout/account page IDs. The administrator remains responsible for custom visibility plugins and approved prose. Integrators can use the `hg_llms_index_include_post` filter to exclude additional posts.
- Honors WordPress's site-wide search visibility setting; doesn't change `robots.txt`, XML sitemaps, or other SEO options. A physical server file may take precedence over the virtual endpoint; check before switching.
- The file is a discovery guide, not an access-control rule or an indexing guarantee.
- Admin capability plus nonce checks; same-origin links, plain-text output, bounded selection, and cached snapshot with ETag/Last-Modified. No credentials stored.
- Uninstall/deactivate does not change existing pages, checkout, or another plugin. Deactivating clears the generated snapshot and scheduled task; preferences remain for reactivation.

See [the llms.txt format](https://llmstxt.org/) and [WordPress plugin documentation](https://developer.wordpress.org/plugins/).

## Isolated integration test

The checked-in test file is sandbox-only; never run it on production. Set `HG_LLMS_TEST_SANDBOX` in a disposable WordPress Playground installation, load the test script as PHP, and mount the plugin to `/wordpress/wp-content/plugins/llms-index-manager`. It creates fictional pages and verifies activation, approved and prohibited content, automatic discovery, refresh, changed slugs, unpublished links, and private-site behavior. The installable ZIP excludes the test directory.
