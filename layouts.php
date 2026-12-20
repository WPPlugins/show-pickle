<?php
namespace Ylice\ShowPickle;

defined('ABSPATH') || exit;

function schedule_layouts() {
    return apply_filters('spickle_schedule_layouts', ['agenda' => 'Agenda', 'compact' => 'Compact List','cards'=>'Cards']);
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('show-pickle-layouts', plugins_url('layouts.css', __FILE__), [], SPICKLE_VERSION);
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ((get_current_screen()->post_type ?? '')==='spickle_show' || substr($hook, -strlen('_page_spickle-appearance')) === '_page_spickle-appearance') {
        wp_enqueue_script('spickle-working-calendar',plugins_url('admin-month.js',__FILE__),[],SPICKLE_VERSION,true);
        wp_enqueue_style('spickle-working-calendar',plugins_url('admin-month.css',__FILE__),[],SPICKLE_VERSION);
        wp_enqueue_style('show-pickle-layouts', plugins_url('layouts.css', __FILE__), [], SPICKLE_VERSION);
    }
});

add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=spickle_show', 'Schedule Appearance', 'Schedule Appearance',
        'manage_options', 'spickle-appearance', __NAMESPACE__ . '\\appearance_page');
});

function appearance_page() {
    if (!current_user_can('manage_options')) wp_die('Administrator access required.', '', ['response'=>403]);
    $flags=apply_filters('spickle_display_flags',['performer_image'=>'Performer images','venue_image'=>'Venue images','description'=>'Public descriptions','venue_info'=>'Venue information']);
    $layouts = schedule_layouts();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('spickle_appearance');
        $value = sanitize_key($_POST['layout'] ?? '');
        $from=sanitize_text_field(wp_unslash($_POST['from'] ?? ''));
        $to=sanitize_text_field(wp_unslash($_POST['to'] ?? ''));
        $valid_date=function($v){return $v==='' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]));};
        if (!$valid_date($from) || !$valid_date($to) || ($from && $to && $to<$from)) {
            echo '<div class="notice notice-error"><p>Choose a valid date range with the end on or after the start.</p></div>';
        } elseif (isset($layouts[$value])) {
            $settings=['tba_label'=>sanitize_text_field(wp_unslash($_POST['tba_label'] ?? '')), 'font'=>in_array($_POST['font'] ?? '', ['inherit','serif','sans-serif','monospace'],true) ? $_POST['font'] : 'inherit',
                'color'=>sanitize_hex_color($_POST['color'] ?? '') ?: '', 'limit'=>absint($_POST['limit'] ?? 0)];
            foreach (array_merge(array_keys($flags),['credit']) as $key) $settings[$key]=isset($_POST[$key]) ? 'yes' : 'no';
            $settings['from']=$from; $settings['to']=$to;
            update_option('spickle_display',array_merge((array)get_option('spickle_display',[]),$settings));
            update_option('spickle_layout', $value);
            echo '<div class="notice notice-success"><p>Schedule appearance saved.</p></div>';
        }
    }
    $settings=(array)get_option('spickle_display',[]);
    $default = get_option('spickle_layout', 'agenda');
    $details = ['agenda' => 'Dates in a column beside show details.',
        'cards' => 'A responsive grid with a bordered card for each show.',
        'compact' => 'A short row for each show. Useful for sidebars and busy calendars.'];
    $details=apply_filters('spickle_layout_notes',$details);
    ?>
    <div class="wrap"><?php if (($_GET['page'] ?? '')==='spickle-settings'): ?><h2>Schedule appearance</h2><?php else: ?><h1>Schedule appearance</h1><?php endif; ?><form method="post">
    <?php wp_nonce_field('spickle_appearance'); ?>
    <fieldset><legend><strong>Default schedule layout</strong></legend>
    <?php foreach ($layouts as $value => $label): ?>
    <p><label><input type="radio" name="layout" value="<?php echo esc_attr($value) ?>" <?php checked($default, $value); ?>>
    <strong><?php echo esc_html($label) ?></strong> — <?php echo esc_html($details[$value]) ?></label></p>
    <div class="sp-layout-example" aria-label="<?php echo esc_attr($label) ?> preview">
    <?php $sample=apply_filters('spickle_sample_layout',$value); if ($sample): ?>
    <ul class="show-pickle-schedule sp-layout-<?php echo esc_attr($sample) ?>">
        <li><span class="sp-date">Fri, Jun 4</span><div><strong>The Brine Line</strong><div>7 pm · Juniper Hall</div></div></li>
        <li><span class="sp-date">Sat, Jun 5</span><div><strong>Marigold Duo</strong><div>8 pm · Copper Room</div></div></li>
    </ul><?php endif; ?></div>
    <?php endforeach; ?></fieldset>
    <fieldset><legend><strong>Schedule defaults</strong></legend>
    <p><label>Wording for an unfilled performer slot <input name="tba_label" value="<?php echo esc_attr(tba_label()) ?>"></label></p>
    <p><label>Text and link color <input type="color" aria-label="Choose text and link color" value="<?php echo esc_attr(sanitize_hex_color($settings['color'] ?? '') ?: '#24583c') ?>" oninput="this.nextElementSibling.value=this.value"><input name="color" placeholder="Theme default or #225544" value="<?php echo esc_attr($settings['color'] ?? '') ?>"></label>
    <label>Typeface <select name="font"><?php option_list(['inherit'=>'Use website font','serif'=>'Serif','sans-serif'=>'Sans serif','monospace'=>'Monospace'],$settings['font'] ?? 'inherit'); ?></select></label>
    <label>Maximum shows <input type="number" min="0" name="limit" value="<?php echo absint($settings['limit'] ?? 0) ?>"> (0 for all)</label></p>
    <p><label>Display from <input type="date" name="from" value="<?php echo esc_attr($settings['from'] ?? '') ?>"></label> <label>Through <input type="date" name="to" value="<?php echo esc_attr($settings['to'] ?? '') ?>"></label> Leave blank for an open date range.</p>
    <?php foreach ($flags as $key=>$name): ?>
    <label><input type="checkbox" name="<?php echo esc_attr($key) ?>" <?php checked($settings[$key] ?? (strpos($key,'image')===false ? 'yes' : 'no'),'yes'); ?>> <?php echo esc_html($name) ?></label>
    <?php endforeach; ?><p><label><input type="checkbox" name="credit" <?php checked($settings['credit'] ?? 'no','yes'); ?>> Display “Managed by Show Pickle” beneath schedules</label></p></fieldset><?php submit_button('Save appearance'); ?></form>
    <p>To use a different layout on one page, add <code>layout="agenda"</code> or <code>layout="compact"</code> to its Show Pickle shortcode.</p></div>
    <?php
}
