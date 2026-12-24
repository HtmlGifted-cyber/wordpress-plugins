<?php
/**
 * Plugin Name: Update Watch
 * Plugin URI: https://github.com/HtmlGifted-cyber/wordpress-plugins
 * Description: Observe WordPress core, plugin and theme changes with before/after inventories and local health checks. No automatic rollback or repair.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry / HtmlGifted-cyber
 * Author URI: https://github.com/HtmlGifted-cyber
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: update-watch
 */
defined('ABSPATH') || exit;

final class HG_Update_Watch {
    const OPTION = 'hg_update_watch_state';
    const FATAL = 'hg_update_watch_fatal';
    const DAILY = 'hg_update_watch_daily';
    const FOLLOWUP = 'hg_update_watch_followup';
    const SLUG = 'hg-update-watch';
    const CHECK_ACTION = 'hg_update_watch_check';
    const PLUGIN_LIMIT = 250;
    const THEME_LIMIT = 100;
    const HISTORY_LIMIT = 50;
    const CHANGE_LIMIT = 100;
    const RETENTION_DAYS = 90;

    public static function state() {
        $saved = get_option(self::OPTION,array());
        $state=wp_parse_args(is_array($saved)?$saved:array(),array(
            'latest'=>null,'history'=>array(),'pending'=>0,'probes'=>array()
        ));
        // Hide history and probes outside retention even when WP-Cron has been delayed.
        $cutoff=time()-self::RETENTION_DAYS*DAY_IN_SECONDS;
        foreach (array('history','probes') as $key) {
            $state[$key]=array_values(array_filter((array)$state[$key],function($row)use($cutoff){
                return is_array($row) && !empty($row['time']) && (int)$row['time']>=$cutoff;
            }));
        }
        return $state;
    }

    private static function store($state) {
        update_option(self::OPTION,$state,false);
    }

    private static function plain($value,$length=120) {
        if (!is_scalar($value)) return '';
        return substr(sanitize_text_field((string)$value),0,$length);
    }

