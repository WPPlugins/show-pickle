<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function profile_types() {
    return ['spickle_artist'=>'Performer', 'spickle_venue'=>'Venue'];
}
function template_root_id($tax) {
    $id = (int)get_option('spickle_template_'.$tax);
    $p = $id ? get_post($id) : null;
    return $p && $p->post_type === 'spickle_template' && !in_array($p->post_status,['trash','auto-draft'],true) ? $id : 0;
}
// Each editor retains its native layout. Only an explicit save selects it for preview and new pages.
function template_id($tax) {
    $root=template_root_id($tax);
    if (!$root) return 0;
    $active=(int)get_post_meta($root,'_spickle_active_design',true);
    return $active && $active===(int)get_post_meta($root,'_spickle_other_design',true)
        && get_post_type($active)==='spickle_template' && get_post_status($active)!=='trash' ? $active : $root;
}
function template_editor_document($root,$tax,$editor) {
    $builder=get_post_meta($root,'_elementor_edit_mode',true)==='builder';
    if ($builder===($editor==='elementor')) return $root;
    $other=(int)get_post_meta($root,'_spickle_other_design',true);
    if ($other && get_post_type($other)==='spickle_template' && get_post_status($other)!=='trash') return $other;
    $content=$builder ? get_post_meta($root,'_spickle_block_source',true) : get_post_field('post_content',$root,'raw');
    if ($builder && !$content) $content=default_template($tax);
    $other=wp_insert_post(wp_slash(['post_type'=>'spickle_template','post_status'=>'draft',
        'post_title'=>get_post_field('post_title',$root,'raw'),'post_content'=>$content,
        'meta_input'=>['_spickle_tax'=>$tax,'_spickle_design_root'=>$root]]),true);
    if (is_wp_error($other)) wp_die(esc_html($other->get_error_message()));
    if ($editor==='elementor') prepare_elementor_template($other,$tax);
    if (!add_post_meta($root,'_spickle_other_design',$other,true)) {
        $winner=(int)get_post_meta($root,'_spickle_other_design',true);
        if ($winner && get_post_status($winner)!=='trash') {
            wp_delete_post($other,true);
            return $winner;
        }
        update_post_meta($root,'_spickle_other_design',$other);
    }
    return $other;
}
function activate_saved_template($id) {
    if (get_post_type($id)!=='spickle_template' || !current_user_can('manage_options')) return;
    $tax=get_post_meta($id,'_spickle_tax',true);
    if (!isset(profile_types()[$tax])) return;
    $root=template_root_id($tax);
    if ($root && ($id===$root || $id===(int)get_post_meta($root,'_spickle_other_design',true)))
        update_post_meta($root,'_spickle_active_design',$id);
}
add_action('rest_after_insert_spickle_template',static function($post){ activate_saved_template($post->ID); });
add_action('edit_post_spickle_template',static function($id){
    if (isset($_POST['action']) && $_POST['action']==='editpost' && !wp_is_post_autosave($id)) activate_saved_template($id);
});
add_action('elementor/document/after_save',static function($doc,$data){
    if (($data['settings']['post_status']??'')!=='autosave') activate_saved_template($doc->get_id());
},10,2);
function template_ready($tax) {
    $id=template_root_id($tax);
    return $id && (bool)get_post_meta($id,'_spickle_accepted',true);
}
function template_setup_url($tax) {
    return setup_needed() ? screen_url('wizard') : screen_url('profile-template',['taxonomy_type'=>$tax]);
}
function template_directory($tax) {
    return add_query_arg(['taxonomy'=>$tax,'post_type'=>'spickle_show'],admin_url('edit-tags.php'));
}
function template_prompt($tax) {
    $label = profile_types()[$tax];
    $ready = template_ready($tax);
    echo '<section class="pp-template-step"><p>'.esc_html($ready ? "New ".strtolower($label)." pages start with this base design." : "Set up your ".strtolower($label)." template before adding profiles. Each new page starts with this design. You can edit it at any time.").'</p>';
    if (current_user_can('manage_options')) printf('<a class="button %s" href="%s">%s</a>', $ready?'':'button-primary',esc_url(template_setup_url($tax)),esc_html($ready?'Edit Profile Template':'Set up '.$label.' Profile Template'));
    elseif (!$ready) echo '<p>Ask a site administrator to accept the template.</p>';
    echo '</section>';
}
add_filter('pre_insert_term',function($name,$tax){
    if (!is_wp_error($name) && isset(profile_types()[$tax]) && !template_ready($tax))
        return new \WP_Error('spickle_template_required','Accept the '.profile_types()[$tax].' Profile Template before adding a profile.');
    return $name;
},10,2);
add_action('admin_notices',function(){
    $screen=get_current_screen();
    $tax=$screen->taxonomy;
    if (!isset(profile_types()[$tax]) || !in_array($screen->base,['edit-tags','term'],true)) return;
    echo '<div class="notice notice-info pp-guidance">';
    template_prompt($tax);
    echo '</div>';
});
add_action('admin_menu',function(){
    add_submenu_page('edit.php?post_type=spickle_show','Profile Template','Profile Template','manage_options','spickle-profile-template',__NAMESPACE__.'\\template_screen');
},80);

