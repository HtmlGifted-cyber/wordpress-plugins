<?php
if (!defined('HG_LLMS_TEST_SANDBOX')) { exit; }
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function hg_test($condition,$label) {
  if (!$condition) { throw new Exception('FAIL: '.$label); }
  echo "PASS: ".$label."\n";
}
update_option('blog_public',1);
update_option('permalink_structure','/%postname%/');
if (!is_plugin_active('llms-index-manager/llms-index-manager.php')) {
    $error=activate_plugin('llms-index-manager/llms-index-manager.php');
    if (is_wp_error($error)) { throw new Exception($error->get_error_message()); }
}
hg_test(class_exists('HG_LLMS_Index_Manager'),'plugin activates');
hg_test(empty(HG_LLMS_Index_Manager::settings()['enabled']),'default public endpoint off');
wp_set_current_user(1);
$add=function($name,$slug,$status='publish',$password='',$excerpt='Public description') {
    return wp_insert_post(array('post_type'=>'page','post_title'=>$name,'post_name'=>$slug,'post_status'=>$status,'post_password'=>$password,'post_excerpt'=>$excerpt,'post_content'=>'DO NOT INCLUDE FULL CONTENT'));
};
$good=$add('Products','products');
$login=$add('Sensitive Login','login');
$private=$add('Private note','note','private');
$password=$add('Password page','secret-page','publish','fixture');
$noindex=$add('Noindex content','hidden-seo');
update_post_meta($noindex,'_yoast_wpseo_meta-robots-noindex','1');
$draft=$add('Draft content','draft','draft');
$woo=$add('Shop Account','shop-account');update_option('woocommerce_myaccount_page_id',$woo);
$new=$add('New public page','fresh','publish','','EXCERPT NOT APPROVED');
$s=array('enabled'=>1,'about'=>'Example about https://example.invalid/private','offer'=>'Public offer at $19','ids'=>array($good,$login,$private,$password,$noindex,$draft,$woo),'auto'=>1,'discover'=>0);
update_option(HG_LLMS_Index_Manager::SETTINGS,$s);
HG_LLMS_Index_Manager::regenerate();
$d=get_option(HG_LLMS_Index_Manager::SNAPSHOT);
hg_test(strpos($d['body'],'Public offer at $19')!==false,'public offer included');
hg_test(strpos($d['body'],'[Products](')!==false,'approved public page included');
hg_test(strpos($d['body'],'Public description')!==false,'approved excerpt included');
foreach(array('Sensitive Login','Private note','Password page','Noindex content','Draft content','Shop Account','New public page','DO NOT INCLUDE FULL CONTENT','example.invalid') as $needle) {
    hg_test(strpos($d['body'],$needle)===false,'excludes '.$needle);
}
$s['discover']=1;update_option(HG_LLMS_Index_Manager::SETTINGS,$s);HG_LLMS_Index_Manager::regenerate();
$d=get_option(HG_LLMS_Index_Manager::SNAPSHOT);
hg_test(strpos($d['body'],'New public page')!==false,'optional auto discover adds eligible public content');
hg_test(strpos($d['body'],'EXCERPT NOT APPROVED')===false,'auto discovery omits unapproved excerpts');
wp_update_post(array('ID'=>$good,'post_title'=>'Products refreshed','post_name'=>'products-refreshed'));
hg_test(!get_option(HG_LLMS_Index_Manager::SNAPSHOT),'change invalidates old snapshot');
hg_test(wp_next_scheduled(HG_LLMS_Index_Manager::JOB)!==false,'change schedules refresh');
do_action(HG_LLMS_Index_Manager::JOB);
$d=get_option(HG_LLMS_Index_Manager::SNAPSHOT);
hg_test(strpos($d['body'],'Products refreshed')!==false && strpos($d['body'],'products-refreshed')!==false,'regeneration includes changed title and URL');
wp_update_post(array('ID'=>$good,'post_status'=>'private'));
do_action(HG_LLMS_Index_Manager::JOB);
$d=get_option(HG_LLMS_Index_Manager::SNAPSHOT);
hg_test(strpos($d['body'],'Products refreshed')===false,'unpublished link removed');
update_option('blog_public',0);
hg_test(!get_option(HG_LLMS_Index_Manager::SNAPSHOT),'private site removes snapshot');
HG_LLMS_Index_Manager::regenerate();
hg_test(!get_option(HG_LLMS_Index_Manager::SNAPSHOT),'regeneration cannot expose private site');
update_option('blog_public',1);
$s['discover']=0;$s['ids']=array($new);update_option(HG_LLMS_Index_Manager::SETTINGS,$s);
HG_LLMS_Index_Manager::regenerate();
flush_rewrite_rules(false);
echo "INTEGRATION PASSED\n";
