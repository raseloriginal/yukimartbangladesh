import { showError } from './forms';
import { circle, clean, crosses, metres, overlap } from './geometry';
import { el, leaflet } from './leaflet';
import { startBar, stopBar } from './smooth';
import { $, $$, T, inside, text } from './util';

// A3: the admin taps the corners of an area on the map. Corners can be dragged, added between two others, and deleted.
const box = $('[data-draw]');
if (box) {
    const form = $('#area');
    const saved = JSON.parse(box.dataset.draw);
    const problem = $('[data-error=boundary]', form);
    let corners = [];
    let past = []; // the shape before every change, for undo
    let picked = null;
    let editing = null;
    let draw = () => {};
    let look = () => {};

    const others = () => saved.filter((a) => a !== editing);
    const over = () => (corners.length > 2 ? others().filter((a) => overlap(clean(corners), a.boundary)) : []);
    const wrong = (hit = over()) => {
        if (corners.length < 3) return '';
        if (crosses(clean(corners))) return T.crosses;
        return hit.length ? text('overlaps', { names: hit.map((a) => a.name).join(', ') }) : '';
    };
    /** Tells at once what is wrong with the shape, and how big it is. */
    const tell = (hit) => {
        const message = wrong(hit);
        $('[data-message]', problem).textContent = message;
        problem.hidden = !message;
        $('[data-size]').textContent = corners.length > 2 ? text('area_size', { n: corners.length, km: (metres(corners) / 1e6).toFixed(2) }) : '';
        return message;
    };
    const changed = () => {
        $('[data-undo]').disabled = !past.length;
        $('[data-drop]').disabled = picked === null;
        draw();
        tell();
    };
    const remember = () => past.push(corners.map((c) => [...c]));

    form.addEventListener('form:data', (event) => {
        // An old area keeps its shape when only its name changes, even if it was drawn over another one.
        const same = editing && JSON.stringify(corners) === JSON.stringify(editing.boundary);
        const message = corners.length < 3 ? T.corners : same ? '' : wrong();
        if (message) {
            event.preventDefault();
            showError(form, message, 'boundary');
            return;
        }
        event.detail.set('boundary', JSON.stringify(corners));
    });
    $('[data-undo]').addEventListener('click', () => {
        corners = past.pop();
        picked = null;
        changed();
    });
    $('[data-drop]').addEventListener('click', () => {
        remember();
        corners.splice(picked, 1);
        picked = null;
        changed();
    });

    /** Puts a saved area into the form, or empties it for a new one. */
    const open = (area) => {
        editing = area;
        corners = area ? area.boundary.map((c) => [...c]) : [];
        past = [];
        picked = null;
        form.reset();
        form.action = area ? area.url : form.dataset.new;
        $('[type=checkbox][name=active]', form).checked = area?.active ?? true;
        if (area) {
            form.elements.name.value = area.name;
            form.elements.partner_id.value = area.partner_id;
            const button = $('[data-open=delete-area]');
            button.dataset.action = area.delete_url;
            button.dataset.fill = JSON.stringify({ ask: text('delete_ask', { name: area.name }) });
        }
        $$('[data-only]', form).forEach((e) => { e.hidden = e.dataset.only !== (area ? 'edit' : 'new'); });
        changed();
        if (area) look(corners);
        box.scrollIntoView({ block: 'nearest' });
    };
    $('[type=checkbox][name=active]', form).checked = true;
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
            L.polygon(area.boundary, { color: area.color, weight: 3, dashArray: area.active ? null : '3 7', fillColor: `url(#area-${area.pattern})`, fillOpacity: area.active ? 1 : 0.4, interactive: false }).addTo(map),
            fixed(L.latLngBounds(area.boundary).getCenter(), label(area.name, area.active ? area.partner : T.area_closed, 'border-2 border-ink bg-white')),
        ]]));

        /** A corner close to another area sits exactly on its corner or line, so no gap stays between them. */
        const snap = ({ lat, lng }) => {
            const at = map.project([lat, lng]);
            let best = [lat, lng];
            let near = 14; // pixels
            const lines = others().flatMap(({ boundary }) => boundary.map((from, i) => [from, boundary[(i + 1) % boundary.length]]));
            for (const [from] of lines) {
                const far = at.distanceTo(map.project(from));
                if (far < near) [near, best] = [far, from];
            }
            if (near < 14) return [...best];
            for (const [from, to] of lines) {
                const [a, b] = [map.project(from), map.project(to)];
                const way = b.subtract(a);
                const t = Math.min(1, Math.max(0, ((at.x - a.x) * way.x + (at.y - a.y) * way.y) / (way.x ** 2 + way.y ** 2 || 1)));
                const far = at.distanceTo(a.add(way.multiplyBy(t)));
                if (far < near) [near, best] = [far, [from[0] + t * (to[0] - from[0]), from[1] + t * (to[1] - from[1])]];
            }
            return best;
        };

        const shape = L.polygon([], { color: '#1F5FBF', weight: 3, dashArray: '8 6', fillColor: '#FFFFFF', fillOpacity: 0.75, interactive: false }).addTo(map);
        const icon = (colors) => L.divIcon({ className: '', html: `<span class="block rounded-full ${colors}"></span>`, iconSize: [44, 44], iconAnchor: [22, 22] });
        const dot = icon('m-3 size-5 border-4 border-blue bg-white');
        const chosen = icon('m-2.5 size-6 border-4 border-ink bg-marigold');
        const between = icon('m-4 size-3 border-2 border-blue bg-blue-light');
        let dots = [];
        let mine = null;
        let quiet = 0; // letting go of a corner is not a tap on the map
        const redraw = () => {
            const hit = over();
            const bad = tell(hit);
            shape.setLatLngs(corners).setStyle({ color: bad ? '#B92D1B' : '#1F5FBF' });
            layers.forEach(([line], area) => line.setStyle({ color: hit.includes(area) ? '#B92D1B' : area.color, weight: hit.includes(area) ? 5 : 3 }));
            mine?.remove();
            mine = corners.length > 2 ? fixed(shape.getBounds().getCenter(), label(editing?.name ?? T.new_area, text('n_corners', { n: corners.length }), bad ? 'bg-red text-white' : 'bg-blue text-white')) : null;
        };
        /** Moves corner i with the finger. start() runs first, and can add that corner. */
        const drags = (marker, i, start = () => {}) => marker.on('dragstart', () => {
            remember();
            start();
            dots.forEach((d) => { if (d !== marker && d.options.icon === between) d.setOpacity(0); });
        }).on('drag', ({ latlng }) => {
            corners[i] = snap(latlng);
            marker.setLatLng(corners[i]);
            redraw();
        }).on('dragend', () => {
            quiet = Date.now() + 100;
            picked = i;
            setTimeout(changed);
        });
        draw = () => {
            layers.forEach((parts, area) => parts.forEach((part) => { area === editing ? part.remove() : part.addTo(map); }));
            dots.forEach((d) => d.remove());
            dots = corners.map((corner, i) => drags(L.marker(corner, { icon: i === picked ? chosen : dot, draggable: true, title: text('corner', { n: i + 1 }) }).addTo(map), i).on('click', () => {
                if (Date.now() < quiet) return;
                picked = i === picked ? null : i;
                changed();
            }));
            if (corners.length > 2) {
                corners.forEach((corner, i) => {
                    const next = corners[(i + 1) % corners.length];
                    const middle = [(corner[0] + next[0]) / 2, (corner[1] + next[1]) / 2];
                    const add = () => corners.splice(i + 1, 0, middle);
                    dots.push(drags(L.marker(middle, { icon: between, draggable: true, title: T.corner_between, zIndexOffset: -1000 }).addTo(map), i + 1, add).on('click', () => {
                        if (Date.now() < quiet) return;
                        remember();
                        add();
                        picked = i + 1;
                        changed();
                    }));
                });
            }
            redraw();
        };
        look = (points) => map.fitBounds(points, { padding: [40, 40], maxZoom: 16 });

        // Which area is this place in? A pin that saves nothing.
        const check = $('[data-check]');
        const answer = $('[data-check-answer]');
        let pin = null;
        const dropPin = ({ lat, lng }) => {
            pin?.remove();
            pin = fixed([lat, lng], L.divIcon({ className: '', html: '<span class="block size-5 rounded-full border-4 border-white bg-red shadow-[0_0_0_2px_#14232a]"></span>', iconSize: [20, 20] }));
            const found = others().filter((a) => inside(a.boundary, lat, lng)).map((a) => `${a.name} (${a.active ? a.partner : T.area_closed})`);
            if (corners.length > 2 && inside(corners, lat, lng)) found.unshift(editing?.name ?? T.new_area);
            answer.textContent = found.length ? text('pin_in', { names: found.join(', ') }) : T.pin_nowhere;
        };
        check.addEventListener('click', () => {
            const now = check.getAttribute('aria-pressed') !== 'true';
            check.setAttribute('aria-pressed', now);
            $('span', check).textContent = now ? T.pin_stop : check.dataset.label;
            answer.textContent = now ? T.pin_tap : '';
            if (now) return box.scrollIntoView({ block: 'nearest' });
            pin?.remove();
            pin = null;
        });

        map.on('click', ({ latlng }) => {
            if (Date.now() < quiet) return;
            if (check.getAttribute('aria-pressed') === 'true') return dropPin(latlng);
            remember();
            corners.push(snap(latlng));
            picked = null;
            changed();
        });

        // A circle around the middle of the map, to start from.
        $$('[data-circle]').forEach((button) => button.addEventListener('click', () => {
            const { lat, lng } = map.getCenter();
            remember();
            corners = circle([lat, lng], Number(button.dataset.circle));
            picked = null;
            changed();
            look(corners);
            box.scrollIntoView({ block: 'nearest' });
        }));

        const go = (at) => {
            map.setView(at, 15);
            box.scrollIntoView({ block: 'nearest' });
        };
        const note = $('[data-find-note]');
        const here = $('[data-here]');
        let me = null;
        here.addEventListener('click', () => {
            const failed = () => { here.disabled = false; note.textContent = T.no_gps; };
            note.textContent = '';
            if (!navigator.geolocation) return failed();
            here.disabled = true;
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                here.disabled = false;
                const at = [coords.latitude, coords.longitude];
                me?.remove();
                me = fixed(at, label(T.you, '', 'bg-ink text-white'));
                go(at);
            }, failed, { enableHighAccuracy: true, timeout: 15000 });
        });

        // The search service belongs to OpenStreetMap: it allows one search per press, never one per letter.
        const find = $('[data-find-place]');
        const list = $('[data-found]');
        find?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const words = find.elements.place.value.trim();
            const button = $('button', find);
            if (!words || button.disabled) return;
            button.disabled = true;
            note.textContent = '';
            list.replaceChildren();
            startBar();
            try {
                const query = new URLSearchParams({ q: words, format: 'jsonv2', limit: 5, countrycodes: 'bd', 'accept-language': 'bn', viewbox: map.getBounds().pad(2).toBBoxString() });
                const reply = await fetch(`${find.dataset.findPlace}?${query}`);
                if (!reply.ok) throw new Error(reply.status);
                const places = await reply.json();
                if (!places.length) note.textContent = T.find_none;
                list.replaceChildren(...places.map((place) => {
                    const row = el('li', 'border-t border-line');
                    const choose = el('button', 'min-h-11 w-full py-2 text-left text-pond', place.display_name);
                    choose.type = 'button';
                    choose.addEventListener('click', () => {
                        list.replaceChildren();
                        go([Number(place.lat), Number(place.lon)]);
                    });
                    row.append(choose);
                    return row;
                }));
            } catch {
                note.textContent = T.load_failed;
            } finally {
                button.disabled = false;
                stopBar();
            }
        });

        const all = saved.flatMap((a) => a.boundary);
        if (all.length) look(all);
        else map.setView(JSON.parse(box.dataset.center), 14);
        changed();
    });
}
