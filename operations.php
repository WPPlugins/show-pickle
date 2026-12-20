<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

// Generate against civil dates. Missing month days and nonexistent DST times are skipped.
function repeat_dates($start, $rule) {
    $frequency = $rule['frequency'] ?? 'weekly';
    if (!in_array($frequency,['daily','weekly','biweekly','monthly','ordinal'],true)) throw new \InvalidArgumentException('Choose a repeat pattern.');
    $interval = (int)($rule['interval'] ?? 1);
    $count = (int)($rule['count'] ?? 0);
    $until = empty($rule['until']) ? null : local_time($rule['until'],$start->getTimezone(),'Y-m-d')->setTime(23,59);
    // Open-ended schedules materialize one year per explicit scheduling action.
    if (!$count && !$until) $until = $start->modify('+1 year')->modify('-1 day')->setTime(23,59);
    if ($interval < 1 || $interval > 365 || $count < 0 || $count > 500 || ($until && $until < $start)) throw new \InvalidArgumentException('Use an interval of 1–365, a count up to 500, and an end on or after the first date.');
    $days = array_map('intval',(array)($rule['days'] ?? [])) ?: [(int)$start->format('N')];
    if (array_diff($days,range(1,7))) throw new \InvalidArgumentException('Choose valid weekdays from Monday through Sunday.');
    $weekday = (int)$start->format('N');
    $anchor = $start->setTime(12,0);
    $clock = $start->format('H:i');
    $result = [];
    for ($day=$anchor,$i=0; !$until || $day->format('Y-m-d') <= $until->format('Y-m-d'); $day=$day->modify('+1 day'),$i++) {
        if ($i > 36600 || count($result) >= 500) throw new \InvalidArgumentException('Split this schedule into shorter series (maximum 500 dates or 100 years).');
        $month = ((int)$day->format('Y')-(int)$start->format('Y'))*12+(int)$day->format('n')-(int)$start->format('n');
        switch ($frequency) {
            case 'daily': $match = $i % $interval === 0; break;
            case 'weekly': case 'biweekly':
                $weeks = intdiv($i+$weekday-1,7);
                $match = $weeks % ($interval * ($frequency === 'biweekly' ? 2 : 1)) === 0 && in_array((int)$day->format('N'),$days,true); break;
            case 'monthly': $match = $month % $interval === 0 && $day->format('j') === $start->format('j'); break;
            default: $match = $month % $interval === 0 && $day->format('N') === $start->format('N') && intdiv((int)$day->format('j')-1,7) === intdiv((int)$start->format('j')-1,7);
        }
        if (!$match) continue;
        $date = $day->setTime((int)$start->format('H'),(int)$start->format('i'));
        if ($date->format('H:i') !== $clock) continue;
        $result[] = $date;
        if ($count && count($result) === $count) break;
    }
    if (!$result) throw new \InvalidArgumentException('No dates match this pattern.');
    return $result;
}

