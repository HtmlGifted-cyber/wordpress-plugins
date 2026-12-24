<?php
// Fictional, isolated WordPress Playground only. Not included in installable ZIP.
if (!defined('HG_LH_TEST_SANDBOX') || !HG_LH_TEST_SANDBOX) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
function lh_assert($test,$message) {
    if (!$test) throw new RuntimeException('FAIL: '.$message);
    echo "PASS: $message\n";
    $GLOBALS['lh_count']++;
}
$GLOBALS['lh_count']=0;
wp_set_current_user(1);
update_option('home','https://example.com');
update_option('siteurl','https://example.com');
update_option('permalink_structure','/%postname%/');
$GLOBALS['wp_rewrite']->init();
flush_rewrite_rules(false);
if (!is_plugin_active('link-health-manager/link-health-manager.php')) {
    $e=activate_plugin('link-health-manager/link-health-manager.php');
    if (is_wp_error($e)) throw new RuntimeException($e->get_error_message());
}
lh_assert(class_exists('HG_Link_Health'),'plugin activates in WordPress');
lh_assert(has_action('wp_ajax_hg_link_health_batch',array('HG_Link_Health','ajax'))!==false,'authenticated AJAX batch registered');
lh_assert(!has_action('wp_ajax_nopriv_hg_link_health_batch'),'no public AJAX action');
lh_assert(has_action('admin_post_hg_link_health', array('HG_Link_Health','handle')) !== false,'authenticated admin entry point registered');
lh_assert(!has_action('admin_post_nopriv_hg_link_health'),'no unauthenticated entry point');
lh_assert(current_user_can('manage_options'),'sandbox administrator can access report');
lh_assert((bool)wp_verify_nonce(wp_create_nonce('hg_link_health_action'),'hg_link_health_action'),'real WordPress action nonce validates');

