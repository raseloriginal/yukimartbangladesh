import { forgetKey } from './forms';
import { el, leaflet } from './leaflet';
import { refresh } from './refresh';
import { startBar, stopBar } from './smooth';
import { $, $$, text } from './util';

const box = $('[data-trip-map]');
const areas = $('[data-areas]');

const metres = (a, b) => {
    const rad = Math.PI / 180;
    const x = (b.lng - a.lng) * rad * Math.cos(((a.lat + b.lat) / 2) * rad);
    const y = (b.lat - a.lat) * rad;
    return Math.sqrt(x * x + y * y) * 6371000;
};
const distance = (m) => (m < 1000 ? text('metres', { n: Math.max(10, Math.round(m / 10) * 10) }) : text('km', { n: (m / 1000).toFixed(1) }));

/** Leaflet lets people tab to a marker, but Enter only opens popups. */
const pressable = (marker, action) => marker.on('click', action).on('keydown', ({ originalEvent }) => {
    if (originalEvent.key !== 'Enter') return;
    originalEvent.preventDefault(); // or the same key press closes what it opened
    action();
});

/** D2 and D6: pins, the nearest one chosen, and his own place. Everything also works without a map or GPS. */
if (box) {
    const points = JSON.parse(box.dataset.points);
    const collecting = box.dataset.tripMap === 'collect';
    let me = null;
    let chosen = null;
    let picked = false;
    let draw = () => {};

    const placed = points.filter((p) => p.lat !== null);
    const away = (p) => (me && p.lat !== null ? metres(me, p) : null);
    /** Own store first, then the nearest. */
    const sorted = () => points.filter((p) => p.needed).sort((a, b) => (collecting && (b.kind === 'own_store') - (a.kind === 'own_store')) || (away(a) ?? 1e9) - (away(b) ?? 1e9));
    const openSheet = (id) => document.getElementById(`sheet-${id}`).showModal();

    function show() {
        const order = sorted();
        if (!picked || !points.includes(chosen)) chosen = order[0] ?? null;
        if (collecting) {
            const take = $('[data-take]');
            if (take && chosen) take.textContent = text('take_from', { name: chosen.name });
        } else {
            const ready = me !== null;
            $$('[data-with-gps]').forEach((e) => { e.hidden = !ready && gps === 'off'; });
            $('[data-gps-wait]').hidden = ready || gps === 'off';
            $('[data-no-gps]').hidden = gps !== 'off';
            $('[data-gps-on]').hidden = gps !== 'off';
            $('[data-chosen]').hidden = !ready;
            const directions = $('[data-directions]');
            directions.hidden = !ready;
            if (ready) {
                $('[data-chosen-name]').textContent = chosen.name;
                $('[data-chosen-away]').textContent = text(chosen === order[0] ? 'nearest' : 'away', { distance: distance(away(chosen)) });
                $('[data-chosen-url]').href = chosen.url;
                directions.href = `https://www.google.com/maps/dir/?api=1&destination=${chosen.lat},${chosen.lng}`;
                const list = $('[data-stops]');
                order.forEach((p) => {
                    const row = $(`[data-stop="${p.id}"]`);
                    row.hidden = p === chosen;
                    $('[data-away]', row).textContent = text('away', { distance: distance(away(p)) });
                    list.append(row);
                });
                $('[data-next]').hidden = order.length < 2;
            }
        }
        draw();
    }

    let gps = 'wait';
    let watch = null;
    let fit = () => {};
    function locate(byHand = false) {
        const failed = () => {
            if (me) return;
            gps = 'off';
            const error = $('[data-gps-error]');
            if (error) error.hidden = !byHand;
            show();
        };
        if (!navigator.geolocation) return failed();
        if (watch !== null) navigator.geolocation.clearWatch(watch);
        watch = navigator.geolocation.watchPosition(({ coords }) => {
            const first = !me;
            const here = { lat: coords.latitude, lng: coords.longitude };
            if (!first && metres(me, here) < 15) return;
            me = here;
            gps = 'on';
            const error = $('[data-gps-error]');
            if (error) error.hidden = true;
            show();
            if (first || byHand) fit();
            byHand = false;
        }, failed, { enableHighAccuracy: true, timeout: 15000, maximumAge: 10000 });
    }

    document.addEventListener('click', (event) => {
        const sheet = event.target.closest('[data-sheet]');
        if (sheet) openSheet(sheet.dataset.sheet);
        if (event.target.closest('[data-take]') && chosen) openSheet(chosen.id);
        if (event.target.closest('[data-gps-on]')) locate(true);
        if (event.target.closest('[data-locate]')) me ? fit() : locate(true);
    });
    show();
    locate();

    leaflet($('[data-canvas]', box), box.dataset.tiles).then(([L, map]) => {
        const shapes = Object.fromEntries($$('[data-shape]', box).map((t) => [t.dataset.shape, t.dataset]));
        const markers = new Map();
        let mine = null;
        let line = null;
        const icon = (p) => {
            const main = p === chosen;
            const home = p.kind === 'home';
            const fill = !p.needed ? '#166B3F' : main && !home ? '#F2A900' : home ? '#FFFFFF' : '#0F4C5C';
            const ink = main && !home ? '#14232A' : home ? '#0F4C5C' : '#FFFFFF';
            const size = main ? [53, 62] : [44, 52];
            const root = el('span', 'flex w-[170px] flex-col items-center');
            root.innerHTML = `<svg width="${size[0]}" height="${size[1]}" viewBox="0 0 44 52"><path d="${shapes[p.kind].d}" fill="${fill}" stroke="${ink}" stroke-width="2.5" stroke-linejoin="round"/><path d="${p.needed ? shapes[p.kind].mark : shapes.done.mark}" fill="none" stroke="${ink}" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
            const label = el('span', `rounded px-2 py-0.5 text-center text-[14px] leading-snug ${main ? 'border-2 border-ink bg-marigold' : 'bg-white'}`);
            label.append(el('b', 'block', p.name));
            // Shops can stand close together, so only the chosen one shows what it has.
            const note = [main || !p.needed ? p.note : '', main && away(p) !== null && !home ? text('away', { distance: distance(away(p)) }) : ''].filter(Boolean).join(', ');
            if (note) label.append(el('span', p.needed ? 'block' : 'block font-semibold text-green', note));
            root.append(label);
            return L.divIcon({ className: '', html: root, iconSize: [170, size[1]], iconAnchor: [85, size[1] - 2] });
        };
        draw = () => {
            placed.forEach((p) => {
                if (!markers.has(p)) {
                    const pick = () => {
                        picked = p.needed;
                        if (p.needed) chosen = p;
                        show();
                        if (collecting) openSheet(p.id);
                    };
                    markers.set(p, pressable(L.marker([p.lat, p.lng], { icon: icon(p), title: p.name, riseOnHover: true }), pick).addTo(map));
                }
                markers.get(p).setIcon(icon(p)).setZIndexOffset(p === chosen ? 1000 : 0);
            });
            line?.remove();
            if (me) {
                mine ??= L.marker(me, { icon: L.divIcon({ className: '', html: $('[data-me]', box).innerHTML, iconSize: [60, 66], iconAnchor: [30, 22] }), interactive: false, keyboard: false }).addTo(map);
                mine.setLatLng(me);
                if (chosen?.lat != null) line = L.polyline([me, chosen], { color: '#1F5FBF', weight: 5, dashArray: '1 11', interactive: false }).addTo(map);
            }
        };
        fit = () => {
            map.invalidateSize();
            const all = [...placed, ...(me ? [me] : [])].map((p) => [p.lat, p.lng]);
            if (all.length) map.fitBounds(all, { paddingTopLeft: [60, 70], paddingBottomRight: [60, 60], maxZoom: 16 });
        };
        fit();
        draw();
        // The map was hidden while GPS was off.
        new ResizeObserver(() => map.invalidateSize()).observe($('[data-canvas]', box));
    }).catch(() => {});
}

/**
 * P4: tap areas to put them in one trip. The chosen ones are filled, the others have a dashed line.
 * The page is brought up to date where it is; the map stays as the person left it.
 */
if (areas) {
    let busy = false;
    const choose = async (url) => {
        if (busy) return; // the next tap counts from the new choice, not the old one
        busy = true;
        startBar();
        // What is sent changes with the areas, so it is a new thing to the server.
        const form = $('#dispatch');
        if (form) forgetKey(form);
        if (await refresh(url)) {
            history.replaceState(null, '', url);
            stopBar();
            busy = false;
        } else {
            location.assign(url);
        }
    };
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-tap-area]');
        if (!link || event.button || event.ctrlKey || event.metaKey) return;
        event.preventDefault();
        choose(link.href);
    });

    leaflet(areas, areas.dataset.tiles).then(([L, map]) => {
        L.control.zoom({ position: 'bottomright' }).addTo(map);
        const drawn = L.layerGroup().addTo(map);
        const bounds = L.latLngBounds();
        const draw = () => {
            drawn.clearLayers();
            JSON.parse(areas.dataset.areas).forEach((area) => {
                const go = () => choose(area.url);
                const shape = L.polygon(area.boundary, area.chosen ? { color: '#0F4C5C', weight: 4, fillOpacity: 0.3 } : { color: '#4C5F67', weight: 3, dashArray: '8 7', fillColor: '#FFFFFF', fillOpacity: 0.35 })
                    .addTo(drawn).on('click', go);
                bounds.extend(shape.getBounds());
                const label = el('span', `flex w-max -translate-x-1/2 -translate-y-1/2 flex-col rounded-box border-2 border-pond px-3 py-1.5 text-center text-[14px] leading-snug ${area.chosen ? 'bg-pond text-white' : 'bg-white'}`);
                label.append(el('b', 'text-[16px]', area.name), el('span', '', area.count));
                pressable(L.marker(shape.getBounds().getCenter(), { icon: L.divIcon({ className: '', html: label, iconSize: [0, 0] }), title: area.name }), go).addTo(drawn);
            });
        };
        draw();
        const fit = () => map.fitBounds(bounds, { padding: [16, 16] });
        fit();
        new ResizeObserver(() => { map.invalidateSize(); fit(); }).observe(areas);
        document.addEventListener('page:refreshed', draw);
    }).catch(() => {});
}

// P4: a second open trip for the same man is allowed, with a warning.
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-man]')) $('[data-busy-note]').hidden = !('busy' in event.target.selectedOptions[0].dataset);
});
