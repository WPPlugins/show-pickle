<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

function mode_names() {
    return ['performer'=>'Performer', 'venue'=>'Venue', 'local'=>'Event Guide'];
}
function admin_mode() {
    $mode = get_option('spickle_mode');
    if (isset(mode_names()[$mode])) return $mode;
    $home = home_profile();
    return $home ? ($home->taxonomy === 'spickle_artist' ? 'performer' : 'venue') : 'local';
}
function primary_profile($mode) {
    if ($mode === 'local') return null;
    $tax = $mode === 'performer' ? 'spickle_artist' : 'spickle_venue';
    $id = get_option('spickle_primary_'.$mode, null);
    if ($id === null) {
        $home = home_profile();
        if ($home && $home->taxonomy === $tax) return $home;
    }
    if (!$id) {
        $terms = get_terms(['taxonomy'=>$tax,'number'=>2,'hide_empty'=>false]);
        return is_array($terms) && count($terms) === 1 ? reset($terms) : null;
    }
    $term = $id ? get_term((int)$id,$tax) : null;
    return $term instanceof \WP_Term ? $term : null;
}
function screen_url($page, $args=[]) {
    return add_query_arg(['page'=>'spickle-'.$page]+$args, admin_url('edit.php?post_type=spickle_show'));
}
function mode_labels() {
    $labels = [
        'performer'=>['My Shows','My Calendar','My Profile','Places I Play','Printable Itineraries'],
        'venue'=>['Shows','Entertainment Calendar','Performers','My Locations','Printable Entertainment Schedules'],
        'local'=>['Shows','Entertainment Calendar','Performer Directory','Venue Directory','Printable Listings']
    ];
    return $labels[admin_mode()];
}
function admin_link($url,$label) {
    return '<a href="'.esc_url($url).'">'.esc_html($label).'</a>';
}
add_action('admin_menu',function(){
    global $submenu;
    $parent='edit.php?post_type=spickle_show';
    $labels=mode_labels();
    foreach (['overview'=>'Overview','calendar'=>$labels[1],'settings'=>'Settings','tools'=>'Tools','help'=>'Help','wizard'=>'Setup'] as $slug=>$label) {
        $cap=in_array($slug,['settings','tools','wizard'],true) ? 'manage_options' : 'edit_posts';
        add_submenu_page($parent,$label,$label,$cap,'spickle-'.$slug,__NAMESPACE__.'\\admin_'.$slug);
    }
    $order=['spickle-overview'=>'Overview',$parent=>$labels[0],'spickle-calendar'=>$labels[1],
        'edit-tags.php?taxonomy=spickle_artist&amp;post_type=spickle_show'=>$labels[2],
        'edit-tags.php?taxonomy=spickle_venue&amp;post_type=spickle_show'=>$labels[3],
        'spickle-settings'=>'Settings','spickle-tools'=>'Tools','spickle-help'=>'Help'];
    $items=[];
    foreach ($submenu[$parent] ?? [] as $item) {
        $slug=str_replace('&amp;','&',$item[2]);
        $items[$slug]=$item;
    }
    $ordered=[];
    foreach ($order as $slug=>$label) {
        $slug=str_replace('&amp;','&',$slug);
        if (!isset($items[$slug])) continue;
        $item=$items[$slug];
        $item[0]=$label;
        if ($label==='My Profile' && ($term=primary_profile('performer'))) {
            $item[2]='term.php?taxonomy=spickle_artist&tag_ID='.(int)$term->term_id.'&post_type=spickle_show';
        }
        $ordered[]=$item;
    }
    $submenu[$parent]=$ordered;
},99);