    public static function activate($network_wide=false) {
        if ($network_wide) wp_die(esc_html__('Activate Update Watch individually on each site. Network-wide activation is not supported.','update-watch'));
        add_option(self::OPTION,self::state(),'','no');
        add_option(self::FATAL,array(),'','no');
        self::capture('activation');
        if (!wp_next_scheduled(self::DAILY)) wp_schedule_event(time()+HOUR_IN_SECONDS,'daily',self::DAILY);
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::DAILY);
        wp_clear_scheduled_hook(self::FOLLOWUP);
    }

    private static function entry($title,$version,$active) {
        return array('name'=>self::plain($title),'version'=>self::plain($version,80),'active'=>$active);
    }

    public static function inventory() {
        if (!function_exists('get_plugins')) require_once ABSPATH.'wp-admin/includes/plugin.php';
        // Refresh WordPress's component metadata caches without deleting update availability transients.
        wp_clean_plugins_cache(false);
        wp_clean_themes_cache(false);
        $all = get_plugins();
        ksort($all,SORT_STRING);
        $active = array_map('strval',(array)get_option('active_plugins',array()));
        $network = is_multisite() ? array_keys((array)get_site_option('active_sitewide_plugins',array())) : array();
        $active_all = array_unique(array_merge($active,$network));
        $missing = array_values(array_diff($active_all,array_keys($all)));
        $plugins = array();
        foreach (array_slice($all,0,self::PLUGIN_LIMIT,true) as $id=>$metadata) {
            if (strlen($id)>240) continue;
            $plugins[$id] = self::entry($metadata['Name']??$id,$metadata['Version']??'',
                in_array($id,$network,true)?'network-active':(in_array($id,$active,true)?'active':'inactive'));
        }
        $all_themes=wp_get_themes();
        ksort($all_themes,SORT_STRING);
        $stylesheet=(string)get_option('stylesheet');
        $template=(string)get_option('template');
        $themes=array();
        foreach (array_slice($all_themes,0,self::THEME_LIMIT,true) as $id=>$theme) {
            if (strlen($id)>240) continue;
            $themes[$id]=self::entry($theme->get('Name'),$theme->get('Version'),
                $id===$stylesheet?'active':($id===$template?'parent':'inactive'));
        }
        return array(
            'core'=>self::plain(get_bloginfo('version'),80),
            'php'=>self::plain(PHP_VERSION,80),
            'plugins'=>$plugins,
            'themes'=>$themes,
            'plugins_total'=>count($all),
            'themes_total'=>count($all_themes),
            'plugins_complete'=>count($plugins)===count($all),
            'themes_complete'=>count($themes)===count($all_themes),
            'missing_active'=>count($missing),
            'active_theme_available'=>$stylesheet!=='' && wp_get_theme($stylesheet)->exists(),
            'parent_theme_available'=>$template!=='' && wp_get_theme($template)->exists(),
        );
    }

    public static function health($inventory) {
        global $wpdb;
        // Lightweight read-only query; suppress error messages, never store their contents.
        $previous=$wpdb->suppress_errors(true);
        $db = (string)$wpdb->get_var('SELECT 1') === '1';
        $wpdb->suppress_errors($previous);
        return array(
            'database'=>$db?'Observed OK':'Check failed',
            'active_theme'=>empty($inventory['active_theme_available'])?'Unavailable':'Present',
            'parent_theme'=>empty($inventory['parent_theme_available'])?'Unavailable':'Present',
            'active_plugins_missing'=>(int)$inventory['missing_active'],
            'cron'=>defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'WP-Cron disabled (external scheduler may be configured)' : 'WP-Cron not explicitly disabled',
            'php'=>self::plain(PHP_VERSION,80),
        );
    }

    public static function diff($before,$after) {
        if (!is_array($before) || !isset($before['inventory'],$before['health'])) return array('items'=>array(),'total'=>0);
        $old=$before['inventory'];
        $new=$after['inventory'];
        $items=array();
        $total=0;
        $add=function($area,$name,$field,$from,$to) use (&$items,&$total) {
            $total++;
            if (count($items)<self::CHANGE_LIMIT) {
                $items[]=array('area'=>$area,'name'=>self::plain($name,240),'field'=>$field,'before'=>self::plain($from,240),'after'=>self::plain($to,240));
            }
        };
        foreach (array('core'=>'WordPress core','php'=>'PHP runtime') as $key=>$label) {
            if (($old[$key]??'')!==($new[$key]??'')) $add('environment',$label,'version',$old[$key]??'Unknown',$new[$key]??'Unknown');
        }
        foreach (array('plugins'=>'Plugin','themes'=>'Theme') as $key=>$label) {
            $a=(array)($old[$key]??array());$b=(array)($new[$key]??array());
            $old_complete=!empty($old[$key.'_complete']);$new_complete=!empty($new[$key.'_complete']);
            foreach (array_unique(array_merge(array_keys($a),array_keys($b))) as $id) {
                if (!isset($a[$id])) {
                    $add($label,$id,'inventory',$old_complete?'Not installed':'Not in bounded inventory',
                        'Observed '.$b[$id]['version'].' ('.$b[$id]['active'].')');
                } elseif (!isset($b[$id])) {
                    $add($label,$id,'inventory','Observed '.$a[$id]['version'].' ('.$a[$id]['active'].')',
                        $new_complete?'Not installed':'Not in bounded inventory');
                } else {
                    if ($a[$id]['version']!==$b[$id]['version']) $add($label,$id,'version',$a[$id]['version'],$b[$id]['version']);
                    if ($a[$id]['active']!==$b[$id]['active']) $add($label,$id,'activation',$a[$id]['active'],$b[$id]['active']);
                }
            }
        }
        foreach ($after['health'] as $key=>$value) {
            if (($before['health'][$key]??null)!==$value && $key!=='php') {
                $add('health',$key,'indicator',$before['health'][$key]??'Unknown',$value);
            }
        }
        return array('items'=>$items,'total'=>$total);
    }

    public static function capture($reason='manual') {
        $reasons=array('activation','component-activation','component-deactivation','component-state-change','theme-switch','before-update','post-update','daily','manual');
        if (!in_array($reason,$reasons,true)) $reason='manual';
        $state=self::state();
        $inventory=self::inventory();
        $snapshot=array('time'=>time(),'reason'=>$reason,'inventory'=>$inventory,'health'=>self::health($inventory));
        $latest=$state['latest'];
        $delta=self::diff($latest,$snapshot);
        // Full inventory retained only for the latest baseline. Bounded change history contains differences and health summaries.
        $history=array_values(array_filter((array)$state['history'],function($event){
            return is_array($event) && !empty($event['time']) && (int)$event['time'] >= time()-self::RETENTION_DAYS*DAY_IN_SECONDS;
        }));
        if (!$latest || $delta['total']>0 || $reason!=='daily') {
            array_unshift($history,array(
                'time'=>$snapshot['time'],'reason'=>$reason,'from_time'=>$latest['time']??0,'changes'=>$delta['items'],'change_total'=>$delta['total'],
                'before_health'=>$latest['health']??array(),'after_health'=>$snapshot['health']
            ));
        }
        $state['history']=array_slice($history,0,self::HISTORY_LIMIT);
        $state['latest']=$snapshot;
        // Probe records are separately bounded and only originate from explicit manual checks.
        $state['probes']=array_slice(array_values(array_filter((array)$state['probes'],function($probe){
            return is_array($probe) && !empty($probe['time']) && (int)$probe['time']>=time()-self::RETENTION_DAYS*DAY_IN_SECONDS;
        })),0,10);
        if ($reason==='post-update' || $reason==='manual') {
            $state['pending']=0;
            wp_clear_scheduled_hook(self::FOLLOWUP);
        }
        self::store($state);
        self::prune_fatals();
        return $delta;
    }

    public static function before_update($response,$extra=array()) {
        // Always preserve original updater filter result.
        if (!is_wp_error($response) && $response!==false) self::capture('before-update');
        return $response;
    }

    public static function core_feedback($message) {
        // Core uses this filter while verifying and preparing the package. Snapshot once, without retaining feedback text.
        static $captured=false;
        if (!$captured) { $captured=true; self::capture('before-update'); }
        return $message;
    }

    public static function schedule_followup() {
        $state=self::state();
        $state['pending']=time();
        self::store($state);
        if (!wp_next_scheduled(self::FOLLOWUP)) wp_schedule_single_event(time()+60,self::FOLLOWUP);
    }

    public static function active_option_changed($old,$new) {
        if ($old===$new) return;
        // The option-update action happens after the new active list is stored (the deactivated_plugin action does not).
        $added=array_diff((array)$new,(array)$old);
        $removed=array_diff((array)$old,(array)$new);
        if ($added || $removed) self::capture($added && $removed?'component-state-change':($added?'component-activation':'component-deactivation'));
    }
    public static function network_active_changed($option,$new,$old) {
        self::active_option_changed(array_keys((array)$old),array_keys((array)$new));
    }
    public static function switch_event() { self::capture('theme-switch'); }
    public static function daily() { self::capture(!empty(self::state()['pending'])?'post-update':'daily'); }
    public static function followup() { self::capture('post-update'); }

    public static function fatal_type($error) {
        if (!is_array($error) || !isset($error['type'])) return '';
        $types=array(E_ERROR=>'Fatal error',E_PARSE=>'Parse error',E_CORE_ERROR=>'Core error',E_COMPILE_ERROR=>'Compile error',E_USER_ERROR=>'User error',E_RECOVERABLE_ERROR=>'Recoverable fatal');
        return $types[$error['type']]??'';
    }

    public static function fatal_area($file) {
        $file=wp_normalize_path(is_string($file)?$file:'');
        foreach (array('plugin'=>WP_PLUGIN_DIR,'theme'=>WP_CONTENT_DIR.'/themes','must-use plugin'=>WPMU_PLUGIN_DIR) as $area=>$path) {
            if (strpos($file,trailingslashit(wp_normalize_path($path)))===0) return $area;
        }
        if (strpos($file,trailingslashit(wp_normalize_path(ABSPATH.'wp-includes')))===0 || strpos($file,trailingslashit(wp_normalize_path(ABSPATH.'wp-admin')))===0) return 'core area';
        return 'other/unknown';
    }

    public static function fatal_records($now=null) {
        $now=$now===null?time():(int)$now;
        $rows=(array)get_option(self::FATAL,array());
        return array_values(array_filter($rows,function($row)use($now){
            return is_array($row) && !empty($row['time']) && (int)$row['time']>=$now-self::RETENTION_DAYS*DAY_IN_SECONDS;
        }));
    }

    private static function prune_fatals() {
        update_option(self::FATAL,array_slice(self::fatal_records(),0,30),false);
    }

    public static function record_fatal($error) {
        $type=self::fatal_type($error);
        if (!$type) return false;
        $records=self::fatal_records();
        // Keep only a coarse area/type and time. Never retain the error message, file path, request or trace.
        array_unshift($records,array('time'=>time(),'type'=>$type,'area'=>self::fatal_area($error['file']??'')));
        update_option(self::FATAL,array_slice($records,0,30),false);
        return true;
    }

    public static function on_shutdown() {
        $error=error_get_last();
        if (self::fatal_type($error) && function_exists('update_option')) {
            try { self::record_fatal($error); } catch (Throwable $ignored) {}
        }
    }

    public static function homepage_probe() {
        $now=time();
        // Only this site's configured public homepage; no arbitrary address argument, no redirects, no browser/session credentials.
        $url=(string)get_option('home');
        $parts=wp_parse_url($url);
        if (!(bool)get_option('blog_public') || !$parts || empty($parts['host'])
            || !in_array(strtolower($parts['scheme']??''),array('http','https'),true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !wp_http_validate_url($url)) {
            return array('time'=>$now,'result'=>'Not tested (homepage not eligible)','code'=>0);
        }
        // WP HTTP API safe URL validation is enabled; no redirect is followed. Only collect the response status.
        $response=wp_safe_remote_get(trailingslashit($url),array(
            'redirection'=>0,'timeout'=>4,'limit_response_size'=>1024,'cookies'=>array(),
            'headers'=>array('Accept'=>'text/html'),'user-agent'=>'Update Watch homepage health check/1.0'
        ));
        if (is_wp_error($response)) return array('time'=>$now,'result'=>'Request failed or unavailable','code'=>0);
        $code=(int)wp_remote_retrieve_response_code($response);
        return array('time'=>$now,'result'=>$code>=200 && $code<300?'HTTP response received':($code>=300 && $code<400?'Redirect observed (not followed)':'HTTP error or unexpected response'),'code'=>$code);
    }

    public static function manual_check() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied.','update-watch'));
        check_admin_referer(self::CHECK_ACTION);
        self::capture('manual');
        if (!empty($_POST['probe_homepage'])) {
            $state=self::state();
            array_unshift($state['probes'],self::homepage_probe());
            $state['probes']=array_slice($state['probes'],0,10);
            self::store($state);
        }
        wp_safe_redirect(add_query_arg('page',self::SLUG,admin_url('tools.php')));
        exit;
    }

    public static function menu() {
        add_management_page('Update Watch','Update Watch','manage_options',self::SLUG,array(__CLASS__,'dashboard'));
    }

    private static function timestamp($value) {
        return $value?gmdate('Y-m-d H:i:s',(int)$value).' UTC':'No prior snapshot';
    }

    private static function health_view($health) {
        $labels=array('database'=>'Database query','active_theme'=>'Active theme metadata','parent_theme'=>'Parent/default theme metadata','active_plugins_missing'=>'Active plugin entries absent from inventory','cron'=>'Scheduled checks','php'=>'PHP runtime');
        echo '<table class="widefat striped"><tbody>';
        foreach ($labels as $key=>$label) echo '<tr><th scope="row">'.esc_html($label).'</th><td>'.esc_html((string)($health[$key]??'Not tested')).'</td></tr>';
        echo '</tbody></table>';
    }

    public static function dashboard() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied.','update-watch'));
        $state=self::state();
        $latest=$state['latest'];
        $fatals=self::fatal_records();
        ?>
        <div class="wrap">
        <h1>Update Watch</h1>
        <p>Observe before-and-after version and lightweight health changes. A change close to an incident is a lead for investigation, <strong>not proof of cause</strong>.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::CHECK_ACTION); ?>">
            <?php wp_nonce_field(self::CHECK_ACTION); ?>
            <p><label><input type="checkbox" name="probe_homepage" value="1"> Also make one safe HTTP request to this site's public homepage (no redirects, no sign-in; status only).</label></p>
            <?php submit_button('Run health check and compare versions','primary','submit',false); ?>
        </form>
        <?php if (!empty($state['pending'])) : ?>
            <div class="notice notice-warning inline"><p>Update hook observed at <?php echo esc_html(self::timestamp($state['pending'])); ?>. A deferred post-update snapshot is pending. WP-Cron can be delayed; manual check is available.</p></div>
        <?php endif; ?>
        <h2>Current snapshot</h2>
        <?php if (!$latest) : ?><p>No snapshot yet. Run a check.</p>
        <?php else : ?>
            <p>Last checked: <?php echo esc_html(self::timestamp($latest['time'])); ?> &middot; WordPress <?php echo esc_html($latest['inventory']['core']); ?> &middot; <?php echo esc_html($latest['reason']); ?>.</p>
            <?php self::health_view($latest['health']); ?>
            <p>Tracked <?php echo esc_html(count($latest['inventory']['plugins'])); ?> of <?php echo esc_html($latest['inventory']['plugins_total']); ?> regular plugins and <?php echo esc_html(count($latest['inventory']['themes'])); ?> of <?php echo esc_html($latest['inventory']['themes_total']); ?> themes.</p>
            <?php if (!$latest['inventory']['plugins_complete'] || !$latest['inventory']['themes_complete']) : ?>
              <p><strong>Inventory limit reached:</strong> a missing item may simply have moved beyond the tracking limit.</p>
            <?php endif; ?>
            <details><summary>View current component versions</summary>
                <?php foreach (array('plugins'=>'Plugins','themes'=>'Themes') as $key=>$label) : ?>
                    <h3><?php echo esc_html($label); ?></h3><table class="widefat striped"><thead><tr><th>Name / ID</th><th>Version</th><th>State</th></tr></thead><tbody>
                    <?php foreach ($latest['inventory'][$key] as $id=>$row) : ?>
                        <tr><td><?php echo esc_html($row['name']); ?><br><code><?php echo esc_html($id); ?></code></td><td><?php echo esc_html($row['version']); ?></td><td><?php echo esc_html($row['active']); ?></td></tr>
                    <?php endforeach; ?></tbody></table>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <h2>Public homepage (optional manual probe)</h2>
        <?php if (empty($state['probes'])) : ?><p>Not tested. Use the checkbox above to request a status check.</p>
        <?php else : ?>
            <table class="widefat striped"><thead><tr><th>Checked</th><th>Observation</th><th>HTTP status</th></tr></thead><tbody>
            <?php foreach ($state['probes'] as $probe) : ?><tr><td><?php echo esc_html(self::timestamp($probe['time'])); ?></td><td><?php echo esc_html($probe['result']); ?></td><td><?php echo esc_html($probe['code']?:'—'); ?></td></tr><?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
        <p>HTTP success does not establish correct rendering, functionality, availability from other networks, payments, login, forms, checkout, or storage integrity. These remain unverified.</p>
        <h2>Change history</h2>
        <p>Most recent first; up to <?php echo esc_html(self::HISTORY_LIMIT); ?> events within <?php echo esc_html(self::RETENTION_DAYS); ?> days. A daily check with no observed change updates last checked without duplicating history.</p>
        <?php foreach ((array)$state['history'] as $event) : ?>
            <details style="margin:1em 0" <?php echo $event===$state['history'][0]?'open':''; ?>>
            <summary><?php echo esc_html(self::timestamp($event['time'])); ?> &middot; <?php echo esc_html($event['reason']); ?> &middot; <?php echo esc_html($event['change_total']); ?> observed changes</summary>
            <p>Compared with: <?php echo esc_html(self::timestamp($event['from_time'])); ?>.</p>
            <?php if (!$event['changes']) : ?><p>No change detected in tracked fields (not a complete functionality test).</p>
            <?php else : ?><table class="widefat striped"><thead><tr><th>Area</th><th>Component / indicator</th><th>Field</th><th>Before</th><th>After</th></tr></thead><tbody>
                <?php foreach ($event['changes'] as $change) : ?>
                    <tr><?php foreach (array('area','name','field','before','after') as $key) : ?><td><?php echo esc_html($change[$key]); ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody></table>
                <?php if ($event['change_total']>count($event['changes'])) : ?><p>Additional differences exceeded the per-event display limit.</p><?php endif; ?>
            <?php endif; ?>
            <details><summary>Before and after health indicators</summary><h4>Before</h4><?php self::health_view($event['before_health']); ?><h4>After</h4><?php self::health_view($event['after_health']); ?></details>
            </details>
        <?php endforeach; ?>
        <h2>Recent PHP fatal signals (best effort)</h2>
        <?php if (!$fatals) : ?><p>No fatal captured by Update Watch in the retention window. This is not proof no fatal occurred.</p>
        <?php else : ?><table class="widefat striped"><thead><tr><th>Observed</th><th>Type</th><th>Coarse area</th></tr></thead><tbody>
            <?php foreach ($fatals as $row) : ?><tr><td><?php echo esc_html(self::timestamp($row['time'])); ?></td><td><?php echo esc_html($row['type']); ?></td><td><?php echo esc_html($row['area']); ?></td></tr><?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
        <p>Only the fatal time, general type and broad code area are recorded. Fatal errors before this plugin loads or when WordPress/database is inaccessible might not be captured. No error text, file path, URL, trace or user information is retained.</p>
        <h2>What to do when a change appears</h2>
        <ol><li>Review the components that changed and the before/after health observations.</li><li>Use existing backups and staging/recovery tools; independently reproduce the issue including actual storefront and forms.</li><li>Ask the component maintainer to investigate or plan an approved repair/rollback. Update Watch never updates, disables, or rolls back a component itself.</li></ol>
        <p>Update Watch by Jeremy A. Henry / <a href="https://github.com/HtmlGifted-cyber/wordpress-plugins">HtmlGifted-cyber</a> &middot; GPL-2.0-or-later.</p>
        </div>
        <?php
    }
}
register_activation_hook(__FILE__,array('HG_Update_Watch','activate'));
register_deactivation_hook(__FILE__,array('HG_Update_Watch','deactivate'));
add_action('admin_menu',array('HG_Update_Watch','menu'));
add_action('admin_post_'.HG_Update_Watch::CHECK_ACTION,array('HG_Update_Watch','manual_check'));
add_filter('upgrader_pre_install',array('HG_Update_Watch','before_update'),10,2);
add_filter('update_feedback',array('HG_Update_Watch','core_feedback'),10,1);
add_action('upgrader_process_complete',array('HG_Update_Watch','schedule_followup'),10,0);
add_action('automatic_updates_complete',array('HG_Update_Watch','schedule_followup'),10,0);
add_action('update_option_active_plugins',array('HG_Update_Watch','active_option_changed'),10,2);
add_action('update_site_option_active_sitewide_plugins',array('HG_Update_Watch','network_active_changed'),10,3);
add_action('switch_theme',array('HG_Update_Watch','switch_event'),10,0);
add_action(HG_Update_Watch::DAILY,array('HG_Update_Watch','daily'));
add_action(HG_Update_Watch::FOLLOWUP,array('HG_Update_Watch','followup'));
register_shutdown_function(array('HG_Update_Watch','on_shutdown'));
