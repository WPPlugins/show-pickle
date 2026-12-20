<?php
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;

function profile_fields($taxonomy) {
    $common = ['website' => 'Official website', 'brand' => 'Print brand color (hex)'];
    return $taxonomy === 'spickle_artist'
        ? ['genre' => 'Genre or performance style', 'address'=>'Public street address', 'phone'=>'Public phone', 'base' => 'Home base', 'listen' => 'Listen or watch URL'] + $common
        : ['room' => 'Venue type', 'address' => 'Street address, city, state and ZIP', 'phone' => 'Venue phone', 'gps' => 'GPS coordinates (latitude, longitude)', 'access' => 'Arrival and accessibility notes', 'admission' => 'Admission information'] + $common;
}

function verified_profile_edit($id) {
    if (!isset($_POST['spickle_profile_nonce']) || !is_string($_POST['spickle_profile_nonce'])) return false;
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spickle_profile_nonce'])), 'spickle_profile_'.$id)) return false;
    return current_user_can('edit_term', $id);
}

foreach (['spickle_artist', 'spickle_venue'] as $taxonomy) {
    add_action($taxonomy . '_edit_form_fields', function ($term) {
        wp_nonce_field('spickle_profile_' . $term->term_id, 'spickle_profile_nonce');
        foreach (profile_fields($term->taxonomy) as $key => $label) {
            if ($key === 'gps') continue;
            $type = in_array($key, ['website','image','logo','listen'], true) ? 'url' : 'text';
            printf('<tr class="form-field"><th><label for="spickle-%1$s">%2$s</label></th><td><input type="%3$s" id="spickle-%1$s" name="spickle_profile[%1$s]" value="%4$s"></td></tr>',
                esc_attr($key), esc_html($label), esc_attr($type), esc_attr(get_term_meta($term->term_id, '_spickle_' . $key, true)));
        }
        echo '<tr><th>Profile images</th><td>';
        profile_media_fields(['image' => get_term_meta($term->term_id, '_spickle_image', true), 'logo' => get_term_meta($term->term_id, '_spickle_logo', true)]);
        echo '</td></tr>';
        if ($term->taxonomy === 'spickle_venue') {
            echo '<tr><td colspan="2">';
            venue_pin_field(get_term_meta($term->term_id, '_spickle_gps', true));
            echo '</td></tr>';
        }
    });
    add_action($taxonomy . '_add_form_fields', function () use ($taxonomy) {
            wp_nonce_field('spickle_profile_new_' . $taxonomy, 'spickle_new_venue_nonce');
            foreach (profile_fields($taxonomy) as $key => $label) {
                if ($key === 'gps') continue;
                $type = in_array($key, ['website', 'image'], true) ? 'url' : 'text';
                printf('<div class="form-field"><label for="spickle-%1$s">%2$s</label><input type="%3$s" id="spickle-%1$s" name="spickle_profile[%1$s]"></div>',
                    esc_attr($key), esc_html($label), esc_attr($type));
            }
            profile_media_fields([]);
            if ($taxonomy === 'spickle_venue') venue_pin_field('');
        });
        add_action('created_' . $taxonomy, function ($id) use ($taxonomy) {
            if (!isset($_POST['spickle_new_venue_nonce']) || !is_string($_POST['spickle_new_venue_nonce'])) return;
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spickle_new_venue_nonce'])), 'spickle_profile_new_'.$taxonomy)) return;
            if (!current_user_can('edit_term', $id)) return;
            save_profile_fields($id, $taxonomy);
        });
    add_action('edited_' . $taxonomy, function ($id) use ($taxonomy) {
        if (!verified_profile_edit($id)) return;
        save_profile_fields($id, $taxonomy);
    });
}

function save_profile_fields($id, $taxonomy) {
    $input = wp_unslash($_POST['spickle_profile'] ?? []);
    foreach (array_merge(array_keys(profile_fields($taxonomy)), ['logo', 'image']) as $key) {
        if (!isset($input[$key]) || !is_string($input[$key])) continue;
        $value = in_array($key, ['website','image','logo','listen'], true) ? esc_url_raw($input[$key], ['http','https']) : sanitize_text_field($input[$key]);
        update_term_meta($id, '_spickle_' . $key, $value);
    }
}

