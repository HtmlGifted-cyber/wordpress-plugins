<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
function hg_alm_uninstall_site() {
    global $wpdb;
    wp_clear_scheduled_hook('hg_alm_prune');
    delete_option('hg_alm_catalog');
    delete_option('hg_alm_track');
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'hg_alm_daily');
}
if(is_multisite()) {
    foreach(get_sites(array('fields'=>'ids','number'=>0)) as $id) {
        switch_to_blog((int)$id); hg_alm_uninstall_site(); restore_current_blog();
    }
} else hg_alm_uninstall_site();
