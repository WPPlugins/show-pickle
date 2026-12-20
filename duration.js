(() => {
    const start = document.querySelector('[name="spickle_start"]');
    const end = document.querySelector('[name="sp_end"]');
    const all = document.querySelector('[name="sp_all_day"]');
    if (!start || !end || !all) return;
    function displayDates() {
        for (const input of [start, end]) {
            const [day, time] = input.value.split('T');
            if (time) input.dataset.clock = time;
            input.type = all.checked ? 'date' : 'datetime-local';
            input.value = !day || all.checked ? day : day + 'T' + (input.dataset.clock || '00:00');
        }
        document.getElementById('sp-start-label').textContent = all.checked ? 'First day' : 'Show date and local start time';
        document.getElementById('sp-end-label').textContent = all.checked ? 'Last day (optional)' : 'Show end date and time (optional)';
    }
    all.addEventListener('change', displayDates);
    displayDates();
    start.addEventListener('change', () => {
        if (!start.value || end.value || all.checked || Number(spickleDuration.minutes) < 1) return;
        const suggested = new Date(start.value + 'Z');
        suggested.setUTCMinutes(suggested.getUTCMinutes() + Number(spickleDuration.minutes));
        if (!Number.isNaN(suggested.getTime())) end.value = suggested.toISOString().slice(0, 16);
    });
})();
