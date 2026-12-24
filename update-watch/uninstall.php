<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
$ids=is_multisite()?get_sites(array('fields'=>'ids','number'=>0)):array(get_current_blog_id());
foreach ($ids as $id) {
    if (is_multisite()) switch_to_blog((int)$id);
    delete_option('hg_update_watch_state');
    delete_option('hg_update_watch_fatal');
    wp_clear_scheduled_hook('hg_update_watch_daily');
    wp_clear_scheduled_hook('hg_update_watch_followup');
    if (is_multisite()) restore_current_blog();
}