function venue_pin_field($value) {
    ?>
    <details class="spickle-pin" data-tiles="<?php echo esc_url(apply_filters('show_pickle_tile_server','https://tile.openstreetmap.org')) ?>"  style="margin:1.5rem 0 2rem" data-search="<?php echo esc_url(apply_filters('show_pickle_address_search', 'https://nominatim.openstreetmap.org/search')) ?>"><summary>Set a custom map pin (optional)</summary>
    <p>Directions use the street address unless you save a pin. Find the address on OpenStreetMap, then click the map to place the pin at the entrance.</p>
    <p>Use only public venue addresses. Finding an address sends it to Nominatim. Loading the map requests nearby OpenStreetMap tiles and shares your IP address and site origin with the providers. You can enter coordinates without connecting.</p>
    <p><a href="https://operations.osmfoundation.org/policies/nominatim/" target="_blank" rel="noopener">Search policy</a> · <a href="https://operations.osmfoundation.org/policies/tiles/" target="_blank" rel="noopener">Tile policy</a> · <a href="https://osmfoundation.org/wiki/Privacy_Policy" target="_blank" rel="noopener">Privacy</a> · <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a></p>
    <label><input class="spickle-map-consent" type="checkbox" autocomplete="off"> Allow map requests for this venue</label>
    <button type="button" disabled class="button spickle-find">Find entered address</button>
    <span class="spickle-map-status" role="status"></span>
    <div class="spickle-map-tools" hidden>
        <div class="spickle-map" role="group" aria-label="Venue map" tabindex="0"></div>
        <p><button type="button" class="button" data-zoom="1" aria-label="Zoom in">+</button>
        <button type="button" class="button" data-zoom="-1" aria-label="Zoom out">−</button>
        <small>Arrow keys move the pin. <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a></small></p>
    </div>
    <p><label for="spickle-gps">Latitude, longitude</label>
    <input type="text" id="spickle-gps" name="spickle_profile[gps]" value="<?php echo esc_attr($value) ?>"></p>
    <button type="button" class="button-link spickle-clear">Clear pin and use street address</button>
    </details>
    <?php
}

function profile_url($term, $private = false) {
    if (!$private && ($page = profile_page_id($term)) && get_post_status($page)==='publish') return get_permalink($page);
    $args = ['sp_profile' => $term->term_id];
    if ($private) $args['sp_preview'] = 'private';
    return add_query_arg($args, apply_filters('show_pickle_profile_base', home_url('/')));
}

function gps_destination($value) {
    $parts = array_map('trim', explode(',', $value));
    if (count($parts) !== 2) return '';
    foreach ($parts as $index => $part) {
        if (!preg_match('/^[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D', $part) || abs((float)$part) > ($index === 0 ? 90 : 180)) return '';
    }
    return implode(',', $parts);
}

function render_profile($id, $private = false, $embedded = false) {
    $term = get_term($id);
    if (!$term || is_wp_error($term) || !in_array($term->taxonomy, ['spickle_artist','spickle_venue'], true)) return '';
    if ($private && !current_user_can('read_private_posts')) return '';
    $page=profile_page_id($term);
    if (!$private && $page && (get_post_status($page)!=='publish' || get_post_field('post_password',$page,'raw')!=='')) return '';
    // An accepted template publishes the profile independently of bookings.
    // The schedule renderer still enforces public/private show visibility.
    if (template_ready($term->taxonomy)) return template_profile_html($term,$private);
    // Retain upgraded sites' prior visibility until their template is accepted.
    $visible = get_posts(['post_type'=>'spickle_show', 'post_status'=>$private ? 'private' : 'publish', 'numberposts'=>-1, 'has_password'=>false, 'fields'=>'ids',
        'tax_query'=>[['taxonomy'=>$term->taxonomy,'field'=>'term_id','terms'=>$term->term_id,'include_children'=>false]]]);
    if (!$visible || (!$private && !array_filter($visible,__NAMESPACE__.'\\public_booking'))) {
        // A standalone profile has no bookings yet. Preserve the existing
        // visibility check for profiles attached only to restricted shows.
        $associated = get_objects_in_term($id, $term->taxonomy);
        if (is_wp_error($associated) || $associated) return '';
    }
    return template_profile_html($term,$private);
}

