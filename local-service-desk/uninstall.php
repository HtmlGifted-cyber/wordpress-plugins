<?php
if(!defined('WP_UNINSTALL_PLUGIN'))exit;
global $wpdb;
$table=$wpdb->prefix.'hg_lsd_inquiries';
$wpdb->query("DROP TABLE IF EXISTS $table");
delete_option('hg_lsd_settings');wp_clear_scheduled_hook('hg_lsd_retention');
