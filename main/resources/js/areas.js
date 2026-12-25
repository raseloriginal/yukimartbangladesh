import { showError } from './forms';
import { el, leaflet } from './leaflet';
import { $, $$, T, text } from './util';

// A3: the admin taps the corners of an area on the map. Corners can be dragged.
const box = $('[data-draw]');
if (box) {
    const form = $('#area');
    const saved = JSON.parse(box.dataset.draw);
    let corners = [];
    let editing = null;
    let draw = () => {};
    let look = () => {};

    const changed = () => {
        $('[data-undo]').disabled = !corners.length;
        $('[data-error=boundary]', form).hidden = true;
        draw();
    };

    form.addEventListener('form:data', (event) => {
        if (corners.length < 3) {
            event.preventDefault();
            showError(form, T.corners, 'boundary');
            return;
        }
        event.detail.set('boundary', JSON.stringify(corners));
    });
    $('[data-undo]').addEventListener('click', () => {
        corners.pop();
        changed();
    });

    /** Puts a saved area into the form, or empties it for a new one. */
    const open = (area) => {
        editing = area;
        corners = area ? area.boundary.map((c) => [...c]) : [];
        form.reset();
        form.action = area ? area.url : form.dataset.new;
        if (area) {
            form.elements.name.value = area.name;
            form.elements.partner_id.value = area.partner_id;
        }
        $$('[data-only]').forEach((e) => { e.hidden = e.dataset.only !== (area ? 'edit' : 'new'); });
        changed();
        if (area) look(corners);
        box.scrollIntoView({ block: 'nearest' });
    };
    document.addEventListener('click', ({ target }) => {
        const button = target.closest('[data-area]');
        if (button) open(saved.find((a) => a.id === Number(button.dataset.area)));
        if (target.closest('[data-new-area]')) open(null);
    });

    leaflet(box, box.dataset.tiles, { zoomControl: true, doubleClickZoom: false }).then(([L, map]) => {
        const label = (name, note, colors) => {
            const root = el('span', `absolute flex w-max max-w-[150px] -translate-x-1/2 -translate-y-1/2 flex-col rounded px-2 py-0.5 text-center text-[14px] leading-snug ${colors}`);
            root.append(el('b', 'truncate', name), el('span', 'truncate text-[12px]', note));
            return L.divIcon({ className: '', html: root, iconSize: [0, 0] });
        };
        const fixed = (at, icon) => L.marker(at, { icon, interactive: false, keyboard: false }).addTo(map);
        const layers = new Map(saved.map((area) => [area, [
            L.polygon(area.boundary, { color: area.color, weight: 3, fillColor: `url(#area-${area.pattern})`, fillOpacity: 1, interactive: false }).addTo(map),
            fixed(L.latLngBounds(area.boundary).getCenter(), label(area.name, area.partner, 'border-2 border-ink bg-white')),
        ]]));

        const shape = L.polygon([], { color: '#1F5FBF', weight: 3, dashArray: '8 6', fillColor: '#FFFFFF', fillOpacity: 0.75, interactive: false }).addTo(map);
        const dot = L.divIcon({ className: '', html: '<span class="m-3 block size-5 rounded-full border-4 border-blue bg-white"></span>', iconSize: [44, 44], iconAnchor: [22, 22] });
        let dots = [];
        let mine = null;
        const redraw = () => {
            shape.setLatLngs(corners);
            mine?.remove();
            mine = corners.length > 2 ? fixed(shape.getBounds().getCenter(), label(editing?.name ?? T.new_area, text('n_corners', { n: corners.length }), 'bg-blue text-white')) : null;
        };
        draw = () => {
            layers.forEach((parts, area) => parts.forEach((part) => { area === editing ? part.remove() : part.addTo(map); }));
            dots.forEach((d) => d.remove());
            dots = corners.map((corner, i) => L.marker(corner, { icon: dot, draggable: true, title: text('corner', { n: i + 1 }) }).addTo(map).on('drag', ({ latlng }) => {
                corners[i] = [latlng.lat, latlng.lng];
                redraw();
            }));
            redraw();
        };
        look = (points) => map.fitBounds(points, { padding: [40, 40], maxZoom: 16 });
        map.on('click', ({ latlng }) => {
            corners.push([latlng.lat, latlng.lng]);
            changed();
        });

        const all = saved.flatMap((a) => a.boundary);
        if (all.length) look(all);
        else map.setView(JSON.parse(box.dataset.center), 14);
        draw();
    });
}
