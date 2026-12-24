# Book Catalog Manager 1.0.0
By **Jeremy A. Henry / HtmlGifted-cyber**. [Source repository](https://github.com/HtmlGifted-cyber/wordpress-plugins). GPL-2.0-or-later.

Book Catalog Manager is a standalone WordPress plugin for authors and publishers who want a local, independently managed book catalog. It creates a separate book record type; it does not modify your existing posts, pages, theme, checkout or SEO configuration.

## Install and use
1. In WordPress, choose **Plugins → Add New → Upload Plugin**, upload Book-Catalog-Manager-1.0.0.zip, and activate.
2. Open **Books → Add New Book**. Use the native title field and the Book details box for author, plain-text synopsis, ISBN, ASIN, publication date, series, order, purchase URL, and a cover selected from WordPress's media library. Enter only actual public book information. All details are optional; a title is needed for display.
3. Publish the book when it is ready. Draft, private, trashed, and password-protected records are not visible to the public catalog, even to a viewer who previously entered a password.
4. Create or edit a public WordPress page and add a **Shortcode** block containing:

```
[hg_book_catalog]
```

Alternatively, display only an existing series, ordered by its recorded book number (then alphabetically for ties):

```
[hg_book_catalog series="Your Series Name"]
```

5. **Books → Catalog Settings** controls 2–4 desktop columns, 6–100 books per page (default 24), and the public series selector. The catalog uses two columns at tablet width and one at mobile width. It has native expandable details, keyboard-accessible links and a server-side series selector/pagination, no JavaScript needed for catalog navigation.

The main catalog is sorted alphabetically by title. A chosen series is sorted numerically by its positive series order, with unnumbered books after numbered books. The filter reflects eligible published book records only, up to 200 distinct series names in the selector. Larger catalogs may use a fixed-series shortcode on separate pages. The series filter and pagination parameters are shared at page level, so one catalog shortcode per page is recommended. The plugin does not automatically create a website page.

## Field validation
- ISBN-10 and ISBN-13 check standard length and checksum; spaces/hyphens normalized. ASIN accepts exactly 10 uppercase alphanumeric characters. These are **format/checksum checks only**, not confirmation that Amazon or any publisher assigned the identifier.
- Publication date is a real calendar date in YYYY-MM-DD format. Series order is an optional positive whole number (1–9999) and is associated with a nonempty series name.
- Purchase links must be an absolute HTTP/HTTPS URL with a hostname and without user credentials or control characters. Enter only a public purchase URL, not a private access link or key. The plugin does not check stock, price, link availability, payments, storefront integrations or purchases. It never fetches the purchase URL; the public link navigates only when a visitor selects it.
- Invalid nonempty fields are rejected and the previous valid value, if any, is retained; other valid edits are saved. A one-time per-user admin notice names invalid fields. Blank fields stay blank. No book metadata is automatically invented or retrieved.
- Covers are WordPress image attachments. The native media selector may use storage providers configured by your WordPress site; no external catalog or image provider is required. Public cover rendering omits private, password-protected or unapproved parent images. Removing a selected cover does not delete the media file.

## Access and privacy
- Native WordPress post capabilities apply: authors may create and publish their own records; editors/admins manage records consistent with their existing WordPress capabilities. Settings require `manage_options`. Book metadata writes require an edit capability, the native edit screen's nonce, and a valid plugin nonce.
- The custom record type is administrative only; no public archive, single-book permalink, search or REST route is registered. Only the shortcode renders the allowlisted title, cover, author, series/order, date, synopsis, identifiers and purchase URL, with escaping and plain-text descriptions. It double-checks published/non-password-protected status and excludes blank book titles. Private books and their series names are omitted.
- No external service, analytics, API key, payment processor, network fetch or automatic publishing is included. When a visitor clicks a link, that destination's own policies apply.
- Deactivation and deletion of the plugin retain book records, cover attachments and local settings, preserving the author's content. To remove records intentionally, use the native Books administration screen before deleting the plugin. Content does not display through this shortcode while the plugin is deactivated.

## Requirements and tests
Requires WordPress 6.4+ / PHP 7.4+. Verified in WordPress Playground 7.2 / PHP 8.3.37: 54 integration assertions, 7 media-editor JavaScript fixture checks and 11 actual local HTTP checks passed. Actual HTTP covers the public catalog, ordered series filtering, nonpublic-record exclusion, missing public REST route, served responsive CSS, selected PNG cover, native authorized editing and settings submissions, and unauthorized editor rejection. The local browser executable was unavailable for a visual desktop/mobile viewport run; responsive CSS was served and inspected, not visually rendered. The sandbox tests create fictional books, media/users and update isolated settings; never execute them on a real site. They are excluded from the installable ZIP. Native admin and public shortcode entry points are tested locally without visiting a purchase destination.
