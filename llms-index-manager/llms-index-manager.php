<?php
/**
 * Plugin Name: LLMS Index Manager
 * Description: Generate and maintain a lightweight public llms.txt index from approved WordPress content.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry / HTMLGifted-cyber
 * Author URI: https://github.com/HtmlGifted-cyber
 * License: GPL-2.0-or-later
 * Text Domain: llms-index-manager
 */
if (!defined('ABSPATH')) { exit; }

final class HG_LLMS_Index_Manager {
    const SETTINGS = 'hg_llms_index_settings';
    const SNAPSHOT = 'hg_llms_index_snapshot';
    const MAX_LINKS = 200;
    const ROUTE = 'hg_llms_index';
    const JOB = 'hg_llms_index_refresh';

    public static function defaults() {
        return array('about'=>'', 'offer'=>'', 'ids'=>array(), 'auto'=>1, 'discover'=>0, 'enabled'=>0);
    }
    public static function settings() {
        return wp_parse_args(get_option(self::SETTINGS, array()), self::defaults());
    }
    public static function init() {
        add_rewrite_rule('^llms\\.txt$', 'index.php?' . self::ROUTE . '=1', 'top');
    }
    public static function activate() {
        self::init();
        flush_rewrite_rules(false);
    }
    public static function deactivate() {
        wp_clear_scheduled_hook(self::JOB);
        delete_option(self::SNAPSHOT);
        remove_action('init', array(__CLASS__, 'init'));
        // A stale rewrite is harmless without this plugin's query var and handler.
        delete_option('rewrite_rules');
    }
    public static function query_vars($vars) { $vars[] = self::ROUTE; return $vars; }

