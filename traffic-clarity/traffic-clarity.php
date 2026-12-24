<?php
/**
 * Plugin Name: Traffic Clarity
 * Plugin URI: https://github.com/HtmlGifted-cyber/wordpress-plugins
 * Description: Distinguish claimed crawlers and automation from unclassified origin requests; separately measure likely-human engagement and traffic source categories locally.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry / HtmlGifted-cyber
 * Author URI: https://github.com/HtmlGifted-cyber
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: traffic-clarity
 */
defined('ABSPATH') || exit;

final class HG_Traffic_Clarity {
    const OPTION = 'hg_traffic_clarity_options';
    const SCHEMA = 'hg_traffic_clarity_schema';
    const CRON = 'hg_traffic_clarity_cleanup';
    const GROUP = 'hg_traffic_clarity_settings';
    const SLUG = 'hg-traffic-clarity';
    const SOURCES = array('ai','search','social','email','paid','direct','internal','other');
    const METRICS = array('crawler','automation','unclassified','browser','engaged','goal');
    const CAP = 1000000;

    public static function options() {
        return wp_parse_args(get_option(self::OPTION, array()), array('enabled'=>0,'goals'=>0,'retention'=>90,'pages'=>array()));
    }

    public static function sanitize($input) {
        $input = is_array($input) ? $input : array();
        $pages = array();
        if (isset($input['pages']) && is_array($input['pages'])) {
            foreach (array_slice($input['pages'], 0, 1000) as $id) {
                if (is_scalar($id) && ctype_digit((string)$id)) {
                    $post = get_post((int)$id);
                    if ($post && $post->post_type === 'page' && self::public_post($post)) {
                        $pages[] = $post->ID;
                    }
                }
            }
        }
        return array(
            'enabled' => empty($input['enabled']) ? 0 : 1,
            'goals' => empty($input['goals']) ? 0 : 1,
            'retention' => max(7, min(365, isset($input['retention']) && is_scalar($input['retention']) ? (int)$input['retention'] : 90)),
            'pages' => array_values(array_unique($pages))
        );
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'hg_traffic_clarity';
    }

