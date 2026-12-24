<?php
// Explicit isolated WordPress Playground fixture only; creates fictional content and users.
if (!defined('HG_BCM_TEST_SANDBOX') || HG_BCM_TEST_SANDBOX!==true) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
ini_set('display_errors','1');error_reporting(E_ALL);
function bcm_assert($test,$label) {
    if(!$test) throw new Exception('FAIL: '.$label);
    echo 'PASS: '.$label."\n";
}
$err=activate_plugin('book-catalog-manager/book-catalog-manager.php');
bcm_assert(!is_wp_error($err) && is_plugin_active('book-catalog-manager/book-catalog-manager.php'),'plugin active');
HG_Book_Catalog_Manager::register();
$cpt=get_post_type_object(HG_Book_Catalog_Manager::TYPE);
bcm_assert($cpt && $cpt->show_ui && !$cpt->publicly_queryable && !$cpt->show_in_rest && !$cpt->has_archive,'private admin CPT, no public single/archive/REST');
bcm_assert(shortcode_exists(HG_Book_Catalog_Manager::SHORTCODE),'catalog shortcode registered');

bcm_assert(HG_Book_Catalog_Manager::isbn('0-306-40615-2')==='0306406152','valid ISBN-10 checksum');
bcm_assert(HG_Book_Catalog_Manager::isbn('978-0-306-40615-7')==='9780306406157','valid ISBN-13 checksum');
bcm_assert(HG_Book_Catalog_Manager::isbn('9780306406158')===null,'invalid ISBN checksum rejected');
bcm_assert(HG_Book_Catalog_Manager::isbn('000111')===null,'invalid ISBN length rejected');
bcm_assert(HG_Book_Catalog_Manager::asin('b012345678')==='B012345678','ASIN format normalized');
bcm_assert(HG_Book_Catalog_Manager::asin('B0123456-8')===null,'invalid ASIN rejected');
bcm_assert(HG_Book_Catalog_Manager::publication_date('2024-02-29')==='2024-02-29','valid leap day');
bcm_assert(HG_Book_Catalog_Manager::publication_date('2023-02-29')===null,'invalid calendar date rejected');
bcm_assert(HG_Book_Catalog_Manager::series_order('3')==='3' && HG_Book_Catalog_Manager::series_order('0')===null,'positive series order only');
bcm_assert(HG_Book_Catalog_Manager::purchase_url('https://books.example.invalid/fictional?x=1')==='https://books.example.invalid/fictional?x=1','valid HTTPS purchase link');
foreach (array('javascript:alert(1)','//evil.example.invalid/','https://user:secret@books.example.invalid/','data:text/html,bad','https://','https://evil.example.invalid/a b') as $bad) {
    bcm_assert(HG_Book_Catalog_Manager::purchase_url($bad)===null,'unsafe purchase link rejected');
}
bcm_assert(HG_Book_Catalog_Manager::sanitize_settings(array('columns'=>999,'page_size'=>500,'show_filter'=>1))===array('columns'=>3,'page_size'=>100,'show_filter'=>1),'settings validation and bounds');
wp_set_current_user(1);
function bcm_book($title,$status,$password,$fields) {
    $id=wp_insert_post(array('post_type'=>HG_Book_Catalog_Manager::TYPE,'post_title'=>$title,'post_status'=>$status,'post_password'=>$password,'post_author'=>get_current_user_id()));
    if(!$id || is_wp_error($id)) throw new Exception('Fixture creation failed');
    bcm_save_fields($id,$fields);
    return $id;
}
function bcm_save_fields($id,$fields) {
    $_POST[HG_Book_Catalog_Manager::NONCE]=wp_create_nonce('hg_bcm_save_'.$id);
    $_POST['hg_bcm']=wp_slash($fields);
    wp_update_post(array('ID'=>$id,'post_title'=>get_post($id)->post_title));
    unset($_POST[HG_Book_Catalog_Manager::NONCE],$_POST['hg_bcm']);
}
$first=bcm_book('Fictional Zeta First','publish','',array(
 'author'=>'Fictional Author','synopsis'=>"Fictional synopsis\nSecond line <script>alert(1)</script>",'isbn'=>'9780306406157','asin'=>'B012345678',
 'publication_date'=>'2024-02-29','series'=>'Fictional Public Series','series_order'=>'1','purchase_url'=>'https://books.example.invalid/fictional'
));
$second=bcm_book('Fictional Alpha Second','publish','',array('series'=>'Fictional Public Series','series_order'=>'2'));
$private=bcm_book('Secret Private Book','private','',array('series'=>'Hidden Private Series','synopsis'=>'Secret synopsis'));
$draft=bcm_book('Secret Draft Book','draft','',array('series'=>'Hidden Draft Series'));
$password=bcm_book('Secret Password Book','publish','fictional-lock',array('series'=>'Hidden Password Series'));
$empty=bcm_book('Fictional Minimal Book','publish','',array());
$d=HG_Book_Catalog_Manager::details($first);
bcm_assert($d['author']==='Fictional Author' && $d['isbn']==='9780306406157' && $d['asin']==='B012345678','native book save stores approved fields');
bcm_assert(strpos($d['synopsis'],'<script>')===false && strpos($d['synopsis'],"\n")!==false,'synopsis strips html and retains line breaks');
bcm_assert(HG_Book_Catalog_Manager::details($empty)===HG_Book_Catalog_Manager::defaults(),'optional empty fields remain empty, no invented data');
bcm_save_fields($first,array('isbn'=>'9780306406158','purchase_url'=>'javascript:alert(1)','publication_date'=>'2023-02-29','author'=>'Fictional Revised Author'));
$d=HG_Book_Catalog_Manager::details($first);
bcm_assert($d['isbn']==='9780306406157' && $d['purchase_url']==='https://books.example.invalid/fictional' && $d['publication_date']==='2024-02-29','invalid fields retain prior valid values');
bcm_assert($d['author']==='Fictional Revised Author','other valid change saved');
bcm_assert(in_array('Purchase link',get_transient('hg_bcm_errors_1_'.$first),true),'invalid entry notice stored for admin');

