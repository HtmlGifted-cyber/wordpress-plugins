# WordPress Plugins

Free WordPress plugins by Jeremy A. Henry ([@HtmlGifted-cyber](https://github.com/HtmlGifted-cyber)). Licensed GPL-2.0-or-later, like WordPress itself.

| Plugin | What it does |
|---|---|
| [Office Mail Connector](office-mail-connector/) | Connects WordPress to ordinary IMAP/SMTP mailboxes so a team can read and answer department email (support@, sales@...) inside the WordPress dashboard, with each mailbox assigned to a user or a role. |
| [LLMS Index Manager](llms-index-manager/) | Generates and refreshes a lightweight public llms.txt from approved WordPress content. |
| [Traffic Clarity](traffic-clarity/) | Separates claimed crawlers and automation from unclassified requests and reports likely-human engagement by source. |
| [Link Health Manager](link-health-manager/) | Reports broken internal links and redirect chains from public posts and pages, with bounded scans and no automatic edits. |
| [Update Watch](update-watch/) | Records plugin, theme and core changes and compares read-only health observations before and after updates. |
| [Book Catalog Manager](book-catalog-manager/) | Builds a published-book catalog with covers, series ordering and purchase links. |
| [Inquiry Monitor](inquiry-monitor/) | Tracks supported contact-form outcomes and WordPress mail events without recording message contents. |
| [Affiliate Link Manager](affiliate-link-manager/) | Organizes genuine affiliate links with clear disclosures and opt-in anonymous click measurement. |
| [Local Service Desk](local-service-desk/) | Lists service areas and handles private quote inquiries, estimates and follow-up dates. |

## Installing a plugin

1. Download this repository (Code → Download ZIP) and unzip it.
2. Zip the plugin's own folder (for example `office-mail-connector/`).
3. In WordPress: Plugins → Add New → Upload Plugin, choose that zip, then Activate.

Each plugin folder has its own README and installation notes.

## Security

Mailbox passwords are stored encrypted with your site's own secret keys (`wp-config.php` salts) and are never sent to the browser. Please report security problems privately through a GitHub security advisory rather than a public issue.
