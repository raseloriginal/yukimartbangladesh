import { T } from './util';

const API = 'https://tile.googleapis.com';
const KEPT = 'google-map';

/** Google gives out its map pictures in a session, good for about two weeks. One is kept on this phone. */
async function session(key) {
    try {
        const kept = JSON.parse(localStorage.getItem(KEPT));
        if (kept?.key === key && kept.until > Date.now()) return kept.session;
    } catch { /* storage is off, or holds something old: ask again */ }
    const reply = await fetch(`${API}/v1/createSession?key=${encodeURIComponent(key)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ mapType: 'roadmap', language: 'bn', region: 'BD', highDpi: true, scale: 'scaleFactor2x' }),
    });
    if (!reply.ok) throw new Error(reply.status);
    const { session: token, expiry } = await reply.json();
    try {
        localStorage.setItem(KEPT, JSON.stringify({ key, session: token, until: (Number(expiry) - 86400) * 1000 }));
    } catch { /* then every page asks */ }
    return token;
}

/** Puts Google's map under what we draw. Without it the pins and areas still show. */
async function google(L, map, key) {
    const off = () => map.getContainer().append(el('p', 'absolute inset-x-3 top-3 z-[500] rounded-box border border-marigold bg-marigold-light px-3 py-2 text-center font-semibold', T.map_off));
    if (!key) return off();
    try {
        const query = `session=${await session(key)}&key=${encodeURIComponent(key)}`;
        L.tileLayer(`${API}/v1/2dtiles/{z}/{x}/{y}?${query}`, { maxZoom: 19 }).addTo(map);
        // Google asks for its name and for whose map data is in view.
        let shown = null;
        const credit = async () => {
            const view = map.getBounds();
            const edges = new URLSearchParams({ zoom: Math.round(map.getZoom()), north: Math.min(90, view.getNorth()), south: Math.max(-90, view.getSouth()), east: Math.min(180, view.getEast()), west: Math.max(-180, view.getWest()) });
            const reply = await fetch(`${API}/tile/v1/viewport?${query}&${edges}`).catch(() => null);
            const copyright = reply?.ok ? (await reply.json()).copyright : '';
            const line = copyright ? `Google Maps · ${copyright.replace(/[<>&]/g, '')}` : 'Google Maps';
            if (shown) map.attributionControl.removeAttribution(shown);
            map.attributionControl.addAttribution(shown = line);
        };
        map.on('moveend', credit);
        if (map._loaded) credit();
    } catch {
        try { localStorage.removeItem(KEPT); } catch { /* as above */ }
        off();
    }
}

/** Leaflet is loaded only on pages with a map. */
export async function leaflet(canvas, key, options = {}) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const map = L.map(canvas, { zoomControl: false, scrollWheelZoom: false, ...options });
    google(L, map, key);
    return [L, map];
}

export const el = (tag, className, content = '') => Object.assign(document.createElement(tag), { className, textContent: content });
