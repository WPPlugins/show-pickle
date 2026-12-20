document.addEventListener('change', event => {
    if (!event.target.matches('.sp-month-choice') || !event.target.value || !event.target.validity.valid) return;
    const url = new URL(location.href);
    url.searchParams.set('sp_month',event.target.value);
    location.assign(url);
});
