(() => {
    for (const key of ['artist','venue']) {
        const list=document.getElementById('spickle_'+key+'checklist');
        if (!list) continue;
        const search=document.createElement('input');
        search.type='search';
        search.placeholder=key==='artist'?'Find performer':'Find venue';
        search.setAttribute('aria-label',search.placeholder);
        list.before(search);
        search.addEventListener('input',()=>{for (const row of list.querySelectorAll('li')) row.hidden=!row.textContent.toLowerCase().includes(search.value.toLowerCase())});
    }
})();
