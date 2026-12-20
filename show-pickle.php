<?php
/**
 * Plugin Name: Show Pickle — Event Calendars & Scheduling for Venues and Performers
 * Plugin URI: https://pickleplugins.com/show-pickle/
 * Description: Create and manage event calendars, gig schedules and entertainment listings for musicians, bands, entertainers, restaurants, bars and venues.
 * Version: 0.9.8
 * License: GPL-2.0-or-later
 * Author: Ylice Golden
 * Author URI: https://ylice.me/
 * Requires at least: 6.5
 * Requires PHP: 7.4
 */
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;
define('SPICKLE_VERSION', '0.9.8');
require_once __DIR__ . '/public-links.php';
require_once __DIR__ . '/release.php';

require_once __DIR__ . '/events.php';
require_once __DIR__ . '/show-page.php';
require_once __DIR__ . '/operations.php';
require_once __DIR__ . '/manager.php';
require_once __DIR__ . '/month.php';
require_once __DIR__ . '/quick-edit.php';
require_once __DIR__ . '/site-setup.php';
require_once __DIR__ . '/administration.php';

require_once __DIR__ . '/layouts.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/profiles.php';
require_once __DIR__ . '/approved-profiles.php';
require_once __DIR__ . '/venue-admin.php';
require_once __DIR__ . '/profile-templates.php';
require_once __DIR__ . '/profile-pages.php';
require_once __DIR__ . '/performer-layout.php';
require_once __DIR__ . '/archives.php';
require_once __DIR__ . '/admin-design.php';

add_action('init', function () {
    register_post_type('spickle_show', [
        'labels' => ['name' => 'Show Pickle', 'singular_name' => 'Show', 'add_new_item' => 'Add show', 'edit_item' => 'Edit show'],
        'public' => false,
        'show_ui' => true,
        'menu_icon' => 'dashicons-calendar-alt',
        'supports' => ['title'],
        'map_meta_cap' => true,
    ]);
    foreach (['spickle_artist' => 'Performers', 'spickle_venue' => 'Venues'] as $taxonomy => $label) {
        register_taxonomy($taxonomy, 'spickle_show', [
            'labels' => profile_labels($label, $taxonomy === 'spickle_venue' ? 'Venue' : 'Performer'),
            'public' => false, 'show_ui' => true,
            'show_admin_column' => true, 'hierarchical' => true,
        ]);
    }
});

add_action('add_meta_boxes_spickle_show', function () {
    add_meta_box('spickle_details', 'Show details', __NAMESPACE__ . '\\details', 'spickle_show', 'normal', 'high');
});

function details($post) {
    $timestamp = get_post_meta($post->ID, '_spickle_start', true);
    $zone = get_post_meta($post->ID, '_spickle_zone', true) ?: ($post->post_status==='auto-draft' ? pref('general','zone','') : '') ?: wp_timezone_string();
    $timezone = new \DateTimeZone($zone);
    $start = $timestamp !== '' ? wp_date('Y-m-d\TH:i', (int) $timestamp, $timezone) : '';
    $end_timestamp = field($post->ID, 'end');
    if ($end_timestamp && field($post->ID,'all_day')) {
        $end_timestamp=(new \DateTimeImmutable('@'.$end_timestamp))->setTimezone($timezone)->modify('-1 day')->getTimestamp();
    }
    $end = $end_timestamp ? wp_date('Y-m-d\TH:i', (int) $end_timestamp, $timezone) : '';
    wp_nonce_field('spickle_edit_'.$post->ID, 'spickle_nonce');
    echo '<input type="hidden" name="sp_reviewed_sequence" value="'.(int)field($post->ID,'sequence').'">';
    ?>
    <p><label><span id="sp-start-label">Show date and local start time</span><br><input required type="datetime-local" name="spickle_start" style="width: 19rem; max-width: 100%; min-height: 44px; box-sizing: border-box;" value="<?php echo esc_attr($start); ?>"></label></p>
    <p><label><span id="sp-end-label">Show end date and time (optional)</span><br><input type="datetime-local" name="sp_end" style="width: 19rem; max-width: 100%; min-height: 44px; box-sizing: border-box;" value="<?php echo esc_attr($end) ?>"></label><br>For shows ending past midnight, choose the date the show ends. For all-day events, choose the last day of the event or leave it blank for one day.</p>
    <p><label><input type="checkbox" name="sp_all_day" <?php checked(field($post->ID,'all_day'),'1'); ?>> All-day event</label></p>
    <p><label>Venue time zone<br><select name="spickle_zone">
    <?php foreach (array_unique(array_merge([$zone], timezone_identifiers_list())) as $option) : ?>
        <option <?php selected($zone, $option); ?>><?php echo esc_html($option); ?></option>
    <?php endforeach; ?>
    </select></label></p>
    <p><label>Official show or ticket URL (optional)<br><input type="url" class="widefat" name="spickle_url" value="<?php echo esc_attr(get_post_meta($post->ID, '_spickle_url', true)); ?>"></label></p>
    <?php show_fields($post);
}

