<?php
// Explicit uninstall deletes only Inquiry Monitor's own local data (single-site activation).
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'hg_inquiry_monitor_events');
delete_option('hg_inquiry_monitor_settings_v1');
delete_option('hg_inquiry_monitor_schema_v1');
wp_clear_scheduled_hook('hg_inquiry_monitor_cleanup_v1');
