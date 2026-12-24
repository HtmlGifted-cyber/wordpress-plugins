<?php
/**
 * Plugin Name: Book Catalog Manager
 * Plugin URI: https://github.com/HtmlGifted-cyber/wordpress-plugins
 * Description: Create book records in WordPress and show a responsive, accessible catalog with a public series filter and purchase links.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Jeremy A. Henry / HtmlGifted-cyber
 * Author URI: https://github.com/HtmlGifted-cyber
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: book-catalog-manager
 */
defined('ABSPATH') || exit;

final class HG_Book_Catalog_Manager {
    const TYPE = 'hg_bcm_book';
    const META = '_hg_bcm_details';
    const SERIES = '_hg_bcm_series';
    const ORDER = '_hg_bcm_order';
    const SETTINGS = 'hg_bcm_settings';
    const GROUP = 'hg_bcm_settings_group';
    const SHORTCODE = 'hg_book_catalog';
    const NONCE = 'hg_bcm_nonce';
    const SERIES_LIMIT = 200;

    public static function register() {
        // Intentionally no public CPT permalink/archive, search, REST, or public custom metadata endpoints.
        // Only the shortcode renders the explicitly allowlisted fields from eligible public records.
        register_post_type(self::TYPE,array(
            'labels'=>array(
                'name'=>'Book Catalog','singular_name'=>'Book','menu_name'=>'Books','add_new'=>'Add New Book',
                'add_new_item'=>'Add New Book','edit_item'=>'Edit Book','new_item'=>'New Book','all_items'=>'All Books',
                'search_items'=>'Search Books','not_found'=>'No books found'
            ),
            'public'=>false,'show_ui'=>true,'show_in_menu'=>true,'show_in_rest'=>false,
            'publicly_queryable'=>false,'exclude_from_search'=>true,'query_var'=>false,'rewrite'=>false,
            'has_archive'=>false,'show_in_nav_menus'=>false,'show_in_admin_bar'=>true,
            'capability_type'=>'post','map_meta_cap'=>true,'supports'=>array('title'),'menu_icon'=>'dashicons-book-alt'
        ));
        add_shortcode(self::SHORTCODE,array(__CLASS__,'catalog'));
    }

    public static function settings() {
        $s=get_option(self::SETTINGS,array());
        return wp_parse_args(is_array($s)?$s:array(),array('columns'=>3,'page_size'=>24,'show_filter'=>1));
    }

    public static function sanitize_settings($input) {
        $input=is_array($input)?$input:array();
        $column=isset($input['columns']) && is_scalar($input['columns']) ? (int)$input['columns'] : 3;
        return array(
            'columns'=>in_array($column,array(2,3,4),true)?$column:3,
            'page_size'=>max(6,min(100,isset($input['page_size']) && is_scalar($input['page_size'])?(int)$input['page_size']:24)),
            'show_filter'=>empty($input['show_filter'])?0:1
        );
    }

    public static function text($value,$length=160,$multiline=false) {
        if (!is_scalar($value)) return '';
        $clean=$multiline?sanitize_textarea_field((string)$value):sanitize_text_field((string)$value);
        if (function_exists('mb_substr')) return mb_substr($clean,0,$length,'UTF-8');
        return wp_check_invalid_utf8(substr($clean,0,$length));
    }

    public static function isbn($value) {
        if (!is_scalar($value)) return null;
        $value=strtoupper(preg_replace('/[\s-]+/','',trim((string)$value)));
        if ($value==='') return '';
        if (preg_match('/^[0-9]{9}[0-9X]$/D',$value)) {
            $sum=0;
            for($i=0;$i<10;$i++) $sum+=(10-$i)*($value[$i]==='X'?10:(int)$value[$i]);
            return $sum%11===0?$value:null;
        }
        if (preg_match('/^97[89][0-9]{10}$/D',$value)) {
            $sum=0;
            for($i=0;$i<13;$i++) $sum+=(int)$value[$i]*($i%2?3:1);
            return $sum%10===0?$value:null;
        }
        return null;
    }

    public static function asin($value) {
        if (!is_scalar($value)) return null;
        $value=strtoupper(trim((string)$value));
        if ($value==='') return '';
        return preg_match('/^[A-Z0-9]{10}$/D',$value)?$value:null;
    }

