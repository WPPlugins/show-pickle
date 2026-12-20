<?php
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;

// Only admin links may opt in to the existing permission-checked preview.
function admin_profile_preview($term) {
    $page = profile_page_id($term);
    return $page && in_array(get_post_status($page), ['private', 'draft', 'pending', 'future'], true)
        && current_user_can('read_private_posts') && current_user_can('edit_post', $page);
}

function admin_profile_url($term) {
    return profile_url($term, admin_profile_preview($term));
}

function profile_labels($plural, $singular) {
    $lower = strtolower($singular);
    return [
        'name' => $plural, 'menu_name' => $plural, 'singular_name' => $singular,
        'search_items' => "Search $plural", 'all_items' => "All $plural",
        'parent_item' => "Parent $singular", 'parent_item_colon' => "Parent $singular:",
        'edit_item' => "Edit $singular", 'view_item' => "View $singular",
        'update_item' => "Update $singular", 'add_new_item' => "Add $singular",
        'new_item_name' => "$singular name", 'not_found' => "No " . strtolower($plural) . " found.",
        'back_to_items' => "Back to $plural", 'filter_by_item' => "Filter by $lower",
        'name_field_description' => "The $lower name shown on the schedule.",
        'desc_field_description' => profile_description_help($lower),
        'parent_field_description' => '', 'items_list' => "$plural list",
        'items_list_navigation' => "$plural list navigation",
    ];
}

add_action('admin_menu', function () {
    foreach (['venue' => 'spickle_venue', 'performer' => 'spickle_artist'] as $kind => $taxonomy) {
        $title = 'Add ' . ucfirst($kind);
        add_submenu_page('edit.php?post_type=spickle_show', $title, $title,
            get_taxonomy($taxonomy)->cap->manage_terms, 'spickle-add-' . $kind,
            function () use ($kind, $taxonomy) { profile_form($kind, $taxonomy); });
    }
});

function profile_description_help($kind) {
    return $kind === 'performer'
        ? 'Introduce the performer to the audience. You can include band members, instruments and musical background.'
        : 'Describe the venue for visitors, including the performance space and what to expect.';
}

function profile_form($kind, $taxonomy) {
    if (!template_ready($taxonomy)) {
        echo '<div class="wrap"><h1>Add '.esc_html(ucfirst($kind)).'</h1>';
        template_prompt($taxonomy);
        echo '</div>';
        return;
    }
    $profile_name = ucfirst($kind);
    $values = [];
    $name = '';
    $description = '';
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('spickle_add_' . $kind);
        if (!current_user_can(get_taxonomy($taxonomy)->cap->manage_terms) || !current_user_can('publish_pages')) {
            wp_die('You need permission to publish profile pages.','',['response'=>403]);
        }
        $name = sanitize_text_field(wp_unslash($_POST[$kind . '_name'] ?? ''));
        $description = sanitize_textarea_field(wp_unslash($_POST[$kind . '_description'] ?? ''));
        $values = (array) wp_unslash($_POST['spickle_profile'] ?? []);
        $result = wp_insert_term($name, $taxonomy, ['description' => wp_slash($description)]);
        if (is_wp_error($result)) {
            $error = $result->get_error_code() === 'term_exists' ? "A $kind with this name already exists." : $result->get_error_message();
        } else {
            save_profile_fields($result['term_id'], $taxonomy);
            $edit = get_edit_term_link($result['term_id'], $taxonomy, 'spickle_show');
            printf('<div class="wrap"><h1>%1$s added</h1><p>%2$s</p><a class="button button-primary" href="%6$s">View profile</a> <a class="button" href="%3$s">Edit %1$s</a> <a class="button" href="%4$s">Add another %5$s</a></div>',
                esc_html($profile_name), esc_html($name), esc_url($edit), esc_url(menu_page_url('spickle-add-' . $kind, false)), esc_html($kind), esc_url(admin_profile_url(get_term($result['term_id'], $taxonomy))));
            return;
        }
    }
    ?>
    <div class="wrap"><h1>Add <?php echo esc_html($profile_name) ?></h1>
    <?php if ($error) : ?><div class="notice notice-error"><p><?php echo esc_html($error) ?></p></div><?php endif; ?>
    <form method="post">
    <?php wp_nonce_field('spickle_add_' . $kind); ?>
    <p><label for="spickle-name"><strong><?php echo esc_html($profile_name) ?> name (required)</strong></label><br>
    <input class="regular-text" id="spickle-name" name="<?php echo esc_attr($kind) ?>_name" required value="<?php echo esc_attr($name) ?>"></p>
    <?php foreach (profile_fields($taxonomy) as $key => $label) :
        if ($key === 'gps') continue;
        $type = in_array($key, ['website', 'listen'], true) ? 'url' : ($key === 'phone' ? 'tel' : 'text'); ?>
        <p><label for="spickle-<?php echo esc_attr($key) ?>"><strong><?php echo esc_html($label) ?></strong></label><br>
        <input class="regular-text" type="<?php echo esc_attr($type) ?>" id="spickle-<?php echo esc_attr($key) ?>" name="spickle_profile[<?php echo esc_attr($key) ?>]" value="<?php echo esc_attr($values[$key] ?? '') ?>"></p>
    <?php endforeach; ?>
    <p><label for="spickle-description"><strong><?php echo $kind === 'performer' ? 'Biography' : 'Description' ?></strong></label><br>
    <textarea class="large-text" rows="4" id="spickle-description" name="<?php echo esc_attr($kind) ?>_description"><?php echo esc_textarea($description) ?></textarea><br><?php echo esc_html(profile_description_help($kind)) ?></p>
    <?php profile_media_fields($values); ?>
    <?php if ($kind === 'venue') venue_pin_field($values['gps'] ?? ''); ?>
    <?php submit_button('Save ' . $profile_name); ?>
    </form></div>
    <?php
}

