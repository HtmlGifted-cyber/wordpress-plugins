<?php
/**
 * Plugin Name: Inquiry Monitor
 * Plugin URI: https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/inquiry-monitor
 * Description: Monitor native WordPress mail outcomes and selected Contact Form 7 inquiry outcomes without collecting message contents.
 * Version: 1.0.0
 * Author: Jeremy A. Henry (HtmlGifted-cyber)
 * Author URI: https://github.com/HtmlGifted-cyber
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: hg-inquiry-monitor
 */
if (!defined('ABSPATH')) exit;

final class HG_Inquiry_Monitor {
    const SETTINGS = 'hg_inquiry_monitor_settings_v1';
    const SCHEMA = 'hg_inquiry_monitor_schema_v1';
    const CLEANUP = 'hg_inquiry_monitor_cleanup_v1';
    const MAX_PER_KIND = 2000;
    const MAX_FORM_IDS = 30;
    const VERSION = '1.0.0';
    private static $cf7_seen = array();

    public static function boot() {
        // Never consume the wp_mail payload, WP_Error data, or form field values.
        add_action('wp_mail_succeeded', array(__CLASS__, 'mail_accepted'), 10, 0);
        add_action('wp_mail_failed', array(__CLASS__, 'mail_failed'), 10, 0);
        add_action('wpcf7_mail_sent', array(__CLASS__, 'cf7_success'), 10, 1);
        add_action('wpcf7_mail_failed', array(__CLASS__, 'cf7_failed'), 10, 1);
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_hg_inquiry_monitor', array(__CLASS__, 'handle'));
        add_action(self::CLEANUP, array(__CLASS__, 'cleanup'));
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'hg_inquiry_monitor_events';
    }

