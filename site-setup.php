<?php
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;

function home_profile() {
    $term = get_term((int) get_option('spickle_home_profile', 0));
    return $term instanceof \WP_Term && in_array($term->taxonomy, ['spickle_artist','spickle_venue'], true) ? $term : null;
}

add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=spickle_show', 'Site Setup', 'Site Setup', 'manage_options',
        'spickle-site-setup', __NAMESPACE__ . '\\site_setup');
});

function site_setup() {
    if (!current_user_can('manage_options')) wp_die('Administrator access required.', '', ['response'=>403]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('spickle_setup');
        $id = absint($_POST['home_profile'] ?? 0);
        $term = get_term($id);
        if (!$id || ($term instanceof \WP_Term && in_array($term->taxonomy, ['spickle_artist','spickle_venue'], true))) {
            update_option('spickle_home_profile', $id);
            echo '<div class="notice notice-success"><p>Site setup saved.</p></div>';
        }
    }
    $home = home_profile();
    ?>
    <div class="wrap"><h1>Site Setup</h1><form method="post">
    <?php wp_nonce_field('spickle_setup'); ?>
    <p><label for="sp-home"><strong>Whose schedule is this site for?</strong></label></p>
    <select name="home_profile" id="sp-home"><option value="0">Event Guide</option>
    <?php foreach (['spickle_venue' => 'Venue site', 'spickle_artist' => 'Performer site'] as $tax => $label): ?>
        <optgroup label="<?php echo esc_attr($label) ?>">
        <?php foreach (get_terms(['taxonomy' => $tax, 'hide_empty' => false]) as $term): ?>
            <option value="<?php echo (int)$term->term_id ?>" <?php selected($home ? $home->term_id : 0, $term->term_id); ?>><?php echo esc_html($label . ' — ' . $term->name) ?></option>
        <?php endforeach; ?></optgroup>
    <?php endforeach; ?></select>
    <p>Choose your venue or performer to feature its schedule and preselect it on new shows. Event Guide includes all shows and lets you choose the performers and venues for each one.</p>
    <p><a href="<?php echo esc_url(admin_url('edit.php?post_type=spickle_show&page=spickle-add-venue')) ?>">Add Venue</a> ·
    <a href="<?php echo esc_url(admin_url('edit.php?post_type=spickle_show&page=spickle-add-performer')) ?>">Add Performer</a></p>
    <?php submit_button('Save Site Setup'); ?></form></div>
    <?php
}

add_filter('wp_terms_checklist_args', function ($args, $post_id) {
    if (!$post_id || get_post_type($post_id) !== 'spickle_show' || get_post_status($post_id) !== 'auto-draft') return $args;
    $home = primary_profile(admin_mode());
    if ($home && ($args['taxonomy'] ?? '') === $home->taxonomy && !has_term('', $home->taxonomy, $post_id)) {
        $args['selected_cats'] = [$home->term_id];
    }
    return $args;
}, 10, 2);
