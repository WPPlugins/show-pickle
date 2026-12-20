<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function product_admin_screen($screen) {
    if (!$screen) return false;
    if ($screen->taxonomy) return isset(profile_types()[$screen->taxonomy]);
    return in_array($screen->post_type, ['spickle_show','spickle_template'], true)
        || strpos($screen->id, 'spickle_show_page_') === 0;
}

add_filter('admin_body_class', function ($classes) {
    return product_admin_screen(get_current_screen()) ? $classes.' pp-admin spickle-admin' : $classes;
});

add_action('admin_enqueue_scripts', function () {
    $screen=get_current_screen();
    if (!product_admin_screen($screen)) return;
    wp_enqueue_style('pickle-plugins-admin', plugins_url('pickle-admin.css', __FILE__), [], SPICKLE_VERSION);
    wp_enqueue_style('show-pickle-admin', plugins_url('show-admin.css', __FILE__), ['pickle-plugins-admin','dashicons'], SPICKLE_VERSION);
    if (isset(profile_types()[$screen->taxonomy]) && in_array($screen->base,['term','edit-tags'],true)) {
        wp_add_inline_style('show-pickle-admin','.term-slug-wrap,.term-parent-wrap{display:none}');
        if ($screen->base==='edit-tags' && !template_ready($screen->taxonomy)) {
            wp_add_inline_style('show-pickle-admin','#col-left{display:none}#col-right{width:100%;float:none}');
        }
    }
});

function welcome_mode_cards($selected) {
    $cards = [
        'performer' => ['microphone', "I'm a musician, band, magician, comedian or other entertainer promoting my own appearances."],
        'venue' => ['store', "I'm promoting entertainment at my restaurant, bar, club or other venue and showcasing the talent appearing here."],
        'local' => ['tickets-alt', "I'm publishing entertainment listings featuring multiple performers and venues."],
    ];
    ?>
    <fieldset class="pp-mode-picker" aria-describedby="sp-mode-help">
        <legend>How will you use Show Pickle?</legend>
        <div class="pp-choice-grid">
            <?php foreach ($cards as $key => [$icon,$description]): ?>
                <label class="pp-choice">
                    <input type="radio" name="operating_mode" value="<?php echo esc_attr($key) ?>" required <?php checked($selected,$key); ?>>
                    <span aria-hidden="true" class="pp-choice-icon dashicons dashicons-<?php echo esc_attr($icon) ?>"></span>
                    <strong><?php echo esc_html(mode_names()[$key]) ?></strong>
                    <span><?php echo esc_html($description) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p id="sp-mode-help">Your selection helps Show Pickle tailor the setup process to your needs.</p>
    </fieldset>
    <?php
}

add_action('admin_footer', function () {
 if (!product_admin_screen(get_current_screen())) return;
 $feedback = add_query_arg(['plugin'=>'Show Pickle','version'=>SPICKLE_VERSION,'wp'=>get_bloginfo('version'),'php'=>PHP_VERSION], 'https://pickleplugins.com/product-feedback/');
 echo '<p class="description"><a target="_blank" rel="noopener noreferrer" href="'.esc_url(add_query_arg('type','bug',$feedback)).'">Report a Bug</a> | <a target="_blank" rel="noopener noreferrer" href="'.esc_url(add_query_arg('type','improvement',$feedback)).'">Suggest an Improvement</a></p>';
});