    public static function publication_date($value) {
        if (!is_scalar($value)) return null;
        $value=trim((string)$value);
        if ($value==='') return '';
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$value,$m)) return null;
        return checkdate((int)$m[2],(int)$m[3],(int)$m[1])?$value:null;
    }

    public static function purchase_url($value) {
        if (!is_scalar($value)) return null;
        $value=trim((string)$value);
        if ($value==='') return '';
        // Public navigation only. Absolute HTTP(S) URL, no userinfo, control characters, embedded spaces, or other schemes.
        if (strlen($value)>2048 || preg_match('/[\x00-\x20\x7f]/',$value) || !filter_var($value,FILTER_VALIDATE_URL)) return null;
        $parts=wp_parse_url($value);
        if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme']??''),array('http','https'),true)
            || isset($parts['user']) || isset($parts['pass'])) return null;
        $clean=esc_url_raw($value,array('http','https'));
        return $clean!==''?$clean:null;
    }

    public static function series_order($value) {
        if (!is_scalar($value)) return null;
        $value=trim((string)$value);
        if ($value==='') return '';
        if (!preg_match('/^[0-9]{1,4}$/D',$value) || (int)$value<1) return null;
        return (string)(int)$value;
    }

    public static function attachment_public($id) {
        $p=get_post((int)$id);
        if (!$p || $p->post_type!=='attachment' || !in_array($p->post_status,array('publish','inherit'),true)
            || !empty($p->post_password) || !wp_attachment_is_image($p)) return false;
        if ($p->post_parent) {
            $parent=get_post($p->post_parent);
            if (!$parent || $parent->post_status!=='publish' || !empty($parent->post_password)) return false;
            // Exclude protected ancestry too.
            foreach (get_post_ancestors($parent) as $ancestor_id) {
                $ancestor=get_post($ancestor_id);
                if (!$ancestor || $ancestor->post_status!=='publish' || !empty($ancestor->post_password)) return false;
            }
        }
        return true;
    }

    public static function cover_id($value,$for_save=false) {
        if (!is_scalar($value)) return null;
        $value=trim((string)$value);
        if ($value==='' || $value==='0') return 0;
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$value)) return null;
        $id=(int)$value;
        $attachment=get_post($id);
        if (!$attachment || $attachment->post_type!=='attachment' || !wp_attachment_is_image($attachment)
            || !in_array($attachment->post_status,array('publish','inherit'),true) || !empty($attachment->post_password)) return null;
        if ($for_save && !current_user_can('edit_post',$id) && !self::attachment_public($id)) return null;
        return $id;
    }

    public static function defaults() {
        return array('author'=>'','synopsis'=>'','isbn'=>'','asin'=>'','publication_date'=>'','series'=>'','series_order'=>'','purchase_url'=>'','cover'=>0);
    }

    public static function details($id) {
        $raw=get_post_meta((int)$id,self::META,true);
        $raw=is_array($raw)?$raw:array();
        $out=self::defaults();
        $out['author']=self::text($raw['author']??'',160);
        $out['synopsis']=self::text($raw['synopsis']??'',10000,true);
        $out['series']=self::text($raw['series']??'',160);
        $out['isbn']=self::isbn($raw['isbn']??'')??'';
        $out['asin']=self::asin($raw['asin']??'')??'';
        $out['publication_date']=self::publication_date($raw['publication_date']??'')??'';
        $out['series_order']=self::series_order($raw['series_order']??'')??'';
        $out['purchase_url']=self::purchase_url($raw['purchase_url']??'')??'';
        $out['cover']=self::cover_id($raw['cover']??0)??0;
        if ($out['series']==='') $out['series_order']='';
        return $out;
    }

    public static function boxes() {
        add_meta_box('hg_bcm_details','Book details',array(__CLASS__,'edit_box'),self::TYPE,'normal','high');
    }

    public static function edit_box($post) {
        $d=self::details($post->ID);
        wp_nonce_field('hg_bcm_save_'.$post->ID,self::NONCE);
        ?>
        <p>Enter only verified information about your book. All fields other than its native WordPress title are optional. Only published, non-password-protected book records appear in the catalog.</p>
        <table class="form-table" role="presentation"><tbody>
        <?php self::field('author','Author',$d['author'],'text',160); ?>
        <tr><th scope="row"><label for="hg-bcm-synopsis">Synopsis</label></th><td><textarea id="hg-bcm-synopsis" name="hg_bcm[synopsis]" rows="7" maxlength="10000" class="large-text"><?php echo esc_textarea($d['synopsis']); ?></textarea><p class="description">Plain text; line breaks are supported.</p></td></tr>
        <?php self::field('isbn','ISBN-10 or ISBN-13',$d['isbn'],'text',30,'Optional; checksum validation only.'); ?>
        <?php self::field('asin','ASIN',$d['asin'],'text',10,'Optional; 10-character identifier format only.'); ?>
        <?php self::field('publication_date','Publication date',$d['publication_date'],'date',10); ?>
        <?php self::field('series','Series',$d['series'],'text',160); ?>
        <?php self::field('series_order','Series order',$d['series_order'],'number',4,'Optional positive whole number from 1 to 9999.'); ?>
        <?php self::field('purchase_url','Purchase link',$d['purchase_url'],'url',2048,'Public absolute HTTP or HTTPS purchase URL; do not enter private access links or credentials. This is only a link, not an integrated payment system.'); ?>
        <tr><th scope="row">Cover image</th><td>
            <input type="hidden" id="hg-bcm-cover-id" name="hg_bcm[cover]" value="<?php echo esc_attr($d['cover']); ?>">
            <div id="hg-bcm-cover-preview" style="margin-bottom:10px">
                <?php if ($d['cover'] && (current_user_can('edit_post',$d['cover']) || self::attachment_public($d['cover']))) echo wp_get_attachment_image($d['cover'],'medium',false,array('style'=>'max-width:180px;height:auto;')); ?>
            </div>
            <?php if (current_user_can('upload_files')) : ?><button type="button" class="button" id="hg-bcm-cover-select">Select image from media library</button><?php endif; ?>
            <button type="button" class="button" id="hg-bcm-cover-remove">Remove image</button>
            <p class="description" id="hg-bcm-cover-message" aria-live="polite">Use a WordPress image attachment you are permitted to publish.</p>
        </td></tr>
        </tbody></table>
        <?php
    }

    private static function field($key,$label,$value,$type,$maxlength,$description='') {
        $id='hg-bcm-'.$key;
        echo '<tr><th scope="row"><label for="'.esc_attr($id).'">'.esc_html($label).'</label></th><td>';
        echo '<input class="regular-text" id="'.esc_attr($id).'" name="hg_bcm['.esc_attr($key).']" type="'.esc_attr($type).'" value="'.esc_attr($value).'"';
        if ($type==='number') echo ' min="1" max="9999" step="1"';
        elseif ($type!=='date') echo ' maxlength="'.esc_attr($maxlength).'"';
        if ($description!=='') echo ' aria-describedby="'.esc_attr($id.'-description').'"';
        echo '>';
        if ($description!=='') echo '<p id="'.esc_attr($id.'-description').'" class="description">'.esc_html($description).'</p>';
        echo '</td></tr>';
    }

    public static function admin_assets($hook) {
        if (!in_array($hook,array('post.php','post-new.php'),true)) return;
        $screen=get_current_screen();
        if (!$screen || $screen->post_type!==self::TYPE || !current_user_can('edit_posts')) return;
        if (current_user_can('upload_files')) wp_enqueue_media();
        wp_enqueue_script('hg-bcm-editor',plugins_url('book-editor.js',__FILE__),array(),'1.0.0',true);
    }

    public static function save($post_id,$post) {
        if ($post->post_type!==self::TYPE || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)
            || !current_user_can('edit_post',$post_id) || !isset($_POST[self::NONCE]) || !is_string($_POST[self::NONCE])
            || !wp_verify_nonce(wp_unslash($_POST[self::NONCE]),'hg_bcm_save_'.$post_id)
            || !isset($_POST['hg_bcm']) || !is_array($_POST['hg_bcm'])) return;
        $input=wp_unslash($_POST['hg_bcm']);
        $old=self::details($post_id);
        $new=$old;
        $errors=array();
        foreach (array('author'=>'Author','synopsis'=>'Synopsis','series'=>'Series') as $field=>$label) {
            if (isset($input[$field])) {
                if (!is_scalar($input[$field])) $errors[]=$label;
                else $new[$field]=self::text($input[$field],$field==='synopsis'?10000:160,$field==='synopsis');
            }
        }
        foreach (array('isbn'=>'ISBN','asin'=>'ASIN','publication_date'=>'Publication date','series_order'=>'Series order','purchase_url'=>'Purchase link','cover'=>'Cover image') as $field=>$label) {
            if (!array_key_exists($field,$input)) continue;
            $value=$field==='cover'?self::cover_id($input[$field],true):call_user_func(array(__CLASS__,$field),$input[$field]);
            if ($value===null) $errors[]=$label;
            else $new[$field]=$value;
        }
        if ($new['series']==='') $new['series_order']='';
        update_post_meta($post_id,self::META,wp_slash($new));
        // Only normalized series/order mirror fields are used for indexed filtering and ordered series display.
        if ($new['series']==='') delete_post_meta($post_id,self::SERIES);
        else update_post_meta($post_id,self::SERIES,wp_slash($new['series']));
        update_post_meta($post_id,self::ORDER,$new['series_order']!==''?(int)$new['series_order']:999999);
        if ($errors) set_transient('hg_bcm_errors_'.get_current_user_id().'_'.$post_id,$errors,2*MINUTE_IN_SECONDS);
    }

    public static function notices() {
        $screen=get_current_screen();
        if (!$screen || $screen->post_type!==self::TYPE || !isset($_GET['post']) || !is_scalar($_GET['post'])) return;
        $id=absint($_GET['post']);
        if (!current_user_can('edit_post',$id)) return;
        $key='hg_bcm_errors_'.get_current_user_id().'_'.$id;
        $errors=get_transient($key);
        if (!is_array($errors) || !$errors) return;
        delete_transient($key);
        echo '<div class="notice notice-error"><p>Invalid book details were not saved: '.esc_html(implode(', ',$errors)).'. Prior valid values, if any, were retained. Other valid fields were saved.</p></div>';
    }

    public static function admin_settings() {
        register_setting(self::GROUP,self::SETTINGS,array('type'=>'array','sanitize_callback'=>array(__CLASS__,'sanitize_settings')));
    }

    public static function menu() {
        add_submenu_page('edit.php?post_type='.self::TYPE,'Catalog Settings','Catalog Settings','manage_options','hg-bcm-settings',array(__CLASS__,'settings_page'));
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied.','book-catalog-manager'));
        $settings=self::sanitize_settings(self::settings());
        ?>
        <div class="wrap">
          <h1>Book Catalog Settings</h1>
          <p>To display your public book catalog, insert the shortcode <code>[hg_book_catalog]</code> on a published WordPress page. You can also display a single series: <code>[hg_book_catalog series="Your Series Name"]</code>.</p>
          <form method="post" action="options.php">
          <?php settings_fields(self::GROUP); ?>
          <table class="form-table" role="presentation"><tbody>
          <tr><th scope="row"><label for="hg-bcm-columns">Desktop columns</label></th><td><select name="<?php echo esc_attr(self::SETTINGS); ?>[columns]" id="hg-bcm-columns">
            <?php foreach (array(2,3,4) as $column) echo '<option value="'.esc_attr($column).'" '.selected($settings['columns'],$column,false).'>'.esc_html($column).'</option>'; ?>
          </select></td></tr>
          <tr><th scope="row"><label for="hg-bcm-page-size">Books per page</label></th><td><input type="number" id="hg-bcm-page-size" name="<?php echo esc_attr(self::SETTINGS); ?>[page_size]" value="<?php echo esc_attr($settings['page_size']); ?>" min="6" max="100"></td></tr>
          <tr><th scope="row">Series selector</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::SETTINGS); ?>[show_filter]" value="1" <?php checked($settings['show_filter'],1); ?>> Display public series filter on the catalog</label></td></tr>
          </tbody></table>
          <?php submit_button(); ?>
          </form>
          <p>Book Catalog Manager by Jeremy A. Henry / <a href="https://github.com/HtmlGifted-cyber/wordpress-plugins">HtmlGifted-cyber</a> &middot; GPL-2.0-or-later.</p>
        </div>
        <?php
    }

    public static function public_series() {
        global $wpdb;
        // Only public, published, non-password-protected book records may contribute series names.
        $found=$wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id
            WHERE m.meta_key=%s AND p.post_type=%s AND p.post_status='publish' AND p.post_password='' AND m.meta_value<>'' ORDER BY m.meta_value ASC LIMIT %d",
            self::SERIES,self::TYPE,self::SERIES_LIMIT
        ));
        $names=array();
        foreach ((array)$found as $name) {
            $name=self::text($name,160);
            if ($name!=='') $names[]=$name;
        }
        return array_values(array_unique($names));
    }

    private static function base_url() {
        $post=is_singular()?get_queried_object():null;
        if ($post instanceof WP_Post && $post->post_status==='publish' && $post->post_password==='') return get_permalink($post);
        return home_url('/');
    }

    private static function catalog_url($base,$page,$selected) {
        $args=array('hg_bcm_page'=>(int)$page);
        if ($selected!=='') $args['hg_bcm_series']=rawurlencode($selected);
        return add_query_arg($args,$base);
    }

    public static function assets() {
        wp_register_style('hg-bcm-catalog',plugins_url('book-catalog.css',__FILE__),array(),'1.0.0');
        $p=is_singular()?get_queried_object():null;
        if ($p instanceof WP_Post && has_shortcode($p->post_content,self::SHORTCODE)) wp_enqueue_style('hg-bcm-catalog');
    }

    public static function catalog($attributes=array()) {
        $attributes=shortcode_atts(array('series'=>''),is_array($attributes)?$attributes:array(),self::SHORTCODE);
        $settings=self::sanitize_settings(self::settings());
        $fixed=self::text($attributes['series'],160);
        $series=self::public_series();
        $selected=$fixed;
        if ($fixed==='' && $settings['show_filter'] && isset($_GET['hg_bcm_series']) && is_string($_GET['hg_bcm_series'])) {
            $candidate=self::text(wp_unslash($_GET['hg_bcm_series']),160);
            if (in_array($candidate,$series,true)) $selected=$candidate;
        }
        $page=1;
        if (isset($_GET['hg_bcm_page']) && is_string($_GET['hg_bcm_page']) && preg_match('/^[0-9]{1,5}$/D',$_GET['hg_bcm_page'])) $page=max(1,min(10000,(int)$_GET['hg_bcm_page']));
        $args=array('post_type'=>self::TYPE,'post_status'=>'publish','has_password'=>false,'posts_per_page'=>$settings['page_size'],
            'paged'=>$page,'ignore_sticky_posts'=>true,'orderby'=>array('title'=>'ASC','ID'=>'ASC'),'no_found_rows'=>false);
        if ($selected!=='') {
            $args['meta_query']=array(
                'bcm_series'=>array('key'=>self::SERIES,'value'=>$selected,'compare'=>'='),
                'bcm_order'=>array('key'=>self::ORDER,'compare'=>'EXISTS','type'=>'NUMERIC')
            );
            $args['orderby']=array('bcm_order'=>'ASC','title'=>'ASC','ID'=>'ASC');
        }
        $books=new WP_Query($args);
        if (!wp_style_is('hg-bcm-catalog','registered')) wp_register_style('hg-bcm-catalog',plugins_url('book-catalog.css',__FILE__),array(),'1.0.0');
        wp_enqueue_style('hg-bcm-catalog');
        $base=self::base_url();
        $filter_id=wp_unique_id('hg-bcm-filter-');
        ob_start();
        ?>
        <section class="hg-bcm-catalog hg-bcm-columns-<?php echo esc_attr($settings['columns']); ?>" aria-label="Book catalog">
        <?php if ($fixed==='' && $settings['show_filter'] && $series) : ?>
          <form method="get" action="<?php echo esc_url($base); ?>" class="hg-bcm-filter">
            <?php
            $path=wp_parse_url($base);
            if (!empty($path['query'])) {
                parse_str($path['query'],$routing);
                foreach (array('page_id','p') as $key) if (isset($routing[$key]) && ctype_digit((string)$routing[$key])) echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($routing[$key]).'">';
            }
            ?>
            <label for="<?php echo esc_attr($filter_id); ?>">Filter by series</label>
            <select id="<?php echo esc_attr($filter_id); ?>" name="hg_bcm_series">
              <option value="">All books</option>
              <?php foreach ($series as $name) echo '<option value="'.esc_attr($name).'" '.selected($selected,$name,false).'>'.esc_html($name).'</option>'; ?>
            </select>
            <button type="submit">Filter</button>
          </form>
        <?php endif; ?>
        <?php if ($selected!=='') : ?><p class="hg-bcm-series-caption">Series: <?php echo esc_html($selected); ?></p><?php endif; ?>
        <div class="hg-bcm-grid">
        <?php $count=0;foreach ($books->posts as $book) :
            // A second explicit guard ensures no private/draft/password record is rendered even if another plugin filters a query.
            if (!$book instanceof WP_Post || $book->post_type!==self::TYPE || $book->post_status!=='publish' || $book->post_password!=='') continue;
            $title=trim(wp_strip_all_tags(get_the_title($book)));
            if ($title==='') continue;
            $d=self::details($book->ID);
            if ($selected!=='' && strcasecmp($selected,$d['series'])!==0) continue;
            $count++;
        ?>
          <article class="hg-bcm-card">
            <?php if ($d['cover'] && self::attachment_public($d['cover'])) : ?>
              <div class="hg-bcm-cover"><?php echo wp_get_attachment_image($d['cover'],'medium',false,array('alt'=>'Cover of '.$title,'loading'=>'lazy','decoding'=>'async')); ?></div>
            <?php endif; ?>
            <h3><?php echo esc_html($title); ?></h3>
            <?php if ($d['author']!=='') : ?><p class="hg-bcm-author">By <?php echo esc_html($d['author']); ?></p><?php endif; ?>
            <?php if ($d['series']!=='') : ?><p class="hg-bcm-series"><?php echo esc_html($d['series']); ?><?php if ($d['series_order']!=='') echo ' &middot; Book '.esc_html($d['series_order']); ?></p><?php endif; ?>
            <?php if ($d['publication_date']!=='') : ?><p class="hg-bcm-date">Published <time datetime="<?php echo esc_attr($d['publication_date']); ?>"><?php echo esc_html($d['publication_date']); ?></time></p><?php endif; ?>
            <?php if ($d['synopsis']!=='' || $d['isbn']!=='' || $d['asin']!=='') : ?>
              <details class="hg-bcm-details"><summary>Book details<span class="screen-reader-text">: <?php echo esc_html($title); ?></span></summary>
              <?php if ($d['synopsis']!=='') echo wpautop(esc_html($d['synopsis'])); ?>
              <?php if ($d['isbn']!=='') : ?><p>ISBN: <?php echo esc_html($d['isbn']); ?></p><?php endif; ?>
              <?php if ($d['asin']!=='') : ?><p>ASIN: <?php echo esc_html($d['asin']); ?></p><?php endif; ?>
              </details>
            <?php endif; ?>
            <?php if ($d['purchase_url']!=='') : ?><p class="hg-bcm-purchase"><a href="<?php echo esc_url($d['purchase_url'],array('http','https')); ?>" rel="noopener noreferrer">Purchase link<span class="screen-reader-text"> for <?php echo esc_html($title); ?></span></a></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
        </div>
        <?php if (!$count) : ?><p>No published books to display on this page.</p><?php endif; ?>
        <?php if ($books->max_num_pages>1 || $page>1) : ?>
          <nav class="hg-bcm-pagination" aria-label="Book catalog pages">
            <?php if ($page>1) : ?><a href="<?php echo esc_url(self::catalog_url($base,$page-1,$fixed===''?$selected:'')); ?>">Previous page</a><?php endif; ?>
            <span>Page <?php echo esc_html($page); ?> of <?php echo esc_html(max(1,(int)$books->max_num_pages)); ?></span>
            <?php if ($page<$books->max_num_pages) : ?><a href="<?php echo esc_url(self::catalog_url($base,$page+1,$fixed===''?$selected:'')); ?>">Next page</a><?php endif; ?>
            <?php if ($page>$books->max_num_pages) : ?><a href="<?php echo esc_url(self::catalog_url($base,1,$fixed===''?$selected:'')); ?>">First page</a><?php endif; ?>
          </nav>
        <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}

add_action('init',array('HG_Book_Catalog_Manager','register'));
add_action('add_meta_boxes_'.HG_Book_Catalog_Manager::TYPE,array('HG_Book_Catalog_Manager','boxes'));
add_action('save_post_'.HG_Book_Catalog_Manager::TYPE,array('HG_Book_Catalog_Manager','save'),10,2);
add_action('admin_enqueue_scripts',array('HG_Book_Catalog_Manager','admin_assets'));
add_action('admin_notices',array('HG_Book_Catalog_Manager','notices'));
add_action('admin_init',array('HG_Book_Catalog_Manager','admin_settings'));
add_action('admin_menu',array('HG_Book_Catalog_Manager','menu'));
add_action('wp_enqueue_scripts',array('HG_Book_Catalog_Manager','assets'));
