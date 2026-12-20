<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

// Replace only the untouched performer block group. Leave custom designs in the editor's control.
add_filter('pre_render_block', static function ($result, $block) {
    if ($result !== null || is_admin() || ($block['blockName'] ?? '') !== 'core/group'
        || ($block['innerBlocks'][1]['attrs']['field'] ?? '') !== 'image') return $result;
    $term = $GLOBALS['spickle_render_term'] ?? individual_profile_term(get_the_ID());
    if (!$term || $term->taxonomy !== 'spickle_artist') return $result;
    $original = parse_blocks(default_template('spickle_artist'))[0];
    if ($block != $original) return $result;

    $fields = [];
    foreach ($original['innerBlocks'] as $part) {
        $children = $part['blockName'] === 'core/group' ? $part['innerBlocks'] : [$part];
        foreach ($children as $child) {
            $key = $child['attrs']['field'];
            if (in_array($key, ['description','website','listen'], true)) $child['attrs']['visibility']='no';
            $fields[$key] = render_block($child);
        }
    }
    $details = '';
    foreach ($fields as $key=>$html) {
        if (!$html || in_array($key, ['image','name','schedule','brand'], true)) continue;
        $details .= '<div class="sp-artist-'.esc_attr($key).'">'.$html.'</div>';
    }
    $photo = !empty($fields['image']) ? '<div class="sp-artist-photo">'.$fields['image'].'</div>' : '';
    $details = $details ? '<div class="sp-artist-details">'.$details.'</div>' : '';
    $schedule = !empty($fields['schedule']) ? '<div class="sp-artist-dates">'.$fields['schedule'].'</div>' : '';
    return '<div class="sp-artist-page">'.$fields['name'].'<div class="sp-artist-body">'.$photo.$details.'</div>'.$schedule.'</div>';
}, 10, 2);

add_action('wp_enqueue_scripts', static function () {
    if (isset($_GET['sp_profile']) || isset($_GET['sp_template_preview']) ||
        (is_page() && get_post_meta(get_queried_object_id(), '_spickle_tax', true)==='spickle_artist')) {
        wp_enqueue_style('spickle-performer-layout', plugins_url('performer-layout.css', __FILE__), [], SPICKLE_VERSION);
    }
}, 30);
