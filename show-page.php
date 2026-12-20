<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function show_url($id) {
    return add_query_arg('sp_show',(int)$id,home_url('/'));
}

function public_event_data($id) {
    $show=get_post($id);
    if (!$id || !$show || $show->post_type!=='spickle_show' || $show->post_status!=='publish' ||
        $show->post_password!=='' || !public_booking($id) || !is_numeric(field($id,'start')) || performance_end($id)<=time()) return [];
    $status=booking($id);
    $schema_status=['canceled'=>'EventCancelled','postponed'=>'EventPostponed','rescheduled'=>'EventRescheduled'];
    $zone=event_zone($id);
    $all_day=field($id,'all_day');
    $format=$all_day ? 'Y-m-d' : DATE_ATOM;
    $data=['@context'=>'https://schema.org','@type'=>'Event','@id'=>show_url($id).'#event','url'=>show_url($id),
        'name'=>$show->post_title,'startDate'=>wp_date($format,(int)field($id,'start'),$zone),
        'eventStatus'=>'https://schema.org/'.($schema_status[$status] ?? 'EventScheduled')];
    if (field($id,'end')) $data['endDate']=wp_date($format,(int)field($id,'end')-($all_day ? 1 : 0),$zone);
    if ($status==='rescheduled' && field($id,'previous_start')) $data['previousStartDate']=field($id,'previous_start');
    if (field($id,'description')) $data['description']=field($id,'description');
    foreach (['spickle_artist'=>'performer','spickle_venue'=>'location'] as $tax=>$key) {
        $terms=get_the_terms($id,$tax);
        foreach (is_array($terms) ? $terms : [] as $term) {
            $item=['name'=>$term->name,'url'=>profile_url($term)];
            // Performer type is unknown for older profiles (a person or a group).
            if ($key==='location') {
                $item['@type']='Place';
                $address=get_term_meta($term->term_id,'_spickle_address',true);
                if ($address) $item['address']=$address;
            }
            $photo=get_term_meta($term->term_id,'_spickle_image',true);
            if ($photo) $data['image'][]=$photo;
            $data[$key][]=$item;
        }
    }
    return $data;
}

add_action('update_post_meta',function($meta,$id,$key,$value){
    if ($key!=='_spickle_start' || get_post_type($id)!=='spickle_show') return;
    $old=field($id,'start');
    if (is_numeric($old) && (int)$old!==(int)$value) update_post_meta($id,'_spickle_previous_start',
        wp_date(field($id,'all_day') ? 'Y-m-d' : DATE_ATOM,(int)$old,event_zone($id)));
},10,4);

add_action('template_redirect',function(){
    if (!isset($_GET['sp_show'])) return;
    $id=absint($_GET['sp_show']);
    $event=public_event_data($id);
    if (!$event) wp_die('This show is unavailable.','Show Pickle',['response'=>404]);
    status_header(200);
    nocache_headers();
    remove_action('wp_head','rel_canonical');
    add_filter('pre_get_document_title',static function() use ($event) {
        return esc_html($event['name'].' · '.get_bloginfo('name'));
    });
    add_action('wp_head',static function() use ($event) {
        ?>
    <link rel="canonical" href="<?php echo esc_url($event['url']) ?>">
    <script type="application/ld+json"><?php echo wp_json_encode($event,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script>
        <?php
    });
    ob_start();
    ?><article class="sp-show-page" style="max-width:46rem;margin:3rem auto;padding:0 1.25rem">
    <h1><?php echo esc_html($event['name']) ?></h1>
    <p><strong><?php echo esc_html(statuses()[booking($id)]) ?></strong> · <?php echo esc_html(wp_date('l, F j, Y',(int)field($id,'start'),event_zone($id)).' · '.time_label($id)) ?></p>
    <?php foreach (array_merge($event['performer'] ?? [],$event['location'] ?? []) as $profile): ?>
    <p><a href="<?php echo esc_url($profile['url']) ?>"><?php echo esc_html($profile['name']) ?></a> <?php echo esc_html($profile['address'] ?? '') ?></p>
    <?php endforeach; echo wp_kses_post(wpautop(esc_html($event['description'] ?? '')));
    if (!empty($event['previousStartDate'])) echo '<p>Previously scheduled for '.esc_html($event['previousStartDate']).'</p>';
    if (field($id,'url')) echo '<p><a href="'.esc_url(field($id,'url')).'">Official show or ticket information</a></p>';
    do_action('spickle_show_downloads',$id);
    ?></article><?php
    theme_detail_page($event['name'],ob_get_clean());
},0);
