<?php
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;

add_action('admin_enqueue_scripts', function () {
    $screen = get_current_screen();
    if (!in_array($screen->taxonomy, ['spickle_artist', 'spickle_venue'], true)
        && strpos($screen->id, '_page_spickle-add-') === false) return;
    wp_enqueue_media();
    wp_enqueue_script('spickle-profile-images', plugins_url('media.js', __FILE__), ['media-editor'], '0.2.6', true);
});

function profile_media_fields($values) {
    foreach (['logo' => 'logo', 'image' => 'photo'] as $key => $label) {
        $url = esc_url($values[$key] ?? '', ['https', 'http']);
        ?>
        <div class="spickle-media" style="margin:1em 0" data-label="<?php echo esc_attr($label) ?>">
            <strong><?php echo esc_html(ucfirst($label)) ?></strong><br>
            <input type="hidden" name="spickle_profile[<?php echo esc_attr($key) ?>]" value="<?php echo esc_url($url) ?>">
            <img <?php if ($url) echo 'src="' . esc_url($url) . '"'; else echo 'hidden'; ?> style="max-width:160px;max-height:100px" alt="<?php echo esc_attr(ucfirst($label) . ' preview') ?>">
            <button type="button" class="button spickle-choose">Upload <?php echo esc_html($label) ?></button>
            <button type="button" class="button-link spickle-remove" <?php echo $url ? '' : 'hidden' ?>>Remove <?php echo esc_html($label) ?></button>
        </div>
        <?php
    }
}