add_action('save_post_spickle_show', function ($id) {
    if (wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
    if (verified_show_form($id) !== 'editor') return;
    foreach (editor_values() as $key=>$value) update_post_meta($id, '_spickle_'.$key, wp_slash($value));
});

add_shortcode('show_pickle', __NAMESPACE__ . '\\render_schedule');
add_shortcode('show_pickle_ticker','__return_empty_string'); // Leave existing embeds blank if the add-on is absent.
function render_schedule($attributes,$hide_empty=false) {
    $defaults = ['performer' => '', 'venue' => '', 'preview' => '', 'layout' => '', 'period'=>'upcoming','from'=>'','to'=>'','limit'=>'','month'=>'','calendar'=>'yes','description'=>'yes','venue_info'=>'yes','performer_image'=>'no','venue_image'=>'no','color'=>'','font'=>'inherit','mode'=>''];
    $options=shortcode_atts(array_merge($defaults,array_intersect_key((array)get_option('spickle_display',[]),$defaults)),$attributes,'show_pickle');
    $home = home_profile();
    $main_schedule = $options['mode'] !== 'local' && $home && $options['performer'] === '' && $options['venue'] === '';
    if ($main_schedule) {
        $options[$home->taxonomy === 'spickle_artist' ? 'performer' : 'venue'] = $home->slug;
    }
    $filters = [];
    foreach (['performer' => 'spickle_artist', 'venue' => 'spickle_venue'] as $key => $taxonomy) {
        if ($options[$key] !== '') {
            $filters[] = ['taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => sanitize_title($options[$key]), 'include_children' => false];
        }
    }
    $preview = $options['preview'] === 'private';
    if ($preview && !current_user_can('read_private_posts')) {
        return '';
    }
    // Keep legacy inline links working even when new venue links open standalone pages.
    $inline_venues=pref('general','venue_links','page')==='inline';
    static $rendering_profile = false;
    $page = is_singular() ? get_permalink(get_queried_object_id()) : false;
    $slot = substr(md5(wp_json_encode(array_diff_key($options, ['layout' => true]))), 0, 12);
    if ($page && !$rendering_profile && ($_GET['sp_schedule'] ?? '') === $slot && isset($_GET['sp_detail'])) {
        $rendering_profile = true;
        try {
            $profile = render_profile(absint($_GET['sp_detail']), $preview, true);
            return '<p><a href="' . esc_url($page) . '">← Back to schedule</a></p>'
                . ($profile ?: '<p>This profile is unavailable.</p>');
        } finally {
            $rendering_profile = false;
        }
    }
    $layout = $options['layout'] ?: get_option('spickle_layout', 'agenda');
    if (!isset(schedule_layouts()[$layout])) $layout = 'agenda';
    $month = month_selection($options['month']);
    [$monthly,$layout]=apply_filters('spickle_period_layout',[$options['period']==='month',$layout],$layout);
    $groups=[];
    $query = new \WP_Query([
        'post_type'=>'spickle_show','post_status'=>$preview ? 'private' : 'publish','has_password'=>false,
        'posts_per_page'=>-1,'no_found_rows'=>true,'tax_query'=>$filters,'meta_key'=>'_spickle_start',
        'orderby'=>['meta_value_num'=>'ASC','ID'=>'ASC'],
    ]);
    $items = [];
    $displayed=[];
    foreach ($query->posts as $show) {
        if (!$preview && !public_booking($show->ID)) continue;
        $start=(int)field($show->ID,'start');
        $zone=event_zone($show->ID);
        $day=wp_date('Y-m-d',$start,$zone);
        if (!$preview && !$monthly && (($options['period']==='past') !== (performance_end($show->ID)<=time()))) continue;
        if ($monthly && substr($day,0,7)!==$month) continue;
        if ($preview && !$monthly && $options['period']==='upcoming' && performance_end($show->ID)<=time()) continue;
        if (($options['from'] && $day<$options['from']) || ($options['to'] && $day>$options['to'])) continue;
        $images='';
        $labels = [];
        $names = [];
        foreach (['spickle_artist', 'spickle_venue'] as $taxonomy) {
            $terms = get_the_terms($show, $taxonomy);
            if ($taxonomy==='spickle_venue' && $options['venue_info']==='no') {
                if (is_array($terms)) $names[$taxonomy]=implode(', ',wp_list_pluck($terms,'name'));
                continue;
            }
            if (is_array($terms) && $options[$taxonomy==='spickle_artist' ? 'performer_image' : 'venue_image']==='yes') {
                foreach ($terms as $term) {
                    $photo=esc_url(get_term_meta($term->term_id,'_spickle_image',true),['https','http']);
                    if ($photo) $images.='<img class="sp-show-image" src="'.$photo.'" alt="'.esc_attr($term->name).'" loading="lazy">';
                }
            }
            if ($terms && !is_wp_error($terms)) {
                $names[$taxonomy] = implode(', ', wp_list_pluck($terms, 'name'));
                $links = [];
                foreach ($terms as $term) {
                    $href = $page && ($taxonomy!=='spickle_venue' || $inline_venues || $preview) ? add_query_arg(['sp_schedule' => $rendering_profile ? sanitize_key($_GET['sp_schedule']) : $slot,
                        'sp_detail' => $term->term_id], $page) : profile_url($term, $preview);
                    if ($term->slug === $options[$taxonomy === 'spickle_artist' ? 'performer' : 'venue']) continue;
                    $links[] = '<a href="' . esc_url($href) . '">' . esc_html($term->name) . '</a>';
                }
                if ($links) $labels[] = implode(', ', $links);
            }
        }
        $start = (int) get_post_meta($show->ID, '_spickle_start', true);
        $zone = new \DateTimeZone(get_post_meta($show->ID, '_spickle_zone', true) ?: wp_timezone_string());
        $url = esc_url(get_post_meta($show->ID, '_spickle_url', true), ['http','https']);
        $title = esc_html($show->post_title);
        $derived_title = isset($names['spickle_artist'], $names['spickle_venue']) && $labels
            && wp_specialchars_decode($show->post_title, ENT_QUOTES) === html_entity_decode($names['spickle_artist'] . ' at ' . $names['spickle_venue'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $headline = $derived_title ? implode(' at ', $labels) : ($url ? '<a href="' . $url . '">' . $title . '</a>' : $title);
        if ($options['venue_info']==='no' && $show->post_title===profile_title($show->ID)) $headline=$labels ? implode(' · ',$labels) : esc_html($names['spickle_artist'] ?? 'Performer TBA');
        if ($derived_title) $labels = [];
        $status=booking($show->ID);
        if ($status==='tba' && empty($names['spickle_artist'])) $headline=esc_html(tba_label());
        $badge=$status==='confirmed' ? '' : '<span class="sp-status sp-'.esc_attr($status).'">'.esc_html(statuses()[$status]).'</span> ';
        $info=$images.$badge.'<strong>'.$headline.'</strong><div class="sp-show-meta">'.($preview ? esc_html(time_label($show->ID)) : '<a href="'.esc_url(show_url($show->ID)).'">'.esc_html(time_label($show->ID)).'</a>').($labels ? ' · '.implode(' · ',$labels) : '').'</div>';
        if ($options['description']!=='no' && field($show->ID,'description')) $info.='<p>'.nl2br(esc_html(field($show->ID,'description'))).'</p>';
        $items[]='<li><span class="sp-date"><time datetime="'.esc_attr($day).'">'.esc_html(wp_date(pref('general','date','D, M j'),$start,$zone)).'</time></span><div class="sp-show-info">'.$info.'</div></li>';
        $displayed[]=$show->ID;
        $groups[$day][]=$badge.'<strong>'.$headline.'</strong><div>'.($preview ? esc_html(time_label($show->ID)) : '<a href="'.esc_url(show_url($show->ID)).'">'.esc_html(time_label($show->ID)).'</a>').'</div>'.($labels ? '<div>'.implode(' · ',$labels).'</div>' : '');
        if ((int)$options['limit']>0 && count($items)>=(int)$options['limit']) break;
    }
    static $standalone_styles=false;
    $styles='';
    if (!did_action('wp_head') && !is_admin() && !$standalone_styles && empty($GLOBALS['spickle_render_term'])) {
        wp_enqueue_style('show-pickle-layouts',plugins_url('layouts.css',__FILE__),[],SPICKLE_VERSION);
        ob_start();
        wp_print_styles('show-pickle-layouts');
        $styles=ob_get_clean();
        $styles=apply_filters('spickle_standalone_styles',$styles);
        $standalone_styles=true;
    }
    $calendar=apply_filters('spickle_schedule_actions','',$options,$preview);
    $heading=$main_schedule ? '<h2><a href="'.esc_url(profile_url($home,$preview)).'">'.esc_html($home->name).'</a></h2>' : '';
    $font=in_array($options['font'],['serif','sans-serif','monospace'],true) ? $options['font'] : 'inherit';
    $style='font-family:'.$font.';color:'.(sanitize_hex_color($options['color']) ?: 'inherit');
    if ($hide_empty===true && !$items) return '';
    $list=$items ? '<ul class="show-pickle-schedule sp-layout-'.esc_attr($layout).'">'.implode('',$items).'</ul>' : '<p>No shows scheduled for this selection.</p>';
    if ($monthly && !has_filter('spickle_schedule_body')) $list='<h3>'.esc_html((new \DateTimeImmutable($month.'-01'))->format('F Y')).'</h3>'.$list;
    $list=apply_filters('spickle_schedule_body',$list,$layout,$groups,$month,$monthly);
    $assets=apply_filters('spickle_print_assets',null,$options,$layout);
    if ($assets===null) {
        wp_enqueue_script('spickle-agenda-print',plugins_url('agenda-print.js',__FILE__),[],SPICKLE_VERSION,true);
        $assets=['css'=>'','attributes'=>''];
    }
    $controls='<div class="sp-schedule-tools">'.$calendar.'<button type="button" class="sp-month-preview">Preview &amp; Print</button></div>';
    return $styles.$assets['css'].public_links('<section class="sp-schedule" data-sp-key="'.esc_attr($slot.'-'.$layout).'" style="'.esc_attr($style).'"'.$assets['attributes'].' data-print-month="'.esc_attr($monthly ? wp_date('F Y',strtotime($month.'-15 UTC'),new \DateTimeZone('UTC')) : '').'">'.$heading.($hide_empty === true && $options['performer'] !== '' ? '' : $controls).$list.$controls.((get_option('spickle_display',[])['credit'] ?? 'no')==='yes' ? '<small class="sp-credit">Managed by Show Pickle</small>' : '').'</section>');
}

