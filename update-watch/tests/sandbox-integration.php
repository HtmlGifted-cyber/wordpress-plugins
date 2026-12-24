<?php
if (!defined('HG_UW_TEST_SANDBOX') || HG_UW_TEST_SANDBOX!==true) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
ini_set('display_errors','1');
error_reporting(E_ALL);
function uw_assert($condition,$label) {
    if (!$condition) throw new Exception('FAIL: '.$label);
    echo 'PASS: '.$label."\n";
}
function uw_last() { return HG_Update_Watch::state()['history'][0]; }
function uw_has_change($event,$name,$field,$from,$to) {
    foreach ($event['changes'] as $c) if ($c['name']===$name && $c['field']===$field && $c['before']===$from && $c['after']===$to) return true;
    return false;
}
$error=activate_plugin('update-watch/update-watch.php');
uw_assert(!is_wp_error($error) && is_plugin_active('update-watch/update-watch.php'),'plugin activation');
$state=HG_Update_Watch::state();
uw_assert(!empty($state['latest']['inventory']['core']),'initial snapshot');
uw_assert(isset($state['latest']['inventory']['plugins']['update-watch/update-watch.php']),'self plugin inventoried');
uw_assert(wp_next_scheduled(HG_Update_Watch::DAILY)!==false,'daily check scheduled');
uw_assert($state['latest']['health']['database']==='Observed OK','read-only DB check');
uw_assert($state['latest']['health']['active_theme']==='Present','active theme available');

$dir=WP_PLUGIN_DIR.'/uw-fictional-plugin';
wp_mkdir_p($dir);
$path=$dir.'/uw-fictional-plugin.php';
$file_id='uw-fictional-plugin/uw-fictional-plugin.php';
function uw_fixture_version($path,$version) { file_put_contents($path,"<?php\n/*\nPlugin Name: Fictional Update Watch Test\nVersion: ".$version."\n*/\n"); }
uw_fixture_version($path,'1.0.0');
HG_Update_Watch::capture('manual');
uw_assert(uw_has_change(uw_last(),$file_id,'inventory','Not installed','Observed 1.0.0 (inactive)'),'new installed version observed');
$error=activate_plugin($file_id);
uw_assert(!is_wp_error($error) && is_plugin_active($file_id),'fictional plugin activated with native API');
uw_assert(uw_has_change(uw_last(),$file_id,'activation','inactive','active'),'activation hook records new state');

$response=apply_filters('upgrader_pre_install',true,array('type'=>'plugin','action'=>'update'));
uw_assert($response===true && uw_last()['reason']==='before-update','pre-update hook captures snapshot and preserves filter result');
$before=HG_Update_Watch::state()['latest'];
uw_assert($before['inventory']['plugins'][$file_id]['version']==='1.0.0','before version correct');
uw_fixture_version($path,'1.1.0');
do_action('upgrader_process_complete',null,array('type'=>'plugin','action'=>'update','plugins'=>array($file_id)));
uw_assert(!empty(HG_Update_Watch::state()['pending']) && wp_next_scheduled(HG_Update_Watch::FOLLOWUP)!==false,'post-update deferred snapshot scheduled');
do_action(HG_Update_Watch::FOLLOWUP);
uw_assert(uw_last()['reason']==='post-update' && uw_has_change(uw_last(),$file_id,'version','1.0.0','1.1.0'),'after-update exact old/new version difference');
uw_assert(empty(HG_Update_Watch::state()['pending']) && !wp_next_scheduled(HG_Update_Watch::FOLLOWUP),'pending cleared after comparison');
uw_assert(is_plugin_active($file_id),'watch did not deactivate or roll back fixture');
uw_assert(apply_filters('upgrader_pre_install',new WP_Error('fixture','fictional error'),array()) instanceof WP_Error,'failed pre-update preserves original error');
uw_assert(apply_filters('update_feedback','fictional core preparation')==='fictional core preparation','core pre-update feedback preserved');
uw_assert(uw_last()['reason']==='before-update','core pre-update baseline observed');
do_action('automatic_updates_complete',array());
uw_assert(!empty(HG_Update_Watch::state()['pending']),'automatic update hook schedules check');
do_action(HG_Update_Watch::DAILY);
uw_assert(uw_last()['reason']==='post-update' && empty(HG_Update_Watch::state()['pending']),'daily check resolves pending post-update');

