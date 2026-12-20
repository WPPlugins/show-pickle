// Print only the schedule the visitor selected. Never copy site headers or images.
document.addEventListener('click', event => {
    const trigger = event.target.closest('.sp-month-preview');
    const schedule = trigger?.closest('.sp-schedule');
    if (!schedule || schedule.hasAttribute('data-print-brand')) return;
    const preview = window.open('', '_blank');
    if (!preview) {
        schedule.classList.add('sp-printing');
        window.addEventListener('afterprint', () => schedule.classList.remove('sp-printing'), {once:true});
        window.print();
        return;
    }
    const doc = preview.document;
    doc.title = schedule.dataset.printMonth || 'Entertainment schedule';
    const style = doc.createElement('style');
    style.textContent = 'body{font:11pt/1.45 system-ui,sans-serif;color:#111;margin:2rem auto;max-width:48rem;padding:0 1rem}li{display:grid;grid-template-columns:9rem 1fr;gap:1rem;border-top:1px solid #bbb;padding:.8rem 0;break-inside:avoid}ul{padding:0}p{margin:.25rem 0}button{padding:.6rem 1rem;cursor:pointer}@media(max-width:500px){li{grid-template-columns:1fr;gap:.25rem}}@media print{button{display:none}body{margin:0;padding:0}}';
    doc.head.append(style);
    const button = doc.createElement('button');
    button.textContent='Print / Save PDF';
    button.onclick=()=>preview.print();
    const title=doc.createElement('h1');
    title.textContent=doc.title;
    doc.body.append(button,title);
    const list=doc.createElement('ul');
    for (const item of schedule.querySelectorAll('ul.show-pickle-schedule > li')) {
        const row=doc.createElement('li');
        for(const part of item.querySelectorAll('.sp-date,.sp-show-info')) {
            const col=doc.createElement('div');
            col.textContent=part.innerText;
            col.style.whiteSpace='pre-line';
            row.append(col);
        }
        list.append(row);
    }
    if (!list.children.length) list.textContent='No shows scheduled for this selection.';
    doc.body.append(list);
});
