<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

add_filter('manage_spickle_show_posts_columns',function($columns){
    return array_slice($columns,0,2,true)+['sp_time'=>'Show date and time','sp_booking'=>'Booking status']+$columns;
});
add_action('manage_spickle_show_posts_custom_column',function($column,$id){
    if ($column==='sp_booking') echo '<span class="sp-status sp-'.esc_attr(booking($id)).'" data-sequence="'.(int)field($id,'sequence').'" data-booking="'.esc_attr(booking($id)).'">'.esc_html(statuses()[booking($id)]).'</span>';
    if ($column==='sp_time' && field($id,'start')!=='') {
        $stamp=(int)field($id,'start'); $zone=event_zone($id);
        echo '<time datetime="'.esc_attr(wp_date('Y-m-d\TH:i',$stamp,$zone)).'">'.esc_html(wp_date('D, M j, Y',$stamp,$zone).' · '.time_label($id)).'</time>';
    }
},10,2);
add_action('quick_edit_custom_box',function($column,$type){
    if ($column!=='sp_time' || $type!=='spickle_show') return;
    wp_nonce_field('sp_quick_edit','sp_quick_nonce',false);
    ?><fieldset class="inline-edit-col-right"><div class="inline-edit-col"><h4>Show details</h4><input type="hidden" name="sp_reviewed_sequence">
    <label>Local show time <input type="datetime-local" name="sp_quick_time"></label>
    <label>Booking status <select name="sp_quick_status"><?php option_list(statuses()); ?></select></label>
    </div></fieldset><?php
},10,2);
add_action('admin_enqueue_scripts',static function($hook){
    if ($hook==='edit.php' && get_current_screen()->post_type==='spickle_show') {
        wp_enqueue_script('spickle-quick-edit',plugins_url('quick-edit.js',__FILE__),['inline-edit-post'],SPICKLE_VERSION,true);
    }
});
function quick_values($id) {
    if (verified_show_form($id) !== 'quick') return null;
    $status=sanitize_key(wp_unslash($_POST['sp_quick_status'] ?? ''));
    if (!isset(statuses()[$status])) throw new \InvalidArgumentException('Choose a booking status.');
    $date=local_time(sanitize_text_field(wp_unslash($_POST['sp_quick_time'] ?? '')),event_zone($id));
    return [$date,$status];
}
add_filter('wp_insert_post_data',function($data,$attrs){
    if ($data['post_type']!=='spickle_show' || empty($attrs['ID'])) return $data;
    try {$values=quick_values($attrs['ID']);} catch (\Throwable $e) {wp_die(esc_html($e->getMessage()));}
    if (!$values) return $data;
    if ($values[1]==='draft') $data['post_status']='draft';
    if ($values[1]==='tentative' && $data['post_status']==='publish') $data['post_status']='private';
    return $data;
},12,2);
add_action('save_post_spickle_show',function($id){
    if (wp_is_post_autosave($id) || wp_is_post_revision($id)) return;
    $values=quick_values($id);
    if (!$values) return;
    update_post_meta($id,'_spickle_status',$values[1]);
    move_time($id,$values[0],false);
});

// Hold the manager's row lock until WordPress finishes saving the reviewed form.
// Register only for a submitted Show Pickle editor. Programmatic updates keep their caller's transaction.
add_filter('wp_insert_post_data',function($data,$attrs){
    $id=(int)($attrs['ID'] ?? 0);
    if ($data['post_type'] !== 'spickle_show' || verified_show_form($id) === '') return $data;
    global $wpdb;
    static $saving=[];
    if (isset($saving[$id])) return $data;
    $expected=wp_unslash($_POST['sp_reviewed_sequence']);
    if (!is_string($expected) || !ctype_digit($expected)) wp_die('Reload the show before saving.');
    if (false===$wpdb->query('START TRANSACTION')) wp_die('Unable to start this update. Please retry.');
    try {
        lock_schedule_row();
        $sequence=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key='_spickle_sequence' LIMIT 1",$id));
        if ($wpdb->last_error || (int)$expected!==(int)$sequence) throw new \RuntimeException('This show changed since you opened it. Reload the show and review its current details before saving.');
    } catch (\Throwable $e) {
        $wpdb->query('ROLLBACK');
        wp_die(esc_html($e->getMessage()),'Check show changes',['back_link'=>true,'response'=>409]);
    }
    $saving[$id]=true;
    $finish=function($saved) use ($id,&$saving,&$finish,$wpdb){
        if ((int)$saved!==$id) return;
        remove_action('wp_after_insert_post',$finish,PHP_INT_MAX);
        unset($saving[$id]);
        if (false===$wpdb->query('COMMIT')) {
            $wpdb->query('ROLLBACK');
            clean_post_cache($id);
            wp_die('The show update could not be confirmed. Reload it before retrying.');
        }
    };
    add_action('wp_after_insert_post',$finish,PHP_INT_MAX);
    return $data;
},99,2);
