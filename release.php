<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function performance_end($id) {
    $end = field($id,'end');
    if (is_numeric($end)) return (int)$end;
    $start = field($id,'start');
    if (!is_numeric($start)) return PHP_INT_MAX;
    // Keep a show without an advertised finish visible through its local date.
    return (new \DateTimeImmutable('@'.$start))->setTimezone(event_zone($id))->modify('tomorrow midnight')->getTimestamp();
}

add_action('init',function(){
    if (!wp_next_scheduled('spickle_daily_cleanup')) wp_schedule_event(time()+DAY_IN_SECONDS,'daily','spickle_daily_cleanup');
});
register_deactivation_hook(__DIR__.'/show-pickle.php',function(){ wp_clear_scheduled_hook('spickle_daily_cleanup'); });

add_action('spickle_daily_cleanup',__NAMESPACE__.'\\cleanup_expired');
function cleanup_expired() {
    global $wpdb;
    $cutoff=time()-2*DAY_IN_SECONDS;
    do_action('spickle_before_cleanup');
    $ids=get_posts(['post_type'=>'spickle_show','post_status'=>['publish','private','draft','pending','future'],
        'numberposts'=>-1,'fields'=>'ids','meta_key'=>'_spickle_start','meta_value'=>$cutoff,'meta_compare'=>'<=','meta_type'=>'NUMERIC']);
    foreach ($ids as $id) {
        if (false===$wpdb->query('START TRANSACTION')) return;
        try {
            lock_schedule_row();
            clean_post_cache($id);
            $show=get_post($id);
            if ($show && performance_end($id)<=$cutoff) {
                do_action('spickle_before_expired_delete',$show);
                if (!wp_delete_post($id,true)) throw new \RuntimeException();
            }
            if (false===$wpdb->query('COMMIT')) throw new \RuntimeException();
        } catch (\Throwable $error) {
            $wpdb->query('ROLLBACK');
            clean_post_cache($id);
            wp_cache_delete('spickle_feed_cancellations','options');
            return;
        }
    }
}

add_action('admin_init',function(){
    if (get_option('spickle_first_use')===false && current_user_can('manage_options')) add_option('spickle_first_use',time(),'','no');
});
add_action('admin_post_spickle_dismiss_review',function(){
    check_admin_referer('spickle_dismiss_review');
    if (!current_user_can('manage_options')) wp_die('Administrator access required.', '', ['response'=>403]);
    update_user_meta(get_current_user_id(),'spickle_review_dismissed',1);
    wp_safe_redirect(screen_url('overview')); exit;
});
add_action('spickle_overview_feedback',function(){
    $slug=apply_filters('spickle_official_directory_slug','');
    if (!$slug || !current_user_can('manage_options') || !wp_count_posts('spickle_show')->publish ||
        time()-(int)get_option('spickle_first_use',time())<14*DAY_IN_SECONDS || get_user_meta(get_current_user_id(),'spickle_review_dismissed',true)) return;
    echo '<p>How has Show Pickle worked for you? <a href="'.esc_url('https://wordpress.org/support/plugin/'.sanitize_title($slug).'/reviews/#new-post').'">Write an honest review</a></p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spickle_dismiss_review">';
    wp_nonce_field('spickle_dismiss_review');
    submit_button('Dismiss','secondary','submit',false);
    echo '</form>';
});