function profile_parts($tax) {
    $fields=profile_fields($tax);
    unset($fields['gps']);
    if ($tax==='spickle_venue') $fields['directions']='Directions';
    return apply_filters('spickle_profile_parts',['name'=>'Profile name','logo'=>'Logo','image'=>'Photograph','description'=>$tax==='spickle_artist'?'Biography':'Description'] +
        $fields + ['schedule'=>'Upcoming shows','art'=>'Promotional materials']);
}
function default_parts($tax) {
    return array_values(array_diff(array_keys(profile_parts($tax)),['ticker','art']));
}
function default_template($tax) {
    $block=function($key){return '<!-- wp:show-pickle/profile-field '.wp_json_encode(['field'=>$key]).' /-->';};
    $content='<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">';
    $content.='<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap"}} --><div class="wp-block-group">'.$block('logo').$block('name').'</div><!-- /wp:group -->';
    $content.=$block('image').$block('description');
    foreach (array_diff(default_parts($tax),['name','logo','image','description']) as $key) $content.=$block($key);
    return $content.'</div><!-- /wp:group -->';
}
function ensure_template($tax) {
    if ($id=template_root_id($tax)) return $id;
    // Serialize first-time creation across simultaneous setup requests.
    $lock='spickle_template_lock_'.$tax;
    if ((int)get_option($lock) && (int)get_option($lock)<time()-60) delete_option($lock);
    if (!add_option($lock,time(),'','no')) wp_die('Template setup is already in progress. Reload this screen.');
    try {
        if ($id=template_root_id($tax)) return $id;
        $id=wp_insert_post(wp_slash(['post_type'=>'spickle_template','post_status'=>'draft','post_title'=>profile_types()[$tax].' Profile Template','post_content'=>default_template($tax),'meta_input'=>['_spickle_tax'=>$tax]]),true);
        if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()));
        update_option('spickle_template_'.$tax,$id,false);
        return $id;
    } finally {delete_option($lock);}
}
add_action('admin_post_spickle_template',function(){
    $tax=sanitize_key($_POST['taxonomy_type']??'');
    if (!current_user_can('manage_options') || !isset(profile_types()[$tax])) wp_die('Administrator access required.');
    check_admin_referer('spickle_template_'.$tax);
    if (setup_needed()) {wp_safe_redirect(screen_url('wizard'));exit;}
    $id=ensure_template($tax);
    $action=sanitize_key($_POST['choice']??'');
    $url=template_setup_url($tax);
    if ($action==='accept') {
        update_post_meta($id,'_spickle_accepted',1);
        $url=template_directory($tax);
    } elseif ($action==='wordpress') {
        $url=get_edit_post_link(template_editor_document($id,$tax,'wordpress'),'raw');
    } elseif ($action==='elementor' && did_action('elementor/loaded')) {
        $id=template_editor_document($id,$tax,'elementor');
        $url=admin_url('post.php?post='.$id.'&action=elementor');
    }
    wp_safe_redirect($url);exit;
});
function template_screen() {
    $tax=sanitize_key($_GET['taxonomy_type']??'');
    if (!isset(profile_types()[$tax])) wp_die('Unknown template.');
    $title=profile_types()[$tax].' Profile Template';
    $ready=template_ready($tax);
    $preview=add_query_arg('sp_template_preview',$tax,home_url('/'));
    echo '<div class="wrap"><h1>'.esc_html($title).'</h1>';
    ?>
    <section class="spickle-preview-guide" aria-labelledby="spickle-guide-title">
        <div>
            <h2 id="spickle-guide-title">Make it your own!</h2>
            <p><strong>This is your base template.</strong> Establish the general appearance you want your performer or venue pages to share. Once created, individual pages can be further customized using WordPress or Elementor.</p>
            <p>Your profile information is automatically populated from your saved records. You are designing how that information will appear, not entering the information itself.</p>
            <h3>What you can change</h3>
            <ul><li>Layout and placement of profile elements.</li><li>Photograph and logo sizes.</li><li>Fonts, colors, backgrounds and spacing.</li><li>Which information you want to display.</li><li>Additional headings, content and decorative elements.</li></ul>
        </div>
        <div>
            <h3>Understanding headings and dynamic content</h3>
            <p>Each applicable profile field contains two parts: a heading and dynamically populated content.</p>
            <p>The heading can be renamed, styled or hidden. Content enclosed in curly brackets is automatically populated from your saved profile information. You can style or remove this content, but you do not need to change the placeholder wording.</p>
            <figure class="spickle-guide-example" aria-label="One profile field">
                <strong>Genre or Performance Style</strong><span>You can change the wording here.</span>
                <b>{Genre or Performance Style}</b><span>Automatically populated from your profile.</span>
            </figure>
            <h3>Working with images</h3>
            <p>Outlined image placeholders indicate where your uploaded photographs and logos will appear.</p>
            <p>Images retain their original proportions within the space you establish. You can customize their size, placement and alignment, and choose whether to display their saved captions.</p>
        </div>
    </section>
    <?php
    echo '<p><a target="_blank" rel="noopener" href="'.esc_url($preview).'">Open full-size preview</a></p><iframe title="'.esc_attr($title.' preview').'" src="'.esc_url($preview).'" class="pp-template-frame"></iframe>';
    echo '<p>'.($ready?'Customize your base template using your preferred editor. Save your changes and return here to preview your template.':'Accept the default template or customize it using your preferred editor. Save your changes and return here to preview and accept your template.').'</p>';
    echo '<form class="spickle-preview-actions" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spickle_template"><input type="hidden" name="taxonomy_type" value="'.esc_attr($tax).'">';
    wp_nonce_field('spickle_template_'.$tax);
    if (!$ready) echo '<button class="button button-primary" name="choice" value="accept">Accept Template</button>';
    echo '<button class="button" name="choice" value="wordpress">Edit in WordPress</button>';
    if (did_action('elementor/loaded')) echo '<button class="button" name="choice" value="elementor">Edit with Elementor</button>';
    echo '</form>';
    if (did_action('elementor/loaded')) echo '<p class="description">Each editor keeps its own design. The last design you save is used for the preview and new profiles.</p><p class="description">In Elementor, choose Post Settings → Page Layout → Elementor Full Width to keep your header and footer without a sidebar.</p>';
    echo '</div>';
}
add_action('init',function(){
    register_post_type('spickle_template',[
        'label'=>'Profile Templates','public'=>false,'publicly_queryable'=>true,'rewrite'=>false,'show_ui'=>true,'show_in_menu'=>false,'show_in_rest'=>true,'exclude_from_search'=>true,
        'supports'=>['title','editor','revisions','elementor'],'map_meta_cap'=>false,
        'capabilities'=>array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','delete_posts','publish_posts','read_private_posts','create_posts'],'manage_options')
    ]);
    wp_register_script('spickle-profile-block',plugins_url('profile-block.js',__FILE__),['wp-blocks','wp-element','wp-block-editor','wp-components'],SPICKLE_VERSION,true);
    register_block_type('show-pickle/profile-field',[
        'api_version'=>3,'editor_script'=>'spickle-profile-block',
        'attributes'=>profile_block_attributes(),
        'supports'=>['color'=>['text'=>true,'background'=>true],'typography'=>['fontSize'=>true,'lineHeight'=>true],'spacing'=>['padding'=>true,'margin'=>true],'align'=>['wide','full']],
        'render_callback'=>function($attrs){
            $html=profile_piece($attrs['field']??'name',$attrs['width']??0,$attrs);
            return $html ? '<div '.get_block_wrapper_attributes().'>'.$html.'</div>' : '';
        }
    ]);
});
add_action('enqueue_block_editor_assets',function(){
    $id=get_the_ID();
    $tax=get_post_meta($id,'_spickle_tax',true);
    if (isset(profile_types()[$tax])) wp_localize_script('spickle-profile-block','spickleProfileEditor',['fields'=>preview_fields($tax),'defaults'=>array_values(array_filter(array_keys(preview_fields($tax)),__NAMESPACE__.'\\field_default_label')),'attributes'=>profile_block_attributes(),'setup'=>template_setup_url($tax)]);
});
add_action('add_meta_boxes_spickle_template',function($post){
    add_meta_box('spickle-template-setup','Profile Template Setup',function($p){
        echo wp_kses_post(admin_link(template_setup_url(get_post_meta($p->ID,'_spickle_tax',true)),'Return to preview and acceptance'));
    },'spickle_template','side');
});
add_action('template_redirect',function(){
    if (is_singular('spickle_template') && !current_user_can('manage_options')) wp_die('Template unavailable.','',['response'=>404]);
});
add_action('admin_bar_menu',function($bar){
    $id=get_queried_object_id();
    if (get_post_type($id)!=='spickle_template' || !current_user_can('manage_options')) return;
    $tax=get_post_meta($id,'_spickle_tax',true);
    if (isset(profile_types()[$tax])) $bar->add_node(['id'=>'spickle-template','title'=>'Profile Template Setup','href'=>template_setup_url($tax)]);
},80);