function admin_overview() {
    if (current_user_can('manage_options') && setup_needed()) {
        admin_wizard(); return;
    }
    if (current_user_can('manage_options') && (!template_ready('spickle_artist') || !template_ready('spickle_venue'))) {
        echo '<div class="wrap"><h1>Set up profile templates</h1>';
        foreach (profile_types() as $tax=>$label) if (!template_ready($tax)) template_prompt($tax);
        echo '</div>';
    }
    do_action('spickle_overview_feedback');
    if (!defined('SPICKLE_PRO_VERSION') && current_user_can('manage_options')) echo '<p>Show Pickle Pro adds monthly layouts, branded printouts, entertainment tickers and calendar integration.</p>';
    $labels=mode_labels();
    echo '<div class="wrap"><h1>Show Pickle overview</h1><p>'.esc_html(mode_names()[admin_mode()]).'</p><p>'.
        wp_kses_post(admin_link(admin_url('post-new.php?post_type=spickle_show'),'Add a show')).' · '.wp_kses_post(admin_link(screen_url('calendar'),$labels[1])).
        ' · '.wp_kses_post(admin_link(manager_url(),'Manage recurring shows and bulk edits')).' · '.wp_kses_post(admin_link(screen_url('help'),'Schedule displays')).'</p><p>';
    foreach (['tba','tentative','rescheduled','canceled','postponed'] as $status) echo wp_kses_post(admin_link(manager_url(['booking'=>$status,'period'=>'future']),statuses()[$status])).' ';
    echo '</p><h2>Upcoming shows</h2>';
    $query=['post_type'=>'spickle_show','post_status'=>['publish','private','draft'],'perm'=>'readable',
        'meta_key'=>'_spickle_start','meta_value'=>time(),'meta_compare'=>'>=','meta_type'=>'NUMERIC','orderby'=>'meta_value_num','order'=>'ASC','posts_per_page'=>12];
    $home=primary_profile(admin_mode());
    if ($home) $query['tax_query']=[['taxonomy'=>$home->taxonomy,'terms'=>[$home->term_id]]];
    $shows=get_posts($query);
    echo '<ul>';
    foreach ($shows as $show) {
        if (!current_user_can('read_post',$show->ID)) continue;
        $title=get_the_title($show) ?: 'Untitled show';
        $url=get_edit_post_link($show->ID,'raw');
        echo '<li>'.esc_html(wp_date('M j, Y',(int)field($show->ID,'start'),event_zone($show->ID))).' · '.
            ($url ? wp_kses_post(admin_link($url,$title)) : esc_html($title)).' · '.esc_html(statuses()[booking($show->ID)] ?? 'Unknown').'</li>';
    }
    echo '</ul>'.(!$shows ? '<p>No upcoming shows in this view.</p>' : '').'</div>';
}
function mode_shortcode_args() {
    $home=primary_profile(admin_mode());
    return $home ? [$home->taxonomy==='spickle_artist' ? 'performer' : 'venue'=>$home->slug] : ['mode'=>'local'];
}
function admin_calendar() {
    $labels=mode_labels();
    $view=sanitize_key($_GET['view'] ?? 'working');
    echo '<div class="wrap"><h1>'.esc_html($labels[1]).'</h1><p>'.
        wp_kses_post(admin_link(screen_url('calendar'),'Working calendar')).' · '.wp_kses_post(admin_link(screen_url('calendar',['view'=>'compact']),'Compact working list')).' · '.(isset(schedule_layouts()['month']) ? wp_kses_post(admin_link(screen_url('calendar',['view'=>'month']),'Printable month')).' · ' : '').
        wp_kses_post(admin_link(screen_url('calendar',['view'=>'agenda']),$labels[4])).'</p>';
    if ($view==='agenda'||($view==='month' && isset(schedule_layouts()['month']))) {
        echo render_schedule(mode_shortcode_args()+['layout'=>$view,'period'=>'month']).'</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields by context and returns interactive markup including form controls.
        return;
    }
    $month=month_selection();
    $start=new \DateTimeImmutable($month.'-01',new \DateTimeZone('UTC'));
    // Include the zone offsets at both edges, then match the actual local date.
    $q=['post_type'=>'spickle_show','numberposts'=>-1,'post_status'=>['publish','private','draft','future','pending'],
        'meta_key'=>'_spickle_start','orderby'=>'meta_value_num','order'=>'ASC',
        'meta_query'=>[['key'=>'_spickle_start','compare'=>'BETWEEN','type'=>'NUMERIC',
            'value'=>[$start->modify('-1 day')->getTimestamp(),$start->modify('+1 month +1 day')->getTimestamp()]]]];
    $home=primary_profile(admin_mode());
    if ($home) $q['tax_query']=[['taxonomy'=>$home->taxonomy,'terms'=>[$home->term_id]]];
    $groups=[];
    foreach (get_posts($q) as $show) {
        if (!current_user_can('edit_post',$show->ID)) continue;
        $day=wp_date('Y-m-d',(int)field($show->ID,'start'),event_zone($show->ID));
        if (substr($day,0,7)!==$month) continue;
        $status=booking($show->ID);
        $groups[$day][]='<span class="sp-status sp-'.esc_attr($status).'">'.esc_html(statuses()[$status] ?? $status).'</span> '.
            wp_kses_post(admin_link(get_edit_post_link($show->ID,'raw'),get_the_title($show) ?: 'Untitled show')).' · '.esc_html(time_label($show->ID));
    }
    if ($view==='compact') {
        echo month_nav($month).'<h2>'.esc_html($start->format('F Y')).'</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields by context and returns interactive markup including form controls.
        if (!$groups) echo '<p>No performances scheduled this month.</p>';
        ksort($groups);
        foreach ($groups as $day=>$entries) echo '<h3>'.esc_html((new \DateTimeImmutable($day))->format('D, M j')).'</h3><ul><li>'.wp_kses_post(implode('</li><li>',$entries)).'</li></ul>';
    } else echo month_view($groups,$month); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields by context and returns interactive markup including form controls.
    echo '</div>';
}
function admin_tools() {
    echo '<div class="wrap"><h1>Show Pickle tools</h1><p>'.wp_kses_post(admin_link(admin_url('export.php'),'Export shows with WordPress')).' · '.
        wp_kses_post(admin_link(admin_url('import.php'),'WordPress import')).' · '.wp_kses_post(admin_link(admin_url('site-health.php'),'Site Health')).'</p>
        <p>For a complete recovery point, back up the WordPress database and uploads together with the plugin installer. The show export contains show records and their assigned terms.</p></div>';
}
function admin_help() {
    $args=mode_shortcode_args();
    $shortcode='[show_pickle';
    foreach ($args as $key=>$v) $shortcode.=' '.$key.'="'.$v.'"';
    echo '<div class="wrap"><h1>Show Pickle help</h1><h2>Publish your schedule</h2><p>Paste this into a WordPress Shortcode block or an Elementor Shortcode widget.</p><code>'.
        esc_html($shortcode.']').'</code><h2>Update a recurring booking</h2><p>Open a show and choose Repeat, duplicate or edit series. Review the dates before applying a change.</p><h2>Calendars and printing</h2>
        <p>Select Preview &amp; Print for an agenda. Pro adds branded agendas and calendars, downloads and live subscriptions.</p>';
    foreach (['spickle_artist'=>'All performer profiles','spickle_venue'=>'All venue profiles'] as $tax=>$label) {
        if (current_user_can(get_taxonomy($tax)->cap->manage_terms)) echo '<p>'.wp_kses_post(admin_link(admin_url('edit-tags.php?taxonomy='.$tax.'&post_type=spickle_show'),$label)).'</p>';
    }
    if (current_user_can('manage_options')) echo '<p>'.wp_kses_post(admin_link(screen_url('wizard'),'Revisit setup')).' · '.wp_kses_post(admin_link(screen_url('site-setup'),'Choose the default public schedule')).'</p>';
    echo '</div>';
}
function admin_wizard() {
    admin_general(true);
}
function admin_general($wizard=false) {
    if (!current_user_can('manage_options')) wp_die('Administrator access required.');
    $mode=admin_mode();
    $message='';
    $saved=false;
    $selected_mode=sanitize_key($_POST['operating_mode'] ?? $mode);
    if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['operating_mode'])) {
        check_admin_referer('spickle_general');
        if (!isset(mode_names()[$selected_mode])) $message='Choose one of the three operating modes.';
        else {
            $mode=$selected_mode;
            $tax=$mode==='performer' ? 'spickle_artist' : 'spickle_venue';
            $id=absint($_POST['primary_'.$mode] ?? 0);
            $term=$id && $mode!=='local' ? get_term($id,$tax) : null;
            if ($id && $mode!=='local' && !($term instanceof \WP_Term)) $message='Choose a profile from the selected mode.';
            elseif (isset($_POST['save_mode']) && ($wizard || ($_POST['shown_mode'] ?? '')===$mode)) {
                if ($wizard && setup_needed()) add_option('spickle_home_profile',$id);
                if ($mode!=='local') update_option('spickle_primary_'.$mode,$id);
                update_option('spickle_mode',$mode);
                $saved=true;
                echo '<div class="notice notice-success"><p>'.esc_html(mode_names()[$mode]).' mode saved.</p></div>';
            }
        }
    }
    if ($message) echo '<div class="notice notice-error"><p>'.esc_html($message).'</p></div>';
    if ($wizard && $saved) {
        echo '<div class="wrap"><h1>Set up profile templates</h1>';
        foreach (profile_types() as $type=>$label) template_prompt($type);
        echo '</div>';
        return;
    }
    if ($wizard) {
        echo '<div class="wrap pp-welcome"><h1>Welcome to Show Pickle!</h1><div class="pp-welcome-panel"><p>Let&#39;s get you out of a pickle and make promoting live entertainment a little easier.</p>';
    } else {
        echo '<div class="wrap"><h2>General settings</h2>';
    }
    echo '<form method="post">';
    wp_nonce_field('spickle_general');
    if ($wizard) {
        welcome_mode_cards(setup_needed() ? '' : $mode);
    } else {
        echo '<p><label>How will you use Show Pickle? <select name="operating_mode">';
        option_list(mode_names(),$mode);
        echo '</select></label> <button type="submit" class="button">Choose mode</button></p>';
    }
    if ($mode!=='local' && (!$wizard || !setup_needed())) {
        $tax=$mode==='performer' ? 'spickle_artist' : 'spickle_venue';
        $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);
        $home=primary_profile($mode);
        echo '<p><label>Primary '.esc_html($mode).' <select name="primary_'.esc_attr($mode).'"><option value="0">Use the only profile, or choose per show</option>';
        foreach (is_array($terms)?$terms:[] as $term) option_list([$term->term_id=>$term->name],$home ? $home->term_id : 0);
        echo '</select></label> '.wp_kses_post(admin_link(screen_url('add-'.$mode),'Add '.($mode==='venue'?'venue':'performer'))).'</p>';
    }
    echo '<input type="hidden" name="shown_mode" value="'.esc_attr($mode).'">';
    submit_button($wizard?'Continue to Profile Templates':'Save general settings','primary','save_mode');
    echo '</form>';
    if ($wizard) echo '</div>';
    if (get_option('spickle_mode') && (!$wizard || !empty($_POST['save_mode']))) {
        echo '<h2>Profile templates</h2>';
        foreach (profile_types() as $type=>$label) template_prompt($type);
    }
    echo '</div>';
}
function setting_fields($tab) {
    $fields=[
        'general'=>[
            'zone'=>['Default time zone',[''=>'WordPress time zone ('.wp_timezone_string().')']+array_combine(timezone_identifiers_list(),timezone_identifiers_list()),''],
            'duration'=>['Suggested show duration in minutes', 'minutes',0],
            'venue_links'=>['Open venue links',['page'=>'On the venue page','inline'=>'Within the schedule'],'page'],
            'public_zone'=>['Time zones on public displays',['no'=>'Hide','yes'=>'Show'],'no'],
            'date'=>['Schedule date format',['D, M j'=>'Tue, Mar 9','D, M j, Y'=>'Tue, Mar 9, 2027','F j, Y'=>'March 9, 2027','Y-m-d'=>'2027-03-09'],'D, M j'],
            'time'=>['Schedule time format',['g:i a'=>'7:30 pm','H:i'=>'19:30'],'g:i a'],
            'week'=>['First day of the week',['0'=>'Sunday','1'=>'Monday','2'=>'Tuesday','3'=>'Wednesday','4'=>'Thursday','5'=>'Friday','6'=>'Saturday'],'0']
        ],
        'scheduling'=>[
            'status'=>['New show status',statuses(),'confirmed'],
            'frequency'=>['Default repeat pattern',['weekly'=>'Weekly','biweekly'=>'Every other week','daily'=>'Daily','monthly'=>'Monthly','ordinal'=>'Monthly on the same numbered weekday'],'weekly'],
            'hide'=>['Canceled and postponed notices',['0'=>'Display on public schedules','1'=>'Hide from public schedules'],'0']
        ],
    ];
    $fields=apply_filters('spickle_preference_fields',$fields);
    return $fields[$tab] ?? [];
}
function pref($tab,$key,$default) {
    $options=get_option('spickle_prefs_'.$tab,[]);
    return $options[$key] ?? $default;
}
function settings_form($tab) {
    $fields=setting_fields($tab);
    if (!$fields) return;
    if (isset($_POST['save_preferences'])) {
        check_admin_referer('spickle_preferences_'.$tab);
        $values=[];
        $error='';
        foreach ($fields as $key=>[$label,$choices,$fallback]) {
            $value=wp_unslash($_POST[$key] ?? '');
            if ($choices==='text') { $values[$key]=sanitize_text_field($value); continue; }
            if ($choices==='color') { $values[$key]=sanitize_hex_color($value) ?: ''; continue; }
            $valid=is_string($value) && ($choices==='minutes' ? ctype_digit($value) && (int)$value<=1440 : array_key_exists($value,$choices));
            if (!$valid) { $error='Check the value for '.$label.'.'; break; }
            $values[$key]=$value;
        }
        if (!$error) update_option('spickle_prefs_'.$tab,$values);
        echo '<div class="notice notice-'.($error?'error':'success').'"><p>'.esc_html($error ?: 'Preferences saved.').'</p></div>';
    }
    echo '<form class="pp-fields" method="post">';
    wp_nonce_field('spickle_preferences_'.$tab);
    foreach ($fields as $key=>[$label,$choices,$fallback]) {
        $value=pref($tab,$key,$fallback);
        echo '<p><label>'.esc_html($label).' ';
        if ($choices==='color') echo '<input type="color" aria-label="Choose print brand color" value="'.esc_attr(sanitize_hex_color($value) ?: '#24583c').'" oninput="this.nextElementSibling.value=this.value"><input type="text" name="'.esc_attr($key).'" value="'.esc_attr($value).'" placeholder="Use schedule color">';
        elseif ($choices==='text') echo '<input type="text" name="'.esc_attr($key).'" value="'.esc_attr($value).'"'.($choices==='color'?' placeholder="#24583c"':'').'>';
        elseif ($choices==='minutes') echo '<input type="number" name="duration" min="0" max="1440" required value="'.esc_attr($value).'"> (0 for no suggested end)';
        else {
            echo '<select name="'.esc_attr($key).'">';
            option_list($choices,$value);
            echo '</select>';
        }
        echo '</label></p>';
    }
    submit_button('Save preferences','primary','save_preferences');
    echo '</form>';
}
function admin_settings() {
    if (!current_user_can('manage_options')) wp_die('Administrator access required.');
    $tabs=apply_filters('spickle_settings_tabs',['general'=>'General','scheduling'=>'Scheduling','display'=>'Display','advanced'=>'Advanced']);
    $tab=sanitize_key($_GET['tab'] ?? 'general');
    if (!isset($tabs[$tab])) $tab='general';
    echo '<div class="wrap"><h1>Show Pickle settings</h1><nav class="nav-tab-wrapper" aria-label="Settings">';
    foreach ($tabs as $key=>$label) echo '<a class="nav-tab'.($key===$tab?' nav-tab-active':'').'" '.($key===$tab?'aria-current="page"':'').' href="'.esc_url(screen_url('settings',['tab'=>$key])).'">'.esc_html($label).'</a>';
    echo '</nav>';
    if ($tab==='general') admin_general();
    if ($tab==='display') appearance_page();
    if ($tab==='advanced') echo '<h2>Diagnostics</h2><p>Time zone: '.esc_html(wp_timezone_string()).'. External object cache: '.(wp_using_ext_object_cache()?'active':'inactive').'.</p><p>Site administrators manage settings. Show editing and profile management use WordPress capabilities. Deactivating the plugin retains its records.</p>';
    settings_form($tab);
    do_action('spickle_settings_section_'.$tab);
    echo '</div>';
}
function setup_needed() {
    return !isset(mode_names()[get_option('spickle_mode')]);
}

add_action('admin_notices',function(){
    $screen=get_current_screen();
    if ($screen->post_type!=='spickle_show' || !current_user_can('manage_options') || !setup_needed()) return;
    if (in_array($_GET['page'] ?? '', ['spickle-overview','spickle-wizard','spickle-settings'],true)) return;
    echo '<div class="notice notice-info"><p>'.wp_kses_post(admin_link(screen_url('wizard'),'Set up Show Pickle')).' to choose your operating mode.</p></div>';
});
