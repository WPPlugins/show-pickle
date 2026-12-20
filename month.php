<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;
function month_selection($default='') {
    $month=sanitize_text_field(wp_unslash($_GET['sp_month'] ?? $default));
    return preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D',$month) ? $month : wp_date('Y-m');
}
function month_nav($month) {
    $first=new \DateTimeImmutable($month.'-01');
    $links=[];
    foreach (['-1 month'=>'Previous month','+1 month'=>'Next month'] as $offset=>$text)
        $links[]='<a href="'.esc_url(add_query_arg('sp_month',$first->modify($offset)->format('Y-m'))).'" aria-label="'.esc_attr($text).'">'.($offset==='-1 month'?'‹':'›').'</a>';
    $picker='<input aria-label="Choose month" class="sp-month-choice" autocomplete="off" type="month" value="'.esc_attr($month).'">';
    return '<nav class="sp-month-nav" aria-label="Calendar months">'.$links[0].$picker.$links[1].'</nav>';
}
function month_view($groups,$month) {
    $first=new \DateTimeImmutable($month.'-01');
    $week=(int)pref('general','week',0);
    $offset=((int)$first->format('w')-$week+7)%7;
    $total=(int)$first->format('t');
    $prefix=wp_unique_id('sp-day-');
    $today=wp_date('Y-m-d');
    $agenda='';
    $html=month_nav($month).'<table class="sp-month"><caption>'.esc_html($first->format('F Y')).'</caption><thead><tr>';
    $days=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    foreach (array_merge(array_slice($days,$week),array_slice($days,0,$week)) as $name) $html.='<th scope="col">'.$name.'</th>';
    $html.='</tr></thead><tbody>';
    for ($cell=0;$cell<7*ceil(($offset+$total)/7);$cell++) {
        if ($cell%7===0) $html.='<tr>';
        $d=$cell-$offset+1;
        $html.='<td>';
        if ($d>=1 && $d<=$total) {
            $key=sprintf('%s-%02d',$month,$d);
            $html.='<time datetime="'.$key.'"'.($key===$today ? ' aria-current="date"' : '').'>'.$d.'</time>';
            $shows=$groups[$key] ?? [];
            if ($shows) {
                $target=$prefix.$d;
                $html.='<a class="sp-day-count" href="#'.esc_attr($target).'" aria-label="'.esc_attr(count($shows).(count($shows)===1 ? ' show on ' : ' shows on ').$key).'">'.count($shows).' <span>'.(count($shows)===1 ? 'show' : 'shows').'</span></a>';
                $agenda.='<section id="'.esc_attr($target).'"><h4>'.esc_html($first->setDate((int)$first->format('Y'),(int)$first->format('m'),$d)->format('l, F j')).'</h4>';
                foreach ($shows as $item) {
                    $html.='<div class="sp-month-show">'.$item.'</div>';
                    $agenda.='<div class="sp-day-event">'.$item.'</div>';
                }
                $agenda.='</section>';
            }
        }
        $html.='</td>';
        if ($cell%7===6) $html.='</tr>';
    }
    return $html.'</tbody></table><div class="sp-mobile-agenda">'.$agenda.'</div>';
}
