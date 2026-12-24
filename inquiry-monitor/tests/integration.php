<?php
if (!defined('HG_IM_TEST_SANDBOX') || !HG_IM_TEST_SANDBOX) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
function im_assert($test,$label) {
    if (!$test) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: $label\n";
    $GLOBALS['im_count']++;
}
$GLOBALS['im_count']=0;
wp_set_current_user(1);
$err=activate_plugin('inquiry-monitor/inquiry-monitor.php');
if (is_wp_error($err)) throw new RuntimeException($err->get_error_message());
im_assert(class_exists('HG_Inquiry_Monitor'),'plugin activates');
im_assert(HG_Inquiry_Monitor::storage_ready(),'database table created');
im_assert(wp_next_scheduled(HG_Inquiry_Monitor::CLEANUP)!==false,'retention cleanup scheduled');
im_assert(has_action('wp_mail_succeeded',array('HG_Inquiry_Monitor','mail_accepted'))!==false&&has_action('wp_mail_failed',array('HG_Inquiry_Monitor','mail_failed'))!==false,'native WordPress hooks registered');
im_assert(has_action('wpcf7_mail_sent',array('HG_Inquiry_Monitor','cf7_success'))!==false&&has_action('wpcf7_mail_failed',array('HG_Inquiry_Monitor','cf7_failed'))!==false,'CF7 PHP terminal hooks registered');
im_assert(has_action('admin_post_hg_inquiry_monitor',array('HG_Inquiry_Monitor','handle'))!==false&&!has_action('admin_post_nopriv_hg_inquiry_monitor'),'only authenticated admin POST entry');
$defaults=HG_Inquiry_Monitor::settings();
im_assert(!$defaults['mail']&&!$defaults['cf7']&&!$defaults['forms'],'fresh activation does not collect');

// No real mail is sent. Fixtures fire the actual WordPress actions with fictional payloads,
// and imitate the exact upstream CF7 object interface/action signatures.
class WPCF7_ContactForm {
    private $id;
    private $no;
    function __construct($id,$no=false) {$this->id=$id;$this->no=$no;}
    function id(){return $this->id;}
    function is_true($name){return $name==='do_not_store'&&$this->no;}
    function get_posted_data(){throw new RuntimeException('Private form fields must not be read');}
}
$payload=array('to'=>'private-fixture-address@example.invalid','subject'=>'PRIVATE SUBJECT','message'=>'PRIVATE BODY','headers'=>array('PRIVATE HEADER'),'attachments'=>array('/PRIVATE/PATH'));
$error=new WP_Error('fixture','PRIVATE ERROR',$payload);
do_action('wp_mail_succeeded',$payload);
do_action('wp_mail_failed',$error);
do_action('wpcf7_mail_sent',new WPCF7_ContactForm(12));
global $wpdb;
$t=HG_Inquiry_Monitor::table();
im_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $t")===0,'disabled monitoring ignores core payload and CF7 outcomes');
$settings=HG_Inquiry_Monitor::save_settings(array('mail'=>'1','cf7'=>'1','forms'=>'12, 27, 55, 0, -4, 12, private@example.invalid, 44, 66','retention'=>'7','age'=>'1'));
im_assert($settings['forms']===array(12,27,55,44,66),'numeric form IDs only; duplicates and malformed values rejected');
do_action('wp_mail_succeeded',$payload);
do_action('wp_mail_failed',$error);
do_action('wp_mail_failed',$error);
$overview=HG_Inquiry_Monitor::overview();
im_assert($overview['accepted']===1&&$overview['failed']===2&&$overview['mail_pending']===2,'native success and failures tracked in separate stream');
im_assert($overview['inquiries']===0,'arbitrary mail events do not create inquiry tasks');

