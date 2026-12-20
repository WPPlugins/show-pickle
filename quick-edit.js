(() => {
    if (window.inlineEditPost) {
        const original=inlineEditPost.edit;
        inlineEditPost.edit=function(target) {
            original.apply(this,arguments);
            const id=typeof target==='object'?this.getId(target):target;
            const source=document.getElementById('post-'+id),editor=document.getElementById('edit-'+id);
            if (!source || !editor) return;
            editor.querySelector('[name="sp_quick_time"]').value=source.querySelector('.column-sp_time time')?.getAttribute('datetime')||'';
            editor.querySelector('[name="sp_reviewed_sequence"]').value=source.querySelector('[data-sequence]').dataset.sequence;
            editor.querySelector('[name="sp_quick_status"]').value=source.querySelector('[data-booking]')?.dataset.booking||'confirmed';
        };
    }
})();
