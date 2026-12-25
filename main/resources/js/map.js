import { $, $$, T } from './util';

const maps = $$('[data-map]');

if (maps.length) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);

    maps.forEach((box) => {
        const pin = L.divIcon({ className: '', html: $('template', box).innerHTML, iconSize: [44, 52], iconAnchor: [22, 50] });
        const map = L.map($('[data-canvas]', box), { scrollWheelZoom: false });
        L.tileLayer(box.dataset.tiles, { maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
        let marker = null;

        const picking = box.hasAttribute('data-pick');
        const form = box.closest('form');
        const put = (lat, lng) => {
            marker ??= L.marker([lat, lng], { icon: pin }).addTo(map);
            marker.setLatLng([lat, lng]);
            if (picking) {
                form.elements.lat.value = lat.toFixed(6);
                form.elements.lng.value = lng.toFixed(6);
                $('[data-chosen]', box).hidden = false;
            }
        };
        const show = (lat, lng) => {
            marker?.remove();
            marker = null;
            map.setView(lat ? [lat, lng] : JSON.parse(box.dataset.center), lat ? 16 : 14);
            if (picking) $('[data-chosen]', box).hidden = true;
            if (lat) put(lat, lng);
        };

        if (picking) {
            map.on('click', (e) => put(e.latlng.lat, e.latlng.lng));
            $('[data-here]', box).addEventListener('click', () => {
                const error = $('[data-gps-error]', box);
                error.hidden = true;
                navigator.geolocation.getCurrentPosition(
                    ({ coords }) => { put(coords.latitude, coords.longitude); map.setView([coords.latitude, coords.longitude], 17); },
                    () => { error.textContent = T.no_gps; error.hidden = false; },
                    { enableHighAccuracy: true, timeout: 15000 },
                );
            });
            box.closest('dialog').addEventListener('dialog:filled', ({ detail }) => {
                map.invalidateSize();
                show(detail.lat, detail.lng);
            });
        } else {
            show(Number(box.dataset.lat), Number(box.dataset.lng));
        }
    });
}
