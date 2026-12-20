<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function archive_types() {
    return [
        'venue' => ['Venues','spickle_venue',['room','address']],
        'performer' => ['Performers','spickle_artist',['genre','base']],
    ];
}

add_filter('spickle_settings_tabs',static function($tabs){
    return $tabs + ['archives'=>'Archives'];
});
add_filter('spickle_preference_fields',static function($fields){
    foreach (archive_types() as $key=>$type) {
        $label=ucfirst($key).' archive';
        $fields['archives'][$key.'_layout']=[$label.' layout',['cards'=>'Cards','list'=>'List'],'cards'];
        $fields['archives'][$key.'_order']=[$label.' order',['ASC'=>'A to Z','DESC'=>'Z to A'],'ASC'];
        if ($key==='performer') {
            $fields['archives']['performer_logos']=['Performer archive artwork',['photo'=>'Photos','yes'=>'Logos','no'=>'Hide'],'yes'];
        } else $fields['archives'][$key.'_logos']=[$label.' logos',['yes'=>'Show','no'=>'Hide'],'yes'];
        $fields['archives'][$key.'_info']=[$label.' details',['full'=>'Profile details and short description','brief'=>'Profile details','none'=>'Name only'],'full'];
        $fields['archives'][$key.'_border']=[$label.' border',['line'=>'Outline','plain'=>'No border'],'line'];
    }
    return $fields;
});

// Keep a reference only to pages created here. Never take over a page based on its slug.
function archive_page_id($kind) {
    $id=absint(get_option('spickle_archive_page_'.$kind));
    return $id && get_post_type($id)==='page' && get_post_meta($id,'_spickle_archive',true)===$kind ? $id : 0;
}
add_action('spickle_settings_section_archives',static function(){
    echo '<h2>Directory pages</h2><p>Publish a directory below or place its shortcode on your own page. Save any design changes above first. Listings use your theme’s fonts and colors.</p>';
    echo '<p>Only published profile pages without passwords appear, even if they have no upcoming shows. To hide a profile, make its page private or save it as a draft.</p>';
    foreach (archive_types() as $kind=>[$title]) {
        echo '<h3>'.esc_html(ucfirst($kind).' archive').'</h3><p><code>'.esc_html('[show_pickle_'.$kind.'_archive]').'</code></p>';
        $id=archive_page_id($kind);
        if ($id) {
            $status=get_post_status_object(get_post_status($id));
            echo '<p>'.esc_html(get_the_title($id).' — '.($status ? $status->label : '')).' ';
            if (get_post_status($id)==='trash') echo 'Restore this page from Pages → Trash or delete it there before creating a replacement.';
            else {
                if (get_post_status($id)==='publish') echo '<a href="'.esc_url(get_permalink($id)).'">View directory</a> ';
                if (current_user_can('edit_post',$id)) echo '<a href="'.esc_url(get_edit_post_link($id)).'">Edit page</a>';
            }
            echo '</p>';
        } elseif (current_user_can('publish_pages')) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spickle_create_archive"><input type="hidden" name="kind" value="'.esc_attr($kind).'">';
            wp_nonce_field('spickle_create_archive_'.$kind);
            submit_button('Publish '.$title.' page','secondary','submit',false);
            echo '</form>';
        }
    }
    echo '<p>Change the title, address or visibility in Pages. Add the page under Appearance → Menus or in the Navigation block in Appearance → Editor. Use a page template with your site header and footer.</p>';
});
add_action('admin_post_spickle_create_archive',static function(){
    $kind=sanitize_key(wp_unslash($_POST['kind'] ?? ''));
    $types=archive_types();
    if (!isset($types[$kind]) || !current_user_can('manage_options') || !current_user_can('publish_pages')) wp_die('Cannot publish this directory.','',['response'=>403]);
    check_admin_referer('spickle_create_archive_'.$kind);
    $lock='spickle_archive_lock_'.$kind;
    if ((int)get_option($lock,0)<time()-120) delete_option($lock);
    if (add_option($lock,time(),'',false)) {
        try {
            if (!archive_page_id($kind)) {
                $id=wp_insert_post([
                    'post_type'=>'page','post_status'=>'publish','post_title'=>$types[$kind][0],
                    'post_name'=>strtolower($types[$kind][0]),
                    'post_content'=>"<!-- wp:shortcode -->\n[show_pickle_".$kind."_archive]\n<!-- /wp:shortcode -->",
                    'comment_status'=>'closed','ping_status'=>'closed','meta_input'=>['_spickle_archive'=>$kind],
                ],true);
                if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()));
                update_option('spickle_archive_page_'.$kind,$id,false);
            }
        } finally {
            delete_option($lock);
        }
    }
    wp_safe_redirect(screen_url('settings',['tab'=>'archives']));
    exit;
});

