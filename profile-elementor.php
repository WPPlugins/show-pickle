<?php
namespace Ylice\ShowPickle;
use Elementor\Controls_Manager as C;
use Elementor\Group_Control_Typography as Typography;
defined('ABSPATH') || exit;

class Profile_Field_Widget extends \Elementor\Widget_Base {
    private $field;
    public function __construct($data=[],$args=null,$field=''){
        $type=$data['widgetType']??'';
        $this->field=strpos($type,'spickle_field_')===0 ? substr($type,strlen('spickle_field_')) : $field;
        parent::__construct($data,$args);
    }
    public function get_name(){return $this->field?'spickle_field_'.$this->field:'spickle_profile_field';}
    public function get_title(){
        $labels=preview_fields('spickle_artist')+preview_fields('spickle_venue');
        $labels=array_merge($labels,['name'=>'Profile Name','image'=>'Profile Photograph','logo'=>'Profile Logo','description'=>'Biography or Description']);
        return $labels[$this->field]??'Profile Field';
    }
    public function get_icon(){return in_array($this->field,['logo','image'],true)?'eicon-image':'eicon-post-info';}
    public function get_categories(){return ['general'];}
    public function show_in_panel(){return (bool)$this->field;}
    protected function is_dynamic_content(): bool {return true;}
    protected function register_controls(){
        $media=in_array($this->field,['logo','image'],true);
        $tags=array_combine(['div','p','span','strong','h1','h2','h3','h4','h5','h6'],['Div','Paragraph','Span','Strong','H1','H2','H3','H4','H5','H6']);
        $this->start_controls_section('profile_data',['label'=>'Profile information']);
        if (!$this->field) $this->add_control('field',['label'=>'Field','type'=>C::SELECT,'options'=>profile_parts('spickle_artist')+profile_parts('spickle_venue'),'default'=>'name']);
        $this->add_control('visibility',['label'=>'Show heading','type'=>C::SELECT,'options'=>['auto'=>'Field default','yes'=>'Show','no'=>'Hide'],'default'=>'auto']);
        $this->add_control('label',['label'=>'Heading text','type'=>C::TEXT,'placeholder'=>$this->get_title(),'condition'=>['visibility!'=>'no']]);
        $this->add_control('labelTag',['label'=>'Heading HTML tag','type'=>C::SELECT,'options'=>$tags,'default'=>$this->field==='schedule'?'h2':'div','condition'=>['visibility!'=>'no']]);
        if (!in_array($this->field,['description','schedule','ticker','art','directions'],true)) $this->add_control('valueTag',['label'=>'Content HTML tag','type'=>C::SELECT,'options'=>$tags,'default'=>$this->field==='name'?'h1':'div']);
        if ($media || !$this->field) {
            $this->add_control('showCaption',['label'=>'Show saved caption','type'=>C::SWITCHER,'return_value'=>'yes']);
            $this->add_responsive_control('media_width',['label'=>'Image width','type'=>C::SLIDER,'size_units'=>['px','%'],'range'=>['px'=>['min'=>24,'max'=>2000]],'selectors'=>['{{WRAPPER}} .spickle-field-value img, {{WRAPPER}} .spickle-media-placeholder'=>'width: {{SIZE}}{{UNIT}} !important;']]);
            $this->add_control('ratio',['label'=>'Image proportions','type'=>C::SELECT,'default'=>'','options'=>[''=>'Original','1/1'=>'Square (1:1)','3/2'=>'Landscape (3:2)','2/3'=>'Portrait (2:3)','16/9'=>'Wide (16:9)','3/1'=>'Banner (3:1)']]);
        }
        $this->end_controls_section();
        $sections=['label'=>'Heading','value'=>'Dynamic Content'];
        if ($media || !$this->field) $sections['caption']='Caption';
        foreach ($sections as $part=>$title) {
            $root='{{WRAPPER}} .spickle-field-'.$part;
            $targets=[$root];
            foreach (['.spickle-placeholder','.spickle-media-placeholder','p','a','strong','h1','h2','h3','h4','h5','h6'] as $child) $targets[]=$root.' '.$child;
            $text=implode(', ',$targets);
            $section=['label'=>$title,'tab'=>C::TAB_STYLE];
            if ($part==='label' && $this->field) $section['condition']=['visibility'=>field_default_label($this->field)?['auto','yes']:['yes']];
            if ($part==='caption') $section['condition']=['showCaption'=>'yes'];
            $this->start_controls_section('style_'.$part,$section);
            $this->add_control($part==='value'?'ink':$part.'_ink',['label'=>'Text color','type'=>C::COLOR,'selectors'=>[$text=>'color: {{VALUE}};']]);
            $this->add_group_control(Typography::get_type(),['name'=>$part==='value'?'type':$part.'_type','selector'=>$text]);
            $this->add_responsive_control($part.'_alignment',['label'=>'Alignment','type'=>C::CHOOSE,'options'=>[
                'left'=>['title'=>'Left','icon'=>'eicon-text-align-left'],'center'=>['title'=>'Center','icon'=>'eicon-text-align-center'],'right'=>['title'=>'Right','icon'=>'eicon-text-align-right']],
                'selectors'=>[$root=>'display:block;text-align: {{VALUE}};']]);
            $this->add_responsive_control($part.'_spacing',['label'=>'Margin','type'=>C::DIMENSIONS,'size_units'=>['px','em','%'],'selectors'=>[$root=>'display:block;margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
            $this->add_responsive_control($part.'_padding',['label'=>'Padding','type'=>C::DIMENSIONS,'size_units'=>['px','em','%'],'selectors'=>[$root=>'display:block;padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
            $this->end_controls_section();
        }
    }
    protected function content_template(){
        $id=absint($_GET['post']??get_the_ID());
        $tax=get_post_meta($id,'_spickle_tax',true);
        if (!isset(profile_types()[$tax])) return;
        ?>
        <#
        var key = <?php echo wp_json_encode($this->field); ?> || settings.field || 'name';
        var names = <?php echo wp_json_encode(preview_fields($tax)); ?>;
        var defaults = <?php echo wp_json_encode(array_values(array_filter(array_keys(preview_fields($tax)),__NAMESPACE__.'\\field_default_label'))); ?>;
        if (!names[key]) return;
        var allowed = ['div','span','p','strong','h1','h2','h3','h4','h5','h6'];
        var labelTag = allowed.includes(settings.labelTag) ? settings.labelTag : (key==='schedule'?'h2':'div');
        var valueTag = allowed.includes(settings.valueTag) ? settings.valueTag : (key==='name'?'h1':'div');
        var show = settings.visibility==='yes' || ((!settings.visibility || settings.visibility==='auto') && defaults.includes(key));
        var placeholder = '{' + names[key] + '}';
        var media = key==='logo' || key==='image';
        var ratio = ['1/1','3/2','2/3','16/9','3/1'].includes(settings.ratio) ? settings.ratio : 'auto';
        #>
        <div class="spickle-widget">
            <# if (show) { #><{{{ labelTag }}} class="spickle-field-label">{{ settings.label || names[key] }}</{{{ labelTag }}}><# } #>
            <{{{ valueTag }}} class="spickle-field-value">
                <# if (media) { #><span class="spickle-media-placeholder" style="display:inline-block;box-sizing:border-box;width:{{ key==='logo'?128:700 }}px;max-width:100%;aspect-ratio:{{ ratio }};padding:.5em;text-align:center;border:1px dashed currentColor">{{ placeholder }}</span>
                    <# if (settings.showCaption==='yes') { #><figcaption class="spickle-field-caption">{{ '{'+names[key]+' Caption}' }}</figcaption><# } #>
                <# } else { #><span class="spickle-placeholder">{{ placeholder }}</span><# } #>
            </{{{ valueTag }}}>
        </div>
        <?php
    }
    protected function render(){
        $settings=$this->get_settings_for_display();
        $html=profile_piece($this->field?:($settings['field']??'name'),0,$settings);
        if ($html!=='') echo '<div class="spickle-widget">'.$html.'</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields by context and returns interactive markup including form controls.
    }
}