$_POST['hg_bcm']=array('author'=>'Forged');$_POST[HG_Book_Catalog_Manager::NONCE]='bad';
HG_Book_Catalog_Manager::save($first,get_post($first));
unset($_POST['hg_bcm'],$_POST[HG_Book_Catalog_Manager::NONCE]);
bcm_assert(HG_Book_Catalog_Manager::details($first)['author']==='Fictional Revised Author','invalid nonce cannot alter data');
$sub=wp_insert_user(array('user_login'=>'bcmfixturesubscriber','user_pass'=>'fictional-bcm-sub-only','user_email'=>'bcm-sub@example.invalid','role'=>'subscriber'));
bcm_assert(!is_wp_error($sub),'fictional subscriber created');
wp_set_current_user($sub);
$_POST['hg_bcm']=array('author'=>'Unauthorized');$_POST[HG_Book_Catalog_Manager::NONCE]=wp_create_nonce('hg_bcm_save_'.$first);
HG_Book_Catalog_Manager::save($first,get_post($first));
unset($_POST['hg_bcm'],$_POST[HG_Book_Catalog_Manager::NONCE]);
bcm_assert(HG_Book_Catalog_Manager::details($first)['author']==='Fictional Revised Author','subscriber cannot change book meta even with nonce');
wp_set_current_user(1);
$author=wp_insert_user(array('user_login'=>'bcmfixtureauthor','user_pass'=>'fictional-bcm-author-only','user_email'=>'bcm-author@example.invalid','role'=>'author'));
wp_set_current_user($author);
bcm_assert(current_user_can($cpt->cap->create_posts) && current_user_can($cpt->cap->publish_posts),'standard author can create and publish own record');
$author_book=bcm_book('Fictional Author-Owned Book','publish','',array('author'=>'Own Fictional Author'));
bcm_assert(HG_Book_Catalog_Manager::details($author_book)['author']==='Own Fictional Author','author can save own book details');
bcm_assert(!current_user_can('edit_post',$first),'author cannot edit administrator-owned book');
wp_set_current_user(1);

// WordPress media attachment fixture, no remote request.
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lV0AAAAASUVORK5CYII=');
$up=wp_upload_bits('fictional-book-cover.png',null,$bytes);
bcm_assert(empty($up['error']),'fictional image uploaded locally');
$media=wp_insert_attachment(array('post_mime_type'=>'image/png','post_title'=>'Fictional cover','post_status'=>'inherit'),$up['file'],$first);
wp_update_attachment_metadata($media,array('width'=>1,'height'=>1,'file'=>_wp_relative_upload_path($up['file']),'sizes'=>array()));
bcm_assert(wp_attachment_is_image($media) && HG_Book_Catalog_Manager::attachment_public($media),'public selected image attachment eligible');
bcm_save_fields($first,array('cover'=>(string)$media));
bcm_assert(HG_Book_Catalog_Manager::details($first)['cover']===$media,'selected cover attachment saved');
bcm_assert(HG_Book_Catalog_Manager::cover_id((string)$first,true)===null,'non-attachment cannot become cover');
$hidden_media=wp_insert_attachment(array('post_mime_type'=>'image/png','post_title'=>'private-media','post_status'=>'inherit'),$up['file'],$password);
bcm_assert(!HG_Book_Catalog_Manager::attachment_public($hidden_media),'protected parent image excluded');
bcm_save_fields($second,array('cover'=>(string)$hidden_media));