    private static function plain($value, $length = 480) {
        $value = html_entity_decode(wp_strip_all_tags(strip_shortcodes((string)$value), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[[:cntrl:]]+/u', ' ', $value);
        $value = preg_replace('/\\s+/u', ' ', trim((string)$value));
        // Avoid unintended Markdown syntax and injected links in text fields.
        $value = str_replace(array('[',']','<','>','`','\\'), array('(',')','','','',''), $value);
        // Summaries are prose, not an alternative way to insert private URLs.
        $value = preg_replace('~https?://[^\\s]+~iu', '[link omitted]', $value);
        return wp_html_excerpt(trim($value), $length, '…');
    }
    private static function safe_url($url) {
        $a = wp_parse_url((string)$url);
        $home = wp_parse_url(home_url('/'));
        if (!$a || !$home || empty($a['scheme']) || empty($a['host']) || empty($home['host']) ||
            !in_array(strtolower($a['scheme']),array('http','https'),true) ||
            strtolower($a['host']) !== strtolower($home['host']) ||
            strtolower($a['scheme']) !== strtolower($home['scheme']) ||
            (isset($a['port']) ? $a['port'] : null) !== (isset($home['port']) ? $home['port'] : null) ||
            isset($a['user']) || isset($a['pass']) || isset($a['fragment'])) { return false; }
        // Allow only WordPress's plain-permalink IDs when a query is unavoidable.
        if (isset($a['query']) && !preg_match('/^(?:p|page_id)=[1-9][0-9]*$/D', $a['query'])) { return false; }
        $path = strtolower(rawurldecode(rawurldecode(isset($a['path']) ? $a['path'] : '/')));
        if (preg_match('~(?:^|/)(?:wp-admin|wp-login(?:\\.php)?|wp-json|xmlrpc(?:\\.php)?|cart|checkout|basket|my-account|account|accounts|login|log-in|logout|sign-in|signin|sign-up|signup|register|registration|password|password-reset|reset-password|lost-password|payment|payments|pay|order|orders|order-pay|order-received|customer|customers|member|members|membership|dashboard|admin|api|webhook|webhooks|portal|private|internal|token|tokens|secret|download-secure)(?:/|$)~i', $path)) { return false; }
        return strpos($url, chr(92)) === false && !preg_match('/[\x00-\x20<>()\[\]]/', $url);
    }
    private static function eligible($post) {
        if (!($post instanceof WP_Post) || 'publish' !== $post->post_status || $post->post_password !== '' ||
            !in_array($post->post_type, array('post','page','product'), true)) { return false; }
        $type = get_post_type_object($post->post_type);
        if (!$type || !is_post_type_viewable($type) || !$type->public) { return false; }
        if (!self::safe_url(home_url('/' . rawurlencode($post->post_name)))) { return false; }
        if (!apply_filters('hg_llms_index_include_post', true, $post)) { return false; }
        if (get_post_meta($post->ID, '_yoast_wpseo_meta-robots-noindex', true) === '1') { return false; }
        $rank = get_post_meta($post->ID, 'rank_math_robots', true);
        if (is_array($rank) && in_array('noindex', $rank, true)) { return false; }
        foreach (array('woocommerce_cart_page_id','woocommerce_checkout_page_id','woocommerce_myaccount_page_id') as $option) {
            if ((int)get_option($option) === (int)$post->ID) { return false; }
        }
        // Slugs alone cannot identify membership-plugin restrictions; use explicit approval by default.
        $url = get_permalink($post);
        return is_string($url) && self::safe_url($url);
    }
    private static function candidates() {
        return get_posts(array('post_type'=>array('page','post','product'), 'post_status'=>'publish',
            'posts_per_page'=>self::MAX_LINKS, 'orderby'=>'title', 'order'=>'ASC', 'has_password'=>false,
            'suppress_filters'=>false, 'no_found_rows'=>true));
    }
    public static function render_index($settings) {
        $lines = array('# ' . self::plain(get_bloginfo('name'), 120), '',
            '> ' . self::plain(get_bloginfo('description'), 260), '', '## About',
            self::plain($settings['about'], 1200), '', '## Main offer',
            self::plain($settings['offer'], 1200), '', '## Public information',
            '- [Homepage](' . home_url('/') . '): Public site overview.');
        $posts = !empty($settings['discover']) ? self::candidates() : array_map('get_post', $settings['ids']);
        $seen = array(home_url('/')=>true);
        $count = 0;
        foreach ($posts as $p) {
            if (!self::eligible($p)) { continue; }
            $url = get_permalink($p);
            if (isset($seen[$url]) || $count >= self::MAX_LINKS) { continue; }
            $title = self::plain(get_the_title($p), 180);
            if ($title === '') { continue; }
            // Only deliberately published excerpts; do not render blocks, shortcodes, private content or custom fields.
            $excerpt = in_array((int)$p->ID, $settings['ids'], true) ? self::plain($p->post_excerpt, 240) : '';
            $lines[] = '- [' . $title . '](' . $url . ')' . ($excerpt !== '' ? ': ' . $excerpt : '');
            $seen[$url] = true; $count++;
        }
        $lines[] = ''; $lines[] = '## Crawler guidance';
        $lines[] = 'Use public informational links for summaries and citations. Respect site access restrictions, robots.txt and reasonable request rates.';
        $lines[] = ''; $lines[] = 'Last refreshed: ' . gmdate('Y-m-d') . ' UTC.';
        return implode("\n", $lines) . "\n";
    }
    public static function regenerate() {
        $s = self::settings();
        if (empty($s['enabled']) || !get_option('blog_public')) { delete_option(self::SNAPSHOT); return; }
        $body = self::render_index($s);
        update_option(self::SNAPSHOT, array('body'=>$body,'generated'=>time(),'hash'=>hash('sha256',$body)), false);
    }
    public static function changed() {
        if (!get_option('blog_public')) { delete_option(self::SNAPSHOT); return; }
        $s = self::settings();
        if (empty($s['enabled'])) { return; }
        // Never keep the prior snapshot active after publication/visibility changes.
        delete_option(self::SNAPSHOT);
        if (!empty($s['auto'])) {
            // Serve only a generated, bounded snapshot; coalesce edit bursts with a single event.
            if (!wp_next_scheduled(self::JOB)) { wp_schedule_single_event(time()+10,self::JOB); }
        }
    }
    public static function on_save($id, $post) {
        if (wp_is_post_revision($id) || wp_is_post_autosave($id) || !is_object($post) ||
            !in_array($post->post_type, array('post','page','product'), true)) { return; }
        self::changed();
    }
    public static function on_option($option) {
        if (in_array($option,array('blogname','blogdescription','blog_public','home','siteurl','permalink_structure','woocommerce_cart_page_id','woocommerce_checkout_page_id','woocommerce_myaccount_page_id'),true)) { self::changed(); }
    }
    public static function on_post_meta($meta_id, $post_id, $key) {
        if (in_array($key,array('_yoast_wpseo_meta-robots-noindex','rank_math_robots'),true)) { self::changed(); }
    }
    public static function endpoint() {
        if (!get_query_var(self::ROUTE)) { return; }
        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $expected = wp_parse_url(home_url('/llms.txt'), PHP_URL_PATH);
        if (wp_parse_url($request_uri, PHP_URL_PATH) !== $expected) { return; }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        if (!in_array($method,array('GET','HEAD'),true)) {
            status_header(405); header('Allow: GET, HEAD'); header('Cache-Control: no-store'); exit;
        }
        $s = self::settings();
        $doc = get_option(self::SNAPSHOT, false);
        if (empty($s['enabled']) || !get_option('blog_public') || !is_array($doc) || empty($doc['body'])) {
            status_header(404); header('Content-Type: text/plain; charset=UTF-8'); header('Cache-Control: no-store');
            if ('HEAD' !== $method) { echo 'No public crawler index is available.'; } exit;
        }
        $etag = '"' . $doc['hash'] . '"';
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=60, must-revalidate');
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $doc['generated']) . ' GMT');
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim(wp_unslash($_SERVER['HTTP_IF_NONE_MATCH'])) === $etag) { status_header(304); exit; }
        status_header(200);
        if ('HEAD' !== $method) { echo $doc['body']; } // Plain-text snapshot; never HTML-render user input.
        exit;
    }
    public static function link_header() {
        $s=self::settings();
        if (!empty($s['enabled']) && get_option('blog_public') && get_option(self::SNAPSHOT) && !is_admin()) {
            echo '<link rel="describedby" type="text/plain" href="' . esc_url(home_url('/llms.txt')) . '">' . "\n";
        }
    }
    public static function menu() { add_options_page('LLMS Index Manager','LLMS Index','manage_options','hg-llms-index',array(__CLASS__,'admin')); }
    public static function admin() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Not authorized.','llms-index-manager')); }
        $s=self::settings(); $doc=get_option(self::SNAPSHOT,false);
        echo '<div class="wrap"><h1>LLMS Index Manager</h1><p>Generate a lightweight public index from WordPress records. Existing sitemap and robots settings stay unchanged. Only approve genuinely public pages; membership plugins may restrict content even when WordPress labels it published.</p>';
        if (!get_option('blog_public')) { echo '<div class="notice notice-warning"><p>Site indexing is discouraged in WordPress. Public index stays disabled until the site owner enables public visibility.</p></div>'; }
        echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
        wp_nonce_field('hg_llms_save');
        echo '<input type="hidden" name="action" value="hg_llms_save">';
        echo '<h2>Public description</h2><p><label for="hg-about">About</label></p><textarea class="large-text" rows="3" id="hg-about" name="about">' . esc_textarea($s['about']) . '</textarea><p><label for="hg-offer">Main offer</label></p><textarea class="large-text" rows="3" id="hg-offer" name="offer">' . esc_textarea($s['offer']) . '</textarea>';
        echo '<h2>Approved content</h2><p>Unselected content is excluded. Up to ' . esc_html(self::MAX_LINKS) . ' pages, posts and products are displayed. Only manually published excerpts are included, never full page content.</p>';
        foreach (self::candidates() as $p) {
            if (!self::eligible($p)) { continue; }
            echo '<p><label><input name="ids[]" type="checkbox" value="' . esc_attr($p->ID) . '" ' . checked(in_array((int)$p->ID,$s['ids'],true),true,false) . '> ' . esc_html(get_the_title($p)) . '</label> <code>' . esc_html(get_permalink($p)) . '</code></p>';
        }
        echo '<p><label><input type="checkbox" name="discover" value="1" ' . checked(!empty($s['discover']),true,false) . '> Automatically discover eligible new public pages, posts and products (only enable after checking membership/visibility restrictions).</label></p>';
        echo '<p><label><input type="checkbox" name="auto" value="1" ' . checked(!empty($s['auto']),true,false) . '> Automatically refresh after content changes.</label></p>';
        echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked(!empty($s['enabled']),true,false) . '> Enable public /llms.txt.</label></p>';
        submit_button('Save and generate index'); echo '</form>';
        echo '<h2>Current index</h2>';
        if (is_array($doc) && isset($doc['body'])) {
            echo '<p><a href="' . esc_url(home_url('/llms.txt')) . '">Open public index</a> · Last generated ' . esc_html(gmdate('Y-m-d H:i:s',$doc['generated'])) . ' UTC</p><textarea readonly class="large-text code" rows="14">' . esc_textarea($doc['body']) . '</textarea>';
        } else { echo '<p>No generated public index yet. Review settings, then save and generate.</p>'; }
        echo '</div>';
    }
    public static function save() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Not authorized.','llms-index-manager')); }
        check_admin_referer('hg_llms_save');
        $s=self::defaults();
        foreach (array('about','offer') as $k) { $v=isset($_POST[$k]) && is_string($_POST[$k]) ? wp_unslash($_POST[$k]) : ''; $s[$k]=sanitize_textarea_field($v); }
        $ids=isset($_POST['ids']) && is_array($_POST['ids']) ? array_slice(wp_unslash($_POST['ids']),0,self::MAX_LINKS) : array();
        $s['ids']=array_values(array_unique(array_filter(array_map('absint',$ids))));
        foreach (array('auto','discover','enabled') as $k) { $s[$k]=!empty($_POST[$k]) ? 1 : 0; }
        update_option(self::SETTINGS,$s,false); wp_clear_scheduled_hook(self::JOB); self::regenerate();
        wp_safe_redirect(admin_url('options-general.php?page=hg-llms-index')); exit;
    }
}
add_action('init',array('HG_LLMS_Index_Manager','init'));
add_filter('query_vars',array('HG_LLMS_Index_Manager','query_vars'));
add_action('template_redirect',array('HG_LLMS_Index_Manager','endpoint'),0);
add_action('wp_head',array('HG_LLMS_Index_Manager','link_header'));
add_action('admin_menu',array('HG_LLMS_Index_Manager','menu'));
add_action('admin_post_hg_llms_save',array('HG_LLMS_Index_Manager','save'));
add_action('wp_after_insert_post',array('HG_LLMS_Index_Manager','on_save'),10,2);
add_action('deleted_post',array('HG_LLMS_Index_Manager','changed'),10,0);
add_action('trashed_post',array('HG_LLMS_Index_Manager','changed'),10,0);
add_action('untrashed_post',array('HG_LLMS_Index_Manager','changed'),10,0);
add_action('updated_option',array('HG_LLMS_Index_Manager','on_option'),10,1);
foreach (array('added_post_meta','updated_post_meta','deleted_post_meta') as $hook) {
    add_action($hook,array('HG_LLMS_Index_Manager','on_post_meta'),10,3);
}
add_action(HG_LLMS_Index_Manager::JOB,array('HG_LLMS_Index_Manager','regenerate'));
register_activation_hook(__FILE__,array('HG_LLMS_Index_Manager','activate'));
register_deactivation_hook(__FILE__,array('HG_LLMS_Index_Manager','deactivate'));
