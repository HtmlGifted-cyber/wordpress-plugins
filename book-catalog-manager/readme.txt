=== Book Catalog Manager ===
Contributors: htmlgifted-cyber
Tags: books, authors, catalog, publishing, shortcode
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage your own WordPress book catalog with covers, public book information, series filter and purchase links.

== Description ==
Book Catalog Manager provides a native administrative book record, an accessible responsive catalog shortcode, local layout settings, and optional server-side series filtering. It does not use external catalog services, modify existing site pages, or integrate checkout/payment.

== Installation ==
Upload the Book-Catalog-Manager-1.0.0.zip through Plugins > Add New > Upload Plugin and activate. Open Books > Add New Book, enter your own actual book information and media-library cover, and publish when ready. Add [hg_book_catalog] to your public page; [hg_book_catalog series="Your Series Name"] shows only that series. Books > Catalog Settings controls columns, pagination and filter.

== Privacy and validation ==
Only published, non-password-protected book records with titles are rendered by the shortcode; no public custom post type archives, single permalinks, or REST route. Native WordPress capabilities and nonce protect edits; settings require manage_options. ISBN checksum and ASIN format are checked locally and do not verify registration/publication. Valid purchase URLs link away only on user navigation. Covers use WordPress media attachments. Deactivation/deletion retains authored content and settings.

== Changelog ==
= 1.0.0 =
Initial release by Jeremy A. Henry / HtmlGifted-cyber.
