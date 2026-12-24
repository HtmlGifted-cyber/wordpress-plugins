<?php
/**
 * Plugin Name: Affiliate Link Manager
 * Description: Manage explicit affiliate links, transparent commission disclosures, and optional anonymous aggregate click signals.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry / HtmlGifted-cyber
 * Author URI: https://github.com/HtmlGifted-cyber
 * License: GPL-2.0-or-later
 * Text Domain: affiliate-link-manager
 */
defined('ABSPATH') || exit;

final class HG_Affiliate_Link_Manager {
    const CATALOG = 'hg_alm_catalog';
    const TRACK = 'hg_alm_track';
    const CRON = 'hg_alm_prune';
    const MAX_LINKS = 100;
    const RETENTION = 90;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'hg_alm_daily';
    }
    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        dbDelta("CREATE TABLE $table (
            link_id varchar(36) NOT NULL,
            day date NOT NULL,
            clicks int unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (link_id,day)
        ) " . $wpdb->get_charset_collate() . ';');
        add_option(self::CATALOG, array(), '', false);
        add_option(self::TRACK, 0, '', false);
        if (!wp_next_scheduled(self::CRON)) wp_schedule_event(time()+HOUR_IN_SECONDS, 'daily', self::CRON);
    }
    public static function deactivate() { wp_clear_scheduled_hook(self::CRON); }
    public static function catalog() {
        $data = get_option(self::CATALOG, array());
        return is_array($data) ? $data : array();
    }
    public static function enabled() { return (bool) get_option(self::TRACK, 0); }
    public static function prune() {
        global $wpdb;
        $table = self::table();
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE day < %s", gmdate('Y-m-d', time()-(self::RETENTION-1)*DAY_IN_SECONDS)));
    }
    public static function valid_id($id) {
        return is_string($id) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id);
    }
    // Validate without probing, resolving, fetching, or modifying the destination.
    public static function public_url($raw) {
        if (!is_string($raw) || strlen($raw)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $raw)) return false;
        $p = wp_parse_url($raw);
        if (!$p || empty($p['scheme']) || empty($p['host']) || !in_array(strtolower($p['scheme']), array('http','https'),true)
             || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && !in_array((int)$p['port'],array(80,443),true))) return false;
        $host = strtolower(rtrim($p['host'], '.'));
        // Accept public DNS-form hostnames only; reject IP literals, local and reserved suffixes.
        if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)
            || preg_match('/\.(?:localhost|local|internal|lan|test|invalid|example|onion|home|corp|intranet)$/D',$host)
            || filter_var($host,FILTER_VALIDATE_IP)) return false;
        $clean = esc_url_raw($raw, array('http','https'));
        return $clean === $raw ? $clean : false;
    }
    public static function safe_link($data) {
        if (!is_array($data)) return false;
        foreach (array('label','merchant','url') as $key) if (!isset($data[$key]) || !is_string($data[$key])) return false;
        $label=trim(sanitize_text_field($data['label']));
        $merchant=trim(sanitize_text_field($data['merchant']));
        $note=isset($data['note']) && is_string($data['note']) ? sanitize_textarea_field($data['note']) : '';
        $url=self::public_url(trim($data['url']));
        if (!$url || !$label || !$merchant || strlen($label)>160 || strlen($merchant)>160 || strlen($note)>500 || empty($data['relationship'])) return false;
        return array('label'=>$label,'merchant'=>$merchant,'url'=>$url,'note'=>$note,'active'=>!empty($data['active']));
    }
    public static function menu() {
        add_management_page('Affiliate Link Manager','Affiliate Links','manage_options','hg-affiliate-link-manager',array(__CLASS__,'admin'));
    }
    private static function form_start($operation, $id='') {
        echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
        wp_nonce_field('hg_alm_manage');
        echo '<input type="hidden" name="action" value="hg_alm_manage"><input type="hidden" name="operation" value="' . esc_attr($operation) . '"><input type="hidden" name="id" value="' . esc_attr($id) . '">';
    }
    private static function form_end($label) { submit_button($label,'secondary','submit',false); echo '</form>'; }
    private static function link_fields($link=array()) {
        foreach(array('label'=>'Link label','merchant'=>'Merchant','url'=>'Affiliate destination URL','note'=>'Optional public note') as $key=>$title) {
            $value=isset($link[$key]) ? $link[$key] : '';
            echo '<p><label>' . esc_html($title) . '<br>';
            if($key==='note') echo '<textarea name="note" maxlength="500" rows="2" class="large-text">' . esc_textarea($value) . '</textarea>';
            else echo '<input class="regular-text" type="' . ($key==='url'?'url':'text') . '" name="' . esc_attr($key) . '" maxlength="' . ($key==='url'?2048:160) . '" required value="' . esc_attr($value) . '">';
            echo '</label></p>';
        }
        echo '<p><label><input type="checkbox" name="relationship" value="1" required ' . checked(!empty($link),true,false) . '> I confirm I have the affiliate relationship and entered its actual link.</label></p>';
        echo '<p><label><input type="checkbox" name="active" value="1" ' . checked(empty($link) || !empty($link['active']),true,false) . '> Enabled</label></p>';
    }
    public static function admin() {
        if (!current_user_can('manage_options')) wp_die('Not authorized', '', array('response'=>403));
        global $wpdb;
        self::prune();
        $catalog=self::catalog(); $table=self::table();
        $counts=$wpdb->get_results($wpdb->prepare("SELECT link_id,SUM(clicks) AS clicks FROM $table WHERE day >= %s GROUP BY link_id",gmdate('Y-m-d',time()-29*DAY_IN_SECONDS)),OBJECT_K);
        $notice=isset($_GET['alm_notice'])&&is_string($_GET['alm_notice'])?sanitize_key($_GET['alm_notice']):'';
        $messages=array('saved'=>'Saved.','invalid'=>'Not saved: check fields, actual relationship, public URL or catalog limit.','deleted'=>'Deleted; its aggregates were removed.','reset'=>'Click aggregates cleared.');
        echo '<div class="wrap"><h1>Affiliate Link Manager</h1>';
        if(isset($messages[$notice])) echo '<div class="notice notice-' . ($notice==='invalid'?'error':'success') . '"><p>' . esc_html($messages[$notice]) . '</p></div>';
        echo '<p>Manage links you have permission to use. Nothing is inserted automatically. Links go directly to the merchant and display a commission disclosure immediately beside them. The plugin never invents affiliate codes or fetches destinations.</p>';
        self::form_start('tracking');
        echo '<h2>Optional anonymous click signals</h2><label><input name="track" type="checkbox" value="1" ' . checked(self::enabled(),true,false) . '> Enable aggregate click measurement; visitors must also opt in.</label><p>Only link ID, UTC day and count are stored for up to 90 days. No identifiers or raw request data. Signals may be automated or duplicated; not unique visitors, sales, revenue, or commissions. Disabling stops measurement and clears aggregates.</p>';
        self::form_end('Save measurement setting');
        self::form_start('reset'); self::form_end('Clear all click aggregates');
        echo '<h2>Add a link (' . count($catalog) . '/' . self::MAX_LINKS . ')</h2>';
        self::form_start('save'); self::link_fields(); self::form_end('Add affiliate link');
        echo '<h2>Catalog</h2>';
        foreach($catalog as $id=>$link) {
            echo '<section><h3>' . esc_html($link['label']) . ' — ' . (!empty($link['active'])?'Enabled':'Disabled') . '</h3><p>Shortcode: <code>[hg_affiliate_link id="' . esc_html($id) . '"]</code><br>30-day recorded click signals: ' . esc_html(isset($counts[$id])?$counts[$id]->clicks:0) . '</p>';
            self::form_start('save',$id); self::link_fields($link); self::form_end('Save link');
            self::form_start('delete',$id); self::form_end('Delete link and its aggregates');
            echo '</section><hr>';
        }
        echo '</div>';
    }
    public static function handle_admin() {
        if (!current_user_can('manage_options')) wp_die('Not authorized', '', array('response'=>403));
        check_admin_referer('hg_alm_manage');
        $data=wp_unslash($_POST);
        $op=isset($data['operation']) && is_string($data['operation']) ? $data['operation'] : '';
        $id=isset($data['id']) && is_string($data['id']) ? $data['id'] : '';
        $catalog=self::catalog(); $msg='invalid';
        global $wpdb;
        if($op==='tracking') {
            update_option(self::TRACK,empty($data['track'])?0:1,false);
            if(!self::enabled()) $wpdb->query('DELETE FROM ' . self::table());
            $msg='saved';
        } elseif($op==='reset') {
            $wpdb->query('DELETE FROM ' . self::table()); $msg='reset';
        } elseif($op==='delete' && self::valid_id($id) && isset($catalog[$id])) {
            unset($catalog[$id]); update_option(self::CATALOG,$catalog,false);
            $wpdb->delete(self::table(),array('link_id'=>$id),array('%s')); $msg='deleted';
        } elseif($op==='save' && ($id==='' ? count($catalog)<self::MAX_LINKS : self::valid_id($id)&&isset($catalog[$id]))) {
            $link=self::safe_link($data);
            if($link) {
                if($id==='') $id=wp_generate_uuid4();
                $catalog[$id]=$link; update_option(self::CATALOG,$catalog,false); $msg='saved';
            }
        }
        wp_safe_redirect(add_query_arg('alm_notice',$msg,admin_url('tools.php?page=hg-affiliate-link-manager')));
        exit;
    }
    private static function privacy_requested() {
        return (isset($_SERVER['HTTP_DNT']) && $_SERVER['HTTP_DNT']==='1') || (isset($_SERVER['HTTP_SEC_GPC']) && $_SERVER['HTTP_SEC_GPC']==='1');
    }
    public static function shortcode($attributes) {
        $a=shortcode_atts(array('id'=>''),$attributes,'hg_affiliate_link');
        if(!self::valid_id($a['id'])) return '';
        $catalog=self::catalog();
        if(empty($catalog[$a['id']]['active'])) return '';
        $l=$catalog[$a['id']];
        if(!self::public_url($l['url'])) return '';
        $html='<span class="hg-alm-link" data-hg-alm-id="' . esc_attr($a['id']) . '"><a href="' . esc_url($l['url'],array('http','https')) . '" rel="sponsored nofollow noopener noreferrer">' . esc_html($l['label']) . '</a> <strong class="hg-alm-disclosure">Affiliate link: We may earn a commission if you purchase through this link.</strong> <span class="hg-alm-merchant">Merchant: ' . esc_html($l['merchant']) . '</span>';
        if(!empty($l['note'])) $html.=' <span class="hg-alm-note">' . esc_html($l['note']) . '</span>';
        if(self::enabled() && !self::privacy_requested() && !is_admin() && !is_feed()) {
            $endpoint=rest_url('hg-alm/v1/click');
            // Avoid embedding an endpoint on another origin.
            if(self::origin($endpoint)===self::origin(home_url('/'))) {
                wp_enqueue_script('hg-alm-clicks',plugins_url('affiliate-clicks.js',__FILE__),array(),'1.0.0',true);
                $html.='<label class="hg-alm-consent" hidden data-hg-alm-endpoint="' . esc_url($endpoint) . '"><input type="checkbox"> Allow this anonymous click count (optional)</label>';
            }
        }
        return $html.'</span>';
    }
    public static function origin($url) {
        if(!is_string($url))return '';
        $p=wp_parse_url($url);
        if(!$p || empty($p['scheme']) || empty($p['host']) || !in_array(strtolower($p['scheme']),array('http','https'),true))return '';
        $scheme=strtolower($p['scheme']); $host=strtolower($p['host']); $port=isset($p['port'])?(int)$p['port']:($scheme==='https'?443:80);
        return $scheme.'://'.$host.(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80)?'':':'.$port);
    }
    public static function rest() {
        register_rest_route('hg-alm/v1','/click',array('methods'=>'POST','callback'=>array(__CLASS__,'record'),'permission_callback'=>'__return_true'));
    }
    public static function record($r) {
        if(!self::enabled())return new WP_Error('disabled','Measurement unavailable',array('status'=>403));
        if(self::privacy_requested() || $r->get_header('dnt')==='1' || $r->get_header('sec-gpc')==='1') return new WP_Error('privacy','Measurement unavailable',array('status'=>403));
        $origin=$r->get_header('origin');
        $canonical=self::origin(home_url('/'));
        if(!$origin || !$canonical || $origin!==$canonical || ($r->get_header('sec-fetch-site') && $r->get_header('sec-fetch-site')!=='same-origin'))return new WP_Error('origin','Measurement unavailable',array('status'=>403));
        if(!preg_match('/^application\/json(?:\s*;|$)/i',$r->get_header('content-type')) || strlen($r->get_body())>256)return new WP_Error('invalid','Invalid event',array('status'=>400));
        $body=$r->get_json_params();
        if(!is_array($body) || count($body)!==2 || !isset($body['id'],$body['consent']) || $body['consent']!==true || !self::valid_id($body['id']))return new WP_Error('invalid','Invalid event',array('status'=>400));
        $catalog=self::catalog();
        if(empty($catalog[$body['id']]['active']))return new WP_Error('invalid','Invalid event',array('status'=>400));
        global $wpdb; $table=self::table();
        self::prune();
        // Daily cap per link keeps the aggregate bounded under repeated submissions.
        $result=$wpdb->query($wpdb->prepare("INSERT INTO $table (link_id,day,clicks) VALUES (%s,%s,1) ON DUPLICATE KEY UPDATE clicks=CASE WHEN clicks < 100000 THEN clicks + 1 ELSE clicks END",$body['id'],gmdate('Y-m-d')));
        if($result===false)return new WP_Error('storage','Measurement unavailable',array('status'=>503));
        return new WP_REST_Response(null,204,array('Cache-Control'=>'no-store'));
    }
}
register_activation_hook(__FILE__,array('HG_Affiliate_Link_Manager','activate'));
register_deactivation_hook(__FILE__,array('HG_Affiliate_Link_Manager','deactivate'));
add_action('admin_menu',array('HG_Affiliate_Link_Manager','menu'));
add_action('admin_post_hg_alm_manage',array('HG_Affiliate_Link_Manager','handle_admin'));
add_action('rest_api_init',array('HG_Affiliate_Link_Manager','rest'));
add_action(HG_Affiliate_Link_Manager::CRON,array('HG_Affiliate_Link_Manager','prune'));
add_shortcode('hg_affiliate_link',array('HG_Affiliate_Link_Manager','shortcode'));
