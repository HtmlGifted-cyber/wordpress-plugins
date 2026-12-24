# Generates a fresh WordPress Playground blueprint with distinct PHP requests.
# No live transport or real contact details.
import json
import pathlib
import sys
main=(pathlib.Path(__file__).parent/'integration.php').read_text()
main=main.replace('<?php','<?php\ndefine("HG_IM_TEST_SANDBOX",true);',1)
boot="""<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);
global $wpdb;
$table=HG_Inquiry_Monitor::table();
function im_check($condition,$label) {
    if (!$condition) throw new RuntimeException('FAIL POST: '.$label);
    echo 'PASS POST: '.$label."\\n";
}
function im_submit($operation,$event=0,$confirm=false) {
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=array('action'=>'hg_inquiry_monitor','operation'=>$operation,'event_id'=>(string)$event,
        '_wpnonce'=>wp_create_nonce('hg_inquiry_monitor_action'));
    if ($confirm) $_POST['confirm_clear']='1';
    $_REQUEST=$_POST;
    HG_Inquiry_Monitor::handle(); // Real handler must terminate this sandbox PHP request.
}
"""
steps=[main,
boot+"""
HG_Inquiry_Monitor::save_settings(array('mail'=>'1','retention'=>'7','age'=>'1'));
do_action('wp_mail_failed',new WP_Error('fictional','Do not retain this test payload.'));
$id=(int)$wpdb->get_var("SELECT id FROM $table WHERE kind='mail' AND outcome='failed'");
im_check($id>0,'fixture native error is present before valid POST');
im_submit('review',$id);
""",
boot+"""
$id=(int)$wpdb->get_var("SELECT id FROM $table WHERE kind='mail' AND outcome='failed'");
im_check((int)$wpdb->get_var($wpdb->prepare("SELECT acknowledged FROM $table WHERE id=%d",$id))>0,'valid authenticated POST reviews event');
im_submit('reopen',$id);
""",
boot+"""
$id=(int)$wpdb->get_var("SELECT id FROM $table WHERE kind='mail' AND outcome='failed'");
im_check((int)$wpdb->get_var($wpdb->prepare("SELECT acknowledged FROM $table WHERE id=%d",$id))===0,'valid authenticated POST reopens event');
im_submit('clear');
""",
boot+"""
im_check((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===1,'valid clear POST still requires explicit confirmation');
im_submit('clear',0,true);
""",
boot+"""
im_check((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===0,'confirmed clear POST deletes monitor records');
define('WP_UNINSTALL_PLUGIN','inquiry-monitor/inquiry-monitor.php');
require '/wordpress/wp-content/plugins/inquiry-monitor/uninstall.php';
im_check(!HG_Inquiry_Monitor::storage_ready()&&get_option(HG_Inquiry_Monitor::SCHEMA,false)===false&&get_option('blogname',false)!==false,'explicit uninstall removes only plugin storage');
$path='/wordpress/wp-content/plugins/inquiry-monitor/tests/.integration-result';
$result=file_get_contents($path);
if (!preg_match('/PASS: (\\d+) assertions;/',$result,$m)) throw new RuntimeException('Missing core assertion result.');
file_put_contents($path,'PASS: '.((int)$m[1]+6).' assertions; WordPress '.get_bloginfo('version').' PHP '.PHP_VERSION."\\n");
"""]
json.dump({'preferredVersions':{'php':'8.3','wp':'7.2'},'steps':[{'step':'runPHP','code':step} for step in steps]},open(sys.argv[1],'w'))
