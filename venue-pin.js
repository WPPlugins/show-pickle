(() => {
    const panel = document.querySelector('.spickle-pin');
    if (!panel) return;
    const address = panel.closest('form').querySelector('[name="spickle_profile[address]"]');
    const field = panel.querySelector('#spickle-gps');
    const map = panel.querySelector('.spickle-map');
    const tools = panel.querySelector('.spickle-map-tools');
    const status = panel.querySelector('[role="status"]');
    const find = panel.querySelector('.spickle-find');
    const consent = panel.querySelector('.spickle-map-consent');
    consent.checked = false;
    const allowed = () => consent.checked && panel.open;
    const cache = new Map();
    let center;
    let zoom = 17;
    let pending;
    let lastLookup = 0;

    function valid(lat, lon) {
        return Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180;
    }
    function readPin() {
        const parts = field.value.trim().split(/[,\s]+/);
        const [lat, lon] = parts.map(Number);
        return parts.length === 2 && valid(lat, lon) ? {lat, lon} : null;
    }
    function pixels() {
        const size = 256 * 2 ** zoom;
        const lat = Math.max(-85.0511, Math.min(85.0511, center.lat)) * Math.PI / 180;
        return {x: (center.lon + 180) / 360 * size, y: (1 - Math.asinh(Math.tan(lat)) / Math.PI) / 2 * size};
    }
    function draw() {
        if (!allowed()) { tools.hidden=true; map.replaceChildren(); return; }
        center = readPin();
        tools.hidden = !center;
        if (!center || !panel.open) return;
        const point = pixels();
        const left = point.x - map.clientWidth / 2;
        const top = point.y - map.clientHeight / 2;
        const count = 2 ** zoom;
        map.replaceChildren();
        for (let y = Math.max(0, Math.floor(top / 256)); y <= Math.min(count - 1, Math.floor((top + map.clientHeight) / 256)); y++) {
            for (let x = Math.floor(left / 256); x <= Math.floor((left + map.clientWidth) / 256); x++) {
                const tile = new Image();
                tile.alt = '';
                tile.draggable = false;
                tile.referrerPolicy = 'origin';
                tile.src = panel.dataset.tiles.replace(/\/$/, '') + '/' + zoom + '/' + ((x % count + count) % count) + '/' + y + '.png';
                tile.style.left = (x * 256 - left) + 'px';
                tile.style.top = (y * 256 - top) + 'px';
                map.append(tile);
            }
        }
    }
    function setPin(lat, lon) {
        field.value = lat.toFixed(6) + ', ' + lon.toFixed(6);
        draw();
    }
    function shift(dx, dy) {
        const p = pixels();
        const size = 256 * 2 ** zoom;
        const y = Math.max(0, Math.min(size, p.y + dy));
        setPin(Math.atan(Math.sinh(Math.PI * (1 - 2 * y / size))) * 180 / Math.PI,
            (((p.x + dx) / size * 360) % 360 + 360) % 360 - 180);
        status.textContent = 'Pin adjusted.';
    }
    function reset() {
        if (pending) pending.abort();
        field.value = '';
        status.textContent = '';
        draw();
    }
    map.addEventListener('click', event => {
        const rect = map.getBoundingClientRect();
        shift(event.clientX - rect.left - rect.width / 2, event.clientY - rect.top - rect.height / 2);
    });
    map.addEventListener('keydown', event => {
        const arrows = {ArrowLeft: [-8,0], ArrowRight: [8,0], ArrowUp: [0,-8], ArrowDown: [0,8]};
        if (!arrows[event.key]) return;
        event.preventDefault();
        shift(...arrows[event.key]);
    });
    panel.querySelectorAll('[data-zoom]').forEach(button => button.addEventListener('click', () => {
        zoom = Math.max(2, Math.min(19, zoom + Number(button.dataset.zoom)));
        draw();
    }));
    async function lookup() {
        if (!allowed()) return;
        const query = address.value.trim();
        if (!query) { status.textContent = 'Enter the venue address first.'; address.focus(); return; }
        if (!cache.has(query) && Date.now() - lastLookup < 1100) return;
        const request = new AbortController();
        pending = request;
        find.disabled = true;
        status.textContent = 'Finding address…';
        try {
            if (!cache.has(query)) {
                const url = new URL(panel.dataset.search);
                url.search = new URLSearchParams({q: query, format: 'jsonv2', limit: '1'});
                lastLookup = Date.now();
                const response = await fetch(url, {signal: request.signal, credentials: 'omit', referrerPolicy: 'origin'});
                if (!response.ok) throw new Error();
                const [result] = await response.json();
                if (!result || !valid(Number(result.lat), Number(result.lon))) {
                    status.textContent = 'Address not found. Try the street, city and postal code.';
                    return;
                }
                cache.set(query, result);
            }
            if (query !== address.value.trim() || request.signal.aborted) return;
            const result = cache.get(query);
            zoom = 17;
            setPin(Number(result.lat), Number(result.lon));
            status.textContent = 'Check the pin for ' + result.display_name + '.';
        } catch (error) {
            if (!request.signal.aborted) status.textContent = 'Address lookup is unavailable. Try again or save using the street address.';
        } finally {
            find.disabled = !allowed();
        }
    }
    find.addEventListener('click', lookup);
    panel.querySelector('.spickle-clear').addEventListener('click', reset);
    function authorize(){
        find.disabled = !allowed();
        if (!allowed()) pending?.abort();
        draw();
    }
    consent.addEventListener('change',authorize);
    panel.addEventListener('toggle',authorize);
    field.addEventListener('change', draw);
    window.addEventListener('resize', () => { if (panel.open && center) draw(); });
    jQuery(document).ajaxSuccess((event, xhr, settings) => {
        if (new URLSearchParams(settings.data).get('action') === 'add-tag' &&
            xhr.responseXML?.querySelector('term, taxonomy') && !xhr.responseXML.querySelector('wp_error')) {
            reset();
            consent.checked=false;
            panel.open = false;
        }
    });
})();
