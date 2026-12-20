(function (wp) {
    const h = wp.element.createElement;
    const { InspectorControls, useBlockProps } = wp.blockEditor;
    const { PanelBody, SelectControl, RangeControl, TextControl, ColorPalette } = wp.components;
    const editor = window.spickleProfileEditor;
    const options = values => Object.entries(values).map(([value,label]) => ({value,label}));
    const tags = options({div:'Div',p:'Paragraph',span:'Span',strong:'Strong',h1:'H1',h2:'H2',h3:'H3',h4:'H4',h5:'H5',h6:'H6'});
    function edit({attributes:a,setAttributes}) {
        const fields = editor?.fields || {};
        const field = a.field || 'name';
        const title = fields[field] || field;
        const media = ['image','logo'].includes(field);
        const rich = ['description','schedule','ticker','art','directions'].includes(field);
        const show = a.visibility==='yes' || ((a.visibility || 'auto')==='auto' && editor?.defaults.includes(field));
        const change = key => value => setAttributes({[key]:value});
        const control = (component,key,label,props={}) => h(component,{key,label,value:a[key],onChange:change(key),...props});
        function styling(part,title) {
            return h(PanelBody,{title,initialOpen:false},
                h('p',null,'Text color'),h(ColorPalette,{value:a[part+'Color'],onChange:change(part+'Color')}),
                control(TextControl,part+'Font','Font family',{placeholder:'Theme font'}),
                control(RangeControl,part+'Size','Font size (px)',{min:8,max:160,allowReset:true}),
                control(SelectControl,part+'Weight','Font weight',{options:options({'':'Theme default',normal:'Normal',bold:'Bold','500':'Medium','600':'Semibold'})}),
                control(SelectControl,part+'Align','Alignment',{options:options({'':'Theme default',left:'Left',center:'Center',right:'Right'})}),
                control(RangeControl,part+'Space','Space below (px)',{min:0,max:160,allowReset:true}));
        }
        const style = p => ({color:a[p+'Color'],fontFamily:a[p+'Font'],fontSize:a[p+'Size'],fontWeight:a[p+'Weight'],textAlign:a[p+'Align'],marginBottom:a[p+'Space']});
        const valueTag = rich?'div':(a.valueTag || (field==='name'?'h1':'div'));
        return h(wp.element.Fragment,null,
            h(InspectorControls,null,h(PanelBody,{title:'Profile information'},
                h(SelectControl,{label:'Field',value:field,options:options(fields),onChange:value=>setAttributes({field:value,metadata:{...a.metadata,name:fields[value]}})}),
                control(SelectControl,'visibility','Show heading',{value:a.visibility||'auto',options:options({auto:'Field default',yes:'Show',no:'Hide'})}),
                a.visibility!=='no' && control(TextControl,'label','Heading text',{value:a.label||'',placeholder:title}),
                a.visibility!=='no' && control(SelectControl,'labelTag','Heading HTML tag',{value:a.labelTag||(field==='schedule'?'h2':'div'),options:tags}),
                !rich && control(SelectControl,'valueTag','Content HTML tag',{value:valueTag,options:tags}),
                media && control(SelectControl,'showCaption','Show saved caption',{value:a.showCaption||'no',options:options({no:'Hide',yes:'Show'})}),
                media && control(RangeControl,'width','Image width (px)',{min:24,max:2000,value:a.width||(field==='logo'?128:700)}),
                media && control(SelectControl,'ratio','Image proportions',{value:a.ratio||'',options:options({'':'Original','1/1':'Square','3/2':'Landscape','2/3':'Portrait','16/9':'Wide','3/1':'Banner'})})),
                styling('label','Heading'),styling('value','Dynamic Content'),media && a.showCaption==='yes' && styling('caption','Caption')),
            h('div',useBlockProps(),show && h(a.labelTag||(field==='schedule'?'h2':'div'),{style:style('label')},a.label||title),
                h(valueTag,{style:style('value')},media?h('span',{style:{boxSizing:'border-box',display:'inline-block',width:a.width||(field==='logo'?128:700),maxWidth:'100%',aspectRatio:a.ratio||undefined,padding:'.5em',border:'1px dashed currentColor',textAlign:'center'}},'{'+title+'}'):'{'+title+'}'),media && a.showCaption==='yes' && h('div',{style:style('caption')},'{'+title+' Caption}')));
    }
    wp.blocks.registerBlockType('show-pickle/profile-field',{apiVersion:3,title:'Profile Field',icon:'id',category:'widgets',
        supports:{inserter:!!editor,color:{text:true,background:true},typography:{fontSize:true,lineHeight:true},spacing:{padding:true,margin:true},align:['wide','full']},
        attributes:editor?.attributes||{field:{type:'string',default:'name'}},edit,save(){return null;}});
})(window.wp);