deactivate_plugins($file_id);
uw_assert(!is_plugin_active($file_id),'fictional plugin deactivated with native API');
uw_assert(uw_has_change(uw_last(),$file_id,'activation','active','inactive'),'deactivation records actual updated option');
unlink($path);
HG_Update_Watch::capture('manual');
uw_assert(uw_has_change(uw_last(),$file_id,'inventory','Observed 1.1.0 (inactive)','Not installed'),'removal detected');
$current=(array)get_option('active_plugins',array());
update_option('active_plugins',array_merge($current,array('missing-fixture/missing.php')));
uw_assert(HG_Update_Watch::state()['latest']['health']['active_plugins_missing']===1,'missing active plugin indicator');
update_option('active_plugins',$current);
uw_assert(HG_Update_Watch::state()['latest']['health']['active_plugins_missing']===0,'missing indicator resolves after fixture restore');

$old_theme=get_stylesheet();
$theme_slug='uw-fictional-theme';
$theme_dir=get_theme_root().'/'.$theme_slug;
wp_mkdir_p($theme_dir);
file_put_contents($theme_dir.'/style.css',"/*\nTheme Name: Fictional Update Watch Theme\nVersion: 1.0.0\n*/");
file_put_contents($theme_dir.'/index.php','<?php echo "fiction";');
wp_clean_themes_cache(false);
HG_Update_Watch::capture('manual');
switch_theme($theme_slug);
uw_assert(get_stylesheet()===$theme_slug,'fictional theme switched by native API');
uw_assert(uw_last()['reason']==='theme-switch' && uw_has_change(uw_last(),$theme_slug,'activation','inactive','active'),'theme switch observed');
switch_theme($old_theme);
uw_assert(get_stylesheet()===$old_theme,'sandbox restored original theme');

$before=HG_Update_Watch::state()['latest'];
$after=$before;$after['inventory']['core']='99.0-fixture';$after['health']['database']='Check failed';
$diff=HG_Update_Watch::diff($before,$after);
uw_assert(uw_has_change(array('changes'=>$diff['items']),'WordPress core','version',$before['inventory']['core'],'99.0-fixture'),'pure core version comparison');
uw_assert(uw_has_change(array('changes'=>$diff['items']),'database','indicator','Observed OK','Check failed'),'health difference comparison');
$before['inventory']['plugins_complete']=true;
$after=$before;
$after['inventory']['plugins_complete']=false;
unset($after['inventory']['plugins']['update-watch/update-watch.php']);
$diff=HG_Update_Watch::diff($before,$after);
uw_assert(uw_has_change(array('changes'=>$diff['items']),'update-watch/update-watch.php','inventory','Observed 1.0.0 (active)','Not in bounded inventory'),'truncated inventory does not claim uninstall');
for($i=0;$i<125;$i++) $after['inventory']['plugins']['fixture-'.$i.'.php']=array('name'=>'Fixture','version'=>'1.0','active'=>'inactive');
$diff=HG_Update_Watch::diff($before,$after);
uw_assert(count($diff['items'])===100 && $diff['total']>100,'diff bounded with accurate omitted total');
$initial=count(HG_Update_Watch::state()['history']);
HG_Update_Watch::capture('daily');
uw_assert(count(HG_Update_Watch::state()['history'])===$initial,'unchanged daily check avoids duplicate history');

uw_assert(!HG_Update_Watch::record_fatal(array('type'=>E_WARNING,'message'=>'secret fictional warning')),'warnings are not fatal');
uw_assert(HG_Update_Watch::record_fatal(array('type'=>E_ERROR,'file'=>WP_PLUGIN_DIR.'/fictional-secret.php','message'=>'secret fictional data','line'=>17)),'fatal signal captured');
$row=HG_Update_Watch::fatal_records()[0];
uw_assert(array_keys($row)===array('time','type','area') && $row['area']==='plugin','only coarse fatal fields retained');
uw_assert(strpos(wp_json_encode($row),'secret')===false,'fatal message and path omitted');
for($i=0;$i<35;$i++) HG_Update_Watch::record_fatal(array('type'=>E_PARSE,'file'=>WP_CONTENT_DIR.'/themes/fictional/index.php'));
uw_assert(count(HG_Update_Watch::fatal_records())===30,'fatal records bounded');
$old_row=array('time'=>time()-100*DAY_IN_SECONDS,'type'=>'Old fixture','area'=>'other');
update_option(HG_Update_Watch::FATAL,array($old_row));
uw_assert(HG_Update_Watch::fatal_records()===array(),'stale fatal hidden');
$state=HG_Update_Watch::state();$state['history'][]=array('time'=>time()-100*DAY_IN_SECONDS,'reason'=>'old');
$fixture_event=$state['history'][0];
for($i=0;$i<52;$i++) $state['history'][]=$fixture_event;
update_option(HG_Update_Watch::OPTION,$state);
HG_Update_Watch::capture('manual');
uw_assert(count(HG_Update_Watch::state()['history'])===50,'history bounded');
uw_assert(!in_array('old',array_column(HG_Update_Watch::state()['history'],'reason'),true),'stale history pruned');