foreach (['spickle_artist', 'spickle_venue'] as $taxonomy) {
    add_filter("manage_edit-{$taxonomy}_columns", function ($columns) use ($taxonomy) {
        $result = [];
        foreach ($columns as $key => $label) {
            if ($key === 'description' && $taxonomy === 'spickle_artist') $label = 'Biography';
            $result[$key === 'name' ? 'spickle_profile_name' : $key] = $label;
        }
        return $result;
    });
    add_filter("manage_edit-{$taxonomy}_sortable_columns", function ($columns) {
        $columns['spickle_profile_name'] = 'name';
        return $columns;
    });
    add_filter("manage_{$taxonomy}_custom_column", function ($html, $column, $id) use ($taxonomy) {
        if ($column !== 'spickle_profile_name') return $html;
        $term = get_term($id, $taxonomy);
        return sprintf('<strong><a class="row-title" href="%s">%s</a></strong>', esc_url(admin_profile_url($term)), esc_html($term->name));
    }, 10, 3);
    add_filter("{$taxonomy}_row_actions", function ($actions,$term) {
        if (isset($actions['edit'])) {
            $page = profile_page_id($term);
            $actions['spickle_information'] = sprintf('<a href="%s" aria-label="Edit profile information for %s">Quick Edit</a>',esc_url(get_edit_term_link($term->term_id,$term->taxonomy)),esc_attr($term->name));
            unset($actions['edit']);
            if ($page && current_user_can('edit_post',$page)) {
                $url = did_action('elementor/loaded') && get_post_meta($page,'_elementor_edit_mode',true)==='builder' ? admin_url('post.php?post='.$page.'&action=elementor') : get_edit_post_link($page,'raw');
                $actions['edit'] = sprintf('<a href="%s" aria-label="Edit page design for %s">Edit</a>',esc_url($url),esc_attr($term->name));
                if (did_action('elementor/loaded') && get_post_meta($page,'_elementor_edit_mode',true)!=='builder') {
                    $convert = wp_nonce_url(admin_url('admin-post.php?action=spickle_profile_elementor&page_id='.$page), 'spickle_profile_elementor_'.$page);
                    $actions['spickle_elementor'] = sprintf('<a href="%s">Edit with Elementor</a>', esc_url($convert));
                }
            }
        }
        unset($actions['inline hide-if-no-js'], $actions['view']);
        return $actions;
    },10,2);
    add_action($taxonomy . '_edit_form_fields', function ($term) {
        $preview = admin_profile_preview($term);
        printf('<tr><th>%s</th><td><a href="%s">%s</a></td></tr>',
            $preview ? 'Private preview' : 'Public profile',
            esc_url(profile_url($term, $preview)),
            $preview ? 'Preview private profile' : 'View saved profile'
        );
    });
}

add_filter('list_table_primary_column', function ($column, $screen) {
    return in_array($screen, ['edit-spickle_artist', 'edit-spickle_venue'], true) ? 'spickle_profile_name' : $column;
}, 10, 2);

add_action('current_screen', function ($screen) {
    if (!in_array($screen->base, ['term', 'edit-tags'], true) ||
        !in_array($screen->taxonomy, ['spickle_artist', 'spickle_venue'], true)) return;
    // Retain core's existing slug and parent values on edits. Blank new slugs are
    // generated by WordPress. The show editor still uses its existing term picker.
    if ($screen->taxonomy === 'spickle_artist') {
        add_filter('gettext', function ($translation, $original, $domain) {
            return $domain === 'default' && $original === 'Description' ? 'Biography' : $translation;
        }, 10, 3);
    }
});

add_action('admin_enqueue_scripts', function () {
    $screen = get_current_screen();
    if ($screen->taxonomy !== 'spickle_venue' && strpos($screen->id, '_page_spickle-add-venue') === false) return;
    wp_enqueue_script('spickle-venue-pin', plugins_url('venue-pin.js', __FILE__), ['jquery'], SPICKLE_VERSION, true);
    wp_enqueue_style('spickle-venue-pin', plugins_url('venue-pin.css', __FILE__), [], SPICKLE_VERSION);
});
