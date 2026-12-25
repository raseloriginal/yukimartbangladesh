/** Leaflet is loaded only on pages with a map. */
export async function leaflet(canvas, tiles, options = {}) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const map = L.map(canvas, { zoomControl: false, scrollWheelZoom: false, ...options });
    L.tileLayer(tiles, { maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
    return [L, map];
}

export const el = (tag, className, content = '') => Object.assign(document.createElement(tag), { className, textContent: content });
