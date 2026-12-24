<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
// Network activation is unsupported. Clean each site if plugin was separately activated on a multisite network.
$ids = is_multisite() ? get_sites(array('fields'=>'ids','number'=>0)) : array(get_current_blog_id());
foreach ($ids as $id) {
    if (is_multisite()) switch_to_blog((int)$id);
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}hg_traffic_clarity");
    delete_option('hg_traffic_clarity_options');
    delete_option('hg_traffic_clarity_schema');
    wp_clear_scheduled_hook('hg_traffic_clarity_cleanup');
    if (is_multisite()) restore_current_blog();
}