do_action('wpcf7_mail_sent',new WPCF7_ContactForm(99));
do_action('wpcf7_mail_sent',new WPCF7_ContactForm(55,true));
do_action('wpcf7_mail_sent',(object)array('id'=>12));
im_assert(HG_Inquiry_Monitor::overview()['inquiries']===0,'unselected, do-not-store and invalid objects ignored');
do_action('wpcf7_mail_sent',new WPCF7_ContactForm(12));
do_action('wpcf7_mail_sent',new WPCF7_ContactForm(12)); // repeated terminal event
do_action('wpcf7_mail_failed',new WPCF7_ContactForm(27));
$overview=HG_Inquiry_Monitor::overview();
im_assert($overview['inquiries']===2&&$overview['inquiry_failed']===1&&$overview['inquiry_pending']===2,'selected CF7 terminal outcomes create unique local workflow items');
im_assert($overview['accepted']===1&&$overview['failed']===2,'CF7 outcomes do not affect native mail counts');
$rows=$wpdb->get_results("SELECT * FROM $t",ARRAY_A);
im_assert(count($rows)===5,'exactly five expected retained events');
$fields=array('id','kind','form_id','outcome','occurred','acknowledged');
$raw=json_encode($rows);
im_assert(array_keys($rows[0])===$fields,'table schema is strictly coarse metadata');
im_assert(strpos($raw,'PRIVATE')===false&&strpos($raw,'@')===false&&!str_contains($raw,'fixture'),'no raw mail payload or error text stored');
im_assert(array_reduce($rows,function($a,$r){return $a&&((int)$r['occurred']%60===0);},true),'timestamps rounded to minute');
$queue=HG_Inquiry_Monitor::queue('inquiry');
im_assert((int)$queue[0]['form_id']===27&&$queue[0]['outcome']==='reported_failed','inquiry failure prioritized');
$oldid=(int)$queue[1]['id'];
$wpdb->update($t,array('occurred'=>time()-2*HOUR_IN_SECONDS),array('id'=>$oldid));
im_assert(HG_Inquiry_Monitor::overview()['inquiry_aged']===1,'aged review item calculated');
$reviewid=(int)$queue[0]['id'];
im_assert(HG_Inquiry_Monitor::acknowledge($reviewid),'safe review operation');
im_assert(HG_Inquiry_Monitor::overview()['inquiry_pending']===1&&count(HG_Inquiry_Monitor::queue('inquiry',true))===1,'reviewed event leaves pending queue');
im_assert(HG_Inquiry_Monitor::acknowledge($reviewid,true)&&HG_Inquiry_Monitor::overview()['inquiry_pending']===2,'review can be reopened');
$success_id=(int)$wpdb->get_var("SELECT id FROM $t WHERE kind='mail' AND outcome='accepted'");
HG_Inquiry_Monitor::acknowledge($success_id);
im_assert((int)$wpdb->get_var($wpdb->prepare("SELECT acknowledged FROM $t WHERE id=%d",$success_id))===0,'success mail event is not an actionable review item');
$wpdb->update($t,array('occurred'=>time()-8*DAY_IN_SECONDS),array('id'=>$oldid));
do_action(HG_Inquiry_Monitor::CLEANUP);
im_assert(HG_Inquiry_Monitor::overview()['inquiries']===1,'retention cleanup expires old records');
$now=(int)(floor(time()/60)*60);
$values=implode(',',array_fill(0,2002,"('mail',0,'accepted',$now,0)"));
$wpdb->query("INSERT INTO $t (kind,form_id,outcome,occurred,acknowledged) VALUES $values");
HG_Inquiry_Monitor::cleanup();
im_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='mail'")===2000,'record cap enforces bounded native storage');
im_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='inquiry'")===1,'mail cap cannot evict inquiry stream');
ob_start(); HG_Inquiry_Monitor::page(); $html=ob_get_clean();
im_assert(strpos($html,'Inquiry Monitor')!==false&&strpos($html,'CF7 form #27')!==false&&strpos($html,'Mark reviewed')!==false,'admin dashboard renders retained records and review actions');
im_assert(strpos($html,'recipient delivery is not verified')!==false&&strpos($html,'must not be added together')!==false,'dashboard distinguishes delivery and overlapping streams');
im_assert(strpos($html,'PRIVATE')===false&&strpos($html,'private-fixture-address')===false,'dashboard never exposes private payload');
$sub=wp_insert_user(array('user_login'=>'fiction_monitor_subscriber','user_pass'=>'fiction_only','role'=>'subscriber'));
wp_set_current_user($sub);
$blocked=false;
add_filter('wp_die_handler',function(){return function(){throw new RuntimeException('fixture_die');};});
try {HG_Inquiry_Monitor::page();}catch(RuntimeException $e){$blocked=$e->getMessage()==='fixture_die';}
im_assert($blocked,'subscriber rejected from admin report');
$blocked=false;
$_SERVER['REQUEST_METHOD']='POST';
$_POST=array('operation'=>'clear','confirm_clear'=>'1');
try {HG_Inquiry_Monitor::handle();}catch(RuntimeException $e){$blocked=$e->getMessage()==='fixture_die';}
im_assert($blocked&&HG_Inquiry_Monitor::overview()['inquiries']===1,'subscriber denied admin action; data intact');
wp_set_current_user(1);
$_POST=array('operation'=>'clear','confirm_clear'=>'1','_wpnonce'=>'invalid_nonce');
$_REQUEST=$_POST;
$blocked=false;
try {HG_Inquiry_Monitor::handle();}catch(RuntimeException $e){$blocked=$e->getMessage()==='fixture_die';}
im_assert($blocked&&HG_Inquiry_Monitor::overview()['inquiries']===1,'invalid nonce denied; data intact');
im_assert((bool)wp_verify_nonce(wp_create_nonce('hg_inquiry_monitor_action'),'hg_inquiry_monitor_action'),'valid WordPress nonce available');
$settings=HG_Inquiry_Monitor::save_settings(array('retention'=>'7','age'=>'1'));
do_action('wp_mail_failed',$error);
do_action('wpcf7_mail_failed',new WPCF7_ContactForm(44));
im_assert(HG_Inquiry_Monitor::overview()['inquiries']===1&&HG_Inquiry_Monitor::overview()['failed']===0,'disabling capture preserves retained records without new outcomes');
HG_Inquiry_Monitor::clear_records();
im_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $t")===0,'explicit clear removes only monitor event rows');
im_assert(get_option(HG_Inquiry_Monitor::SCHEMA)==='1.0.0','monitor remains installed after clear');
HG_Inquiry_Monitor::deactivate();
im_assert(wp_next_scheduled(HG_Inquiry_Monitor::CLEANUP)===false,'deactivation cancels scheduled cleanup');
file_put_contents('/wordpress/wp-content/plugins/inquiry-monitor/tests/.integration-result','PASS: '.$GLOBALS['im_count'].' assertions; WordPress '.get_bloginfo('version').' PHP '.PHP_VERSION."\n");
echo "INTEGRATION PASSED: ".$GLOBALS['im_count']." assertions; WordPress ".get_bloginfo('version')." PHP ".PHP_VERSION."\n";