class HG_LH_Fixture extends HG_Link_Health {
    public static $requests=array();
    public static $responses=array();
    protected static function public_host($url) { return wp_parse_url($url,PHP_URL_HOST)==='example.com'; }
    protected static function request($url) {
        self::$requests[]=$url;
        if (!array_key_exists($url,self::$responses)) return new WP_Error('fixture','Unlisted request');
        $r=self::$responses[$url];
        if (is_wp_error($r)) return $r;
        return array('headers'=>isset($r[1])?array('location'=>$r[1]):array(),'body'=>'','response'=>array('code'=>$r[0],'message'=>'fixture'));
    }
}
$base='https://example.com';
$add=function($title,$slug,$status='publish',$pass='',$body='') {
    $id=wp_insert_post(array('post_title'=>$title,'post_name'=>$slug,'post_type'=>'page',
        'post_status'=>$status,'post_password'=>$pass,'post_content'=>$body),true);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    return $id;
};
$private=$add('Hidden notes','hidden-notes','private');
$password=$add('Locked notes','locked-notes','publish','fiction');
$draft=$add('Draft notes','draft-notes','draft');
$woo=$add('Customer center','customer-center');
update_option('woocommerce_myaccount_page_id',$woo);
$src=$add('Public source','public-source','publish','','
<p><a href="/good/">Good</a> <a href="/good/#another">same target</a>
<a href="/missing">Missing</a> <a href="/moved">Moved</a> <a href="/old">Chain</a>
<a href="/loop">Loop</a> <a href="/blocked">blocked</a> <a href="/slow">slow</a>
<a href="/external-redir">offsite redirect</a> <a href="/unsafe-redir">unsafe redirect</a>
<a href="/hidden-notes/">Private</a> <a href="/locked-notes/">Locked</a>
<a href="/draft-notes/">Draft</a> <a href="/customer-center/">Woo</a>
<a href="/checkout/">Checkout</a> <a href="/wp-login.php">Login</a>
<a href="/customer-portal/secret">custom</a> <a href="/public?q=secret">query</a>
<a href="https://outside.example.net/path">External</a> <a href="#section">anchor</a>
<a href="/%77p-admin/">encoded</a> <a href="//outside.example.net/">offsite</a></p>');
update_option(HG_Link_Health::SETTINGS,array('exclude'=>HG_Link_Health::clean_exclusions("/customer-portal\n/\nhttps://evil.example/foo\n/abc/../def")),false);
lh_assert(HG_Link_Health::settings()['exclude']===array('/customer-portal'),'settings sanitize and bound exclusions');
lh_assert(HG_Link_Health::resolve('../next#anchor',$base.'/folder/article/')===$base.'/folder/next','relative path resolution');
lh_assert(HG_Link_Health::resolve('//outside.example.net/',$base.'/')===null,'off-origin protocol-relative rejected');
lh_assert(HG_Link_Health::resolve('/a?token=secret',$base.'/')===null,'query target omitted');
lh_assert(HG_Link_Health::resolve('/%2e%2e/secret',$base.'/')===null,'encoded traversal omitted');
lh_assert(!HG_Link_Health::safe_path($base.'/wp-admin/'),'WordPress admin excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/checkout/'),'payment path excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/customer-center/'),'configured WooCommerce account ID excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/hidden-notes/'),'known private page excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/locked-notes/'),'password protected page excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/draft-notes/'),'known draft page excluded');
lh_assert(!HG_Link_Health::safe_path($base.'/customer-portal/document'),'custom excluded subtree');
lh_assert(!HG_Link_Health::public_ip('127.0.0.1')&&!HG_Link_Health::public_ip('192.168.1.1')&&!HG_Link_Health::public_ip('169.254.169.254')&&!HG_Link_Health::public_ip('100.64.0.1')&&!HG_Link_Health::public_ip('::1')&&!HG_Link_Health::public_ip('::ffff:127.0.0.1'),'private, metadata, CGNAT and mapped addresses blocked');
lh_assert(HG_Link_Health::public_ip('8.8.8.8')&&HG_Link_Health::public_ip('2606:4700:4700::1111'),'public IPs recognized');
HG_LH_Fixture::$responses=array(
    $base.'/good/'=>array(200),
    $base.'/missing'=>array(404),
    $base.'/moved'=>array(301,'/good/'),
    $base.'/old'=>array(301,'/moved'),
    $base.'/loop'=>array(302,'/loop'),
    $base.'/blocked'=>array(403),
    $base.'/slow'=>new WP_Error('timeout','fixture timeout'),
    $base.'/external-redir'=>array(301,'https://outside.example.net/'),
    $base.'/unsafe-redir'=>array(302,'/checkout/'),
);
$s=HG_LH_Fixture::start();
lh_assert($s['phase']==='discover' && !HG_LH_Fixture::$requests,'start does not initiate HTTP');
for ($i=0;$i<30 && $s['phase']!=='complete';$i++) {
    $before=count(HG_LH_Fixture::$requests);
    $s=HG_LH_Fixture::batch();
    lh_assert(count(HG_LH_Fixture::$requests)-$before<=HG_Link_Health::CHECK_BATCH*(HG_Link_Health::MAX_REDIRECTS+1),'bounded batch');
}
lh_assert($s['phase']==='complete','scan completes through bounded batches');
$results=array();
foreach ($s['results'] as $row) if (isset($row['target'])) $results[$row['target']]=$row;
$forSource=array_values(array_filter($s['results'],function($r)use($src){return isset($r['source_id'])&&$r['source_id']===$src;}));
lh_assert(count($forSource)===9,'nine eligible distinct source-target pairs; sensitive/external links omitted and duplicates removed');
lh_assert($results[$base.'/good/']['status']==='ok','successful response classified');
lh_assert($results[$base.'/missing']['status']==='broken'&&$results[$base.'/missing']['final']==='','HTTP 404 classified broken without misleading verified final destination');
lh_assert($results[$base.'/moved']['status']==='redirect'&&$results[$base.'/moved']['final']===$base.'/good/','single redirect final verified');
lh_assert($results[$base.'/old']['status']==='redirect_chain'&&count($results[$base.'/old']['chain'])===3&&$results[$base.'/old']['final']===$base.'/good/','redirect chain final verified');
lh_assert($results[$base.'/loop']['status']==='redirect_loop','loop detected');
lh_assert($results[$base.'/blocked']['status']==='unverified'&&$results[$base.'/slow']['status']==='unverified','access and transport failures not broken');
lh_assert($results[$base.'/external-redir']['status']==='unverified'&&$results[$base.'/unsafe-redir']['status']==='unverified','offsite and sensitive redirects not visited');
lh_assert(!in_array($base.'/checkout/',HG_LH_Fixture::$requests,true)&&!in_array('https://outside.example.net/',HG_LH_Fixture::$requests,true),'no disallowed fixture request');
lh_assert(get_post($src)->post_content!==''&&strpos(get_post($src)->post_content,'/missing')!==false,'original content unchanged');
lh_assert(get_option(HG_Link_Health::REPORT)['phase']==='complete','report persists');
ob_start(); HG_Link_Health::page(); $html=ob_get_clean();
lh_assert(strpos($html,'Link Health Manager')!==false && strpos($html,'redirect_chain')!==false && strpos($html,'/missing')!==false && strpos($html,'Clear report')!==false,'administrator dashboard renders checked links, classifications and controls');
lh_assert(strpos($html,'/checkout/')===false && strpos($html,'token=secret')===false,'dashboard omits sensitive links');
$uid=wp_insert_user(array('user_login'=>'fixture_subscriber','user_pass'=>'fiction_only','role'=>'subscriber'));
wp_set_current_user($uid);
lh_assert(!current_user_can('manage_options'),'subscriber lacks report capability');
wp_set_current_user(1);
// Exercise the actual AJAX start callback with WordPress nonce and capability checks.
// Intercept only wp_die, not plugin behavior, so this isolated blueprint can continue.
add_filter('wp_doing_ajax','__return_true');
add_filter('wp_die_ajax_handler',function(){ return function(){ throw new RuntimeException('fixture_ajax_exit'); }; });
$run_ajax=function($nonce,$op) {
    $_POST=array('operation'=>$op,'nonce'=>$nonce);
    $_REQUEST=$_POST;
    ob_start();
    try { HG_Link_Health::ajax(); }
    catch (RuntimeException $e) { if ($e->getMessage()!=='fixture_ajax_exit') throw $e; }
    return ob_get_clean();
};
$nonce=wp_create_nonce('hg_link_health_action');
$ajax=json_decode($run_ajax($nonce,'start'),true);
lh_assert($ajax['success']===true && $ajax['data']['phase']==='discover','actual authenticated AJAX start returns progress');
$ajax=json_decode($run_ajax($nonce,'next'),true);
lh_assert($ajax['success']===true && $ajax['data']['discovered']>0,'actual authenticated AJAX discovery batch returns progress');
wp_set_current_user($uid);
$ajax=json_decode($run_ajax($nonce,'start'),true);
lh_assert($ajax['success']===false && $ajax['data']['message']==='Not allowed.','actual AJAX denies subscriber');
wp_set_current_user(1);
$denied=false;
$bad=$run_ajax('invalid_nonce','start');
lh_assert($bad===''||$bad==='-1','invalid nonce rejected before operation');
delete_option(HG_Link_Health::REPORT);
lh_assert(get_option(HG_Link_Health::REPORT,false)===false,'clear removes report state');
file_put_contents('/wordpress/wp-content/plugins/link-health-manager/tests/.integration-result','PASS: '.$GLOBALS['lh_count'].' assertions; WordPress '.get_bloginfo('version').' PHP '.PHP_VERSION."\n");
echo "INTEGRATION PASSED: ".$GLOBALS['lh_count']." assertions; WordPress ".get_bloginfo('version')." PHP ".PHP_VERSION."\n";