foreach (array_keys(archive_types()) as $spickle_archive_kind) {
    add_shortcode('show_pickle_'.$spickle_archive_kind.'_archive',static function() use ($spickle_archive_kind){
        return profile_archive($spickle_archive_kind);
    });
}
unset($spickle_archive_kind);

function profile_archive($kind) {
    [$title,$tax,$keys]=archive_types()[$kind];
    $style=pref('archives',$kind.'_layout','cards')==='list' ? 'list' : 'cards';
    $border=pref('archives',$kind.'_border','line')==='plain' ? 'plain' : 'line';
    $info=pref('archives',$kind.'_info','full');
    $art=pref('archives',$kind.'_logos','yes');
    $photos=$kind==='performer' && $art==='photo';
    $logos=$art==='yes';
    $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false,'orderby'=>'name',
        'order'=>pref('archives',$kind.'_order','ASC')==='DESC' ? 'DESC' : 'ASC']);
    if (is_wp_error($terms)) return '<p>Directory temporarily unavailable.</p>';
    $ids=[];
    foreach ($terms as $term) {
        $page=absint(get_term_meta($term->term_id,'_spickle_page',true));
        if ($page) $ids[$page]=$page;
    }
    // Resolve in bulk. Never include protected pages, even for a signed-in owner.
    $pages=$ids ? get_posts(['post_type'=>'page','post_status'=>'publish','has_password'=>false,
        'post__in'=>array_values($ids),'numberposts'=>-1,'orderby'=>'none','suppress_filters'=>false]) : [];
    $published=[];
    foreach ($pages as $page) {
        if ($page->post_status==='publish' && $page->post_password==='' && is_post_publicly_viewable($page)) $published[$page->ID]=$page;
    }
    $items='';
    foreach ($terms as $term) {
        $id=(int)get_term_meta($term->term_id,'_spickle_page',true);
        if (!isset($published[$id]) || profile_page_id($term)!==$id) continue;
        $url=get_permalink($published[$id]);
        if (!$url) continue;
        $logo=$logos ? esc_url(get_term_meta($term->term_id,'_spickle_logo',true),['https','http']) : '';
        $items.='<li><a class="sp-directory-link" href="'.esc_url($url).'">';
        if ($photos) {
            $image=get_term_meta($term->term_id,'_spickle_image',true);
            if (!$image) $image=get_the_post_thumbnail_url($id,'large');
            $src=esc_url($image ?: '',['https','http']);
            if ($src) $items.='<img class="sp-directory-photo" loading="lazy" decoding="async" width="640" height="400" src="'.$src.'" alt="">';
        }
        if ($logo) $items.='<img loading="lazy" decoding="async" width="144" height="144" src="'.$logo.'" alt="">';
        $items.='<strong>'.esc_html($term->name).'</strong></a>';
        if ($info!=='none') {
            $details=[];
            foreach ($keys as $key) {
                $value=trim((string)get_term_meta($term->term_id,'_spickle_'.$key,true));
                if ($value!=='') $details[]=$value;
            }
            if ($details) $items.='<p>'.esc_html(implode(' · ',$details)).'</p>';
            $description=trim(wp_strip_all_tags(strip_shortcodes($term->description)));
            if ($info==='full' && $description!=='') $items.='<p>'.esc_html(wp_trim_words($description,32,'…')).'</p>';
        }
        $items.='</li>';
    }
    if (!$items) return '<p>'.esc_html('No public '.strtolower($title).' yet.').'</p>';
    return public_links('<ul aria-label="'.esc_attr($title).'" class="sp-profile-directory sp-directory-'.esc_attr($style).' sp-directory-'.esc_attr($border).'">'.$items.'</ul>');
}
