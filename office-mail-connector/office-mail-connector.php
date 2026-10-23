<?php
/**
 * Plugin Name: Office Mail Connector
 * Description: General-use IMAP/SMTP email connector for department-based WordPress portals.
 * Version: 1.2.0
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Author: Jeremy A. Henry
 * Text Domain: office-mail-connector
 */

if (!defined('ABSPATH')) exit;

class Office_Mail_Connector {

    // ===================== PASSWORD STORAGE =====================
    // Mailbox passwords are encrypted with this site's own wp-config.php salts and never sent to the browser.
    // Values saved by 1.1.x (plain base64) still read correctly and are upgraded the next time a mailbox is saved.
    private function encrypt_password($plain) {
        $key = hash('sha256', wp_salt('auth'), true);
        $iv = random_bytes(16);
        return 'v2:' . base64_encode($iv . openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv));
    }

    private function decrypt_password($stored) {
        $stored = (string) $stored;
        if (strpos($stored, 'v2:') !== 0) {
            return base64_decode($stored);
        }
        $raw = base64_decode(substr($stored, 3));
        $key = hash('sha256', wp_salt('auth'), true);
        $plain = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
        return $plain === false ? '' : $plain;
    }

    // Mailboxes the current user may use: assigned to them, to one of their roles, or any for administrators.
    private function accessible_mailboxes() {
        global $wpdb;
        $user = wp_get_current_user();
        $roles = (array) $user->roles;
        $accessible = array();
        foreach ($wpdb->get_results("SELECT * FROM {$this->table_name}") as $box) {
            if (($box->assign_type === 'user' && intval($box->assign_target) === $user->ID)
                || ($box->assign_type === 'role' && in_array($box->assign_target, $roles))
                || in_array('administrator', $roles)) {
                $accessible[] = $box;
            }
        }
        return $accessible;
    }


    private static $instance = null;
    private $options;
    private $role_name = 'omc_user';
    private $table_name;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'omc_mailboxes';
        $this->options = get_option('omc_settings', array());
        $this->role_name = !empty($this->options['access_role']) ? $this->options['access_role'] : 'omc_user';

        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_post_omc_save_mailbox', array($this, 'handle_save_mailbox'));
        add_action('admin_post_omc_delete_mailbox', array($this, 'handle_delete_mailbox'));
        add_action('admin_post_omc_create_role', array($this, 'handle_create_role'));
        add_action('admin_post_omc_remove_duplicate_roles', array($this, 'handle_remove_duplicates'));
        add_action('wp_ajax_omc_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_omc_fetch_inbox', array($this, 'ajax_fetch_inbox'));
        add_action('wp_ajax_omc_send_mail', array($this, 'ajax_send_mail'));
        add_action('wp_ajax_omc_get_users_roles', array($this, 'ajax_get_users_roles'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('init', array($this, 'maybe_create_role'));
    }

    // ===================== ROLE MANAGEMENT =====================
    public function maybe_create_role() {
        if (!get_role('omc_user')) {
            add_role('omc_user', 'Office Mail User', array(
                'read' => true,
                'omc_access_mail' => true,
                'omc_send_mail' => true,
                'omc_view_mailboxes' => true,
            ));
        }

        $admin = get_role('administrator');
        if ($admin) {
            if (!$admin->has_cap('omc_access_mail')) $admin->add_cap('omc_access_mail');
            if (!$admin->has_cap('omc_send_mail')) $admin->add_cap('omc_send_mail');
            if (!$admin->has_cap('omc_view_mailboxes')) $admin->add_cap('omc_view_mailboxes');
            if (!$admin->has_cap('omc_manage_settings')) $admin->add_cap('omc_manage_settings');
            if (!$admin->has_cap('omc_access_mcp')) $admin->add_cap('omc_access_mcp');
        }
    }

    public function get_available_roles() {
        global $wp_roles;
        if (!isset($wp_roles)) {
            $wp_roles = new WP_Roles();
        }
        return $wp_roles->get_names();
    }

    // ===================== FORM HANDLERS =====================
    public function handle_save_mailbox() {
        if (!current_user_can('omc_manage_settings')) {
            wp_die('Permission denied');
        }

        check_admin_referer('omc_save_mailbox_nonce');

        global $wpdb;

        $id = !empty($_POST['mailbox_id']) ? intval($_POST['mailbox_id']) : 0;
        $name = sanitize_text_field($_POST['mb_name']);
        $email = sanitize_email($_POST['mb_email']);
        $password = isset($_POST['mb_password']) ? wp_unslash($_POST['mb_password']) : '';
        $assign_type = sanitize_text_field($_POST['mb_assign_type']);
        $assign_target = sanitize_text_field($_POST['mb_assign_target']);
        $send_alias = sanitize_text_field($_POST['mb_alias']);

        if (empty($name) || empty($email)) {
            wp_redirect(admin_url('admin.php?page=office-mail-connector-mailboxes&error=missing_fields'));
            exit;
        }

        $data = array(
            'name' => $name,
            'email' => $email,
            'assign_type' => $assign_type,
            'assign_target' => $assign_target,
            'send_alias' => $send_alias,
        );

        if (!empty($password)) {
            $data['password_encrypted'] = $this->encrypt_password($password);
        }

        if ($id > 0) {
            if (empty($password)) {
                unset($data['password_encrypted']);
            }
            $wpdb->update($this->table_name, $data, array('id' => $id));
        } else {
            $wpdb->insert($this->table_name, $data);
        }

        wp_redirect(admin_url('admin.php?page=office-mail-connector-mailboxes&saved=1'));
        exit;
    }

    public function handle_delete_mailbox() {
        if (!current_user_can('omc_manage_settings')) {
            wp_die('Permission denied');
        }

        check_admin_referer('omc_delete_mailbox_nonce');

        global $wpdb;
        $id = intval($_GET['id']);

        if ($id > 0) {
            $wpdb->delete($this->table_name, array('id' => $id));
        }

        wp_redirect(admin_url('admin.php?page=office-mail-connector-mailboxes&deleted=1'));
        exit;
    }

    public function handle_create_role() {
        if (!current_user_can('omc_manage_settings')) {
            wp_die('Permission denied');
        }

        check_admin_referer('omc_create_role_nonce');

        $role_slug = sanitize_key($_POST['role_slug']);
        $role_name = sanitize_text_field($_POST['role_name']);

        if (empty($role_slug) || empty($role_name)) {
            wp_redirect(admin_url('admin.php?page=office-mail-connector-roles&error=missing_fields'));
            exit;
        }

        if (get_role($role_slug)) {
            wp_redirect(admin_url('admin.php?page=office-mail-connector-roles&error=role_exists'));
            exit;
        }

        $caps = array('read' => true);

        if (!empty($_POST['cap_mail'])) {
            $caps['omc_access_mail'] = true;
            $caps['omc_send_mail'] = true;
            $caps['omc_view_mailboxes'] = true;
        }
        if (!empty($_POST['cap_mcp'])) {
            $caps['omc_access_mcp'] = true;
        }
        if (!empty($_POST['cap_manage'])) {
            $caps['omc_manage_settings'] = true;
        }

        $result = add_role($role_slug, $role_name, $caps);

        if ($result) {
            wp_redirect(admin_url('admin.php?page=office-mail-connector-roles&role_created=1'));
        } else {
            wp_redirect(admin_url('admin.php?page=office-mail-connector-roles&error=create_failed'));
        }
        exit;
    }

    public function handle_remove_duplicates() {
        if (!current_user_can('omc_manage_settings')) {
            wp_die('Permission denied');
        }

        check_admin_referer('omc_remove_duplicates_nonce');

        global $wp_roles;
        if (!isset($wp_roles)) {
            $wp_roles = new WP_Roles();
        }

        $roles = $wp_roles->roles;
        $seen = array();
        $removed = 0;

        foreach ($roles as $slug => $role_data) {
            $name = $role_data['name'];
            if (isset($seen[$name])) {
                remove_role($slug);
                $removed++;
            } else {
                $seen[$name] = $slug;
            }
        }

        wp_redirect(admin_url('admin.php?page=office-mail-connector-roles&duplicates_removed=' . $removed));
        exit;
    }

    // ===================== ADMIN MENU =====================
    public function add_admin_menu() {
        $capability = 'omc_access_mail';

        add_menu_page(
            'Office Mail',
            'Office Mail',
            $capability,
            'office-mail-connector',
            array($this, 'render_dashboard'),
            'dashicons-email',
            30
        );

        add_submenu_page(
            'office-mail-connector',
            'Dashboard',
            'Dashboard',
            $capability,
            'office-mail-connector',
            array($this, 'render_dashboard')
        );

        add_submenu_page(
            'office-mail-connector',
            'Inbox',
            'Inbox',
            $capability,
            'office-mail-connector-inbox',
            array($this, 'render_inbox')
        );

        add_submenu_page(
            'office-mail-connector',
            'Settings',
            'Settings',
            'omc_manage_settings',
            'office-mail-connector-settings',
            array($this, 'render_settings')
        );

        add_submenu_page(
            'office-mail-connector',
            'Mailboxes',
            'Mailboxes',
            'omc_view_mailboxes',
            'office-mail-connector-mailboxes',
            array($this, 'render_mailboxes')
        );

        add_submenu_page(
            'office-mail-connector',
            'Role Access',
            'Role Access',
            'omc_manage_settings',
            'office-mail-connector-roles',
            array($this, 'render_roles')
        );
    }

    // ===================== SETTINGS =====================
    public function register_settings() {
        register_setting('omc_settings_group', 'omc_settings', array($this, 'sanitize_settings'));

        add_settings_section('omc_server_section', 'Server Configuration', null, 'office-mail-connector-settings');
        add_settings_section('omc_access_section', 'Access Control', null, 'office-mail-connector-settings');

        add_settings_field('imap_server', 'IMAP Server', array($this, 'field_text'), 'office-mail-connector-settings', 'omc_server_section', array('name' => 'imap_server', 'placeholder' => 'mbox.freehostia.com'));
        add_settings_field('imap_port', 'IMAP Port', array($this, 'field_text'), 'office-mail-connector-settings', 'omc_server_section', array('name' => 'imap_port', 'placeholder' => '993'));
        add_settings_field('smtp_server', 'SMTP Server', array($this, 'field_text'), 'office-mail-connector-settings', 'omc_server_section', array('name' => 'smtp_server', 'placeholder' => 'mbox.freehostia.com'));
        add_settings_field('smtp_port', 'SMTP Port', array($this, 'field_text'), 'office-mail-connector-settings', 'omc_server_section', array('name' => 'smtp_port', 'placeholder' => '465'));
        add_settings_field('use_ssl', 'Use SSL', array($this, 'field_checkbox'), 'office-mail-connector-settings', 'omc_server_section', array('name' => 'use_ssl'));

        add_settings_field('access_role', 'Plugin Access Role', array($this, 'field_role_select'), 'office-mail-connector-settings', 'omc_access_section', array('name' => 'access_role'));
        add_settings_field('mcp_access_role', 'MCP Connection Role', array($this, 'field_role_select'), 'office-mail-connector-settings', 'omc_access_section', array('name' => 'mcp_access_role'));
    }

    public function sanitize_settings($input) {
        $sanitized = array();

        $fields = array('imap_server', 'imap_port', 'smtp_server', 'smtp_port');
        foreach ($fields as $field) {
            if (isset($input[$field])) {
                $sanitized[$field] = sanitize_text_field($input[$field]);
            }
        }
        $sanitized['use_ssl'] = !empty($input['use_ssl']) ? 1 : 0;

        if (!empty($input['access_role'])) {
            $sanitized['access_role'] = sanitize_key($input['access_role']);
        }
        if (!empty($input['mcp_access_role'])) {
            $sanitized['mcp_access_role'] = sanitize_key($input['mcp_access_role']);
        }

        return $sanitized;
    }

    public function field_text($args) {
        $val = isset($this->options[$args['name']]) ? esc_attr($this->options[$args['name']]) : '';
        echo '<input type="text" name="omc_settings[' . $args['name'] . ']" value="' . $val . '" placeholder="' . $args['placeholder'] . '" class="regular-text">';
    }

    public function field_checkbox($args) {
        $checked = isset($this->options[$args['name']]) ? 'checked' : '';
        echo '<input type="checkbox" name="omc_settings[' . $args['name'] . ']" ' . $checked . '>';
    }

    public function field_role_select($args) {
        $roles = $this->get_available_roles();
        $current = isset($this->options[$args['name']]) ? $this->options[$args['name']] : '';

        echo '<select name="omc_settings[' . $args['name'] . ']">';
        echo '<option value="">-- Select Role --</option>';

        foreach ($roles as $slug => $name) {
            $selected = ($current === $slug) ? 'selected' : '';
            echo '<option value="' . esc_attr($slug) . '" ' . $selected . '>' . esc_html($name) . '</option>';
        }

        echo '</select>';

        if ($args['name'] === 'access_role') {
            echo '<p class="description">Users with this role can access the Office Mail dashboard and view assigned mailboxes.</p>';
        } elseif ($args['name'] === 'mcp_access_role') {
            echo '<p class="description">Users with this role can access MCP server connections (if Royal MCP plugin is active).</p>';
        }
    }

    // ===================== AJAX: GET USERS/ROLES =====================
    public function ajax_get_users_roles() {
        check_ajax_referer('omc_nonce', 'nonce');

        $type = sanitize_text_field($_POST['type']);
        $items = array();

        if ($type === 'user') {
            $users = get_users(array('fields' => array('ID', 'display_name', 'user_email')));
            foreach ($users as $user) {
                $items[] = array(
                    'id' => $user->ID,
                    'name' => $user->display_name . ' (' . $user->user_email . ')'
                );
            }
        } elseif ($type === 'role') {
            $roles = $this->get_available_roles();
            foreach ($roles as $slug => $name) {
                $items[] = array(
                    'id' => $slug,
                    'name' => $name
                );
            }
        }

        wp_send_json(array('success' => true, 'items' => $items));
    }

    // ===================== INBOX VIEWER =====================
    public function render_inbox() {
        if (!current_user_can('omc_access_mail')) {
            wp_die('You do not have permission to access the inbox.');
        }

        global $wpdb;

        $accessible = $this->accessible_mailboxes();

        $active_box_id = !empty($_GET['mailbox']) ? intval($_GET['mailbox']) : 0;
        $active_box = null;
        $emails = array();
        $error = '';

        if ($active_box_id > 0) {
            foreach ($accessible as $box) {
                if ($box->id == $active_box_id) {
                    $active_box = $box;
                    break;
                }
            }

            if ($active_box) {
                $password = $this->decrypt_password($active_box->password_encrypted);
                $result = $this->fetch_inbox($active_box->email, $password, 'INBOX', 50);
                if (isset($result['success'])) {
                    $emails = $result['messages'];
                } else {
                    $error = $result['error'] ?? 'Failed to fetch emails';
                }
            }
        }

        $view_email = !empty($_GET['read']) ? intval($_GET['read']) : 0;
        ?>
        <div class="wrap">
            <h1>Inbox</h1>

            <?php if ($error): ?>
            <div class="notice notice-error">
                <p><strong>Error:</strong> <?php echo esc_html($error); ?></p>
                <p>Check server settings and mailbox credentials.</p>
            </div>
            <?php endif; ?>

            <div class="omc-inbox-layout">
                <div class="omc-inbox-sidebar">
                    <h3>Mailboxes</h3>
                    <ul class="omc-mailbox-list">
                        <?php foreach ($accessible as $box): 
                            $is_active = ($active_box_id == $box->id);
                        ?>
                        <li class="<?php echo $is_active ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('admin.php?page=office-mail-connector-inbox&mailbox=' . $box->id); ?>">
                                <strong><?php echo esc_html($box->name); ?></strong>
                                <span class="omc-mailbox-email"><?php echo esc_html($box->email); ?></span>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="omc-inbox-main">
                    <?php if (!$active_box): ?>
                    <div class="omc-empty-state">
                        <p>Select a mailbox from the sidebar to view emails.</p>
                    </div>

                    <?php elseif ($view_email > 0 && isset($emails[$view_email - 1])): 
                        $email = $emails[$view_email - 1];
                    ?>
                    <div class="omc-email-read">
                        <div class="omc-email-header">
                            <a href="<?php echo admin_url('admin.php?page=office-mail-connector-inbox&mailbox=' . $active_box->id); ?>" class="button">&larr; Back to Inbox</a>
                            <h2><?php echo esc_html($email['subject']); ?></h2>
                            <div class="omc-email-meta">
                                <p><strong>From:</strong> <?php echo esc_html($email['from']); ?></p>
                                <p><strong>To:</strong> <?php echo esc_html($email['to']); ?></p>
                                <p><strong>Date:</strong> <?php echo esc_html($email['date']); ?></p>
                            </div>
                        </div>
                        <div class="omc-email-body">
                            <?php echo wp_kses_post($email['body']); ?>
                        </div>
                        <div class="omc-email-actions">
                            <button class="button button-primary omc-reply-btn" data-from="<?php echo esc_attr($email['from']); ?>" data-subject="Re: <?php echo esc_attr($email['subject']); ?>">Reply</button>
                            <button class="button omc-forward-btn">Forward</button>
                        </div>
                    </div>

                    <div class="omc-reply-form" style="display:none; margin-top:20px;">
                        <h3>Reply</h3>
                        <form id="omc-reply-form">
                            <input type="hidden" name="mailbox_id" value="<?php echo esc_attr($active_box->id); ?>">
                            <input type="hidden" name="to" id="reply-to" value="">
                            <table class="form-table">
                                <tr>
                                    <th>From</th>
                                    <td><input type="text" value="<?php echo esc_attr($active_box->email); ?>" disabled class="regular-text"></td>
                                </tr>
                                <tr>
                                    <th>To</th>
                                    <td><input type="text" id="reply-to-display" disabled class="regular-text"></td>
                                </tr>
                                <tr>
                                    <th>Subject</th>
                                    <td><input type="text" name="subject" id="reply-subject" class="regular-text"></td>
                                </tr>
                                <tr>
                                    <th>Message</th>
                                    <td><textarea name="body" rows="10" class="large-text"></textarea></td>
                                </tr>
                            </table>
                            <button type="submit" class="button button-primary">Send Reply</button>
                            <button type="button" class="button omc-cancel-reply">Cancel</button>
                        </form>
                    </div>

                    <?php else: ?>
                    <div class="omc-email-list-header">
                        <h2><?php echo esc_html($active_box->name); ?> <span class="omc-email-count">(<?php echo count($emails); ?> emails)</span></h2>
                        <button class="button omc-refresh-inbox" data-mailbox="<?php echo esc_attr($active_box->id); ?>">Refresh</button>
                        <button class="button button-primary omc-compose-btn">Compose</button>
                    </div>

                    <?php if (empty($emails)): ?>
                    <div class="omc-empty-state">
                        <p>No emails found in this mailbox.</p>
                    </div>
                    <?php else: ?>
                    <table class="wp-list-table widefat fixed striped omc-email-table">
                        <thead>
                            <tr>
                                <th class="column-cb"><input type="checkbox"></th>
                                <th>From</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($emails as $index => $email): 
                                $row_class = !empty($email['unread']) ? 'unread' : 'read';
                            ?>
                            <tr class="<?php echo esc_attr($row_class); ?>">
                                <td><input type="checkbox"></td>
                                <td><strong><?php echo esc_html($email['from']); ?></strong></td>
                                <td>
                                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-inbox&mailbox=' . $active_box->id . '&read=' . ($index + 1)); ?>">
                                        <?php echo esc_html($email['subject']); ?>
                                    </a>
                                </td>
                                <td><?php echo esc_html($email['date']); ?></td>
                                <td>
                                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-inbox&mailbox=' . $active_box->id . '&read=' . ($index + 1)); ?>" class="button button-small">Read</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>

                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    // ===================== ROLE MANAGEMENT PAGE =====================
    public function render_roles() {
        $roles = $this->get_available_roles();
        $access_role = !empty($this->options['access_role']) ? $this->options['access_role'] : 'omc_user';
        $mcp_role = !empty($this->options['mcp_access_role']) ? $this->options['mcp_access_role'] : '';

        $message = '';
        if (!empty($_GET['role_created'])) $message = 'Role created successfully!';
        if (!empty($_GET['duplicates_removed'])) $message = intval($_GET['duplicates_removed']) . ' duplicate role(s) removed.';
        if (!empty($_GET['error'])) {
            $error = sanitize_text_field($_GET['error']);
            if ($error === 'role_exists') $message = 'Error: Role already exists.';
            elseif ($error === 'missing_fields') $message = 'Error: Please fill in all fields.';
            elseif ($error === 'create_failed') $message = 'Error: Failed to create role.';
        }
        ?>
        <div class="wrap">
            <h1>Role Access Management</h1>

            <?php if ($message): ?>
            <div class="notice notice-<?php echo strpos($message, 'Error') !== false ? 'error' : 'success'; ?> is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
            <?php endif; ?>

            <div class="omc-card">
                <h2>Current Access Configuration</h2>
                <table class="widefat">
                    <tr>
                        <th>Plugin Access Role</th>
                        <td><code><?php echo esc_html($access_role); ?></code></td>
                        <td>Can access Office Mail dashboard and mailboxes</td>
                    </tr>
                    <tr>
                        <th>MCP Connection Role</th>
                        <td><code><?php echo esc_html($mcp_role ? $mcp_role : 'Not set'); ?></code></td>
                        <td>Can access MCP server connections</td>
                    </tr>
                </table>
            </div>

            <div class="omc-card">
                <h2>Available WordPress Roles</h2>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>Role Slug</th>
                            <th>Display Name</th>
                            <th>Has Mail Access</th>
                            <th>Has MCP Access</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roles as $slug => $name): 
                            $role = get_role($slug);
                            $has_mail = $role && $role->has_cap('omc_access_mail');
                            $has_mcp = $role && $role->has_cap('omc_access_mcp');
                        ?>
                        <tr>
                            <td><code><?php echo esc_html($slug); ?></code></td>
                            <td><?php echo esc_html($name); ?></td>
                            <td><?php echo $has_mail ? '<span class="omc-status-dot omc-status-green"></span> Yes' : '<span class="omc-status-dot omc-status-red"></span> No'; ?></td>
                            <td><?php echo $has_mcp ? '<span class="omc-status-dot omc-status-green"></span> Yes' : '<span class="omc-status-dot omc-status-red"></span> No'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="omc-card">
                <h2>Create New Role</h2>
                <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                    <?php wp_nonce_field('omc_create_role_nonce'); ?>
                    <input type="hidden" name="action" value="omc_create_role">
                    <table class="form-table">
                        <tr>
                            <th>Role Slug</th>
                            <td><input type="text" name="role_slug" placeholder="e.g., ecosystem_agent" required></td>
                        </tr>
                        <tr>
                            <th>Display Name</th>
                            <td><input type="text" name="role_name" placeholder="e.g., Ecosystem Agent" required></td>
                        </tr>
                        <tr>
                            <th>Capabilities</th>
                            <td>
                                <label><input type="checkbox" name="cap_mail" checked> Access Office Mail</label><br>
                                <label><input type="checkbox" name="cap_mcp"> Access MCP Connections</label><br>
                                <label><input type="checkbox" name="cap_manage"> Manage Settings</label>
                            </td>
                        </tr>
                    </table>
                    <?php submit_button('Create Role'); ?>
                </form>
            </div>

            <div class="omc-card">
                <h2>Remove Duplicate Roles</h2>
                <p>If you see multiple roles with the same display name, use this tool to clean them up.</p>
                <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                    <?php wp_nonce_field('omc_remove_duplicates_nonce'); ?>
                    <input type="hidden" name="action" value="omc_remove_duplicate_roles">
                    <?php submit_button('Remove Duplicate Roles', 'secondary'); ?>
                </form>
            </div>

            <div class="omc-card">
                <h2>Assign Users to Roles</h2>
                <p>To assign users to the Office Mail access role, go to <a href="<?php echo admin_url('users.php'); ?>">Users</a> and edit individual users.</p>
            </div>
        </div>
        <?php
    }

    // ===================== MAILBOX MANAGEMENT =====================
    public function render_mailboxes() {
        global $wpdb;
        $can_manage = current_user_can('omc_manage_settings');

        $message = '';
        if (!empty($_GET['saved'])) $message = 'Mailbox saved successfully!';
        if (!empty($_GET['deleted'])) $message = 'Mailbox deleted!';
        if (!empty($_GET['error'])) {
            $error = sanitize_text_field($_GET['error']);
            if ($error === 'missing_fields') $message = 'Error: Name and email are required.';
        }

        $mailboxes = $wpdb->get_results("SELECT * FROM {$this->table_name} ORDER BY id DESC");
        $users = get_users(array('fields' => array('ID', 'display_name', 'user_email')));
        $roles = $this->get_available_roles();

        $edit_id = !empty($_GET['edit']) ? intval($_GET['edit']) : 0;
        $edit_box = null;
        if ($edit_id > 0) {
            $edit_box = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table_name} WHERE id = %d", $edit_id));
        }
        ?>
        <div class="wrap">
            <h1>Mailboxes</h1>

            <?php if ($message): ?>
            <div class="notice notice-<?php echo strpos($message, 'Error') !== false ? 'error' : 'success'; ?> is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
            <?php endif; ?>

            <h2>Existing Mailboxes</h2>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email Address</th>
                        <th>Assigned To</th>
                        <th>Alias</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($mailboxes): foreach ($mailboxes as $box): 
                        $assign_label = $box->assign_type === 'user' ? 'User' : 'Role';
                        $assign_name = '';
                        if ($box->assign_type === 'user') {
                            $user = get_user_by('id', $box->assign_target);
                            $assign_name = $user ? $user->display_name : 'Unknown';
                        } else {
                            $assign_name = isset($roles[$box->assign_target]) ? $roles[$box->assign_target] : $box->assign_target;
                        }
                    ?>
                    <tr>
                        <td><?php echo esc_html($box->id); ?></td>
                        <td><?php echo esc_html($box->name); ?></td>
                        <td><?php echo esc_html($box->email); ?></td>
                        <td><?php echo esc_html($assign_label . ': ' . $assign_name); ?></td>
                        <td><?php echo esc_html($box->send_alias ? $box->send_alias : '—'); ?></td>
                        <td>
                            <a href="<?php echo admin_url('admin.php?page=office-mail-connector-mailboxes&edit=' . $box->id); ?>" class="button button-small">Edit</a>
                            <a href="<?php echo wp_nonce_url(admin_url('admin-post.php?action=omc_delete_mailbox&id=' . $box->id), 'omc_delete_mailbox_nonce'); ?>" class="button button-small button-link-delete" onclick="return confirm('Delete this mailbox?')">Delete</a>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr><td colspan="6">No mailboxes found. Add one below.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($can_manage): ?>
            <h2><?php echo $edit_box ? 'Edit Mailbox' : 'Add New Mailbox'; ?></h2>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('omc_save_mailbox_nonce'); ?>
                <input type="hidden" name="action" value="omc_save_mailbox">
                <?php if ($edit_box): ?>
                <input type="hidden" name="mailbox_id" value="<?php echo esc_attr($edit_box->id); ?>">
                <?php endif; ?>

                <table class="form-table">
                    <tr>
                        <th>Mailbox Name</th>
                        <td><input type="text" name="mb_name" value="<?php echo $edit_box ? esc_attr($edit_box->name) : ''; ?>" placeholder="e.g., Operations" required></td>
                    </tr>
                    <tr>
                        <th>Email Address</th>
                        <td><input type="email" name="mb_email" value="<?php echo $edit_box ? esc_attr($edit_box->email) : ''; ?>" placeholder="ops@yourdomain.com" required></td>
                    </tr>
                    <tr>
                        <th>Password</th>
                        <td>
                            <input type="password" name="mb_password" placeholder="<?php echo $edit_box ? 'Leave blank to keep current' : 'Stored encrypted'; ?>">
                            <?php if ($edit_box): ?><p class="description">Leave blank to keep existing password</p><?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Assign To</th>
                        <td>
                            <select name="mb_assign_type" id="mb-assign-type" required>
                                <option value="user" <?php selected($edit_box && $edit_box->assign_type === 'user'); ?>>Specific User</option>
                                <option value="role" <?php selected($edit_box && $edit_box->assign_type === 'role'); ?>>User Role</option>
                            </select>
                            <select name="mb_assign_target" id="mb-assign-target" required>
                                <option value="">-- Select --</option>
                                <?php if ($edit_box && $edit_box->assign_type === 'user'): 
                                    foreach ($users as $user): ?>
                                    <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($edit_box->assign_target == $user->ID); ?>>
                                        <?php echo esc_html($user->display_name . ' (' . $user->user_email . ')'); ?>
                                    </option>
                                    <?php endforeach;
                                elseif ($edit_box && $edit_box->assign_type === 'role'):
                                    foreach ($roles as $slug => $name): ?>
                                    <option value="<?php echo esc_attr($slug); ?>" <?php selected($edit_box->assign_target === $slug); ?>>
                                        <?php echo esc_html($name); ?>
                                    </option>
                                    <?php endforeach;
                                endif; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Send-As Alias</th>
                        <td><input type="text" name="mb_alias" value="<?php echo $edit_box ? esc_attr($edit_box->send_alias) : ''; ?>" placeholder="display@yourdomain.com (optional)"></td>
                    </tr>
                </table>
                <?php submit_button($edit_box ? 'Update Mailbox' : 'Add Mailbox'); ?>
            </form>
            <?php else: ?>
            <p><em>You need the <code>omc_manage_settings</code> capability to manage mailboxes.</em></p>
            <?php endif; ?>
        </div>
        <?php
    }

    // ===================== IMAP FETCH =====================
    public function fetch_inbox($mailbox_email, $password, $folder = 'INBOX', $limit = 50) {
        $server = $this->options['imap_server'];
        $port = $this->options['imap_port'];
        $ssl = !empty($this->options['use_ssl']) ? '/ssl' : '';

        if (empty($server) || empty($port)) {
            return array('error' => 'IMAP server not configured. Go to Settings.');
        }

        $connection_string = "{{$server}:{$port}/imap{$ssl}}" . $folder;

        $inbox = @imap_open($connection_string, $mailbox_email, $password);
        if (!$inbox) {
            return array('error' => imap_last_error());
        }

        $emails = imap_search($inbox, 'ALL');
        $messages = array();

        if ($emails) {
            rsort($emails);
            $emails = array_slice($emails, 0, $limit);

            foreach ($emails as $email_id) {
                $header = imap_headerinfo($inbox, $email_id);
                $structure = imap_fetchstructure($inbox, $email_id);

                $body = '';
                if (isset($structure->parts) && count($structure->parts)) {
                    $body = $this->get_part($inbox, $email_id, $structure);
                } else {
                    $body = imap_body($inbox, $email_id);
                }

                $messages[] = array(
                    'id' => $email_id,
                    'subject' => isset($header->subject) ? $this->decode_mime($header->subject) : '(no subject)',
                    'from' => isset($header->fromaddress) ? $this->decode_mime($header->fromaddress) : '',
                    'to' => isset($header->toaddress) ? $this->decode_mime($header->toaddress) : '',
                    'date' => isset($header->date) ? $header->date : '',
                    'body' => $body,
                    'unread' => !isset($header->Recent) || $header->Recent != 'R'
                );
            }
        }

        imap_close($inbox);
        return array('success' => true, 'messages' => $messages, 'count' => count($messages));
    }

    private function get_part($inbox, $uid, $structure, $part_number = '') {
        $data = $part_number ? imap_fetchbody($inbox, $uid, $part_number) : imap_body($inbox, $uid);

        if ($structure->encoding == 3) {
            $data = base64_decode($data);
        } elseif ($structure->encoding == 4) {
            $data = quoted_printable_decode($data);
        }

        if (isset($structure->parts) && count($structure->parts)) {
            foreach ($structure->parts as $key => $sub_structure) {
                $prefix = $part_number ? $part_number . '.' : '';
                $data .= $this->get_part($inbox, $uid, $sub_structure, $prefix . ($key + 1));
            }
        }

        return $data;
    }

    private function decode_mime($string) {
        $decoded = imap_mime_header_decode($string);
        $text = '';
        foreach ($decoded as $part) {
            $text .= $part->text;
        }
        return $text;
    }

    // ===================== SMTP SEND =====================
    public function send_mail($from_email, $from_password, $to, $subject, $body, $from_alias = '') {
        $server = $this->options['smtp_server'];
        $port = $this->options['smtp_port'];

        if (empty($server) || empty($port)) {
            return array('error' => 'SMTP server not configured. Go to Settings.');
        }

        $from_name = $from_alias ? $from_alias : $from_email;

        $headers = array(
            'From: ' . $from_name . ' <' . $from_email . '>',
            'Reply-To: ' . $from_email,
            'X-Mailer: OfficeMailConnector/1.1.2',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8'
        );

        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = $server;
                $mail->SMTPAuth = true;
                $mail->Username = $from_email;
                $mail->Password = $from_password;
                $mail->SMTPSecure = ($port == 465) ? 'ssl' : 'tls';
                $mail->Port = $port;

                $mail->setFrom($from_email, $from_name);
                $mail->addAddress($to);
                $mail->Subject = $subject;
                $mail->Body = $body;
                $mail->isHTML(true);

                $mail->send();
                return array('success' => true, 'message' => 'Sent via SMTP');
            } catch (Exception $e) {
                return array('error' => $mail->ErrorInfo);
            }
        } else {
            $sent = wp_mail($to, $subject, $body, implode("\r\n", $headers));
            return $sent ? array('success' => true, 'message' => 'Sent via wp_mail') : array('error' => 'wp_mail failed');
        }
    }

    // ===================== AJAX HANDLERS =====================
    public function ajax_test_connection() {
        if (!current_user_can('manage_options')) {
            wp_send_json(array('error' => 'Permission denied'));
        }
        check_ajax_referer('omc_nonce', 'nonce');

        global $wpdb;
        $results = array();
        foreach ($wpdb->get_results("SELECT * FROM {$this->table_name}") as $box) {
            $r = $this->fetch_inbox($box->email, $this->decrypt_password($box->password_encrypted), 'INBOX', 1);
            $results[] = array('name' => $box->name, 'email' => $box->email,
                               'ok' => isset($r['success']), 'error' => isset($r['error']) ? $r['error'] : '');
        }
        wp_send_json(array('success' => true, 'results' => $results));
    }

    public function ajax_fetch_inbox() {
        if (!current_user_can('omc_access_mail')) {
            wp_send_json(array('error' => 'Permission denied'));
        }
        check_ajax_referer('omc_nonce', 'nonce');

        $mailbox_id = intval($_POST['mailbox_id']);
        wp_send_json(array('success' => true, 'messages' => array()));
    }

    public function ajax_send_mail() {
        if (!current_user_can('omc_send_mail')) {
            wp_send_json(array('error' => 'Permission denied'));
        }
        check_ajax_referer('omc_nonce', 'nonce');

        // The browser only says which mailbox; the address and password come from the server.
        $mailbox_id = isset($_POST['mailbox_id']) ? intval($_POST['mailbox_id']) : 0;
        $box = null;
        foreach ($this->accessible_mailboxes() as $b) {
            if (intval($b->id) === $mailbox_id) { $box = $b; break; }
        }
        if (!$box) {
            wp_send_json(array('error' => 'Mailbox not available'));
        }
        $to = sanitize_email($_POST['to']);
        $subject = sanitize_text_field($_POST['subject']);
        $body = wp_kses_post($_POST['body']);

        $result = $this->send_mail($box->email, $this->decrypt_password($box->password_encrypted), $to, $subject, $body, $box->send_alias);
        wp_send_json($result);
    }

    // ===================== ASSETS =====================
    public function enqueue_assets($hook) {
        if (strpos($hook, 'office-mail-connector') === false) return;
        wp_enqueue_style('omc-admin-css', plugins_url('css/admin.css', __FILE__));
        wp_enqueue_script('omc-admin-js', plugins_url('js/admin.js', __FILE__), array('jquery'), '1.2.0', true);
        wp_localize_script('omc-admin-js', 'omc_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('omc_nonce')
        ));
    }

    // ===================== DASHBOARD =====================
    public function render_dashboard() {
        if (!current_user_can('omc_access_mail')) {
            wp_die('You do not have permission to access Office Mail.');
        }
        ?>
        <div class="wrap">
            <h1>Office Mail Connector</h1>
            <div class="omc-dashboard">
                <div class="omc-card">
                    <h2>Connection Status</h2>
                    <p>IMAP Server: <code><?php echo esc_html($this->options['imap_server'] ?? 'Not set'); ?></code></p>
                    <p>SMTP Server: <code><?php echo esc_html($this->options['smtp_server'] ?? 'Not set'); ?></code></p>
                    <p>Access Role: <code><?php echo esc_html($this->role_name); ?></code></p>
                    <button class="button" id="omc-test-all">Test All Connections</button>
                </div>
                <div class="omc-card">
                    <h2>Quick Actions</h2>
                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-inbox'); ?>" class="button">Open Inbox</a>
                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-settings'); ?>" class="button">Configure Server</a>
                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-mailboxes'); ?>" class="button">Manage Mailboxes</a>
                    <a href="<?php echo admin_url('admin.php?page=office-mail-connector-roles'); ?>" class="button">Role Access</a>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_settings() {
        if (!current_user_can('omc_manage_settings')) {
            wp_die('You do not have permission to manage settings.');
        }
        ?>
        <div class="wrap">
            <h1>Office Mail Settings</h1>
            <form method="post" action="options.php">
                <?php settings_fields('omc_settings_group'); ?>
                <?php do_settings_sections('office-mail-connector-settings'); ?>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

// Initialize
Office_Mail_Connector::get_instance();

// ===================== DATABASE TABLE =====================
register_activation_hook(__FILE__, 'omc_activate');
function omc_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'omc_mailboxes';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        name varchar(100) NOT NULL,
        email varchar(100) NOT NULL,
        password_encrypted text NOT NULL,
        assign_type varchar(20) NOT NULL DEFAULT 'user',
        assign_target varchar(100) NOT NULL,
        send_alias varchar(100) DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    if (!get_role('omc_user')) {
        add_role('omc_user', 'Office Mail User', array(
            'read' => true,
            'omc_access_mail' => true,
            'omc_send_mail' => true,
            'omc_view_mailboxes' => true,
        ));
    }

    $admin = get_role('administrator');
    if ($admin) {
        if (!$admin->has_cap('omc_access_mail')) $admin->add_cap('omc_access_mail');
        if (!$admin->has_cap('omc_send_mail')) $admin->add_cap('omc_send_mail');
        if (!$admin->has_cap('omc_view_mailboxes')) $admin->add_cap('omc_view_mailboxes');
        if (!$admin->has_cap('omc_manage_settings')) $admin->add_cap('omc_manage_settings');
        if (!$admin->has_cap('omc_access_mcp')) $admin->add_cap('omc_access_mcp');
    }
}

register_uninstall_hook(__FILE__, 'omc_uninstall');
function omc_uninstall() {
    global $wpdb;
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}omc_mailboxes");
    delete_option('omc_settings');

    $admin = get_role('administrator');
    if ($admin) {
        $admin->remove_cap('omc_access_mail');
        $admin->remove_cap('omc_send_mail');
        $admin->remove_cap('omc_view_mailboxes');
        $admin->remove_cap('omc_manage_settings');
        $admin->remove_cap('omc_access_mcp');
    }

    remove_role('omc_user');
}
