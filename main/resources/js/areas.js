import { showError } from './forms';
import { circle, clean, crosses, metres, overlap } from './geometry';
import { el, leaflet } from './leaflet';
import { $, $$, T, inside, text } from './util';

// A3: the admin picks a tool, draws on the map, then names the area. A tap on a saved area offers to change or delete it.
// Corners can be dragged, added between two others, and deleted.
const box = $('[data-draw]');
if (box) {
    const form = $('#area');
    const saved = JSON.parse(box.dataset.draw);
    const problem = $('[data-error=boundary]', form);
    let corners = [];
    let past = []; // the shape before every change, for undo
    let picked = null;
    let editing = null;
    let mode = null; // null: looking. 'draw': corner by corner. 'rect': two opposite corners.
    let anchor = null; // the first corner of a rectangle
    let center = null; // where this area's delivery man collects the goods
    let placing = false; // the next tap puts the center there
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
        $('[data-center-outside]').hidden = !(center && corners.length > 2 && !inside(corners, ...center));
        const message = wrong(hit);
        for (const el of [problem, $('[data-problem]')]) {
            $('[data-message]', el).textContent = message;
            el.hidden = !message;
        }
        $('[data-size]').textContent = corners.length > 2 ? text('area_size', { n: corners.length, km: (metres(corners) / 1e6).toFixed(2) }) : '';
        return message;
    };
    const changed = () => {
        $('[data-undo]').disabled = !past.length;
        $('[data-drop]').disabled = picked === null;
        $('[data-clear]').disabled = !corners.length;
        $('[data-done]').disabled = corners.length < 3 || !center;
        $('[data-center-word]').textContent = center ? T.center_move : T.center_put;
        hint();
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
        if (center) event.detail.set('center', JSON.stringify(center));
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

    // Start the drawing over. "Undo" brings it back.
    $('[data-clear]').addEventListener('click', () => {
        remember();
        corners = [];
        picked = null;
        changed();
    });

    $('[data-move-center]').addEventListener('click', () => {
        placing = true;
        hint();
        box.scrollIntoView({ block: 'start' });
    });

    /** Puts a saved area into the form, or empties it for a new one. */
    const fill = (area) => {
        form.reset();
        form.action = area ? area.url : form.dataset.new;
        $('[type=checkbox][name=active]', form).checked = area?.active ?? true;
        if (area) {
            form.elements.name.value = area.name;
            form.elements.partner_id.value = area.partner_id;
            const button = $('[data-open=delete-area]', form);
            button.dataset.action = area.delete_url;
            button.dataset.fill = JSON.stringify({ ask: text('delete_ask', { name: area.name }) });
        }
        [form, $('[data-tools]')].forEach((root) => $$('[data-only]', root).forEach((e) => { e.hidden = e.dataset.only !== (area ? 'edit' : 'new'); }));
        // The box's title is the component's own: "add" or "edit".
        $$('#area-save-title [data-only]').forEach((e) => { e.hidden = e.dataset.only !== (area ? 'edit' : 'add'); });
    };
    const hint = () => {
        if (!mode) return;
        $('[data-hint]').textContent = placing ? T.center_tap : !center && corners.length > 2 ? T.center_needed : mode !== 'rect' ? T.tap_corners : anchor ? T.rect_second : T.rect_first;
    };
    /** Starts a new drawing, or changes a saved area. Null as the tool goes back to looking. */
    const start = (tool, area = null) => {
        mode = tool;
        editing = area;
        corners = area ? area.boundary.map((c) => [...c]) : [];
        past = [];
        picked = null;
        anchor = null;
        center = area?.center ? [...area.center] : null;
        placing = Boolean(tool) && !area; // a new area starts with its center
        fill(area);
        $('[data-idle]').hidden = mode !== null;
        $('[data-tools]').hidden = mode === null;
        hint();
        changed();
        if (area) look(corners);
        if (mode) box.scrollIntoView({ block: 'start' }); // the tools stay in sight under the map
    };
    $('[data-draw-new]').addEventListener('click', () => start('draw'));
    $('[data-draw-rect]').addEventListener('click', () => start('rect'));
    $('[data-cancel]').addEventListener('click', () => start(null));
    $('[data-done]').addEventListener('click', () => {
        const same = editing && JSON.stringify(corners) === JSON.stringify(editing.boundary);
        if (!center || (!same && wrong())) return;
        $('#area-save').showModal();
    });
    document.addEventListener('click', ({ target }) => {
        const button = target.closest('[data-area]');
        if (button) start('draw', saved.find((a) => a.id === Number(button.dataset.area)));
    });

    leaflet(box, box.dataset.tiles, { zoomControl: true, doubleClickZoom: false }).then(([L, map]) => {
        // "below" leaves the middle of the shape free for the center's point.
        const label = (name, note, colors, extra = '', below = false) => {
            const root = el('span', `absolute flex w-max max-w-[150px] -translate-x-1/2 ${below ? 'translate-y-[14px]' : '-translate-y-1/2'} flex-col rounded px-2 py-0.5 text-center text-[14px] leading-snug ${colors}`);
            root.append(el('b', 'truncate', name), el('span', 'truncate text-[12px]', note));
            if (extra) root.append(el('b', 'text-[12px] whitespace-nowrap', extra));
            return L.divIcon({ className: '', html: root, iconSize: [0, 0] });
        };
        /** The farthest corner from the center: how far the delivery man may have to go. */
        const farthest = (corners, at) => corners.reduce((best, corner) => (map.distance(at, corner) > map.distance(at, best) ? corner : best));
        const km = (corners, at) => text('short_km', { n: (map.distance(at, farthest(corners, at)) / 1000).toFixed(1) });
        const far = (area) => (area.center ? text('farthest', { distance: km(area.boundary, area.center) }) : '');
        /** A small dot where a saved area's goods are collected. */
        const heart = (area) => L.marker(area.center, { icon: L.divIcon({ className: '', html: '<span class="block size-4 rounded-full border-2 border-white bg-ink"></span>', iconSize: [16, 16] }), title: text('center_of', { name: area.name }), interactive: false, keyboard: false, zIndexOffset: 1000 }); // over the name plate
        const fixed = (at, icon) => L.marker(at, { icon, interactive: false, keyboard: false }).addTo(map);
        /** What can be done with a saved area, on the map where it is. */
        const offer = (area, at) => {
            const card = el('div', 'flex min-w-[170px] flex-col gap-2');
            card.append(el('b', 'text-[17px]', area.name), el('span', 'text-slate', area.active ? area.partner : T.area_closed));
            if (area.center) card.append(el('span', 'font-semibold', far(area)));
            const change = el('button', 'btn btn-small', T.area_change);
            change.type = 'button';
            change.addEventListener('click', () => {
                map.closePopup();
                start('draw', area);
            });
            const drop = el('button', 'btn btn-danger btn-small', T.area_delete);
            drop.type = 'button';
            drop.addEventListener('click', () => {
                map.closePopup();
                fill(area);
                $('[data-open=delete-area]', form).click();
            });
            card.append(change, drop);
            L.popup().setLatLng(at).setContent(card).openOn(map);
        };
        /** A tap on a saved area or its name. While drawing, the tap is only a corner. */
        const tapped = (area, latlng) => {
            if (check.getAttribute('aria-pressed') === 'true') return dropPin(latlng);
            if (!mode && Date.now() >= quiet) offer(area, latlng);
        };
        const layers = new Map(saved.map((area) => {
            const line = L.polygon(area.boundary, { color: area.color, weight: 3, dashArray: area.active ? null : '3 7', fillColor: `url(#area-${area.pattern})`, fillOpacity: area.active ? 1 : 0.4 }).addTo(map);
            const name = L.marker(L.latLngBounds(area.boundary).getCenter(), { icon: label(area.name, area.active ? area.partner : T.area_closed, 'border-2 border-ink bg-white', area.center ? km(area.boundary, area.center) : '', Boolean(area.center)), title: area.name }).addTo(map);
            const span = $(`[data-far="${area.id}"]`);
            if (span) span.textContent = far(area);
            name.on('click', () => tapped(area, name.getLatLng()));
            // The line's tap goes on to the map by itself: there it becomes a corner or the pin.
            line.on('click', ({ latlng }) => { if (!mode && check.getAttribute('aria-pressed') !== 'true') offer(area, latlng); });
            return [area, [line, name, ...(area.center ? [heart(area).addTo(map)] : [])]];
        }));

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
        // The center's word stands above its point, clear of the name plate in the middle of the shape.
        const heartPin = () => {
            const root = el('span', 'absolute flex w-max -translate-x-1/2 -translate-y-[calc(100%-8px)] flex-col items-center gap-0.5');
            root.append(el('b', 'rounded border-2 border-white bg-ink px-2 text-[13px] text-white', T.center), el('span', 'block size-4 rounded-full border-2 border-white bg-ink'));
            return L.divIcon({ className: '', html: root, iconSize: [0, 0] });
        };
        let dots = [];
        let mine = null;
        let hubPin = null;
        let reach = null; // a dashed line from the center to the farthest corner
        let quiet = 0; // letting go of a corner is not a tap on the map
        const redraw = () => {
            const hit = over();
            const bad = tell(hit);
            shape.setLatLngs(corners).setStyle({ color: bad ? '#B92D1B' : '#1F5FBF' });
            layers.forEach(([line], area) => line.setStyle({ color: hit.includes(area) ? '#B92D1B' : area.color, weight: hit.includes(area) ? 5 : 3 }));
            mine?.remove();
            mine = corners.length > 2 ? fixed(shape.getBounds().getCenter(), label(editing?.name ?? T.new_area, text('n_corners', { n: corners.length }), bad ? 'bg-red text-white' : 'bg-blue text-white', center ? km(corners, center) : '', Boolean(center))) : null;
            reach?.remove();
            reach = center && corners.length > 2 ? L.polyline([center, farthest(corners, center)], { color: '#14232A', weight: 2, dashArray: '2 6', interactive: false }).addTo(map) : null;
            if (center && corners.length > 2) $('[data-size]').textContent += `, ${text('farthest', { distance: km(corners, center) })}`;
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
            hubPin?.remove();
            // The center can be dragged, like a corner.
            hubPin = center ? L.marker(center, { icon: heartPin(), draggable: true, title: T.center, zIndexOffset: 500 }).addTo(map) : null;
            hubPin?.on('dragend', () => {
                quiet = Date.now() + 100;
                center = [hubPin.getLatLng().lat, hubPin.getLatLng().lng];
                setTimeout(changed);
            });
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
            if (!mode) return;
            if (placing) {
                center = [latlng.lat, latlng.lng];
                placing = false;
                return changed();
            }
            if (mode === 'rect') {
                const at = snap(latlng);
                if (!anchor) {
                    anchor = at;
                    corners = [at];
                } else {
                    corners = [anchor, [anchor[0], at[1]], at, [at[0], anchor[1]]];
                    anchor = null;
                    mode = 'draw'; // from here the corners are moved like any others
                }
                past = [];
                picked = null;
                hint();
                return changed();
            }
            remember();
            corners.push(snap(latlng));
            picked = null;
            changed();
        });

        // A circle around the middle of the map, to start from.
        $$('[data-circle]').forEach((button) => button.addEventListener('click', () => {
            if (!mode) start('draw');
            // Around this area's center; without one, the middle of the map becomes it.
            center ??= [map.getCenter().lat, map.getCenter().lng];
            placing = false;
            const [lat, lng] = center;
            mode = 'draw';
            anchor = null;
            hint();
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

        const all = saved.flatMap((a) => a.boundary);
        if (all.length) look(all);
        else map.setView(JSON.parse(box.dataset.center), 14);
        start(null);
    });
}
