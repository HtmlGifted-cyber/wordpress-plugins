<?php
/**
 * Plugin Name: Local Service Desk
 * Description: Lightweight local-service listings, opt-in quote inquiries and private follow-up tracking.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry (HtmlGifted-cyber)
 * License: GPL-2.0-or-later
 * Text Domain: local-service-desk
 */
if (!defined('ABSPATH')) exit;
final class HG_Local_Service_Desk {
 const OPTION='hg_lsd_settings'; const JOB='hg_lsd_retention';
 static function table(){global $wpdb; return $wpdb->prefix.'hg_lsd_inquiries';}
 static function settings(){return wp_parse_args(get_option(self::OPTION,array()),array('enabled'=>0,'area'=>'','services'=>'','retention'=>90));}
 static function boot(){
  add_shortcode('local_service_desk',array(__CLASS__,'shortcode'));
  add_action('admin_menu',array(__CLASS__,'menu'));
  add_action('admin_post_hg_lsd_settings',array(__CLASS__,'save_settings'));
  add_action('admin_post_hg_lsd_manage',array(__CLASS__,'manage'));
  add_action('admin_post_hg_lsd_submit',array(__CLASS__,'submit'));
  add_action('admin_post_nopriv_hg_lsd_submit',array(__CLASS__,'submit'));
  add_action(self::JOB,array(__CLASS__,'purge'));
  add_action('wp_privacy_personal_data_exporters',array(__CLASS__,'exporter'));
  add_action('wp_privacy_personal_data_erasers',array(__CLASS__,'eraser'));
 }
 static function activate(){global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $table=self::table();$charset=$wpdb->get_charset_collate();dbDelta("CREATE TABLE $table (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 digest char(64) NOT NULL,
 created datetime NOT NULL,
 name varchar(100) NOT NULL,
 contact varchar(190) NOT NULL,
 brief text NOT NULL,
 status varchar(16) NOT NULL DEFAULT 'New',
 estimate varchar(80) NOT NULL DEFAULT '',
 followup varchar(10) NOT NULL DEFAULT '',
 PRIMARY KEY  (id),
 UNIQUE KEY digest (digest),
 KEY created (created)
 ) $charset;"); if(!wp_next_scheduled(self::JOB))wp_schedule_event(time()+HOUR_IN_SECONDS,'daily',self::JOB);}
 static function deactivate(){wp_clear_scheduled_hook(self::JOB);}
 static function text($data,$k,$max,$multi=false){if(!isset($data[$k])||!is_string($data[$k]))return ''; $v=wp_unslash($data[$k]);$v=$multi?sanitize_textarea_field($v):sanitize_text_field($v); return strlen($v)>$max?'':$v;}
 static function config($data){$area=self::text($data,'area',500,true);$services=self::text($data,'services',2000,true);$ret=isset($data['retention'])&&is_scalar($data['retention'])?(int)$data['retention']:90;return array('enabled'=>!empty($data['enabled'])&&$area!==''&&$services!==''?1:0,'area'=>$area,'services'=>$services,'retention'=>min(365,max(7,$ret)));}
 static function require_admin($nonce){if(!current_user_can('manage_options'))wp_die('Not authorized.',403);check_admin_referer($nonce);}
 static function menu(){add_menu_page('Local Service Desk','Service Desk','manage_options','hg-local-service-desk',array(__CLASS__,'admin'),'dashicons-clipboard');}
 static function save_settings(){self::require_admin('hg_lsd_settings');update_option(self::OPTION,self::config($_POST),false);self::redirect_admin();}
 static function redirect_admin(){wp_safe_redirect(admin_url('admin.php?page=hg-local-service-desk'));exit;}
 static function shortcode(){ $s=self::settings();if(!$s['enabled']||!$s['area']||!$s['services'])return ''; $msg=isset($_GET['lsd_result'])&&is_string($_GET['lsd_result'])?sanitize_key($_GET['lsd_result']):'';ob_start(); ?>
 <section class="hg-lsd"><h2>Local services</h2><h3>Service area</h3><p><?php echo nl2br(esc_html($s['area'])); ?></p><h3>Services</h3><p><?php echo nl2br(esc_html($s['services'])); ?></p><h3>Request a quote</h3>
 <?php if($msg==='received'):?><p role="status">Thank you. Your inquiry has been received.</p><?php elseif($msg==='retry'):?><p role="alert">Your inquiry could not be accepted. Check the required fields and try again later.</p><?php endif; ?>
 <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="hg_lsd_submit"><?php wp_nonce_field('hg_lsd_submit','hg_lsd_nonce',true);?>
 <p><label>Name <input required name="name" maxlength="100" autocomplete="name"></label></p><p><label>Email or phone <input required name="contact" maxlength="190" autocomplete="off"></label></p><p><label>Brief job description <textarea required name="brief" maxlength="1500" rows="5"></textarea></label></p>
 <div hidden aria-hidden="true"><label>Leave blank <input name="website" value="" tabindex="-1" autocomplete="off"></label></div>
 <p>Use only basic job information. Do not include a private address, health details, payment information or other sensitive data. We retain inquiries for up to <?php echo (int)$s['retention']; ?> days, and use the contact details to follow up on requested quotes. <?php if(get_privacy_policy_url()):?><a href="<?php echo esc_url(get_privacy_policy_url());?>">Privacy policy</a><?php endif;?></p>
 <p><label><input type="checkbox" name="consent" value="1" required> I agree to be contacted about this quote request.</label></p><button type="submit">Request quote</button></form></section>
 <?php return ob_get_clean(); }
 static function valid_contact($v){if(is_email($v))return true;return preg_match('/^[0-9+(). -]{7,30}$/D',$v)&&strlen(preg_replace('/\D/','',$v))>=7;}
 static function intake($data,$ip='') {global $wpdb; $s=self::settings(); if(!$s['enabled']||!$s['area']||!$s['services'])return 'retry';
  if(!isset($data['hg_lsd_nonce'])||!is_string($data['hg_lsd_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($data['hg_lsd_nonce'])),'hg_lsd_submit'))return 'retry';
  if(!isset($data['website'])||$data['website']!==''||!isset($data['consent'])||$data['consent']!=='1')return 'retry';
  $name=self::text($data,'name',100);$contact=self::text($data,'contact',190);$brief=self::text($data,'brief',1500,true);
  if($name===''||$brief===''||!self::valid_contact($contact))return 'retry';
  if(filter_var($ip,FILTER_VALIDATE_IP)){$rate='hg_lsd_rate_'.substr(hash_hmac('sha256',$ip.'|'.gmdate('Y-m-d-H'),wp_salt('nonce')),0,40);$count=(int)get_transient($rate);if($count>=5)return 'retry';set_transient($rate,$count+1,HOUR_IN_SECONDS);}
  $digest=hash_hmac('sha256',strtolower($name).'|'.strtolower($contact).'|'.$brief,wp_salt('auth'));$table=self::table();
  if($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE digest=%s",$digest)))return 'received';
  $wpdb->suppress_errors(true); $ok=$wpdb->insert($table,array('digest'=>$digest,'created'=>current_time('mysql',true),'name'=>$name,'contact'=>$contact,'brief'=>$brief));$wpdb->suppress_errors(false);
  if($ok===false&&!$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE digest=%s",$digest)))return 'retry';return 'received';
 }
 static function submit(){if($_SERVER['REQUEST_METHOD']!=='POST')wp_die('Method not allowed.',405);$status=self::intake($_POST,isset($_SERVER['REMOTE_ADDR'])?$_SERVER['REMOTE_ADDR']:'');$url=wp_get_referer();$url=wp_validate_redirect($url?:home_url('/'),home_url('/'));wp_safe_redirect(add_query_arg('lsd_result',$status,$url),303);exit;}
 static function statuses(){return array('New','Reviewed','Quoted','Closed');}
 static function date_valid($d){if($d==='')return true;if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d))return false;list($y,$m,$day)=array_map('intval',explode('-',$d));return checkdate($m,$day,$y);}
 static function update_inquiry($id,$data){global $wpdb;if(!current_user_can('manage_options'))return false;$status=self::text($data,'status',16);$estimate=self::text($data,'estimate',80);$followup=self::text($data,'followup',10);if(!in_array($status,self::statuses(),true)||!self::date_valid($followup))return false;return $wpdb->update(self::table(),array('status'=>$status,'estimate'=>$estimate,'followup'=>$followup),array('id'=>(int)$id))!==false;}
 static function manage(){self::require_admin('hg_lsd_manage');global $wpdb;$id=absint($_POST['id']??0);$op=self::text($_POST,'op',20);if($op==='delete'&&$id)$wpdb->delete(self::table(),array('id'=>$id));elseif($op==='save'&&$id)self::update_inquiry($id,$_POST);elseif($op==='purge')self::purge();self::redirect_admin();}
 static function purge(){global $wpdb;$s=self::settings();$cutoff=gmdate('Y-m-d H:i:s',time()-max(7,min(365,(int)$s['retention']))*DAY_IN_SECONDS);$table=self::table();return $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created < %s",$cutoff));}
 static function inquiries($limit=50,$offset=0){global $wpdb;if(!current_user_can('manage_options'))return array();$t=self::table();return $wpdb->get_results($wpdb->prepare("SELECT id,created,name,contact,brief,status,estimate,followup FROM $t ORDER BY id DESC LIMIT %d OFFSET %d",max(1,min(100,$limit)),max(0,$offset)));}
 static function admin(){if(!current_user_can('manage_options'))wp_die('Not authorized.',403);$s=self::settings();$page=max(1,absint($_GET['lsd_page']??1));$rows=self::inquiries(51,($page-1)*50);$more=count($rows)>50;$rows=array_slice($rows,0,50);?>
 <div class="wrap"><h1>Local Service Desk</h1><p>Admin-only inquiries and manual follow-up tracking. Nothing is automatically sent or charged.</p><h2>Configuration</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input name="action" value="hg_lsd_settings" type="hidden"><?php wp_nonce_field('hg_lsd_settings');?>
 <p><label><input name="enabled" value="1" type="checkbox" <?php checked($s['enabled'],1);?>> Enable public service listing and form</label></p><p><label>Service area (public)<br><textarea name="area" rows="4" cols="60" maxlength="500"><?php echo esc_textarea($s['area']);?></textarea></label></p><p><label>Services (public)<br><textarea name="services" rows="6" cols="60" maxlength="2000"><?php echo esc_textarea($s['services']);?></textarea></label></p><p><label>Retention (days, 7–365)<input type="number" name="retention" min="7" max="365" value="<?php echo (int)$s['retention'];?>"></label></p><?php submit_button('Save settings');?></form><p>Place <code>[local_service_desk]</code> on a public page. Make sure your privacy policy covers quote requests. Exclude this page from full-page caching if nonces become stale.</p>
 <h2>Inquiry queue</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="hg_lsd_manage"><input name="op" value="purge" type="hidden"><?php wp_nonce_field('hg_lsd_manage');?><button class="button">Remove expired inquiries now</button></form>
 <?php foreach($rows as $r):?><hr><h3>#<?php echo (int)$r->id;?> — <?php echo esc_html($r->name);?></h3><p><?php echo esc_html($r->created);?> UTC · <?php echo esc_html($r->contact);?></p><p><?php echo nl2br(esc_html($r->brief));?></p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input name="action" value="hg_lsd_manage" type="hidden"><input name="id" value="<?php echo (int)$r->id;?>" type="hidden"><?php wp_nonce_field('hg_lsd_manage');?>
 <label>Status <select name="status"><?php foreach(self::statuses() as $state):?><option value="<?php echo esc_attr($state);?>" <?php selected($r->status,$state);?>><?php echo esc_html($state);?></option><?php endforeach;?></select></label>
 <label>Estimate (optional)<input name="estimate" maxlength="80" value="<?php echo esc_attr($r->estimate);?>"></label> <label>Follow-up date <input name="followup" type="date" value="<?php echo esc_attr($r->followup);?>"></label> <button class="button button-primary" name="op" value="save">Save</button> <button class="button" name="op" value="delete" onclick="return confirm('Permanently delete this inquiry?')">Delete</button></form><?php endforeach;?>
 <?php if(!count($rows)):?><p>No inquiries on this page.</p><?php endif;?><?php if($page>1):?><a href="<?php echo esc_url(add_query_arg('lsd_page',$page-1));?>">Previous</a> <?php endif;?><?php if($more):?><a href="<?php echo esc_url(add_query_arg('lsd_page',$page+1));?>">Next</a><?php endif;?></div><?php }
 static function exporter($list){$list['hg-lsd']=array('exporter_friendly_name'=>'Local Service Desk','callback'=>array(__CLASS__,'export_data'));return $list;}
 static function eraser($list){$list['hg-lsd']=array('eraser_friendly_name'=>'Local Service Desk','callback'=>array(__CLASS__,'erase_data'));return $list;}
 static function export_data($email,$page=1){global $wpdb;$t=self::table();$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE contact=%s ORDER BY id LIMIT 50 OFFSET %d",$email,(max(1,(int)$page)-1)*50));$out=array();foreach($rows as $r){$data=array();foreach(array('name','contact','brief','status','estimate','followup','created') as $field)$data[]=array('name'=>ucfirst($field),'value'=>$r->$field);$out[]=array('group_id'=>'hg-lsd','group_label'=>'Quote inquiries','item_id'=>'hg-lsd-'.$r->id,'data'=>$data);}return array('data'=>$out,'done'=>count($rows)<50);}
 static function erase_data($email,$page=1){global $wpdb;$t=self::table();$rows=$wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE contact=%s LIMIT 50",$email));$removed=false;foreach($rows as $id)$removed=$wpdb->delete($t,array('id'=>(int)$id))||$removed;return array('items_removed'=>$removed,'items_retained'=>false,'messages'=>array(),'done'=>count($rows)<50);}
}
register_activation_hook(__FILE__,array('HG_Local_Service_Desk','activate'));register_deactivation_hook(__FILE__,array('HG_Local_Service_Desk','deactivate'));HG_Local_Service_Desk::boot();