    public static function activate($network_wide = false) {
        if ($network_wide) {
            wp_die(esc_html__('Activate Traffic Clarity separately on each site, not network-wide.', 'traffic-clarity'));
        }
        global $wpdb;
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$table} (
day date NOT NULL,
metric varchar(16) NOT NULL,
source varchar(16) NOT NULL,
total bigint unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (day,metric,source)
) {$charset};");
        update_option(self::SCHEMA, '1', false);
        add_option(self::OPTION, self::options(), '', false);
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::CRON);
    }

    public static function cleanup() {
        global $wpdb;
        $table = self::table();
        $cutoff = gmdate('Y-m-d', time() - ((int)self::options()['retention'] - 1) * DAY_IN_SECONDS);
        // Table name is composed only from WordPress's own database prefix.
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE day < %s", $cutoff));
    }

    public static function privacy_opt_out() {
        return (!empty($_SERVER['HTTP_DNT']) && $_SERVER['HTTP_DNT'] === '1')
            || (!empty($_SERVER['HTTP_SEC_GPC']) && $_SERVER['HTTP_SEC_GPC'] === '1');
    }

    public static function allowed() {
        return !empty(self::options()['enabled']) && (bool)get_option('blog_public') && !self::privacy_opt_out()
            && !is_user_logged_in() && !isset($_COOKIE[LOGGED_IN_COOKIE])
            && (bool)apply_filters('hg_traffic_clarity_allow_tracking', true);
    }

    public static function public_post($post) {
        if (!$post || $post->post_status !== 'publish' || !empty($post->post_password)
            || !is_post_type_viewable($post->post_type)) {
            return false;
        }
        // Exclude common sensitive slugs, including ancestors.
        $ids = array_merge(array($post->ID), get_post_ancestors($post));
        $woo_ids = array_map('intval', array(get_option('woocommerce_cart_page_id'), get_option('woocommerce_checkout_page_id'), get_option('woocommerce_myaccount_page_id')));
        foreach ($ids as $id) {
            $item = get_post($id);
            $slug = $item ? $item->post_name : '';
            if (!$item || $item->post_status !== 'publish' || !empty($item->post_password)
                || in_array((int)$id, $woo_ids, true)
                || preg_match('/(?:^|[-_])(?:login|log-in|signin|sign-in|signup|sign-up|register|registration|account|checkout|payment|pay|cart|admin|dashboard|private|password|reset|receipt|thank-you|order|orders|membership|members|profile)(?:$|[-_])/i', $slug)) {
                return false;
            }
        }
        return true;
    }

    public static function public_page() {
        if (!self::allowed() || is_admin() || wp_doing_ajax() || wp_doing_cron()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || is_feed() || is_preview() || is_search() || is_404() || is_embed()
            || is_trackback() || is_attachment() || is_paged()
            || (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET')) {
            return false;
        }
        // Do not collect on URLs with unexpected query parameters, such as reset links or purchase tokens.
        foreach (array_keys($_GET) as $key) {
            if (!in_array($key, array('p','page_id','utm_source','utm_medium','utm_campaign','utm_term','utm_content','utm_id','gclid','fbclid','msclkid'), true)) {
                return false;
            }
        }
        foreach (array('is_cart','is_checkout','is_account_page') as $condition) {
            if (function_exists($condition) && $condition()) {
                return false;
            }
        }
        // Restrict pages to the public front page and explicitly selected pages; regular public posts included.
        if (is_home() && !is_page()) {
            $posts_page = (int)get_option('page_for_posts');
            return !$posts_page || self::public_post(get_post($posts_page));
        }
        if (!is_singular(array('post','page'))) {
            return false;
        }
        $post = get_queried_object();
        if (!self::public_post($post)) {
            return false;
        }
        return $post->post_type === 'post' || is_front_page() || in_array((int)$post->ID, array_map('intval', self::options()['pages']), true);
    }

    public static function classify($ua) {
        $ua = substr(is_string($ua) ? $ua : '', 0, 2048);
        // UA is self-reported and may be forged. Report claimed rather than verified bots.
        if (preg_match('/(?:GPTBot|OAI-SearchBot|ChatGPT-User|ClaudeBot|Claude-SearchBot|Claude-User|anthropic-ai|PerplexityBot|Perplexity-User|Googlebot|Bingbot|DuckDuckBot|Applebot|YandexBot|Baiduspider|Bytespider|CCBot|PetalBot|Amazonbot|facebookexternalhit|Twitterbot|LinkedInBot|Slurp|crawler|spider|\bbot\b)/i', $ua)) {
            return 'crawler';
        }
        if (preg_match('/(?:curl\/|Wget\/|python-requests|aiohttp|Go-http-client|HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium|Scrapy|UptimeRobot|Pingdom|kube-probe|PostmanRuntime|node-fetch|\bhttpie\b)/i', $ua)) {
            return 'automation';
        }
        return 'unclassified';
    }

    public static function host_matches($host, $domain) {
        return $host === $domain || substr($host, -strlen('.'.$domain)) === '.'.$domain;
    }

    public static function source($ref, $medium = '', $utm_source = '', $paid_click = false) {
        $medium = strtolower(substr(is_string($medium) ? $medium : '',0,80));
        $utm_source = strtolower(substr(is_string($utm_source) ? $utm_source : '',0,80));
        if ($paid_click || in_array($medium,array('cpc','ppc','paid','paidsearch','paid-search','paid_social','paid-social','display','cpm'),true)) return 'paid';
        if (in_array($medium,array('email','newsletter','e-mail'),true)) return 'email';
        if (in_array($medium,array('ai','llm','chatbot'),true) || in_array($utm_source,array('chatgpt','perplexity','claude','gemini','copilot'),true)) return 'ai';
        if (in_array($medium,array('social','social-media','social_media','organic-social'),true)) return 'social';
        if (in_array($medium,array('organic','search','organic-search'),true)) return 'search';
        if (!is_string($ref) || $ref === '') return 'direct';
        $host = strtolower((string)wp_parse_url(substr($ref,0,2048), PHP_URL_HOST));
        if (!$host) return 'other';
        $own = strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST));
        if ($host === $own) return 'internal';
        foreach (array('chatgpt.com','openai.com','claude.ai','perplexity.ai','gemini.google.com','copilot.microsoft.com','poe.com','deepseek.com','grok.com') as $domain) {
            if (self::host_matches($host,$domain)) return 'ai';
        }
        foreach (array('google.com','google.co.uk','google.ca','google.de','google.fr','google.com.au','google.co.in','bing.com','duckduckgo.com','search.yahoo.com','yandex.com','ecosia.org','brave.com','baidu.com','startpage.com') as $domain) {
            if (self::host_matches($host,$domain)) return 'search';
        }
        foreach (array('facebook.com','instagram.com','linkedin.com','reddit.com','pinterest.com','tiktok.com','x.com','twitter.com','t.co','youtube.com','threads.net','bsky.app') as $domain) {
            if (self::host_matches($host,$domain)) return 'social';
        }
        return 'other';
    }

    public static function add_count($metric, $source) {
        if (!in_array($metric,self::METRICS,true) || !in_array($source,self::SOURCES,true)) return false;
        global $wpdb;
        $table = self::table();
        $day = gmdate('Y-m-d');
        // Atomic bounded aggregate, no individual event/request rows or raw identifiers.
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (day,metric,source,total) VALUES (%s,%s,%s,1)
             ON DUPLICATE KEY UPDATE total=CASE WHEN total < %d THEN total + 1 ELSE total END",
            $day,$metric,$source,self::CAP));
        return $result !== false;
    }

    private static function scalar($arr,$key) {
        return isset($arr[$key]) && is_string($arr[$key]) ? wp_unslash($arr[$key]) : '';
    }

    public static function record_origin() {
        if (!self::public_page()) return;
        $kind = self::classify(self::scalar($_SERVER,'HTTP_USER_AGENT'));
        $source = self::source(self::scalar($_SERVER,'HTTP_REFERER'),self::scalar($_GET,'utm_medium'),self::scalar($_GET,'utm_source'),isset($_GET['gclid']) || isset($_GET['msclkid']));
        self::add_count($kind,$source);
    }

    public static function enqueue() {
        if (!self::public_page() || self::classify(self::scalar($_SERVER,'HTTP_USER_AGENT')) !== 'unclassified') return;
        wp_enqueue_script('hg-traffic-clarity',plugins_url('traffic-clarity.js',__FILE__),array(),'1.0.0',true);
        wp_add_inline_script('hg-traffic-clarity','window.hgTrafficClarity=' . wp_json_encode(array(
            'endpoint'=>rest_url('traffic-clarity/v1/event'),
            'goals'=>!empty(self::options()['goals']),
        ),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) . ';','before');
    }

    private static function origin($url) {
        $parts = wp_parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host']) || !in_array(strtolower($parts['scheme']),array('http','https'),true)) return '';
        $scheme = strtolower($parts['scheme']);
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }

    public static function route() {
        register_rest_route('traffic-clarity/v1','/event',array(
            'methods'=>WP_REST_Server::CREATABLE,
            'permission_callback'=>array(__CLASS__,'check_event'),
            'callback'=>array(__CLASS__,'accept_event')
        ));
    }

    public static function check_event($request) {
        if (!self::allowed()) return new WP_Error('tc_disabled','Tracking unavailable.',array('status'=>403));
        $origin = self::scalar($_SERVER,'HTTP_ORIGIN');
        $site_origin = self::origin(home_url('/'));
        // An origin check blocks ordinary cross-site browser POSTs, not a forged non-browser client.
        if ($origin === '' || !$site_origin || self::origin($origin) !== $site_origin
            || preg_match('/[\s,]/',$origin)
            || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')
            || self::classify(self::scalar($_SERVER,'HTTP_USER_AGENT')) !== 'unclassified') {
            return new WP_Error('tc_origin','Event rejected.',array('status'=>403));
        }
        if (strlen($request->get_body()) > 512 || !$request->is_json_content_type()) {
            return new WP_Error('tc_format','Event payload rejected.',array('status'=>400));
        }
        $payload = $request->get_json_params();
        if (!is_array($payload) || count($payload)!==2 || !isset($payload['metric'],$payload['source'])
            || !in_array($payload['metric'],array('browser','engaged','goal'),true)
            || !in_array($payload['source'],self::SOURCES,true)
            || ($payload['metric']==='goal' && empty(self::options()['goals']))) {
            return new WP_Error('tc_event','Unknown or disabled event.',array('status'=>400));
        }
        return true;
    }

    public static function accept_event($request) {
        $payload = $request->get_json_params();
        if (!self::add_count($payload['metric'],$payload['source'])) {
            return new WP_Error('tc_storage','Event could not be recorded.',array('status'=>503));
        }
        $response = new WP_REST_Response(null,204);
        $response->header('Cache-Control','no-store');
        return $response;
    }

    public static function admin_init() {
        register_setting(self::GROUP,self::OPTION,array('type'=>'array','sanitize_callback'=>array(__CLASS__,'sanitize'),'default'=>self::options()));
    }

    public static function menu() {
        add_management_page('Traffic Clarity','Traffic Clarity','manage_options',self::SLUG,array(__CLASS__,'dashboard'));
    }

    public static function privacy_text() {
        if (function_exists('wp_add_privacy_policy_content')) {
            wp_add_privacy_policy_content('Traffic Clarity','<p>When enabled, Traffic Clarity records aggregate daily counts of eligible public requests and browser interaction signals by broad source category. It stores no IP address, raw user agent, URL, cookie identifier, account identifier, or full referrer. It honors Do Not Track and Global Privacy Control signals; logged-in requests are excluded. Goal clicks, if enabled, do not establish purchases. Counts remain in this WordPress database for the configured retention period.</p>');
        }
    }

    public static function rows($days) {
        global $wpdb;
        $days = max(1,min((int)$days,(int)self::options()['retention']));
        $table = self::table();
        $from = gmdate('Y-m-d',time()-($days-1)*DAY_IN_SECONDS);
        return $wpdb->get_results($wpdb->prepare("SELECT metric,source,SUM(total) AS total FROM {$table} WHERE day >= %s AND day <= %s GROUP BY metric,source",$from,gmdate('Y-m-d')),ARRAY_A);
    }

    public static function dashboard() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied.','traffic-clarity'));
        $settings = self::options();
        $days = isset($_GET['days']) && $_GET['days']==='7' ? 7 : 30;
        $actual_days = min($days,(int)$settings['retention']);
        $totals = array();
        foreach (self::rows($days) ?: array() as $row) {
            $totals[$row['metric']][$row['source']] = (int)$row['total'];
        }
        $labels = array('ai'=>'AI referral','search'=>'Search','social'=>'Social','email'=>'Email','paid'=>'Paid campaign','direct'=>'Direct / no referrer','internal'=>'Same site','other'=>'Other referral');
        ?>
        <div class="wrap">
        <h1>Traffic Clarity</h1>
        <p><strong><?php echo $settings['enabled'] ? 'Collection enabled' : 'Collection paused'; ?></strong> &middot; Local aggregates only &middot; Last <?php echo esc_html($actual_days); ?> UTC days including today.</p>
        <p><a class="button" href="<?php echo esc_url(add_query_arg(array('page'=>self::SLUG,'days'=>7),admin_url('tools.php'))); ?>">7 days</a> <a class="button" href="<?php echo esc_url(add_query_arg(array('page'=>self::SLUG,'days'=>30),admin_url('tools.php'))); ?>">30 days</a></p>
        <h2>Origin request signals</h2>
        <p>Only requests that reach WordPress. Known signatures are self-reported; unknown requests are not presumed human.</p>
        <?php self::render_table($totals,$labels,array('crawler'=>'Claimed crawler','automation'=>'Claimed automation','unclassified'=>'Unclassified origin')); ?>
        <h2>Browser interaction signals</h2>
        <p>Browser loads and trusted interaction events are separate from origin requests. Engagement is likely-human, not proof of identity. Goal clicks are an optional intent proxy, never confirmed sales. Do not subtract these from origin counts or treat them as unique visits.</p>
        <?php self::render_table($totals,$labels,array('browser'=>'Browser loads','engaged'=>'Likely-human engagement','goal'=>'Goal clicks')); ?>
        <h2>Collection settings</h2>
        <form method="post" action="options.php">
        <?php settings_fields(self::GROUP); ?>
        <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($settings['enabled'],1); ?>> Enable local collection</label></p>
        <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[goals]" value="1" <?php checked($settings['goals'],1); ?>> Count clicks on elements explicitly marked with the CSS class <code>traffic-clarity-goal</code></label></p>
        <p><label>Retention (7–365 days): <input type="number" name="<?php echo esc_attr(self::OPTION); ?>[retention]" value="<?php echo esc_attr($settings['retention']); ?>" min="7" max="365"></label></p>
        <p>Regular public posts and the public homepage are already eligible. Select additional public pages below; leave sensitive routes unselected. Login, checkout, account, password-protected pages and common sensitive slugs are excluded.</p>
        <?php foreach (get_pages(array('post_status'=>'publish','sort_column'=>'post_title','number'=>1000)) as $post) :
            if (!self::public_post($post)) continue; ?>
            <label style="display:block;margin:.35em 0"><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[pages][]" value="<?php echo esc_attr($post->ID); ?>" <?php checked(in_array((int)$post->ID,array_map('intval',$settings['pages']),true)); ?>> <?php echo esc_html($post->post_title ?: '(Untitled)'); ?></label>
        <?php endforeach; ?>
        <?php submit_button('Save collection settings'); ?>
        </form>
        <p>Daily cleanup relies on WP-Cron. Page caches can change coverage; privacy signals, consent controls, blocked scripts and automation signatures can change what is counted. Disable collection and purge external page caches if you need to remove previously cached tracking scripts. No external tracking service is used. Collection is also paused if WordPress discourages search engine indexing.</p>
        <p>Traffic Clarity by Jeremy A. Henry / <a href="https://github.com/HtmlGifted-cyber/wordpress-plugins">HtmlGifted-cyber</a> &middot; GPL-2.0-or-later.</p>
        </div>
        <?php
    }

    private static function render_table($totals,$labels,$metrics) {
        echo '<table class="widefat striped"><thead><tr><th scope="col">Source category</th>';
        foreach ($metrics as $label) echo '<th scope="col">'.esc_html($label).'</th>';
        echo '</tr></thead><tbody>';
        foreach ($labels as $source=>$label) {
            echo '<tr><th scope="row">'.esc_html($label).'</th>';
            foreach ($metrics as $metric=>$unused) echo '<td>'.esc_html(number_format_i18n($totals[$metric][$source] ?? 0)).'</td>';
            echo '</tr>';
        }
        echo '</tbody><tfoot><tr><th scope="row">Total</th>';
        foreach ($metrics as $metric=>$unused) echo '<td>'.esc_html(number_format_i18n(array_sum($totals[$metric] ?? array()))).'</td>';
        echo '</tr></tfoot></table>';
    }
}

register_activation_hook(__FILE__,array('HG_Traffic_Clarity','activate'));
register_deactivation_hook(__FILE__,array('HG_Traffic_Clarity','deactivate'));
add_action(HG_Traffic_Clarity::CRON,array('HG_Traffic_Clarity','cleanup'));
add_action('template_redirect',array('HG_Traffic_Clarity','record_origin'),99);
add_action('wp_enqueue_scripts',array('HG_Traffic_Clarity','enqueue'));
add_action('rest_api_init',array('HG_Traffic_Clarity','route'));
add_action('admin_init',array('HG_Traffic_Clarity','admin_init'));
add_action('admin_init',array('HG_Traffic_Clarity','privacy_text'));
add_action('admin_menu',array('HG_Traffic_Clarity','menu'));
