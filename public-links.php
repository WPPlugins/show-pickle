<?php
namespace Ylice\ShowPickle;
defined('ABSPATH') || exit;

// Only process rendered Show Pickle markup. Leave the theme and stored content alone.
function public_links($html) {
    if (stripos($html,'<a')===false) return $html;
    $home=wp_parse_url(home_url('/'));
    $tags=new \WP_HTML_Tag_Processor($html);
    while ($tags->next_tag('A')) {
        $href=$tags->get_attribute('href');
        if (!is_string($href) || $tags->get_attribute('download')!==null) continue;
        $url=trim($href);
        if ($url==='' || (preg_match('~^([a-z][a-z0-9+.-]*):~i',$url,$match)
            && !in_array(strtolower($match[1]),['http','https'],true))) continue;
        $parts=wp_parse_url(str_replace('\\','/',$url));
        if ($parts===false) continue;
        if (empty($parts['host']) || (strcasecmp($parts['host'],$home['host'])===0
            && ($parts['port'] ?? null)===($home['port'] ?? null))) {
            $tags->remove_attribute('target');
            continue;
        }
        $tags->set_attribute('target','_blank');
        $tokens=preg_split('/\s+/',trim((string)$tags->get_attribute('rel')),-1,PREG_SPLIT_NO_EMPTY);
        $tokens=array_filter($tokens,static function($token){
            return !in_array(strtolower($token),['opener','noopener','noreferrer'],true);
        });
        $tags->set_attribute('rel',implode(' ',array_merge($tokens,['noopener','noreferrer'])));
    }
    return $tags->get_updated_html();
}

// Native page designs can include WordPress blocks or Elementor links outside the fields.
add_filter('the_content',static function($html){
    if (!is_page() || !in_the_loop() || !is_main_query()) return $html;
    $page=get_the_ID();
    if (!$page || $page<0 || !individual_profile_term($page)) return $html;
    return public_links($html);
}, 99);
