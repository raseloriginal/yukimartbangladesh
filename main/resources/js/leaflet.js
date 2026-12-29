import { T } from './util';

/** Leaflet with Google's map pictures under what we draw. Empty tiles: pins and areas show on a plain background. */
export async function leaflet(canvas, tiles, options = {}) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const map = L.map(canvas, { zoomControl: false, scrollWheelZoom: false, ...options });
    if (tiles) {
        L.tileLayer(tiles, { maxZoom: 20, subdomains: '0123', attribution: 'Google' }).addTo(map);
    } else {
        map.getContainer().append(el('p', 'absolute inset-x-3 top-3 z-[500] rounded-box border border-marigold bg-marigold-light px-3 py-2 text-center font-semibold', T.map_off));
    }
    return [L, map];
}

export const el = (tag, className, content = '') => Object.assign(document.createElement(tag), { className, textContent: content });