    public static function activate($network_wide=false) {
        if ($network_wide && is_multisite()) wp_die('Inquiry Monitor supports individual site activation, not network-wide activation.');
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
kind varchar(12) NOT NULL,
form_id bigint(20) unsigned NOT NULL DEFAULT 0,
outcome varchar(24) NOT NULL,
occurred bigint(20) unsigned NOT NULL,
acknowledged bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY kind_id (kind,id),
KEY occurred (occurred),
KEY pending (kind,acknowledged,occurred)
) $charset;");
        if (!self::storage_ready()) wp_die('Inquiry Monitor could not create its local events table. Ask your administrator to check database permissions.');
        update_option(self::SCHEMA,self::VERSION,false);
        if (!wp_next_scheduled(self::CLEANUP)) wp_schedule_event(time()+HOUR_IN_SECONDS,'hourly',self::CLEANUP);
    }

    public static function deactivate($network_wide=false) {
        wp_clear_scheduled_hook(self::CLEANUP);
    }

    public static function storage_ready() {
        global $wpdb;
        $table=self::table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
    }

    public static function settings() {
        $s=get_option(self::SETTINGS,array());
        if (!is_array($s)) $s=array();
        return array(
            'mail'=>!empty($s['mail']),
            'cf7'=>!empty($s['cf7']),
            'forms'=>self::sanitize_ids(implode(',',array_filter((array)($s['forms']??array()),'is_scalar'))),
            'retention'=>in_array((int)($s['retention']??30),array(7,14,30,60,90),true)?(int)($s['retention']??30):30,
            'age'=>in_array((int)($s['age']??24),array(1,4,12,24,48,72),true)?(int)($s['age']??24):24,
        );
    }

    public static function sanitize_ids($raw) {
        if (!is_string($raw)) return array();
        $ids=array();
        foreach (preg_split('/[\s,]+/',substr($raw,0,2048),-1,PREG_SPLIT_NO_EMPTY) as $chunk) {
            if (preg_match('/^[1-9][0-9]{0,9}$/D',$chunk)) {
                $id=(int)$chunk;
                if ($id>0 && !in_array($id,$ids,true)) $ids[]=$id;
            }
            if (count($ids)>=self::MAX_FORM_IDS) break;
        }
        return $ids;
    }

    public static function save_settings($input) {
        $age=(int)($input['age']??24);
        $retention=(int)($input['retention']??30);
        $s=array(
            'mail'=>isset($input['mail']) && $input['mail']==='1',
            'cf7'=>isset($input['cf7']) && $input['cf7']==='1',
            'forms'=>self::sanitize_ids($input['forms']??''),
            'retention'=>in_array($retention,array(7,14,30,60,90),true)?$retention:30,
            'age'=>in_array($age,array(1,4,12,24,48,72),true)?$age:24,
        );
        update_option(self::SETTINGS,$s,false);
        self::cleanup();
        return $s;
    }

    private static function minute() {
        return (int)(floor(time()/60)*60);
    }

    private static function record($kind,$form_id,$outcome) {
        $valid=($kind==='mail' && $form_id===0 && in_array($outcome,array('accepted','failed'),true))
            || ($kind==='inquiry' && is_int($form_id) && $form_id>0 && in_array($outcome,array('reported_ok','reported_failed'),true));
        if (!$valid || get_option(self::SCHEMA)!==self::VERSION) return false;
        global $wpdb;
        $previous=$wpdb->suppress_errors(true); // Monitoring must never obstruct existing mail/form handling.
        try {
            $ok=$wpdb->insert(self::table(),array('kind'=>$kind,'form_id'=>$form_id,'outcome'=>$outcome,
                'occurred'=>self::minute(),'acknowledged'=>0),array('%s','%d','%s','%d','%d'));
            if ($ok===false) return false;
            self::prune_kind($kind,self::settings()['retention']);
            return true;
        } finally { $wpdb->suppress_errors($previous); }
    }

    public static function mail_accepted() {
        if (self::settings()['mail']) self::record('mail',0,'accepted');
    }

    public static function mail_failed() {
        if (self::settings()['mail']) self::record('mail',0,'failed');
    }

    public static function cf7_success($form) { self::cf7($form,'reported_ok'); }
    public static function cf7_failed($form) { self::cf7($form,'reported_failed'); }

    private static function cf7($form,$outcome) {
        $s=self::settings();
        if (!$s['cf7'] || !$s['forms'] || !is_object($form) || !is_a($form,'WPCF7_ContactForm') ||
            !is_callable(array($form,'id')) || !is_callable(array($form,'is_true'))) return;
        // Respect CF7's explicit no-storage preference. Never inspect posted data, recipient or response strings.
        if ($form->is_true('do_not_store')) return;
        $raw=$form->id();
        if (!is_int($raw) && !(is_string($raw) && preg_match('/^[1-9][0-9]{0,9}$/D',$raw))) return;
        $id=(int)$raw;
        if (!in_array($id,$s['forms'],true) || isset(self::$cf7_seen[$id])) return;
        // CF7 normally has a single submission per PHP request. Deduplicate repeated terminal hooks in that request.
        if (self::record('inquiry',$id,$outcome)) self::$cf7_seen[$id]=true;
    }

    private static function prune_kind($kind,$days) {
        if (!in_array($kind,array('mail','inquiry'),true)) return;
        global $wpdb;
        $t=self::table();
        // The only SQL identifier is generated from WordPress's configured table prefix.
        $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE kind = %s AND occurred < %d",$kind,time()-$days*DAY_IN_SECONDS));
        $keep_from=$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE kind = %s ORDER BY id DESC LIMIT 1 OFFSET %d",
            $kind,self::MAX_PER_KIND-1));
        if ($keep_from!==null) {
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE kind = %s AND id < %d",$kind,(int)$keep_from));
        }
    }

    public static function cleanup() {
        if (get_option(self::SCHEMA)!==self::VERSION) return;
        global $wpdb;
        $old=$wpdb->suppress_errors(true);
        try {
            $days=self::settings()['retention'];
            self::prune_kind('mail',$days);
            self::prune_kind('inquiry',$days);
        } finally { $wpdb->suppress_errors($old); }
    }

    public static function acknowledge($id,$reopen=false) {
        if ($id<=0) return false;
        global $wpdb;
        $t=self::table();
        // Only actionable failure or inquiry events may be reviewed/reopened. Native success never creates a task.
        $result=$wpdb->query($wpdb->prepare(
            "UPDATE $t SET acknowledged = %d WHERE id = %d AND ((kind = %s AND outcome = %s) OR kind = %s)",
            $reopen?0:self::minute(),$id,'mail','failed','inquiry'));
        return $result!==false;
    }

    public static function clear_records() {
        global $wpdb;
        return $wpdb->query('DELETE FROM '.self::table())!==false;
    }

    public static function overview() {
        global $wpdb;
        $t=self::table();
        $age=time()-self::settings()['age']*HOUR_IN_SECONDS;
        $cutoff=time()-self::settings()['retention']*DAY_IN_SECONDS;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT kind,outcome,COUNT(*) AS total,
SUM(CASE WHEN acknowledged = 0 THEN 1 ELSE 0 END) AS pending,
SUM(CASE WHEN acknowledged = 0 AND occurred < %d THEN 1 ELSE 0 END) AS aged
FROM $t WHERE occurred >= %d GROUP BY kind,outcome",$age,$cutoff),ARRAY_A);
        $summary=array('accepted'=>0,'failed'=>0,'mail_pending'=>0,'inquiries'=>0,'inquiry_failed'=>0,'inquiry_pending'=>0,'inquiry_aged'=>0);
        foreach ((array)$rows as $row) {
            if ($row['kind']==='mail') {
                if ($row['outcome']==='accepted') $summary['accepted']=(int)$row['total'];
                if ($row['outcome']==='failed') {
                    $summary['failed']=(int)$row['total'];
                    $summary['mail_pending']=(int)$row['pending'];
                }
            } elseif ($row['kind']==='inquiry') {
                $summary['inquiries']+=(int)$row['total'];
                $summary['inquiry_pending']+=(int)$row['pending'];
                $summary['inquiry_aged']+=(int)$row['aged'];
                if ($row['outcome']==='reported_failed') $summary['inquiry_failed']=(int)$row['total'];
            }
        }
        return $summary;
    }

    public static function queue($kind,$reviewed=false,$limit=50,$offset=0) {
        if (!in_array($kind,array('mail','inquiry'),true)) return array();
        global $wpdb;
        $t=self::table();
        $reviewed_clause=$reviewed?'acknowledged > 0':'acknowledged = 0';
        $failed_clause=$kind==='mail'?" AND outcome = 'failed'":'';
        $sort=$reviewed?'acknowledged DESC,id DESC':"CASE WHEN outcome IN ('failed','reported_failed') THEN 0 ELSE 1 END, occurred ASC,id ASC";
        return (array)$wpdb->get_results($wpdb->prepare(
            "SELECT id,kind,form_id,outcome,occurred,acknowledged FROM $t WHERE kind = %s AND $reviewed_clause $failed_clause AND occurred >= %d ORDER BY $sort LIMIT %d OFFSET %d",
            $kind,time()-self::settings()['retention']*DAY_IN_SECONDS,max(1,min(50,(int)$limit)),max(0,min(self::MAX_PER_KIND,(int)$offset))),ARRAY_A);
    }

    public static function menu() {
        add_management_page('Inquiry Monitor','Inquiry Monitor','manage_options','hg-inquiry-monitor',array(__CLASS__,'page'));
    }

    public static function handle() {
        if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Not allowed.','',array('response'=>403));
        check_admin_referer('hg_inquiry_monitor_action');
        $op=isset($_POST['operation']) && is_string($_POST['operation'])?sanitize_key(wp_unslash($_POST['operation'])):'';
        if ($op==='save') {
            $input=wp_unslash($_POST);
            self::save_settings(array_intersect_key($input,array_flip(array('mail','cf7','forms','retention','age'))));
        } elseif ($op==='review' || $op==='reopen') {
            $raw=isset($_POST['event_id']) && is_string($_POST['event_id'])?wp_unslash($_POST['event_id']):'';
            if (ctype_digit($raw)) self::acknowledge((int)$raw,$op==='reopen');
        } elseif ($op==='cleanup') self::cleanup();
        elseif ($op==='clear' && ($_POST['confirm_clear']??'')==='1') self::clear_records();
        wp_safe_redirect(admin_url('tools.php?page=hg-inquiry-monitor'));
        exit;
    }

    private static function form_start($op) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('hg_inquiry_monitor_action');
        echo '<input type="hidden" name="action" value="hg_inquiry_monitor"><input type="hidden" name="operation" value="'.esc_attr($op).'">';
    }

    private static function selector($name,$current,$options,$unit) {
        echo '<select name="'.esc_attr($name).'" id="hg-im-'.esc_attr($name).'">';
        foreach ($options as $value) echo '<option value="'.esc_attr($value).'" '.selected($current,$value,false).'>'.esc_html($value.' '.$unit).'</option>';
        echo '</select>';
    }

    private static function queue_table($kind,$rows,$reviewed=false) {
        $age=time()-self::settings()['age']*HOUR_IN_SECONDS;
        echo '<table class="widefat striped"><thead><tr><th>Monitor record</th><th>Observed</th><th>Outcome</th><th>Review</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $label=$kind==='mail'?'WordPress mail failure':'CF7 form #'.(int)$row['form_id'];
            $outcome=$row['outcome']==='reported_ok'?'CF7 reported success (delivery unknown)':($row['outcome']==='reported_failed'?'CF7 reported failure':'Native mail error observed');
            if (!$reviewed && $kind==='inquiry' && (int)$row['occurred']<$age) $outcome.=' · review overdue';
            echo '<tr><td>'.esc_html($label.' / #'.$row['id']).'</td><td>'.esc_html(wp_date('Y-m-d H:i',(int)$row['occurred'])).'</td><td>'.esc_html($outcome).'</td><td>';
            if ($reviewed) echo esc_html('Reviewed '.wp_date('Y-m-d H:i',(int)$row['acknowledged'])).'<br>';
            self::form_start($reviewed?'reopen':'review');
            echo '<input type="hidden" name="event_id" value="'.esc_attr($row['id']).'">';
            submit_button($reviewed?'Reopen':'Mark reviewed','secondary','submit',false);
            echo '</form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="4">No retained records in this view.</td></tr>';
        echo '</tbody></table>';
    }

    public static function page() {
        if (!current_user_can('manage_options')) wp_die('Not allowed.','',array('response'=>403));
        self::cleanup();
        $s=self::settings();
        echo '<div class="wrap"><h1>Inquiry Monitor</h1><p>Review observed mail and inquiry outcomes. No names, emails, fields, messages, recipient delivery, or error text are collected. Native WordPress mail health is separate from selected inquiry forms.</p>';
        if (!self::storage_ready()) {
            echo '<div class="notice notice-error"><p>Storage unavailable. Reactivate the plugin after checking database access. No counts are shown because they cannot be verified.</p></div></div>';
            return;
        }
        echo '<h2>Monitoring settings (off by default)</h2>';
        self::form_start('save');
        echo '<p><label><input type="checkbox" name="mail" value="1" '.checked($s['mail'],true,false).'> Record native WordPress mail outcomes (all site mail; not inquiry counts)</label></p>';
        echo '<p><label><input type="checkbox" name="cf7" value="1" '.checked($s['cf7'],true,false).'> Record selected Contact Form 7 outcomes</label> <strong>'.(class_exists('WPCF7_ContactForm')?'Contact Form 7 detected':'Contact Form 7 not detected').'</strong></p>';
        echo '<p><label for="hg-im-forms">Explicit inquiry form IDs (from Contact Form 7):</label> <input class="regular-text" id="hg-im-forms" type="text" name="forms" value="'.esc_attr(implode(', ',$s['forms'])).'" placeholder="12, 27"><br>Only these form IDs are tracked; do-not-store forms are excluded. Empty list captures no inquiries.</p>';
        echo '<p><label for="hg-im-retention">Keep activity for:</label> ';
        self::selector('retention',$s['retention'],array(7,14,30,60,90),'days');
        echo ' <label for="hg-im-age">Mark unreviewed inquiries overdue after:</label> ';
        self::selector('age',$s['age'],array(1,4,12,24,48,72),'hours');
        echo '</p><p>Retained records are capped at '.esc_html(self::MAX_PER_KIND).' per stream. Changing retention or exceeding the cap removes older records even if unreviewed.</p>';
        submit_button('Save monitoring settings'); echo '</form>';
        $o=self::overview();
        echo '<h2>Retained activity</h2><p><strong>Native WordPress mail:</strong> '.esc_html($o['accepted']).' locally accepted / '.esc_html($o['failed']).' failures / '.esc_html($o['mail_pending']).' failures to review.</p>';
        echo '<p><strong>Selected CF7 inquiry forms:</strong> '.esc_html($o['inquiries']).' observed terminal outcomes / '.esc_html($o['inquiry_failed']).' failed / '.esc_html($o['inquiry_pending']).' unreviewed / '.esc_html($o['inquiry_aged']).' overdue.</p>';
        echo '<p>Local mail acceptance only indicates that WordPress’s mail library reported success; recipient delivery is not verified. CF7 success may also represent intentionally skipped mail. These counters may overlap and must not be added together. Other mailers/forms and aborted, validation or spam submissions may be invisible.</p>';
        $mail_page=isset($_GET['mail_page'])&&is_scalar($_GET['mail_page'])?max(1,min(40,absint($_GET['mail_page']))):1;
        $inquiry_page=isset($_GET['inquiry_page'])&&is_scalar($_GET['inquiry_page'])?max(1,min(40,absint($_GET['inquiry_page']))):1;
        echo '<h2>Native mail failures awaiting review</h2><p>Inspect server/SMTP logs separately. No address, message or error payload is available here.</p>';
        self::queue_table('mail',self::queue('mail',false,50,($mail_page-1)*50));
        self::pagination('mail_page',$mail_page,$o['mail_pending']);
        echo '<h2>Inquiry outcomes awaiting review</h2><p>Failures first, then oldest unreviewed entries. Find corresponding records through your actual mailbox or separately authorized form storage using the form ID and approximate time. Mark reviewed only after investigating; doing so does not send a reply, restore a message, or certify delivery.</p>';
        self::queue_table('inquiry',self::queue('inquiry',false,50,($inquiry_page-1)*50));
        self::pagination('inquiry_page',$inquiry_page,$o['inquiry_pending']);
        echo '<h2>Recently reviewed inquiries</h2>';
        self::queue_table('inquiry',self::queue('inquiry',true,20),true);
        echo '<h2>Recently reviewed native failures</h2>';
        self::queue_table('mail',self::queue('mail',true,20),true);
        echo '<h2>Data retention</h2>';
        self::form_start('cleanup'); submit_button('Remove expired records','secondary'); echo '</form>';
        self::form_start('clear');
        echo '<label><input type="checkbox" name="confirm_clear" value="1" required> Confirm that all retained monitor records may be deleted.</label>';
        submit_button('Clear monitor records','secondary'); echo '</form>';
        echo '<p>Original project by <a href="https://github.com/HtmlGifted-cyber">Jeremy A. Henry</a> · <a href="https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/inquiry-monitor">Source code</a></p></div>';
    }

    private static function pagination($key,$page,$total) {
        if ($total<=50) return;
        $pages=max(1,(int)ceil($total/50));
        echo '<p>Page '.esc_html($page).' of '.esc_html($pages).' ';
        if ($page>1) echo '<a href="'.esc_url(add_query_arg($key,$page-1,admin_url('tools.php?page=hg-inquiry-monitor'))).'">Previous</a> ';
        if ($page<$pages) echo '<a href="'.esc_url(add_query_arg($key,$page+1,admin_url('tools.php?page=hg-inquiry-monitor'))).'">Next</a>';
        echo '</p>';
    }
}

register_activation_hook(__FILE__,array('HG_Inquiry_Monitor','activate'));
register_deactivation_hook(__FILE__,array('HG_Inquiry_Monitor','deactivate'));
HG_Inquiry_Monitor::boot();