// Supply a single page to the normal theme template hierarchy. This preserves
// the theme's page wrappers, global styles, header, footer and responsive width.
add_filter('show_admin_bar',function($show){
    return isset($_GET['sp_template_preview']) ? false : $show;
});
add_action('template_redirect', function () {
    if (!isset($_GET['sp_profile']) && !isset($_GET['sp_template_preview'])) return;
    $preview=isset($_GET['sp_template_preview']);
    $private=($_GET['sp_preview']??'')==='private';
    if ($preview || $private) nocache_headers();
    if ($preview) {
        $tax=sanitize_key($_GET['sp_template_preview']);
        if (!current_user_can('manage_options') || !isset(profile_types()[$tax])) wp_die('Preview unavailable.','',['response'=>403]);
        $term=(object)['term_id'=>0,'taxonomy'=>$tax,'name'=>profile_types()[$tax].' Name'];
        $html=template_profile_html($term,false,true);
    } else {
        $id=absint($_GET['sp_profile']);
        $term=get_term($id);
        if (!$private && $term && !is_wp_error($term) && isset(profile_types()[$term->taxonomy]) && ($page=profile_page_id($term))) {
            if (get_post_status($page)!=='publish') wp_die('This profile is unavailable.','',['response'=>404]);
            wp_safe_redirect(get_permalink($page)); exit;
        }
        $html=render_profile($id,$private);
    }
    if (!$html) wp_die('This profile is unavailable.','Show Pickle',['response'=>404]);
    theme_detail_page($term->name,$html);
    $design=($preview || template_ready($term->taxonomy)) ? template_id($term->taxonomy) : 0;
    if ($design && did_action('elementor/loaded') && get_post_meta($design,'_elementor_edit_mode',true)==='builder') {
        add_filter('template_include',static function($path) use ($design){
            $choice=get_page_template_slug($design);
            $elementor=\Elementor\Plugin::$instance;
            if (!$choice || $choice==='default') $choice=$elementor->kits_manager->get_current_settings('default_page_template');
            $module=$elementor->modules_manager->get_modules('page-templates');
            $layout=$module ? $module->get_template_path($choice) : '';
            if ($layout) return $layout;
            if ($choice && isset(wp_get_theme()->get_page_templates(get_post($design),'spickle_template')[$choice]) && !validate_file($choice)) {
                $theme_layout=locate_template($choice);
                if ($theme_layout) return $theme_layout;
            }
            return $path;
        },99);
    }
    status_header(200);
},1);

// Let WordPress select the active classic or block page template.
function theme_detail_page($title,$html) {
    global $wp_query, $post;
    $post=new \WP_Post((object)['ID'=>-1,'post_type'=>'page','post_status'=>'publish','post_title'=>$title,'post_content'=>'','comment_status'=>'closed','ping_status'=>'closed','post_name'=>'profile','post_date'=>current_time('mysql'),'post_date_gmt'=>current_time('mysql',true),'filter'=>'raw']);
    foreach (['is_home','is_front_page','is_404','is_archive','is_posts_page','is_single','is_attachment','is_search','is_feed','is_tax'] as $flag) {
        if (property_exists($wp_query,$flag)) $wp_query->$flag=false;
    }
    $wp_query->is_page=true;
    $wp_query->is_singular=true;
    $wp_query->posts=[$post];
    $wp_query->post=$post;
    $wp_query->post_count=1;
    $wp_query->current_post=-1;
    $wp_query->queried_object=$post;
    $wp_query->queried_object_id=-1;
    remove_action('template_redirect','redirect_canonical');
    add_filter('the_content',function($content) use($html){return get_the_ID()===-1 ? safe_profile_markup($html) : $content;},99);
    add_filter('the_title',function($title,$id){return $id===-1 && in_the_loop() ? '' : $title;},20,2);
}

// Preserve the schedule's month selector, print button and subscription link.
function safe_profile_markup($html) {
    $allowed=wp_kses_allowed_html('post');
    $common=['class'=>true,'id'=>true,'data-*'=>true,'aria-label'=>true,'aria-current'=>true,'role'=>true];
    $allowed['input']=$common+['type'=>true,'value'=>true,'min'=>true,'max'=>true,'autocomplete'=>true];
    $allowed['button']=$common+['type'=>true,'disabled'=>true,'aria-expanded'=>true,'aria-controls'=>true];
    foreach (['article','section','nav','time','div','a','img','span','picture','source','figure'] as $tag) {
        $allowed[$tag]=($allowed[$tag] ?? [])+$common;
    }
    $allowed['a']['download']=true;
    $allowed['time']['datetime']=true;
    return public_links(wp_kses($html,$allowed,array_merge(wp_allowed_protocols(),['webcal'])));
}
