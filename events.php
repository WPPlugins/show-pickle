<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function statuses() {
    return ['confirmed'=>'Confirmed','tentative'=>'Tentative','tba'=>'TBA','canceled'=>'Canceled',
        'postponed'=>'Postponed','rescheduled'=>'Rescheduled','draft'=>'Draft'];
}
function tba_label() {
    $settings = (array)get_option('spickle_display', []);
    return trim((string)($settings['tba_label'] ?? '')) ?: 'Performer TBA';
}
function field($id, $key) {
    return get_post_meta($id, '_spickle_' . $key, true);
}
function booking($id) {
    return field($id,'status') ?: 'confirmed';
}
function public_booking($id, $feed = false) {
    $status = booking($id);
    if (!isset(statuses()[$status]) || in_array($status,['draft','tentative'],true)) return false;
    return $feed || !in_array($status,['canceled','postponed'],true) || !field($id,'hide_notice');
}
function local_time($value, $zone, $format = 'Y-m-d\TH:i') {
    $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);
    if (!$date || $date->format($format) !== $value) throw new \InvalidArgumentException('Enter a valid local date and time for the selected time zone.');
    return $date;
}
function show_fields($post) {
    $id = $post->ID;
    ?>
    <p><label>Booking status <select name="sp_status"><?php foreach (statuses() as $value=>$label): ?>
    <option value="<?php echo esc_attr($value) ?>" <?php selected($post->post_status==='auto-draft' ? pref('scheduling','status','confirmed') : booking($id),$value); ?>><?php echo esc_html($label) ?></option><?php endforeach; ?></select></label>
    <label><input type="checkbox" name="sp_hide" <?php checked($post->post_status==='auto-draft' ? pref('scheduling','hide','0') : field($id,'hide_notice'),'1'); ?>> Hide canceled or postponed notice from schedules</label></p>
    <p><label>Public description<textarea class="widefat" rows="3" name="sp_description"><?php echo esc_textarea(field($id,'description')) ?></textarea></label></p>
    <p><label>Private administrative notes<textarea class="widefat" rows="3" name="sp_notes"><?php echo esc_textarea(field($id,'notes')) ?></textarea></label></p>
    <?php if ($post->post_status !== 'auto-draft'): ?>
    <p><a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=spickle_show&page=spickle-series&show='.$id)) ?>">Repeat, duplicate or edit series</a></p>
    <?php endif;
}
function editor_values() {
    $input = wp_unslash($_POST);
    try {
        $zone = new \DateTimeZone(sanitize_text_field($input['spickle_zone'] ?? ''));
    } catch (\Exception $error) {
        throw new \InvalidArgumentException('Choose a valid venue time zone.');
    }
    $all = isset($input['sp_all_day']);
    if ($all) {
        $start=local_time(substr($input['spickle_start'] ?? '',0,10),$zone,'Y-m-d');
        $end=empty($input['sp_end']) ? null : local_time(substr($input['sp_end'],0,10),$zone,'Y-m-d')->modify('+1 day');
        if ($end && $end <= $start) throw new \InvalidArgumentException('Choose a last day on or after the first day.');
    } else {
        $start = local_time($input['spickle_start'] ?? '', $zone);
        $end = empty($input['sp_end']) ? null : local_time($input['sp_end'], $zone);
    }
    if ($end && $end <= $start) throw new \InvalidArgumentException('Choose an end after the start.');
    $status = $input['sp_status'] ?? 'confirmed';
    if (!isset(statuses()[$status])) throw new \InvalidArgumentException('Choose a booking status.');
    return ['zone'=>$zone->getName(),'start'=>$start->getTimestamp(),'end'=>$end ? $end->getTimestamp() : '',
        'all_day'=>$all ? '1' : '', 'status'=>$status,'hide_notice'=>isset($input['sp_hide']) ? '1' : '',
        'url'=>esc_url_raw($input['spickle_url'] ?? '', ['http','https']),
        'description'=>sanitize_textarea_field($input['sp_description'] ?? ''),'notes'=>sanitize_textarea_field($input['sp_notes'] ?? '')];
}
// Both WordPress forms submit post_ID. Only one form may authorize a save.
function verified_show_form($id) {
    if (!$id || wp_doing_cron() || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return '';
    if (isset($_POST['spickle_nonce'])) {
        if (isset($_POST['sp_quick_nonce']) || !is_string($_POST['spickle_nonce'])) return '';
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spickle_nonce'])), 'spickle_edit_'.$id)) return '';
        $form = 'editor';
    } elseif (isset($_POST['sp_quick_nonce'])) {
        if (!is_string($_POST['sp_quick_nonce'])) return '';
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sp_quick_nonce'])), 'sp_quick_edit')) return '';
        $form = 'quick';
    } else {
        return '';
    }
    $target = $_POST['post_ID'] ?? '';
    if (!is_scalar($target) || (string)$target !== (string)$id || !current_user_can('edit_post', $id)) return '';
    if (!isset($_POST['sp_reviewed_sequence']) || !is_string($_POST['sp_reviewed_sequence']) ||
        !ctype_digit($_POST['sp_reviewed_sequence'])) return '';
    return $form;
}
// Validate before WordPress changes the title, publication state, or terms.
add_filter('wp_insert_post_data', function($data,$post) {
    if ($data['post_type'] !== 'spickle_show' || verified_show_form((int)($post['ID'] ?? 0)) !== 'editor') return $data;
    try { $values = editor_values(); }
    catch (\Throwable $e) { wp_die(esc_html($e->getMessage()), 'Check show details', ['back_link'=>true]); }
    if ($values['status'] === 'draft') $data['post_status'] = 'draft';
    if ($values['status'] === 'tentative' && $data['post_status'] === 'publish') $data['post_status'] = 'private';
    return $data;
},10,2);
function event_zone($id) {
    return new \DateTimeZone(field($id,'zone') ?: wp_timezone_string());
}
function time_label($id, $format='', $timezone='') {
    if (field($id,'all_day')) return 'All day';
    $zone = event_zone($id);
    $start = (int)field($id,'start');
    $end = field($id,'end');
    $format=$format ?: pref('general','time','g:i a');
    $suffix=(($timezone ?: pref('general','public_zone','no'))==='yes') ? ' T' : '';
    if (!$end) return wp_date($format.$suffix,$start,$zone);
    $same_day = wp_date('Y-m-d',$start,$zone) === wp_date('Y-m-d',(int)$end,$zone);
    return wp_date($format,$start,$zone).' – '.wp_date(($same_day ? '' : 'M j, ').$format.$suffix,(int)$end,$zone);
}
add_action('save_post_spickle_show',function($id){
    // WordPress autosaves the author's own draft in place. The open scheduling form still refers to the last explicit save.
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE && get_post_status($id)==='draft') return;
    if (!wp_is_post_revision($id) && !wp_is_post_autosave($id)) update_post_meta($id,'_spickle_sequence',(int)field($id,'sequence')+1);
},99);

add_action('admin_enqueue_scripts',function($hook){
    if (!in_array($hook,['post-new.php','post.php'],true) || get_current_screen()->post_type!=='spickle_show') return;
    $minutes=(int)pref('general','duration',0);
    if ($hook==='post.php') $minutes=0;
    wp_enqueue_script('spickle-duration',plugins_url('duration.js',__FILE__),[], SPICKLE_VERSION,true);
    wp_localize_script('spickle-duration','spickleDuration',['minutes'=>$minutes]);
});
