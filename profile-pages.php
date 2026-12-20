<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

// The term owns the live data. Its page owns a one-time copy of the design.
function profile_page_id($term) {
    $id = (int) get_term_meta($term->term_id, '_spickle_page', true);
    return $id && get_post_type($id) === 'page'
        && (int) get_post_meta($id, '_spickle_term_id', true) === (int) $term->term_id ? $id : 0;
}

function ensure_profile_page($term) {
    if ($page = profile_page_id($term)) return $page;
    if (!current_user_can('publish_pages') || !template_ready($term->taxonomy)) return 0;
    $lock = 'spickle_page_lock_' . $term->term_id;
    if ((int) get_option($lock) && (int) get_option($lock) < time() - 300) delete_option($lock);
    if (!add_option($lock, time(), '', false)) return 0;
    try {
        if ($page = profile_page_id($term)) return $page;
        // Recover a page if the previous request stopped before linking the term.
        $existing = get_posts(['post_type'=>'page', 'post_status'=>'any', 'fields'=>'ids', 'numberposts'=>1,
            'meta_key'=>'_spickle_term_id', 'meta_value'=>$term->term_id]);
        if ($existing) $page = $existing[0];
        else {
            $base = template_id($term->taxonomy);
            $meta = ['_spickle_record_name'=>$term->name, '_spickle_term_id'=>$term->term_id, '_spickle_tax'=>$term->taxonomy];
            foreach (['_elementor_data','_elementor_edit_mode','_elementor_version','_elementor_template_type',
                '_elementor_page_settings','_wp_page_template','_spickle_block_source'] as $key) {
                if (metadata_exists('post', $base, $key)) $meta[$key] = get_post_meta($base, $key, true);
            }
            $page = wp_insert_post(wp_slash(['post_type'=>'page', 'post_status'=>'publish',
                'post_title'=>$term->name, 'post_name'=>$term->slug, 'post_content'=>get_post_field('post_content',$base,'raw'),
                'comment_status'=>'closed', 'ping_status'=>'closed', 'meta_input'=>$meta]), true);
            if (is_wp_error($page)) return 0;
        }
        update_term_meta($term->term_id, '_spickle_page', $page);
        return $page;
    } finally {
        delete_option($lock);
    }
}

foreach (array_keys(profile_types()) as $taxonomy) {
    add_action('created_'.$taxonomy, static function($id) use ($taxonomy) {
        ensure_profile_page(get_term($id, $taxonomy));
    });
    add_action('edited_'.$taxonomy, static function($id) use ($taxonomy) {
        $term = get_term($id, $taxonomy);
        $page = ensure_profile_page($term);
        if ($page && current_user_can('edit_post',$page)) {
            $previous = get_post_meta($page,'_spickle_record_name',true);
            if ($previous && $previous !== $term->name && get_post_field('post_title',$page,'raw') === $previous)
                wp_update_post(wp_slash(['ID'=>$page,'post_title'=>$term->name]));
            update_post_meta($page,'_spickle_record_name',$term->name);
            clean_post_cache($page);
        }
    });
}
add_action('pre_delete_term', static function($id, $tax) {
    if (!isset(profile_types()[$tax])) return;
    $page = profile_page_id(get_term($id,$tax));
    if ($page && current_user_can('delete_post',$page)) wp_trash_post($page);
},10,2);

// Recovery must be explicit. Reading an admin list must never publish pages.
function unlinked_profiles($tax) {
    if (!template_ready($tax)) return [];
    $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false,'number'=>30,
        'meta_query'=>[['key'=>'_spickle_page','compare'=>'NOT EXISTS']]]);
    return is_wp_error($terms) ? [] : $terms;
}
add_action('spickle_settings_section_archives',static function(){
    if (!current_user_can('manage_options') || !current_user_can('publish_pages')) return;
    foreach (profile_types() as $tax=>$label) {
        $terms=unlinked_profiles($tax);
        if (!$terms) continue;
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spickle_link_profiles"><input type="hidden" name="profile_type" value="'.esc_attr($tax).'">';
        echo '<p>Profiles without a page: '.esc_html(implode(', ',wp_list_pluck($terms,'name'))).'</p>';
        foreach ($terms as $term) echo '<input type="hidden" name="profile_ids[]" value="'.absint($term->term_id).'">';
        wp_nonce_field('spickle_link_profiles_'.$tax);
        submit_button('Publish missing '.strtolower($label).' pages','secondary');
        echo '</form>';
    }
});
add_action('admin_post_spickle_link_profiles',static function(){
    $tax=sanitize_key(wp_unslash($_POST['profile_type'] ?? ''));
    if (!isset(profile_types()[$tax]) || !current_user_can('manage_options') || !current_user_can('publish_pages')) wp_die('Permission required.','',['response'=>403]);
    check_admin_referer('spickle_link_profiles_'.$tax);
    $ids=array_map('absint',(array)wp_unslash($_POST['profile_ids'] ?? []));
    foreach (unlinked_profiles($tax) as $term) {
        if (in_array((int)$term->term_id,$ids,true) && current_user_can('edit_term',$term->term_id)) ensure_profile_page($term);
    }
    wp_safe_redirect(screen_url('settings',['tab'=>'archives']));
    exit;
});

function individual_profile_term($page) {
    $id = $page ? (int) get_post_meta($page, '_spickle_term_id', true) : 0;
    if (!$id) return null;
    $term = get_term($id);
    return $term && !is_wp_error($term) && isset(profile_types()[$term->taxonomy])
        && profile_page_id($term) === (int) $page ? $term : null;
}

// Opening a normal editor URL must never convert a profile.
function convert_profile_design($id) {
    if (!$id || !current_user_can('edit_post', $id) || !did_action('elementor/loaded')) return false;
    $term = individual_profile_term($id);
    if (!$term) return false;
    prepare_elementor_template($id, $term->taxonomy);
    return true;
}

add_action('admin_post_spickle_profile_elementor', static function () {
    $page = $_GET['page_id'] ?? '';
    if (!is_string($page) || !ctype_digit($page) || !(int)$page) wp_die('Invalid profile.', '', ['response'=>400]);
    $id = (int)$page;
    check_admin_referer('spickle_profile_elementor_' . $id);
    if (!convert_profile_design($id)) wp_die('Profile unavailable.', '', ['response'=>403]);
    wp_safe_redirect(admin_url('post.php?post=' . $id . '&action=elementor'));
    exit;
});
