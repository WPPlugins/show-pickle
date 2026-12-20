<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

// Public interface v1. Snapshots never enumerate arbitrary term metadata.
function promotion_fields($tax) {
    if (!in_array($tax,['spickle_artist','spickle_venue'],true)) throw new \RuntimeException('Invalid profile type.');
    $fields=['name'=>'Profile name','description'=>$tax==='spickle_artist'?'Biography':'Description']+profile_fields($tax);
    $groups=$tax==='spickle_artist'?['social'=>'Social link','music'=>'Music sample','video'=>'Video link']:['social'=>'Social link'];
    foreach ($groups as $key=>$label) for ($i=1;$i<=3;$i++) $fields[$key.$i]=$label.' '.$i;
    return $fields;
}
function promotion_snapshot($id,$tax) {
    $term=get_term($id,$tax,OBJECT,'raw');
    if (!$term || is_wp_error($term)) throw new \RuntimeException('The selected profile is unavailable.');
    $data=['name'=>$term->name,'description'=>$term->description];
    foreach (array_keys(promotion_fields($tax)+['image'=>1,'logo'=>1]) as $key) {
        if (!isset($data[$key])) $data[$key]=(string)get_term_meta($id,'_spickle_'.$key,true);
    }
    return array_intersect_key(apply_filters('spickle_promotion_snapshot',$data,$id,$tax),$data);
}
function promotion_revision($data) {
    ksort($data);
    return hash('sha256',wp_json_encode($data));
}
function promotion_uuid($id) {
    // The unique option key elects one identity even across simultaneous requests.
    $key='spickle_profile_uuid_'.(int)$id;
    $uuid=get_option($key);
    if (!$uuid) {
        add_option($key,wp_generate_uuid4(),'','no');
        $uuid=get_option($key);
    }
    if (!$uuid) throw new \RuntimeException('Could not reserve the profile identity.');
    return $uuid;
}
function apply_promotion($id,$tax,$data,$base,$uuid) {
    if (!$id && !template_ready($tax)) throw new \RuntimeException('Accept the Show Pickle profile template first.');
    if ($id && $base!==promotion_revision(promotion_snapshot($id,$tax))) throw new \RuntimeException('Approved information changed. Review the current profile before approving.');
    $match=get_term_by('name',$data['name'],$tax);
    if ($match && (int)$match->term_id!==(int)$id) throw new \RuntimeException('A profile already uses this name. Invite the existing profile to update instead.');
    $args=wp_slash(['name'=>$data['name'],'description'=>$data['description']]);
    $saved=$id?wp_update_term($id,$tax,$args):wp_insert_term(wp_slash($data['name']),$tax,$args);
    if (is_wp_error($saved)) throw new \RuntimeException(esc_html($saved->get_error_message()));
    $id=(int)$saved['term_id'];
    add_option('spickle_profile_uuid_'.$id,$uuid,'','no');
    if (promotion_uuid($id)!==$uuid) throw new \RuntimeException('The selected profile identity has changed.');
    foreach (array_keys(promotion_fields($tax)+['image'=>1,'logo'=>1]) as $key) {
        if (!in_array($key,['name','description'],true) && isset($data[$key])) update_term_meta($id,'_spickle_'.$key,wp_slash($data[$key]));
    }
    update_term_meta($id,'_spickle_profile_managed','1');
    if (!ensure_profile_page(get_term($id,$tax))) throw new \RuntimeException('The profile page could not be linked. Check the profile template and retry.');
    return $id;
}
add_filter('the_content',function($html){
    if (!is_page() || !in_the_loop() || !is_main_query()) return $html;
    $id=(int)get_post_meta(get_the_ID(),'_spickle_term_id',true);
    if (!$id || !get_term_meta($id,'_spickle_profile_managed',true)) return $html;
    $term=get_term($id);
    if (!$term || is_wp_error($term) || !in_array($term->taxonomy,['spickle_artist','spickle_venue'],true)) return $html;
    $links=[];
    foreach (promotion_fields($term->taxonomy) as $k=>$label) {
        if (preg_match('/^(social|music|video)[1-3]$/D',$k) && ($url=get_term_meta($id,'_spickle_'.$k,true))) $links[]='<a href="'.esc_url($url).'">'.esc_html($label).'</a>';
    }
    return $html.($links?'<p>'.implode(' · ',$links).'</p>':'');
},31);

// Native term edits finish their field saves before this notification.
foreach (['spickle_artist','spickle_venue'] as $profile_taxonomy) {
    add_action('edited_'.$profile_taxonomy,static function($id)use($profile_taxonomy){
        if (!verified_profile_edit($id)) return;
        if (!get_term_meta($id,'_spickle_profile_managed',true)) return;
        do_action('spickle_approved_profile_committed',(int)$id,promotion_uuid($id),promotion_revision(promotion_snapshot($id,$profile_taxonomy)),'show-pickle');
    },100);
}
