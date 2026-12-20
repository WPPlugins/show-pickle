<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

add_action('admin_menu', function() {
    add_submenu_page('edit.php?post_type=spickle_show','Manage shows','Schedule manager','edit_posts','spickle-series',__NAMESPACE__.'\\manager');
});
function manager_url($args=[]) {
    return add_query_arg($args,admin_url('edit.php?post_type=spickle_show&page=spickle-series'));
}
function option_list($values,$current='') {
    foreach ($values as $value=>$label) printf('<option value="%s" %s>%s</option>',esc_attr($value),selected($value,$current,false),esc_html($label));
}
function manager() {
    $id = absint($_GET['show'] ?? 0);
    echo '<div class="wrap"><h1>Schedule manager</h1>';
    if (isset($_GET['changed'])) printf('<div class="notice notice-success"><p>%d show records processed.</p></div>',absint($_GET['changed']));
    if ($id) {
        if (get_post_type($id)!=='spickle_show' || !current_user_can('edit_post',$id)) wp_die('Show unavailable.');
        $start = wp_date('Y-m-d\TH:i',(int)field($id,'start'),event_zone($id));
        ?>
        <p><a href="<?php echo esc_url(manager_url()) ?>">← All shows</a></p><h2><?php echo esc_html(get_the_title($id)) ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')) ?>">
        <?php action_fields(); ?><input type="hidden" name="source" value="<?php echo esc_attr($id) ?>">
        <p><label>Action <select name="operation"><?php option_list(['duplicate'=>'Duplicate once as draft','dates'=>'Duplicate on selected dates','future'=>'Repeat or change this and future occurrences','all'=>'Set dates for the entire series','end'=>'End series from this occurrence']); ?></select></label></p>
        <p><label>Duplicate dates (YYYY-MM-DD, separated by commas or spaces)<br><textarea name="dates" rows="2" class="large-text"></textarea></label></p>
        <fieldset><legend><strong>Repeat pattern</strong></legend><p><label>First affected local date and time <input type="datetime-local" name="anchor" value="<?php echo esc_attr($start) ?>"></label></p>
        <label>Frequency <select name="frequency"><?php option_list(['weekly'=>'Weekly','biweekly'=>'Biweekly','daily'=>'Daily','monthly'=>'Monthly on the same date','ordinal'=>'Monthly on the same numbered weekday'],pref('scheduling','frequency','weekly')); ?></select></label>
        <label>Repeat every <input type="number" name="interval" min="1" max="365" value="1" class="small-text"> interval(s)</label>
        <p>Weekly repeat days <?php foreach ([1=>'Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $i=>$label): ?><label><input type="checkbox" name="days[]" value="<?php echo esc_attr($i) ?>"> <?php echo esc_attr($label) ?></label> <?php endforeach; ?></p>
        <label>Through <input type="date" name="until"></label> <label>Maximum occurrences <input class="small-text" type="number" min="1" max="500" name="count"></label><p>Leave both fields blank to generate up to one year. Each operation supports up to 500 dates over at most 100 years. To extend the series later, start from its last occurrence and choose this and future occurrences.</p></fieldset>
        <details><summary>Apply details from this show to the affected series dates</summary>
        <?php foreach (['artist'=>'Performers','venue'=>'Venues','status'=>'Booking status','description'=>'Public description','notes'=>'Private notes','url'=>'Show link','hide_notice'=>'Cancellation display'] as $key=>$label): ?>
        <label><input type="checkbox" name="apply[]" value="<?php echo esc_attr($key) ?>"> <?php echo esc_html($label) ?></label> <?php endforeach; ?></details>
        <p>Entire-series edits start at the first occurrence. Shortening or ending a series cancels excess future dates. Copies retain their booking details.</p>
        <?php submit_button('Apply to schedule'); ?></form></div><?php
        return;
    }
    $search = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
    $sort = sanitize_key($_GET['sort'] ?? 'date');
    $status = sanitize_key($_GET['booking'] ?? '');
    $range = sanitize_key($_GET['period'] ?? '');
    $from = sanitize_text_field($_GET['from'] ?? ''); $to = sanitize_text_field($_GET['to'] ?? '');
    ?>
    <form method="get"><input type="hidden" name="page" value="spickle-series"><input type="hidden" name="post_type" value="spickle_show">
    <label>Search <input type="search" name="q" value="<?php echo esc_attr($search) ?>" placeholder="Show, performer or venue"></label>
    <select aria-label="Booking status" name="booking"><?php option_list([''=>'All statuses']+statuses(),$status); ?></select>
    <select aria-label="Show period" name="period"><?php option_list([''=>'All dates','future'=>'Upcoming','past'=>'Past'],$range); ?></select>
    <label>From <input type="date" name="from" value="<?php echo esc_attr($from) ?>"></label> <label>Through <input type="date" name="to" value="<?php echo esc_attr($to) ?>"></label>
    <label>Sort by <select name="sort"><?php option_list(['date'=>'Date','artist'=>'Performer','venue'=>'Venue','status'=>'Status'],$sort); ?></select></label>
    <button class="button">Filter</button></form>
    <?php
    $rows=[];
    $groups=[];
    foreach (get_posts(['post_type'=>'spickle_show','post_status'=>['publish','draft','private','pending','future'],'numberposts'=>-1,'meta_key'=>'_spickle_start','orderby'=>'meta_value_num','order'=>'ASC']) as $post) {
        $id=$post->ID;
        if (!current_user_can('edit_post',$id)) continue;
        $time=(int)field($id,'start');
        $day=wp_date('Y-m-d',$time,event_zone($id));
        $booking=booking($id);
        if (($status && $status!==$booking) || ($from && $day<$from) || ($to && $day>$to) || ($range==='future' && $time<time()) || ($range==='past' && $time>=time())) continue;
        $row=['date'=>$day,'time'=>$time,'title'=>$post->post_title,'status'=>$booking,'id'=>$id];
        foreach (['artist','venue'] as $key) {
            $terms=get_the_terms($id,'spickle_'.$key);
            $row[$key]=is_array($terms) ? implode(', ',wp_list_pluck($terms,'name')) : '';
        }
        if ($search && stripos(implode(' ',[$row['title'],$row['artist'],$row['venue']]),$search)===false) continue;
        $rows[]=$row;
        $groups[$day][]='<a href="'.esc_url(get_edit_post_link($id)).'">'.esc_html($post->post_title).'</a> · '.esc_html(time_label($id).' · '.statuses()[$booking]);
    }
    if (in_array($sort,['artist','venue','status'],true)) usort($rows, function($a,$b) use ($sort){return strnatcasecmp($a[$sort],$b[$sort]) ?: ($a['time'] <=> $b['time']);});
    echo '<details><summary>Full-month calendar</summary>'.month_view($groups,month_selection()).'</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields by context and returns interactive markup including form controls.
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')) ?>">
    <?php action_fields(); ?>
    <p><label>Selected shows <select name="operation"><?php option_list(['bulk'=>'Update fields below','cancel'=>'Cancel shows','trash'=>'Move to Trash']); ?></select></label>
    <select aria-label="New status" name="status"><?php option_list([''=>'Keep status']+statuses()); ?></select>
    <label>New date <input type="date" name="date"></label> <label>Local time <input type="time" name="clock"></label>
    <?php foreach (['artist'=>'Performer','venue'=>'Venue'] as $key=>$name): ?>
    <label><?php echo esc_attr($name) ?> <input list="sp-list-<?php echo esc_attr($key) ?>" name="<?php echo esc_attr($key) ?>" placeholder="Keep current"></label>
    <datalist id="sp-list-<?php echo esc_attr($key) ?>"><?php foreach (get_terms(['taxonomy'=>'spickle_'.$key,'hide_empty'=>false]) as $term): ?><option value="<?php echo esc_attr($term->slug) ?>"><?php echo esc_html($term->name) ?></option><?php endforeach; ?></datalist>
    <?php endforeach; ?> <button class="button button-primary">Apply selection</button></p>
    <div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th><input aria-label="Select all filtered shows" type="checkbox" onclick="this.form.querySelectorAll('[name=&quot;ids[]&quot;]').forEach(el=>el.checked=this.checked)"></th>
    <th>Date and time</th><th>Show</th><th>Performer</th><th>Venue</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $row): $id=$row['id']; ?><tr><td><input type="checkbox" aria-label="<?php echo esc_attr('Select '.$row['title']) ?>" name="ids[]" value="<?php echo esc_attr($id) ?>"></td>
    <td><?php echo esc_html($row['date'].' · '.time_label($id)) ?></td><td><a href="<?php echo esc_url(get_edit_post_link($id)) ?>"><?php echo esc_html($row['title']) ?></a><br><a href="<?php echo esc_url(manager_url(['show'=>$id])) ?>">Repeat or duplicate</a></td>
    <td><?php echo esc_html($row['artist']) ?></td><td><?php echo esc_html($row['venue']) ?></td><td><strong class="sp-status sp-<?php echo esc_attr($row['status']) ?>"><?php echo esc_html(statuses()[$row['status']]) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div></form></div><?php
}
function action_fields() {
    wp_nonce_field('spickle_manage');
    echo '<input type="hidden" name="action" value="spickle_manage"><input type="hidden" name="request_id" value="'.esc_attr(wp_generate_uuid4()).'">';
}
function profile_title($id) {
    $parts=[];
    foreach (['artist','venue'] as $key) {
        $names=wp_get_object_terms($id,'spickle_'.$key,['fields'=>'names']);
        $parts[]=is_array($names) && $names ? implode(', ',$names) : ($key==='artist' ? 'Performer TBA' : '');
    }
    return $parts[0].($parts[1] ? ' at '.$parts[1] : '');
}
// Capture titles while the old term names and relationships are still available.
add_action('init',static function(){
    $matches=[];
    $capture=static function($term_id,$taxonomy) use (&$matches){
        if (!isset(profile_types()[$taxonomy])) return;
        $ids=get_objects_in_term($term_id,$taxonomy);
        if (is_wp_error($ids)) return;
        foreach ($ids as $id) {
            if (get_post_type($id)!=='spickle_show') continue;
            $old=get_post_field('post_title',$id,'raw');
            if ($old===profile_title($id)) $matches[$taxonomy][$term_id][$id]=$old;
        }
    };
    $refresh=static function($term_id,$tt_id,$taxonomy) use (&$matches){
        $titles=$matches[$taxonomy][$term_id]??[];
        unset($matches[$taxonomy][$term_id]);
        foreach ($titles as $id=>$old) {
            $new=profile_title($id);
            if ($new!==$old && get_post_field('post_title',$id,'raw')===$old) {
                checked_post(wp_update_post(wp_slash(['ID'=>$id,'post_title'=>$new]),true));
            }
        }
    };
    add_action('edit_terms',$capture,10,2);
    add_action('pre_delete_term',$capture,10,2);
    add_action('edited_term',$refresh,10,3);
    add_action('delete_term',$refresh,10,3);
});
function assign_profiles($id,$assign) {
    if (!$assign) return;
    $old=profile_title($id);
    foreach ($assign as $key=>$ids) {
        $tax='spickle_'.$key;
        if (!current_user_can(get_taxonomy($tax)->cap->assign_terms) || is_wp_error(wp_set_object_terms($id,$ids,$tax))) throw new \RuntimeException('Could not assign the profile.');
    }
    if (get_post_field('post_title',$id,'raw')===$old) checked_post(wp_update_post(wp_slash(['ID'=>$id,'post_title'=>profile_title($id)]),true));
}
function bulk_update($ids,$input) {
    $op=$input['operation'];
    if (!in_array($op,['bulk','cancel','trash'],true) || !$ids) throw new \InvalidArgumentException('Select shows and an action.');
    foreach ($ids as $id) {
        if (get_post_type($id)!=='spickle_show' || !current_user_can('edit_post',$id)) throw new \RuntimeException('Show unavailable.');
        if ($op==='trash') {
            if (!EMPTY_TRASH_DAYS || !current_user_can('delete_post',$id) || !wp_trash_post($id)) throw new \RuntimeException('Could not move show to Trash.');
            continue;
        }
        $status=$op==='cancel' ? 'canceled' : ($input['status'] ?? '');
        if ($status) {
            if (!isset(statuses()[$status])) throw new \InvalidArgumentException('Invalid status.');
            update_post_meta($id,'_spickle_status',$status);
            $post=['ID'=>$id];
            if ($status==='draft') $post['post_status']='draft';
            if ($status==='tentative' && get_post_status($id)==='publish') $post['post_status']='private';
            checked_post(wp_update_post($post,true));
        }
        if ($op==='cancel') continue;
        $assign=[];
        foreach (['artist','venue'] as $key) {
            if (empty($input[$key]) && !($key==='artist' && $status==='tba')) continue;
            $terms=[];
            if (!empty($input[$key])) {
                $term=get_term_by('slug',sanitize_title($input[$key]),'spickle_'.$key);
                if (!$term) throw new \InvalidArgumentException('Choose a listed profile.');
                $terms[]=(int)$term->term_id;
            }
            $assign[$key]=$terms;
        }
        assign_profiles($id,$assign);
        $zone=event_zone($id); $time=(int)field($id,'start');
        if (!empty($input['date']) || !empty($input['clock'])) move_time($id,local_time((($input['date'] ?? '') ?: wp_date('Y-m-d',$time,$zone)).'T'.(($input['clock'] ?? '') ?: wp_date('H:i',$time,$zone)),$zone));
        else checked_post(wp_update_post(['ID'=>$id],true));
    }
    return count($ids);
}
// Review the current membership and revision of every selected show.
function schedule_revision($source,$ids) {
    global $wpdb;
    $ids=$source ? series_members($source) : $ids;
    if (!$ids) throw new \InvalidArgumentException('Select at least one show before applying changes.');
    $versions=[];
    foreach ($ids as $id) {
        if (get_post_type($id)!=='spickle_show' || !current_user_can('edit_post',$id)) throw new \RuntimeException('You cannot edit one of the selected shows.');
        // The database is authoritative even when another request has populated an object cache.
        $versions[$id]=(int)$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key='_spickle_sequence' LIMIT 1",$id));
        if ($wpdb->last_error) throw new \RuntimeException('Could not verify the current show revision.');
    }
    ksort($versions);
    return hash('sha256',wp_json_encode($versions));
}
add_action('admin_post_spickle_manage',function(){
    check_admin_referer('spickle_manage');
    if (!current_user_can('edit_posts')) wp_die('Permission required.');
    $input=wp_unslash($_POST);
    $id=absint($input['source'] ?? 0);
    if ($id && (get_post_type($id)!=='spickle_show' || !current_user_can('edit_post',$id))) wp_die('Show unavailable.');
    $ids=array_unique(array_map('absint',(array)($input['ids'] ?? [])));
    if (empty($input['confirmed'])) {
        try { $input['review_revision']=schedule_revision($id,$ids); }
        catch (\Throwable $e) { wp_die(esc_html($e->getMessage()),'Review schedule selection',['back_link'=>true]); }
        echo '<!doctype html><html '; language_attributes(); echo '><head><meta charset="'.esc_attr(get_bloginfo('charset')).'"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Confirm schedule changes</title>';
        foreach (['pickle-admin','show-admin'] as $sheet) {
            wp_enqueue_style('spickle-review-'.$sheet,plugins_url($sheet.'.css',__FILE__),[],SPICKLE_VERSION);
            wp_print_styles('spickle-review-'.$sheet);
        }
        echo '</head><body class="pp-admin spickle-admin"><main class="pp-review"><h1>Confirm schedule changes</h1><p>'.esc_html(ucfirst($input['operation']).' · '.($id ? get_the_title($id) : count($ids).' selected shows')).'</p><form method="post">';
        $summary=[];
        foreach (['date'=>'New date','clock'=>'New time','status'=>'New status','venue'=>'Venue','artist'=>'Performer','anchor'=>'First affected time','until'=>'Through','count'=>'Occurrence limit','frequency'=>'Repeat pattern','dates'=>'Duplicate dates'] as $key=>$label)
            if (!empty($input[$key]) && is_scalar($input[$key])) $summary[]=$label.' · '.sanitize_text_field($input[$key]);
        if ($summary) echo '<p>'.implode('<br>',array_map('esc_html',$summary)).'</p>';
        foreach ($input as $k=>$v) foreach ((array)$v as $part) if (is_scalar($part)) printf('<input type="hidden" name="%s" value="%s">',esc_attr($k.(is_array($v)?'[]':'')),esc_attr($part));
        echo '<input type="hidden" name="confirmed" value="1"><button class="button button-primary '.(in_array($input['operation'],['trash','cancel','end'],true)?'pp-destructive':'').'">Confirm changes</button> <a href="'.esc_url(manager_url()).'">Cancel</a></form></main></body></html>'; return;
    }
    if (empty($input['review_revision'])) wp_die('Reopen the schedule manager to review these changes.');
    try { $n=commit_schedule($id,$ids,$input); }
    catch (\Throwable $e) { wp_die(esc_html($e->getMessage()),'Check schedule changes',['back_link'=>true]); }
    wp_safe_redirect(manager_url(['changed'=>(int)$n])); exit;
});
function lock_schedule_row() {
    global $wpdb;
    $locked=$wpdb->query("INSERT INTO $wpdb->options (option_name,option_value,autoload)
        VALUES ('spickle_manager_mutex','1','no') ON DUPLICATE KEY UPDATE option_value='1'");
    if ($locked===false) throw new \RuntimeException('Another schedule change could not be locked. Reopen the manager and try again.');
}
function commit_schedule($id,$ids,$input) {
    global $wpdb;
    $request_id=$input['request_id'] ?? '';
    if (!is_string($request_id) || !wp_is_uuid($request_id,4)) throw new \InvalidArgumentException('Reopen the schedule manager and submit the change again.');
    $token='_transient_sp_receipt_'.md5(get_current_user_id().'|'.$request_id);
    $touched=[];
    $remember=function($post_id) use (&$touched) { $touched[(int)$post_id]=true; };
    $meta=function($meta_id,$post_id) use ($remember) { $remember($post_id); };
    $terms=function($post_id) use ($remember) { $remember($post_id); };
    add_action('save_post_spickle_show',$remember);
    add_action('set_object_terms',$terms);
    foreach (['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook) add_action($hook,$meta,10,2);
    try {
        if (false===$wpdb->query('START TRANSACTION')) throw new \RuntimeException('Could not start a scheduling transaction.');
        // The unique option row serializes schedule writers until commit or rollback.
        // Use a write before reading the receipt so simultaneous retries see the committed value.
        lock_schedule_row();
        $n=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s",$token));
        if ($wpdb->last_error) throw new \RuntimeException('Could not check the previous submission.');
        if ($n===null) {
            if (isset($input['review_revision']) && $input['review_revision']!==schedule_revision($id,$ids)) {
                throw new \RuntimeException('A selected show changed after your review. Reopen the manager and review the updated schedule.');
            }
            $n=$id ? manage_series($id,$input) : bulk_update($ids,$input);
            // Write both rows directly. WordPress can expire them with its normal transient cleanup.
            foreach ([$token=>$n, str_replace('_transient_', '_transient_timeout_', $token)=>time()+DAY_IN_SECONDS] as $name=>$value) {
                if (!$wpdb->insert($wpdb->options,['option_name'=>$name,'option_value'=>(string)$value,'autoload'=>'no'])) {
                    throw new \RuntimeException('Could not record this scheduling change.');
                }
            }
        }
        if (false===$wpdb->query('COMMIT')) throw new \RuntimeException('Could not confirm the schedule update. Reopen the manager before retrying.');
    } catch (\Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    } finally {
        remove_action('save_post_spickle_show',$remember);
        remove_action('set_object_terms',$terms);
        foreach (['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook) remove_action($hook,$meta);
        foreach (array_keys($touched) as $post_id) {
            wp_cache_delete($post_id,'posts');
            wp_cache_delete($post_id,'post_meta');
            clean_object_term_cache($post_id,'spickle_show');
        }
        if ($touched) wp_cache_set_posts_last_changed();
    }
    return (int)$n;
}
add_action('admin_enqueue_scripts',static function($hook){
    if (in_array($hook,['post.php','post-new.php'],true) && get_current_screen()->post_type==='spickle_show') {
        wp_enqueue_script('spickle-profile-search',plugins_url('profile-search.js',__FILE__),[],SPICKLE_VERSION,true);
    }
});