update_option('blog_public',0);
uw_assert(HG_Update_Watch::homepage_probe()['code']===0,'private homepage probe skipped');
update_option('blog_public',1);
$seen=null;
add_filter('pre_http_request',function($pre,$args,$url) use(&$seen) {
    $seen=array($args,$url);
    return array('headers'=>array(),'body'=>'secret fictional body','response'=>array('code'=>503,'message'=>'fixture error'),'cookies'=>array(),'filename'=>null);
},10,3);
$probe=HG_Update_Watch::homepage_probe();
uw_assert($probe['code']===503 && $probe['result']==='HTTP error or unexpected response','public homepage status via mocked HTTP transport');
uw_assert($seen && $seen[0]['redirection']===0 && $seen[0]['reject_unsafe_urls']===true && empty($seen[0]['cookies']),'probe safe URL validation, no redirects, no cookies');
uw_assert($seen[1]===trailingslashit(get_option('home')),'probe fixed canonical homepage only');
uw_assert(array_keys($probe)===array('time','result','code'),'probe does not retain body or URL');

wp_set_current_user(1);
require_once ABSPATH.'wp-admin/includes/template.php';
ob_start();HG_Update_Watch::dashboard();$html=ob_get_clean();
uw_assert(strpos($html,'Change history')!==false && strpos($html,'not proof of cause')!==false && strpos($html,'Current snapshot')!==false,'admin report renders history, context, health');
uw_assert(strpos($html,'_wpnonce')!==false && strpos($html,'Run health check and compare versions')!==false,'manual admin action protected by nonce');
uw_assert(strpos($html,'Jeremy A. Henry')!==false,'creator footer visible');
uw_assert(strpos($html,'remain unverified')!==false,'explicit functional limitations visible');

// Verify deactivation keeps history and uninstall removes only plugin-owned data.
deactivate_plugins('update-watch/update-watch.php');
uw_assert(!wp_next_scheduled(HG_Update_Watch::DAILY),'deactivation stops schedule');
uw_assert(!empty(HG_Update_Watch::state()['latest']),'deactivation retains last snapshot');
define('WP_UNINSTALL_PLUGIN','update-watch/update-watch.php');
require '/wordpress/wp-content/plugins/update-watch/uninstall.php';
uw_assert(get_option(HG_Update_Watch::OPTION,false)===false && get_option(HG_Update_Watch::FATAL,false)===false,'uninstall removes plugin-owned options only');
uw_assert((bool)get_option('blog_public'),'unrelated WordPress setting preserved');
$err=activate_plugin('update-watch/update-watch.php');
uw_assert(!is_wp_error($err) && is_plugin_active('update-watch/update-watch.php'),'fresh activation after uninstall');
$id=wp_insert_user(array('user_login'=>'uwfixtureadmin','user_pass'=>'fictional-uw-sandbox-only-2026','user_email'=>'uwfixture@example.invalid','role'=>'administrator'));
uw_assert(!is_wp_error($id),'fictional HTTP-test admin created');
update_option('permalink_structure','/%postname%/');flush_rewrite_rules(false);
wp_set_current_user(0);
file_put_contents('/wordpress/wp-content/plugins/update-watch/tests/.integration-result','PASS WordPress '.get_bloginfo('version').' PHP '.PHP_VERSION);
echo 'INTEGRATION PASSED: WordPress '.get_bloginfo('version').' / PHP '.PHP_VERSION."\n";
