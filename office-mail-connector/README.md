# Office Mail Connector

A general-use WordPress plugin for IMAP/SMTP email connectivity. Designed for multi-department, multi-ecosystem portals where each department needs isolated email access without individual IMAP clients.

---

## Credits

**Created by:** Jeremy A. Henry  
**Project:** Multi-ecosystem office infrastructure  
**Purpose:** Zero-cost email connectivity for department-based WordPress portals

---

## What's New in 1.1.2

### Inbox Viewer
- **New "Inbox" menu page** — click a mailbox in the sidebar, see all emails
- **Email list view** — unread emails highlighted, checkboxes for bulk actions
- **Email read view** — full body display, metadata (from/to/date)
- **Reply form** — pre-populated with sender and subject
- **Refresh button** — reload inbox without leaving the page
- **Compose button** — placeholder for future full compose feature

### Previous Fixes (1.1.1)
- Mailbox save blank screen fixed
- Assign dropdown now populates dynamically
- Duplicate role creation prevented
- Duplicate role removal tool added

---

## Features

- **Inbox Viewer**: Read, reply, and manage emails from any mailbox
- **IMAP Inbound**: Fetch and read emails from any IMAP server
- **SMTP Outbound**: Send emails with alias support
- **Department Mapping**: Assign mailboxes to WordPress users or roles
- **Role Management**: Built-in role creation, no external plugin needed
- **Zero Ecosystem Branding**: Drop into any project
- **Encrypted Passwords**: Mailbox passwords stored encrypted

---

## Installation

1. Upload `office-mail-connector` folder to `/wp-content/plugins/`
2. Activate plugin
3. **Office Mail → Settings** → configure IMAP/SMTP servers
4. **Office Mail → Role Access** → create/select access roles
5. **Office Mail → Mailboxes** → add department mailboxes
6. **Office Mail → Inbox** → click a mailbox to view emails

---

## Using the Inbox

1. Go to **Office Mail → Inbox**
2. Click a mailbox name in the left sidebar
3. Emails load in the main panel
4. Click "Read" to view full email body
5. Click "Reply" to respond (pre-filled with sender info)
6. Click "Refresh" to check for new emails

---

## Requirements

- WordPress 5.0+
- PHP 7.4+
- IMAP extension enabled
- SMTP access on your mail server

---

## Changelog

### 1.1.2
- Added Inbox viewer page with sidebar mailbox list
- Added email list view (unread/read highlighting)
- Added email read view with full body display
- Added reply form (pre-populated)
- Added refresh and compose buttons
- Updated dashboard with "Open Inbox" quick action

### 1.1.1
- Fixed mailbox save blank screen
- Fixed assign dropdown not populating
- Fixed duplicate role creation
- Added duplicate role removal tool

### 1.1.0
- Added role-based access control
- Added MCP connection access role
- Added Role Access management page

### 1.0.0
- Initial release
- Created by Jeremy A. Henry

## Changelog

### 1.2.0
- Security: mailbox passwords are now encrypted (AES-256) with the site's own `wp-config.php` salts. Passwords saved by 1.1.x keep working and are upgraded the next time the mailbox is saved.
- Security: passwords are never written into admin pages or sent to the browser. Replies are sent by mailbox ID; the server checks the user may use that mailbox and supplies the credentials itself.
- Fix: the Reply form now actually sends.
- Fix: "Test All Connections" now tests every mailbox on the server (administrators only) and lists the results.
- Fix: passwords are no longer altered by text sanitizing before they are saved.