function checked_post($result) {
    if (!$result || is_wp_error($result)) throw new \RuntimeException(is_wp_error($result) ? esc_html($result->get_error_message()) : 'WordPress could not save the show.');
    return (int)$result;
}
function move_time($id,$start,$touch=true) {
    if (field($id,'all_day')) $start=$start->setTime(0,0);
    $end = field($id,'end');
    if ($end) {
        $old = (new \DateTimeImmutable('@'.field($id,'start')))->setTimezone(event_zone($id));
        $finish = (new \DateTimeImmutable('@'.$end))->setTimezone(event_zone($id));
        update_post_meta($id,'_spickle_end',$start->add($old->diff($finish))->getTimestamp());
    }
    update_post_meta($id,'_spickle_start',$start->getTimestamp());
    if ($touch) checked_post(wp_update_post(['ID'=>$id],true));
}
function copy_show($source,$date,$draft=false) {
    $post = get_post($source);
    if ($post->post_status === 'publish' && !$draft && !current_user_can('publish_posts')) throw new \RuntimeException('Publishing permission is required.');
    $id = checked_post(wp_insert_post(wp_slash(['post_type'=>'spickle_show','post_status'=>$draft ? 'draft' : $post->post_status,
        'post_title'=>$post->post_title,'post_password'=>$post->post_password]),true));
    foreach (['zone','start','end','all_day','status','description','url','hide_notice','notes'] as $key)
        update_post_meta($id,'_spickle_'.$key,wp_slash(field($source,$key)));
    foreach (['spickle_artist','spickle_venue'] as $tax) {
        $ids = wp_get_object_terms($source,$tax,['fields'=>'ids']);
        if (is_wp_error($ids) || is_wp_error(wp_set_object_terms($id,array_map('intval',$ids),$tax))) throw new \RuntimeException('Could not copy show profiles.');
    }
    move_time($id,$date);
    return $id;
}
function series_members($id) {
    $series = field($id,'series');
    if (!$series) return [$id];
    return get_posts(['post_type'=>'spickle_show','post_status'=>['publish','private','draft','pending','future','trash'],
        'numberposts'=>-1,'fields'=>'ids','meta_key'=>'_spickle_slot','orderby'=>'meta_value_num','order'=>'ASC',
        'meta_query'=>[['key'=>'_spickle_series','value'=>$series]]]);
}
function manage_series($id,$input) {
    $op = $input['operation'];
    $zone = event_zone($id);
    $current = (new \DateTimeImmutable('@'.field($id,'start')))->setTimezone($zone);
    if ($op === 'duplicate' || $op === 'dates') {
        $dates = $op === 'duplicate' ? [$current] : [];
        foreach ($op === 'dates' ? array_unique(preg_split('/[\s,]+/',trim($input['dates']),-1,PREG_SPLIT_NO_EMPTY)) : [] as $value) {
            $dates[] = local_time($value.'T'.$current->format('H:i'),$zone);
        }
        if (!$dates || count($dates)>500) throw new \InvalidArgumentException('Choose between 1 and 500 dates.');
        $added=0;
        foreach ($dates as $date) {
            $key=$id.'-'.$date->getTimestamp();
            if ($op==='dates') {
                if ($date->getTimestamp()===$current->getTimestamp()) continue;
                $prior=get_posts(['post_type'=>'spickle_show','post_status'=>array_keys(get_post_stati()),'numberposts'=>1,'fields'=>'ids','meta_key'=>'_spickle_duplicate_date','meta_value'=>$key]);
                if ($prior) continue;
            }
            $new=copy_show($id,$date,$op==='duplicate');
            if ($op==='dates') update_post_meta($new,'_spickle_duplicate_date',$key);
            $added++;
        }
        return $added;
    }
    $members = series_members($id);
    $series = field($id,'series') ?: wp_generate_uuid4();
    if (!in_array($op,['all','future','end'],true)) throw new \InvalidArgumentException('Unknown series action.');
    $offset = $op === 'all' ? 0 : array_search($id,$members);
    if ($offset === false) throw new \RuntimeException('Show missing from series.');
    $earlier=array_slice($members,0,$offset);
    $members = array_slice($members,$offset);
    foreach ($members as $member) if (!current_user_can('edit_post',$member)) throw new \RuntimeException('Permission required for each affected show.');
    unset($input['series_start']);
    if ($earlier) {
        $starts = array_map(function($member){ return (int)field($member,'start'); }, $earlier);
        $input['series_start'] = (new \DateTimeImmutable('@'.min($starts)))->setTimezone($zone);
    }
    $dates = $op === 'end' ? [] : repeat_dates(local_time($input['anchor'],$zone),$input);
    $updates=[];
    foreach ((array)($input['apply'] ?? []) as $key) {
        if (in_array($key,['description','notes','url','all_day','hide_notice'],true)) $updates[$key]=field($id,$key);
    }
    $apply_booking=in_array('status',(array)($input['apply'] ?? []),true);
    $assign=[];
    foreach (['artist','venue'] as $key) {
        if (!in_array($key,(array)($input['apply'] ?? []),true)) continue;
        $ids=wp_get_object_terms($id,'spickle_'.$key,['fields'=>'ids']);
        if (is_wp_error($ids) || !current_user_can(get_taxonomy('spickle_'.$key)->cap->assign_terms)) throw new \RuntimeException('Could not read selected profiles.');
        $assign[$key]=array_map('intval',$ids);
    }
    if ($dates && $earlier) {
        $reserved=[];
        foreach ($earlier as $prior) if (get_post_status($prior)!=='trash') $reserved[(int)field($prior,'start')]=true;
        foreach ($dates as $date) if (isset($reserved[$date->getTimestamp()])) throw new \InvalidArgumentException('The new pattern overlaps an earlier occurrence in this series.');
    }
    $total = 0;
    foreach ($dates as $i=>$date) {
        $member = $members[$i] ?? 0;
        if (!$member) $member = copy_show($id,$date);
        elseif (get_post_status($member) !== 'trash') move_time($member,$date);
        if (get_post_status($member)!=='trash') {
            foreach ($updates as $key=>$value) update_post_meta($member,'_spickle_'.$key,wp_slash($value));
            if ($apply_booking) bulk_update([$member],['operation'=>'bulk','status'=>booking($id)]);
            assign_profiles($member,$assign);
        }
        update_post_meta($member,'_spickle_series',$series);
        update_post_meta($member,'_spickle_slot',$offset+$i);
        $total++;
    }
    foreach (array_slice($members,count($dates)) as $member) {
        if (get_post_status($member) === 'trash' || (int)field($member,'start') < time()) continue;
        update_post_meta($member,'_spickle_status','canceled');
        update_post_meta($member,'_spickle_hide_notice','1');
        delete_post_meta($member,'_spickle_series');
        checked_post(wp_update_post(['ID'=>$member],true));
        $total++;
    }
    return $total;
}
