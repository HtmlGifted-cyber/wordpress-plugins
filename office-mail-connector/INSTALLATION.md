# Office Mail Connector — Installation Guide
# For Fresh WordPress Sites

## Step 1: WordPress Prerequisites

Before installing the plugin, ensure your WordPress environment meets these requirements:

| Requirement | Minimum | Recommended |
|:---|:---|:---|
| WordPress | 5.0+ | Latest stable |
| PHP | 7.4+ | 8.0+ |
| PHP IMAP Extension | Enabled | Enabled |
| PHP OpenSSL | Enabled | Enabled |
| MySQL/MariaDB | 5.7+ / 10.3+ | Latest |

### Verify IMAP Extension
1. Go to **WordPress Admin → Tools → Site Health → Info → Server**
2. Look for `imap` in the PHP extensions list
3. If missing, contact your hosting provider or add to `php.ini`:
   ```ini
   extension=imap
   ```

---

## Step 2: Install the Plugin

### Method A: Upload ZIP (Recommended)
1. Download `office-mail-connector.zip`
2. WordPress Admin → **Plugins → Add New → Upload Plugin**
3. Choose the ZIP file → **Install Now**
4. Click **Activate Plugin**

### Method B: Manual Upload (FTP/SFTP)
1. Extract `office-mail-connector.zip` locally
2. Upload the `office-mail-connector` folder to:
   ```
   /wp-content/plugins/
   ```
3. WordPress Admin → **Plugins** → find "Office Mail Connector" → **Activate**

---

## Step 3: Configure Server Settings

1. Go to **Office Mail → Settings**
2. Enter your mail server details:

### Freehostia Example
| Setting | Value |
|:---|:---|
| IMAP Server | `mbox.freehostia.com` |
| IMAP Port | `993` |
| SMTP Server | `mbox.freehostia.com` |
| SMTP Port | `465` |
| Use SSL | ✅ Checked |

### Gmail Example (with App Password)
| Setting | Value |
|:---|:---|
| IMAP Server | `imap.gmail.com` |
| IMAP Port | `993` |
| SMTP Server | `smtp.gmail.com` |
| SMTP Port | `587` or `465` |
| Use SSL | ✅ Checked |

3. Click **Save Changes**

---

## Step 4: Add Mailboxes

1. Go to **Office Mail → Mailboxes**
2. Click **Add New Mailbox**
3. Fill in the form:

| Field | Example | Notes |
|:---|:---|:---|
| Mailbox Name | "Operations" | Display name for this department |
| Email Address | `ops@yourdomain.com` | Full email address |
| Password | `********` | Mailbox password (encrypted on save) |
| Assign To | Select user or role | Who can access this mailbox |
| Send-As Alias | `admin@yourdomain.com` | Optional — send appearing from different address |

4. Click **Add Mailbox**
5. Repeat for each department

---

## Step 5: Test Connections

1. On the **Mailboxes** page, click **Test Connection** next to each mailbox
2. Green dot = connected, Red dot = check credentials/server settings
3. If a connection fails:
   - Verify password is correct
   - Confirm IMAP is enabled on your mail server
   - Check firewall/port access
   - Review server error message in browser console

---

## Step 6: Test Send/Receive

### Receive Test
1. Send an email TO one of your configured addresses
2. In WordPress, click **Refresh Inbox** for that mailbox
3. Verify the email appears in the list

### Send Test
1. Click **Compose** on a mailbox
2. Send TO your own email address
3. Check your external email client for receipt
4. Verify the "From" address matches the mailbox (or alias, if set)

---

## Step 7: Department Access Control

Each WordPress user only sees mailboxes assigned to them:

1. Go to **Users → All Users**
2. Edit a user
3. Scroll to "Office Mail Access" section
4. Assign specific mailboxes or roles

**Default behavior:**
- Administrators see all mailboxes
- Other users see only assigned mailboxes

---

## Step 8: Alias Configuration (Optional but Recommended)

If departments need to send FROM different addresses than their login:

1. Ensure the alias is configured on your mail server
2. In the mailbox settings, enter the alias in **Send-As Alias**
3. Test send — verify recipient sees the alias as sender

**Freehostia:** Set aliases in Control Panel → Email → Aliases
**Gmail:** Settings → Accounts → "Send mail as" → Add alias

---

## Troubleshooting

| Problem | Likely Cause | Fix |
|:---|:---|:---|
| "Connection refused" | Wrong server/port | Double-check IMAP/SMTP settings |
| "Authentication failed" | Wrong password | Reset mailbox password, re-enter |
| "IMAP extension missing" | PHP not compiled with IMAP | Enable `extension=imap` in php.ini |
| "Cannot send as alias" | Alias not verified | Verify alias on mail server first |
| Emails not appearing | Filter/forward rule | Check if emails are skipping inbox |
| Slow loading | Large inbox | Increase PHP memory limit or reduce fetch limit |

---

## Security Checklist

- [ ] All mailbox passwords are strong and unique
- [ ] Only necessary users have mailbox access
- [ ] WordPress admin area uses HTTPS
- [ ] Regular backups of WordPress database (contains encrypted passwords)
- [ ] Consider IP whitelist for Office Mail admin pages

---

## Next Steps

Once installed and tested:
1. Train department users on the interface
2. Set up forwarding rules on your mail server (noreply → admin, etc.)
3. Configure auto-responders if needed
4. Schedule regular inbox checks as part of workflow

---

**Need Help?**
Review the README.md included in the plugin package for full feature documentation and extension guidance.