function preview_fields($tax) {
    $type=profile_types()[$tax];
    $labels=['name'=>$type.' Name','image'=>$type.' Photograph','logo'=>$type.' Logo',
        'description'=>$tax==='spickle_artist'?'Biography':'Venue Description','genre'=>'Genre or Performance Style',
        'base'=>'Home Base','listen'=>'Listen or Watch','website'=>'Official Website','room'=>'Venue Type',
        'address'=>'Venue Address','phone'=>'Venue Phone','access'=>'Arrival and Accessibility','admission'=>'Admission Information',
        'directions'=>'Directions','schedule'=>'Upcoming Shows','ticker'=>'Profile Ticker','art'=>'Promotional Materials'];
    return array_intersect_key($labels,profile_parts($tax));
}
function field_default_label($field) {
    return !in_array($field,['name','image','logo'],true);
}
function field_tag($tag,$default) {
    return in_array($tag,['div','p','span','strong','h1','h2','h3','h4','h5','h6'],true)?$tag:$default;
}
function block_field_style($settings,$part) {
    $style=[];
    foreach (['Color'=>'color','Font'=>'font-family','Weight'=>'font-weight','Align'=>'text-align','Size'=>'font-size','Space'=>'margin-bottom'] as $key=>$css) {
        $v=$settings[$part.$key]??'';
        if ($v==='') continue;
        if ($key==='Color') $v=sanitize_hex_color($v);
        if ($key==='Font' && !preg_match('/^[a-zA-Z0-9 ,_-]+$/D',$v)) continue;
        if ($key==='Weight' && !in_array($v,['normal','bold','400','500','600','700'],true)) continue;
        if ($key==='Align' && !in_array($v,['left','center','right'],true)) continue;
        if ($key==='Size' || $key==='Space') $v=min(300,max(0,(int)$v)).'px';
        if ($v) $style[]=$css.':'.$v;
    }
    return $style?' style="'.esc_attr(implode(';',$style)).'"':'';
}
function profile_piece($field,$width=0,$settings=[]) {
    $term=$GLOBALS['spickle_render_term']??individual_profile_term(get_the_ID());
    $tax=$term?$term->taxonomy:'';
    if (!$term && !is_admin() && is_singular('page')) {
        $term=individual_profile_term(get_queried_object_id());
        if ($term) $tax=$term->taxonomy;
    }
    if (!$term && current_user_can('manage_options') && get_post_type(get_the_ID())==='spickle_template') $tax=get_post_meta(get_the_ID(),'_spickle_tax',true);
    if (!isset(profile_types()[$tax])) return '';
    $labels=preview_fields($tax);
    if (!isset($labels[$field])) return '';
    $preview=!$term || !$term->term_id;
    $media=in_array($field,['logo','image'],true);
    if ($media) {
        $size=min(2000,max(1,$width ?: ($field==='logo'?128:700)));
        $ratio=$settings['ratio']??'';
        $style='box-sizing:border-box;display:inline-block;vertical-align:middle;width:'.$size.'px;max-width:100%;height:auto;object-fit:contain';
        if (in_array($ratio,['1/1','3/2','2/3','16/9','3/1'],true)) $style.=';aspect-ratio:'.$ratio;
        $source=$preview?'':get_term_meta($term->term_id,'_spickle_'.$field,true);
        $url=esc_url($source);
        $attachment=$source ? attachment_url_to_postid($source) : 0;
        $alt=$attachment ? get_post_meta($attachment,'_wp_attachment_image_alt',true) : '';
        $caption=$preview ? '{'.$labels[$field].' Caption}' : ($attachment ? wp_get_attachment_caption($attachment) : '');
        $html=$preview?'<span class="spickle-media-placeholder" style="'.$style.';border:1px dashed currentColor;text-align:center;padding:.5em">'.esc_html('{'.$labels[$field].'}').'</span>':
            ($url?'<img src="'.$url.'" alt="'.esc_attr($alt).'" style="'.$style.'">':'');
        if ($html && $caption && ($settings['showCaption']??'')==='yes')
            $html='<figure style="margin:0">'.$html.'<figcaption class="spickle-field-caption"'.block_field_style($settings,'caption').'>'.esc_html($caption).'</figcaption></figure>';
    } elseif ($preview) {
        $html='<span class="spickle-placeholder">'.esc_html('{'.$labels[$field].'}').'</span>';
    } else {
        $html=profile_value($term,$field);
        if (in_array($field,['directions','website','listen'],true)) $html=public_links($html);
    }
    if ($html==='') return '';
    $label=$settings['label']??'';
    if ($label==='') $label=$labels[$field];
    $visibility=$settings['visibility']??'auto';
    $visible=$visibility==='yes' || ($visibility==='auto' && field_default_label($field));
    $tag=field_tag($settings['labelTag']??'', $field==='schedule'?'h2':'div');
    $heading=$visible?'<'.$tag.' class="spickle-field-label"'.block_field_style($settings,'label').'>'.esc_html($label).'</'.$tag.'>':'';
    $valueTag=field_tag($settings['valueTag']??'', $field==='name'?'h1':'div');
    if (in_array($field,['description','schedule','ticker','art','directions'],true)) $valueTag='div';
    return $heading.'<'.$valueTag.' class="spickle-field-value'.($field==='name'?' spickle-profile-title':'').'"'.block_field_style($settings,'value').'>'.$html.'</'.$valueTag.'>';
}
function profile_value($term,$field) {
    $value=get_term_meta($term->term_id,'_spickle_'.$field,true);
    $filter=$term->taxonomy==='spickle_artist'?'performer':'venue';
    switch ($field) {
        case 'name': return esc_html($term->name);
        case 'description': return wpautop(esc_html($term->description));
        case 'schedule': return render_schedule([$filter=>$term->slug,'preview'=>!empty($GLOBALS['spickle_render_private'])?'private':''],true);
        case 'ticker':
            return apply_filters('spickle_profile_ticker','',$filter,$term);
        case 'art':
            $ids=get_posts(['post_type'=>'spickle_show','fields'=>'ids','numberposts'=>-1,'post_status'=>'publish','has_password'=>false,'tax_query'=>[['taxonomy'=>$term->taxonomy,'terms'=>[$term->term_id],'include_children'=>false]]]);
            $ids=array_filter($ids,__NAMESPACE__.'\\public_booking');
            $html=apply_filters('spickle_schedule_downloads','',$ids);
            foreach ($ids as $id) $html.=apply_filters('spickle_listing_downloads','',$id);
            return $html;
        case 'directions':
            $dest=(gps_destination(get_term_meta($term->term_id,'_spickle_gps',true)) ?: get_term_meta($term->term_id,'_spickle_address',true));
            return $dest ? '<p><a href="'.esc_url('https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($dest)).'">Google Maps</a> · <a href="'.esc_url('https://maps.apple.com/?daddr='.rawurlencode($dest)).'">Apple Maps</a></p>' : '';
        case 'listen':
        case 'website':
            return $value ? '<a href="'.esc_url($value).'">'.esc_html($field==='listen'?'Listen or watch':'Official website').'</a>' : '';
    }
    $display=esc_html($value);
    if ($field==='phone' && preg_match('/^\+?\d{7,15}$/D',$dial=preg_replace('/[\s().-]/','',$value))) $display='<a href="tel:'.esc_attr($dial).'">'.$display.'</a>';
    return $display;
}
function template_profile_html($term,$private=false,$preview=false) {
    static $rendering=false;
    if ($rendering) return '';
    $rendering=true;
    $GLOBALS['spickle_render_term']=$term;
    $GLOBALS['spickle_render_private']=$private;
    try {
        $id=$preview ? template_id($term->taxonomy) : (profile_page_id($term) ?: (template_ready($term->taxonomy) ? template_id($term->taxonomy) : 0));
        if ($id && did_action('elementor/loaded') && get_post_meta($id,'_elementor_edit_mode',true)==='builder') {
            $html=\Elementor\Plugin::$instance->frontend->get_builder_content_for_display($id,false);
        } else {
            $html=do_shortcode(do_blocks($id ? get_post_field('post_content',$id,'raw') : default_template($term->taxonomy)));
        }
        return '<article class="spickle-profile-template">'.safe_profile_markup($html).'</article>';
    } finally {
        unset($GLOBALS['spickle_render_term'],$GLOBALS['spickle_render_private']);
        $rendering=false;
    }
}

add_action('elementor/widgets/register',function($manager){
    require_once __DIR__.'/profile-elementor.php';
    $manager->register(new Profile_Field_Widget());
    foreach (array_keys(profile_parts('spickle_artist')+profile_parts('spickle_venue')) as $key) $manager->register(new Profile_Field_Widget([],null,$key));
});
function prepare_elementor_template($id,$tax) {
    if (get_post_meta($id,'_elementor_edit_mode',true)==='builder') return;
    $uid=function(){return substr(str_replace('-','',wp_generate_uuid4()),0,8);};
    $widgets=[];
    // Keep an existing block design intact when opened in Elementor.
    if (get_post_field('post_content',$id,'raw')!==default_template($tax)) {
        $widgets[]=['id'=>$uid(),'elType'=>'widget','widgetType'=>'shortcode','settings'=>['shortcode'=>'[spickle_block_design]'],'elements'=>[]];
    } else {
        foreach (default_parts($tax) as $field) $widgets[]=['id'=>$uid(),'elType'=>'widget','widgetType'=>'spickle_field_'.$field,'settings'=>['_title'=>preview_fields($tax)[$field]],'elements'=>[]];
    }
    update_post_meta($id,'_spickle_block_source',get_post_field('post_content',$id,'raw'));
    $data=[['id'=>$uid(),'elType'=>'container','settings'=>[],'elements'=>$widgets]];
    update_post_meta($id,'_elementor_data',wp_slash(wp_json_encode($data)));
    update_post_meta($id,'_elementor_edit_mode','builder');
    update_post_meta($id,'_elementor_version',ELEMENTOR_VERSION);
    update_post_meta($id,'_elementor_template_type','wp-post');
}
add_shortcode('spickle_block_design',function(){
    $term=$GLOBALS['spickle_render_term']??null;
    $id=$term ? (profile_page_id($term) ?: template_id($term->taxonomy)) : get_the_ID();
    if (!$term && !get_post_meta($id,'_spickle_block_source',true) && is_singular('page')) $id=get_queried_object_id();
    $source=get_post_meta($id,'_spickle_block_source',true);
    if (!is_string($source) || $source==='') return '';
    return safe_profile_markup(do_blocks(wp_kses_post($source)));
});

// Keep the return path visible while the full-screen Elementor editor is open.
add_action('elementor/editor/footer',function(){
    $id=absint($_GET['post']??0);
    if (!current_user_can('manage_options') || get_post_type($id)!=='spickle_template') return;
    $tax=get_post_meta($id,'_spickle_tax',true);
    if (!isset(profile_types()[$tax])) return;
    printf('<a href="%s" target="_blank" rel="noopener" style="position:fixed;bottom:12px;right:20px;z-index:99999;background:Canvas;color:CanvasText;padding:8px 12px;border:1px solid currentColor">Profile template setup and preview</a>',esc_url(template_setup_url($tax)));
});

function profile_block_attributes() {
    $attrs=['field'=>['type'=>'string','default'=>'name'],'width'=>['type'=>'number']];
    foreach (['label','visibility','labelTag','valueTag','ratio','showCaption'] as $key) $attrs[$key]=['type'=>'string'];
    foreach (['label','value','caption'] as $part) {
        foreach (['Color','Font','Weight','Align'] as $key) $attrs[$part.$key]=['type'=>'string'];
        foreach (['Size','Space'] as $key) $attrs[$part.$key]=['type'=>'number'];
    }
    return $attrs;
}
// Keep the administrative document name in the editor chrome and out of its canvas.
add_filter('the_title',static function($title,$id){
    if ($id && is_singular('spickle_template') && (int)get_queried_object_id()===(int)$id && in_the_loop()) return '';
    return $title;
},20,2);
add_action('enqueue_block_assets',static function(){
    if (!is_admin() || !function_exists('get_current_screen')) return;
    $screen=get_current_screen();
    if ($screen && $screen->post_type==='spickle_template') wp_add_inline_style('wp-block-library','.editor-post-title,.edit-post-visual-editor__post-title-wrapper{display:none!important}');
});
// Give previously saved generic widgets field-specific types without rebuilding their layout.
function upgrade_profile_widgets(&$elements,$tax) {
    $changed=false;
    $labels=preview_fields($tax);
    foreach ($elements as &$element) {
        if (($element['widgetType']??'')==='spickle_profile_field') {
            $field=$element['settings']['field']??'name';
            if (isset($labels[$field])) {
                $element['widgetType']='spickle_field_'.$field;
                $element['settings']['_title']=$element['settings']['_title']??$labels[$field];
                $changed=true;
            }
        }
        if (!empty($element['elements']) && upgrade_profile_widgets($element['elements'],$tax)) $changed=true;
    }
    return $changed;
}
add_action('admin_init',static function(){
    if (!current_user_can('manage_options') || !did_action('elementor/loaded')) return;
    foreach (profile_types() as $tax=>$label) {
        $id=template_id($tax);
        if (!$id || get_post_meta($id,'_spickle_field_widgets_version',true)==='1') continue;
        $raw=get_post_meta($id,'_elementor_data',true);
        $tree=is_string($raw)?json_decode($raw,true):null;
        if (!is_array($tree)) continue;
        if (upgrade_profile_widgets($tree,$tax) && !update_post_meta($id,'_elementor_data',wp_slash(wp_json_encode($tree)),$raw)) continue;
        update_post_meta($id,'_spickle_field_widgets_version','1');
    }
});
