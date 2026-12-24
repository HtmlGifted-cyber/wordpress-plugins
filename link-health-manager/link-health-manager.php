<?php
/**
 * Plugin Name: Link Health Manager
 * Plugin URI: https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/link-health-manager
 * Description: Review broken internal links and redirect chains on public WordPress content with a bounded, administrator-controlled scan.
 * Version: 1.0.0
 * Author: Jeremy A. Henry (HtmlGifted-cyber)
 * Author URI: https://github.com/HtmlGifted-cyber
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: hg-link-health
 */

if (!defined('ABSPATH')) { exit; }

class HG_Link_Health {
    const REPORT = 'hg_link_health_report_v1';
    const SETTINGS = 'hg_link_health_settings_v1';
    const LOCK = 'hg_link_health_scan_lock_v1';
    const MAX_POSTS = 200;
    const MAX_LINKS = 500;
    const MAX_CONTENT = 131072;
    const DISCOVERY_BATCH = 10;
    const CHECK_BATCH = 3;
    const MAX_REDIRECTS = 3;

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_hg_link_health', array(__CLASS__, 'handle'));
        add_action('wp_ajax_hg_link_health_batch', array(__CLASS__, 'ajax'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
    }

    public static function menu() {
        add_management_page('Link Health Manager', 'Link Health', 'manage_options', 'hg-link-health', array(__CLASS__, 'page'));
    }

    public static function enqueue($hook) {
        if ($hook !== 'tools_page_hg-link-health' || !current_user_can('manage_options')) return;
        wp_enqueue_script('hg-link-health-admin', plugins_url('admin.js', __FILE__), array(), '1.0.0', true);
        wp_localize_script('hg-link-health-admin', 'hgLinkHealth', array(
            'url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('hg_link_health_action')
        ));
    }

    public static function settings() {
        $saved = get_option(self::SETTINGS, array());
        return array('exclude' => isset($saved['exclude']) && is_array($saved['exclude']) ? $saved['exclude'] : array());
    }

    public static function clean_exclusions($raw) {
        $out = array();
        foreach (array_slice(preg_split('/[\r\n]+/', (string)$raw), 0, 50) as $line) {
            $line = trim($line);
            if ($line !== '/' && preg_match('~^/[A-Za-z0-9._\~/-]{1,160}$~D', $line) && strpos($line, '..') === false) {
                $out[] = strtolower(rtrim($line, '/'));
            }
        }
        return array_values(array_unique($out));
    }

    private static function origin($parts) {
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])) return null;
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if (!in_array($scheme, array('https','http'), true) || !preg_match('/^[a-z0-9.-]+$/D', $host)) return null;
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port !== ($scheme === 'https' ? 443 : 80)) return null;
        return $scheme . '://' . $host;
    }

    /** Resolves only conservative public path-style links; query URLs are intentionally not scanned. */
    public static function resolve($href, $base) {
        if (!is_string($href)) return null;
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '' || $href[0] === '#' || strlen($href) > 1000 || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) return null;
        $fragment = strpos($href, '#');
        if ($fragment !== false) $href = substr($href, 0, $fragment);
        if ($href === '' || strpos($href, '?') !== false || strpos($href, '%') !== false) return null;
        $bp = wp_parse_url($base);
        $origin = self::origin($bp);
        if (!$origin) return null;
        if (substr($href, 0, 2) === '//') $href = strtolower($bp['scheme']) . ':' . $href;
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $href)) {
            $p = wp_parse_url($href);
            if (self::origin($p) !== $origin) return null;
            $path = isset($p['path']) ? $p['path'] : '/';
        } elseif ($href[0] === '/') {
            $path = $href;
        } else {
            $basepath = isset($bp['path']) ? $bp['path'] : '/';
            $slash = strrpos($basepath, '/');
            $path = substr($basepath, 0, $slash + 1) . $href;
        }
        if (!preg_match('~^/[A-Za-z0-9._/\x7e-]*$~D', $path) || strpos($path, '//') !== false) return null;
        $has_trailing = substr($path, -1) === '/';
        $segments = array();
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') continue;
            if ($part === '..') { if (!$segments) return null; array_pop($segments); }
            else $segments[] = $part;
        }
        $path = '/' . implode('/', $segments);
        if ($has_trailing && $path !== '/') $path .= '/';
        return $origin . $path;
    }

    private static function prefix_match($path, $prefix) {
        return $path === $prefix || strpos($path, $prefix . '/') === 0;
    }

    public static function safe_path($url) {
        $home = wp_parse_url(home_url('/'));
        $p = wp_parse_url($url);
        if (!self::origin($home) || self::origin($p) !== self::origin($home) || isset($p['query']) || isset($p['fragment'])) return false;
        if (self::resolve($url, home_url('/')) !== $url) return false;
        $path = isset($p['path']) ? strtolower(rtrim($p['path'], '/')) : '';
        $base = isset($home['path']) ? strtolower(rtrim($home['path'], '/')) : '';
        if ($base !== '' && !self::prefix_match($path, $base)) return false;
        $relative = substr($path, strlen($base));
        foreach (explode('/', $relative) as $part) {
            if ($part === '') continue;
            if (preg_match('/^(?:wp-|\.)(?:.*)$/i', $part)) return false;
            if (preg_match('/(?:^|[-_.])(?:admin|login|log-in|signin|sign-in|sign-up|signup|register|password|reset|account|accounts|profile|checkout|cart|basket|payment|payments|billing|orders|order|purchase|thank-you|member|members|membership|subscriber|private|secret|secure|auth|oauth|token|webhook|api|feed|download|search)(?:$|[-_.])/i', $part)) return false;
            if (strpos($part, '.') !== false && !preg_match('/^[a-z0-9_-]+\.html?$/i', $part)) return false;
        }
        foreach (self::settings()['exclude'] as $prefix) if (self::prefix_match($path, $prefix)) return false;
        foreach (array('woocommerce_myaccount_page_id','woocommerce_checkout_page_id','woocommerce_cart_page_id') as $name) {
            $page = (int)get_option($name, 0);
            if ($page > 0) {
                $permalink = get_permalink($page);
                $path2 = $permalink ? wp_parse_url($permalink, PHP_URL_PATH) : '';
                if ($path2 && self::prefix_match($path, strtolower(rtrim($path2, '/')))) return false;
            }
        }
        // Never probe a WordPress URL known to point at non-public or protected content.
        $id = url_to_postid($url);
        if ($id && !self::eligible(get_post($id))) return false;
        if ($relative !== '') {
            $slug = basename($relative);
            $possible = get_posts(array('name'=>$slug, 'post_type'=>array('page','post'),
                'post_status'=>array('publish','private','draft','pending','future','trash'), 'numberposts'=>11,
                'suppress_filters'=>true));
            // Conservative: conflicting or private slug is not safe to request.
            if (count($possible) > 10) return false;
            foreach ($possible as $candidate) if (!self::eligible($candidate)) return false;
        }
        return true;
    }

    public static function eligible($post) {
        return $post instanceof WP_Post && in_array($post->post_type, array('page','post'), true)
            && $post->post_status === 'publish' && $post->post_password === ''
            && is_post_type_viewable($post->post_type);
    }

    /** Reject private/reserved IPs even for the configured site host. DNS must be available. */
    public static function public_ip($ip) {
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        if (strpos($ip, ':') !== false) {
            // Only IPv6 global unicast (exclude mapped, link local, multicast, documentation).
            $packed = @inet_pton($ip);
            if (!$packed || (ord($packed[0]) & 0xe0) !== 0x20 || substr($packed, 0, 4) === "\x20\x01\x0d\xb8") return false;
        } else {
            $oct = array_map('intval', explode('.', $ip));
            if ($oct[0] >= 224 || $oct[0] === 0 || ($oct[0] === 100 && $oct[1] >= 64 && $oct[1] <= 127)
                || ($oct[0] === 198 && in_array($oct[1], array(18,19), true))
                || ($oct[0] === 192 && $oct[1] === 0 && $oct[2] === 0)
                || ($oct[0] === 192 && $oct[1] === 0 && $oct[2] === 2)
                || ($oct[0] === 198 && $oct[1] === 51 && $oct[2] === 100)
                || ($oct[0] === 203 && $oct[1] === 0 && $oct[2] === 113)) return false;
        }
        return true;
    }

    protected static function public_host($url) {
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host || filter_var($host, FILTER_VALIDATE_IP) || substr($host, -1) === '.' || strpos($host, '.') === false) return false;
        if (preg_match('/\.(?:local|localhost|internal|test|invalid|example|onion)$/i', $host)) return false;
        if (!function_exists('gethostbynamel') || !function_exists('dns_get_record') || !defined('DNS_AAAA')) return false;
        $ips = @gethostbynamel($host);
        $ips = is_array($ips) ? $ips : array();
        if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (!is_array($records)) return false;
            foreach ($records as $record) if (isset($record['ipv6'])) $ips[] = $record['ipv6'];
        }
        if (!$ips) return false;
        foreach ($ips as $ip) if (!self::public_ip($ip)) return false;
        return true;
    }

    /** Override only in a dedicated test harness; live transport uses WP safe HTTP with redirects disabled. */
    protected static function request($url) {
        return wp_safe_remote_get($url, array('timeout'=>2, 'redirection'=>0, 'limit_response_size'=>2048,
            'user-agent'=>'LinkHealthManager/1.0', 'cookies'=>array(), 'headers'=>array('Accept'=>'text/html,application/xhtml+xml'),
            'sslverify'=>true, 'reject_unsafe_urls'=>true));
    }

    public static function check($url) {
        $seen = array();
        $chain = array();
        $result = array('status'=>'unverified','code'=>0,'final'=>'','chain'=>array(),'detail'=>'');
        for ($hop=0; $hop<=self::MAX_REDIRECTS; $hop++) {
            if (!self::safe_path($url) || !static::public_host($url)) {
                $result['detail'] = 'Unsafe, non-public or unresolved host/path; not requested.';
                break;
            }
            if (isset($seen[$url])) { $result['status']='redirect_loop'; $result['detail']='Repeated URL in verified redirect chain.'; break; }
            $seen[$url]=true;
            $resp = static::request($url);
            if (is_wp_error($resp)) { $result['detail']='HTTP request failed or timed out; verify manually.'; break; }
            $code = (int)wp_remote_retrieve_response_code($resp);
            $chain[] = array('url'=>$url,'code'=>$code);
            $result['code']=$code;
            if (in_array($code, array(301,302,303,307,308), true)) {
                $location = wp_remote_retrieve_header($resp, 'location');
                $next = is_string($location) ? self::resolve($location, $url) : null;
                if (!$next || !self::safe_path($next)) { $result['detail']='Redirect leaves the allowed public scope or has an invalid target.'; break; }
                if (isset($seen[$next])) { $result['status']='redirect_loop'; $result['detail']='Repeated URL in verified redirect chain.'; break; }
                if ($hop === self::MAX_REDIRECTS) { $result['detail']='Redirect exceeds the bounded hop limit; verify manually.'; break; }
                $url = $next;
                continue;
            }
            if ($code >= 200 && $code < 300) {
                $result['status'] = $hop > 1 ? 'redirect_chain' : ($hop === 1 ? 'redirect' : 'ok');
                $result['final'] = $url;
                $result['detail'] = $hop ? 'Verified final URL; review updating the original link directly.' : 'HTTP success.';
            } elseif (in_array($code, array(404,410), true)) {
                $result['status']='broken';
                $result['detail']='Server returned HTTP '.$code.' at the last recorded hop; locate a correct public replacement or remove the link.';
            } else {
                $result['detail']='HTTP '.$code.'; not enough evidence to label the link broken.';
            }
            break;
        }
        $result['chain']=$chain;
        return $result;
    }

    public static function start() {
        // New scan replaces only the prior scan data after explicit administrator action.
        $ids = get_posts(array('post_type'=>array('page','post'),'post_status'=>'publish','numberposts'=>self::MAX_POSTS+1,
            'fields'=>'ids','orderby'=>'ID','order'=>'ASC','suppress_filters'=>false));
        $state = array('phase'=>'discover','started'=>time(),'updated'=>time(),'ids'=>array_slice(array_map('intval',$ids),0,self::MAX_POSTS),
            'total_posts'=>min(count($ids),self::MAX_POSTS),'post_limit'=>count($ids)>self::MAX_POSTS,'discovered'=>0,
            'exclusions'=>0,'content_limit'=>0,'link_limit'=>false,'links'=>array(),'results'=>array());
        update_option(self::REPORT,$state,false);
        return $state;
    }

    public static function discover($state) {
        foreach (array_splice($state['ids'],0,self::DISCOVERY_BATCH) as $id) {
            $state['discovered']++;
            $post = get_post($id);
            if (!self::eligible($post)) { $state['exclusions']++; continue; }
            $source = get_permalink($post);
            $source = $source ? self::resolve($source, home_url('/')) : null;
            if (!$source || !self::safe_path($source)) { $state['exclusions']++; continue; }
            if (strlen($post->post_content) > self::MAX_CONTENT) { $state['content_limit']++; continue; }
            $html = new WP_HTML_Tag_Processor($post->post_content);
            $seen = array();
            while ($html->next_tag('A')) {
                $link = self::resolve($html->get_attribute('href'), $source);
                if (!$link) { $state['exclusions']++; continue; }
                $key = md5($link);
                if (isset($seen[$key])) continue;
                $seen[$key]=true;
                if (!self::safe_path($link)) { $state['exclusions']++; continue; }
                if (count($state['links']) >= self::MAX_LINKS) { $state['link_limit']=true; break; }
                $state['links'][]=array('source_id'=>$post->ID,'source'=>$source,'title'=>sanitize_text_field($post->post_title),'target'=>$link);
            }
            if ($state['link_limit']) break;
        }
        if (!$state['ids'] || $state['link_limit']) { $state['ids']=array(); $state['phase']='check'; }
        return $state;
    }

    public static function batch() {
        $state = get_option(self::REPORT, array());
        if (!isset($state['phase'])) return $state;
        if ($state['phase'] === 'discover') {
            $state = self::discover($state);
        } elseif ($state['phase'] === 'check') {
            $start = count($state['results']);
            foreach (array_slice($state['links'], $start, self::CHECK_BATCH) as $link) {
                // A source that became private or moved while scanning is no longer checked or listed.
                $post = get_post($link['source_id']);
                if (!self::eligible($post) || get_permalink($post) !== $link['source'] || !self::safe_path($link['source'])) {
                    $state['results'][]=array('status'=>'skipped','code'=>0,'final'=>'','chain'=>array(),'detail'=>'Source changed or is no longer public.');
                    continue;
                }
                $state['results'][]=array_merge($link, static::check($link['target']));
            }
            if (count($state['results']) >= count($state['links'])) {
                $state['phase']='complete';
                $state['links']=array();
            }
        }
        $state['updated']=time();
        update_option(self::REPORT,$state,false);
        return $state;
    }

    public static function handle() {
        if (!current_user_can('manage_options')) wp_die('Not allowed.', '', array('response'=>403));
        check_admin_referer('hg_link_health_action');
        $op = isset($_POST['operation']) && is_string($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        // Parallel clicks cannot start duplicate requests.
        if (!self::acquire_lock()) wp_die('Another Link Health operation is in progress. Retry shortly.', '', array('response'=>409));
        try {
            if ($op === 'save') {
                $exclude = isset($_POST['exclude']) && is_string($_POST['exclude']) ? wp_unslash($_POST['exclude']) : '';
                update_option(self::SETTINGS, array('exclude'=>self::clean_exclusions($exclude)),false);
            } elseif ($op === 'start') self::start();
            elseif ($op === 'next') self::batch();
            elseif ($op === 'clear') delete_option(self::REPORT);
        } finally {
            delete_option(self::LOCK);
        }
        wp_safe_redirect(admin_url('tools.php?page=hg-link-health'));
        exit;
    }

    private static function acquire_lock() {
        $lock = get_option(self::LOCK, false);
        if ($lock && (int)$lock < time()-120) delete_option(self::LOCK);
        return add_option(self::LOCK,time(),'','no');
    }

    public static function ajax() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Not allowed.'),403);
        check_ajax_referer('hg_link_health_action','nonce');
        $op = isset($_POST['operation']) && is_string($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        if (!in_array($op,array('start','next'),true)) wp_send_json_error(array('message'=>'Invalid operation.'),400);
        if (!self::acquire_lock()) wp_send_json_error(array('message'=>'Another batch is running. Retry shortly.'),409);
        try {
            $s = $op === 'start' ? self::start() : self::batch();
        } finally {
            delete_option(self::LOCK);
        }
        if (empty($s['phase'])) wp_send_json_error(array('message'=>'No active scan. Start a new scan.'),409);
        wp_send_json_success(array('phase'=>$s['phase'],'discovered'=>$s['discovered'],'posts'=>$s['total_posts'],
            'checked'=>count($s['results']),'links'=>count($s['links']),'skipped'=>$s['exclusions']));
    }

    private static function button($operation,$label,$primary=false) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block;margin:3px">';
        wp_nonce_field('hg_link_health_action');
        echo '<input type="hidden" name="action" value="hg_link_health"><input type="hidden" name="operation" value="'.esc_attr($operation).'">';
        submit_button($label,$primary?'primary':'secondary','submit',false);
        echo '</form>';
    }

    public static function page() {
        if (!current_user_can('manage_options')) wp_die('Not allowed.', '', array('response'=>403));
        $s = get_option(self::REPORT,array());
        $settings = self::settings();
        echo '<div class="wrap"><h1>Link Health Manager</h1><p>Find broken published links and redirect chains without changing your site. Run a scan automatically in short sequential batches, or advance manually. The scan runs only while its administrator starts or resumes it. Only public same-origin path URLs are eligible; query URLs, sensitive routes and known private pages are skipped.</p>';
        echo '<h2>Safety settings</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('hg_link_health_action');
        echo '<input type="hidden" name="action" value="hg_link_health"><input type="hidden" name="operation" value="save"><label for="lh-exclusions">Additional excluded URL path prefixes (one per line, e.g. /customers)</label><br><textarea id="lh-exclusions" name="exclude" rows="4" cols="48">'.esc_textarea(implode("\n",$settings['exclude'])).'</textarea>';
        submit_button('Save exclusions', 'secondary'); echo '</form>';
        echo '<h2>Scan</h2>';
        echo '<div id="hg-lh-automatic" hidden><button class="button button-primary" type="button" id="hg-lh-run" data-operation="'.(!empty($s)&&$s['phase']!=='complete'?'next':'start').'">'.(!empty($s)&&$s['phase']!=='complete'?'Resume automatic scan':'Run scan').'</button> <button class="button" type="button" id="hg-lh-stop" disabled>Pause after current batch</button><p id="hg-lh-progress" role="status" aria-live="polite"></p></div>';
        echo '<p>Manual controls:</p>';
        self::button('start',empty($s)?'Start scan manually':'Start new scan manually',empty($s));
        if (!empty($s)) {
            if ($s['phase'] !== 'complete') self::button('next',$s['phase']==='discover'?'Discover next 10 posts':'Check next 3 links',true);
            self::button('clear','Clear report');
            echo '<p><strong>Phase:</strong> '.esc_html($s['phase']).' | Posts reviewed: '.esc_html($s['discovered'].' / '.$s['total_posts']).' | Checks completed: '.esc_html((string)count($s['results'])).' | Skipped out-of-scope items: '.esc_html((string)$s['exclusions']).' | Updated: '.esc_html(wp_date('Y-m-d H:i:s',$s['updated'])).'</p>';
            if ($s['post_limit'] || $s['content_limit'] || $s['link_limit']) echo '<p><strong>Limited coverage:</strong> the scan reached a post, content-size or link limit; not a full-site crawl.</p>';
            $counts=array();
            foreach ($s['results'] as $row) $counts[$row['status']]=isset($counts[$row['status']])?$counts[$row['status']]+1:1;
            echo '<h2>Report</h2><p>';
            foreach ($counts as $status=>$count) echo '<strong>'.esc_html($status).':</strong> '.esc_html((string)$count).' &nbsp; ';
            echo '</p><p>Only confirmed 404 and 410 responses are “broken”. Authentication failures, blocked requests, timeouts and unsafe redirects stay “unverified”. Review any verified final destination before editing.</p>';
            echo '<table class="widefat striped"><thead><tr><th>Source page</th><th>Original target</th><th>Status / HTTP</th><th>Verified final URL</th><th>Details and hops</th></tr></thead><tbody>';
            foreach ($s['results'] as $row) {
                if (empty($row['source_id'])) continue;
                $post=get_post($row['source_id']);
                if (!self::eligible($post) || !self::safe_path($row['source']) || !self::safe_path($row['target'])) continue;
                $chain=array();
                foreach ($row['chain'] as $step) if (self::safe_path($step['url'])) $chain[]=$step['code'].' '.$step['url'];
                $final = !empty($row['final']) && self::safe_path($row['final']) ? $row['final'] : '';
                echo '<tr><td><a href="'.esc_url(get_edit_post_link($row['source_id'])).'">'.esc_html($row['title']).'</a><br>'.esc_html($row['source']).'</td><td><code>'.esc_html($row['target']).'</code></td><td>'.esc_html($row['status'].' / '.$row['code']).'</td><td><code>'.esc_html($final).'</code></td><td>'.esc_html($row['detail']).'<br>'.esc_html(implode(' → ',$chain)).'</td></tr>';
            }
            echo '</tbody></table>';
        } else echo '<p>No saved report yet. Start a scan and advance through the discovery and checking steps.</p>';
        echo '<p>Coverage: published WordPress page/post HTML links only (not headers, menus, scripts, dynamic shortcodes, external links, anchor-only links, query URLs, or private content). The scan is bounded to '.esc_html(self::MAX_POSTS).' posts, '.esc_html(self::MAX_LINKS).' distinct source/target pairs and '.esc_html(self::MAX_REDIRECTS).' redirects. No automatic link edits or redirects. No external services. DNS and HTTP are required for verification.</p><p>Original project by <a href="https://github.com/HtmlGifted-cyber">Jeremy A. Henry</a> · <a href="https://github.com/HtmlGifted-cyber/wordpress-plugins/tree/master/link-health-manager">Source code</a></p></div>';
    }
}
HG_Link_Health::boot();