$names=HG_Book_Catalog_Manager::public_series();
bcm_assert(in_array('Fictional Public Series',$names,true),'public series available');
bcm_assert(!in_array('Hidden Private Series',$names,true) && !in_array('Hidden Draft Series',$names,true) && !in_array('Hidden Password Series',$names,true),'nonpublic series excluded');
wp_set_current_user(0);
$html=do_shortcode('[hg_book_catalog]');
bcm_assert(strpos($html,'Fictional Zeta First')!==false && strpos($html,'Fictional Alpha Second')!==false && strpos($html,'Fictional Author-Owned Book')!==false,'public catalog renders all approved book titles');
bcm_assert(strpos($html,'Secret Private Book')===false && strpos($html,'Secret Draft Book')===false && strpos($html,'Secret Password Book')===false,'private draft password records never rendered');
bcm_assert(strpos($html,'Fictional Revised Author')!==false && strpos($html,'9780306406157')!==false && strpos($html,'B012345678')!==false,'author and identifier details rendered');
bcm_assert(strpos($html,'https://books.example.invalid/fictional')!==false && strpos($html,'javascript:')===false,'safe purchase anchor rendered');
bcm_assert(strpos($html,'<script>')===false && strpos($html,'<details')!==false,'escaped user text and native details');
bcm_assert(strpos($html,'Cover of Fictional Zeta First')!==false && strpos($html,'Cover of Fictional Alpha Second')===false,'public cover rendered; protected cover not rendered');
bcm_assert(strpos($html,'type="hidden" id="hg-bcm-cover-id"')===false && strpos($html,HG_Book_Catalog_Manager::META)===false,'no admin form or private meta key exposed');

$html=do_shortcode('[hg_book_catalog series="Fictional Public Series"]');
bcm_assert(strpos($html,'Fictional Zeta First')<strpos($html,'Fictional Alpha Second') && strpos($html,'Fictional Minimal Book')===false,'series filter orders by positive series order');
$_GET['hg_bcm_series']='Fictional Public Series';
$html=do_shortcode('[hg_book_catalog]');
bcm_assert(strpos($html,'Fictional Zeta First')!==false && strpos($html,'Fictional Minimal Book')===false,'public series selector applies across catalog');
$_GET['hg_bcm_series']='Hidden Password Series';
$html=do_shortcode('[hg_book_catalog]');
bcm_assert(strpos($html,'Hidden Password Series')===false && strpos($html,'Fictional Minimal Book')!==false,'private series query cannot expose hidden names');
unset($_GET['hg_bcm_series']);

wp_set_current_user(1);
for($i=1;$i<=4;$i++) bcm_book('Fictional Extra '.$i,'publish','',array());
update_option(HG_Book_Catalog_Manager::SETTINGS,array('columns'=>4,'page_size'=>6,'show_filter'=>1));
wp_set_current_user(0);
$html=do_shortcode('[hg_book_catalog]');
bcm_assert(substr_count($html,'class="hg-bcm-card"')===6 && strpos($html,'Next page')!==false && strpos($html,'hg-bcm-columns-4')!==false,'paginated grid and configured columns');
$_GET['hg_bcm_page']='2';
$html=do_shortcode('[hg_book_catalog]');
bcm_assert(substr_count($html,'class="hg-bcm-card"')===2 && strpos($html,'Previous page')!==false,'next page shows remaining published records');
unset($_GET['hg_bcm_page']);

wp_set_current_user(1);
require_once ABSPATH.'wp-admin/includes/template.php';
ob_start();HG_Book_Catalog_Manager::edit_box(get_post($first));$editor=ob_get_clean();
bcm_assert(strpos($editor,HG_Book_Catalog_Manager::NONCE)!==false && strpos($editor,'Select image from media library')!==false,'native editor meta box includes nonce and WP media control');
HG_Book_Catalog_Manager::admin_settings();
ob_start();HG_Book_Catalog_Manager::settings_page();$settings=ob_get_clean();
bcm_assert(strpos($settings,'_wpnonce')!==false && strpos($settings,'[hg_book_catalog]')!==false && strpos($settings,'Jeremy A. Henry')!==false,'administrator settings UI renders with nonce and creator attribution');

$catalog=wp_insert_post(array('post_type'=>'page','post_title'=>'Fictional Book Catalog','post_name'=>'fictional-catalog','post_status'=>'publish','post_content'=>'[hg_book_catalog]'));
$admin=wp_insert_user(array('user_login'=>'bcmfixtureadmin','user_pass'=>'fictional-bcm-admin-only','user_email'=>'bcm-admin@example.invalid','role'=>'administrator'));
bcm_assert(!is_wp_error($admin),'fictional HTTP-test admin created');
update_option(HG_Book_Catalog_Manager::SETTINGS,array('columns'=>3,'page_size'=>24,'show_filter'=>1));
update_option('permalink_structure','/%postname%/');flush_rewrite_rules(false);
wp_set_current_user(0);
file_put_contents('/wordpress/wp-content/plugins/book-catalog-manager/tests/.fixture-ids',wp_json_encode(array('book'=>$first,'catalog'=>$catalog,'private'=>$private,'password'=>$password)));
file_put_contents('/wordpress/wp-content/plugins/book-catalog-manager/tests/.integration-result','PASS WordPress '.get_bloginfo('version').' PHP '.PHP_VERSION);
echo 'INTEGRATION PASSED: WordPress '.get_bloginfo('version').' / PHP '.PHP_VERSION."\n";
