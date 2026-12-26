export const T = JSON.parse(document.getElementById('texts').textContent);
export const text = (key, values = {}) => Object.entries(values).reduce((s, [k, v]) => s.replace(':' + k, v), T[key]);

export const $ = (selector, root = document) => root.querySelector(selector);
export const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

export const digits = (value) => String(value).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));

/** Whole taka typed by a person, as paisa. Null when it is not a whole amount. */
export function toPaisa(value) {
    const clean = digits(value).replace(/[৳,\s]/g, '');
    return /^\d{1,8}$/.test(clean) ? Number(clean) * 100 : null;
}

/** Same grouping as taka() in PHP: ৳1,25,000 */
export function taka(paisa) {
    const whole = String(Math.floor(Math.abs(paisa) / 100));
    const rest = Math.abs(paisa) % 100;
    const head = whole.slice(0, -3).replace(/\B(?=(\d{2})+$)/g, ',');
    return (paisa < 0 ? '−' : '') + '৳' + (head ? head + ',' : '') + whole.slice(-3) + (rest ? '.' + String(rest).padStart(2, '0') : '');
}

export const phone = (value) => digits(value).replace(/\D/g, '').replace(/^(00)?880?(?=1)/, '0');

/** crypto.randomUUID needs https, and a phone on the shop's wifi may open http. */
export function uuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const hex = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

/** Copies a <template> row and puts text into its [data-put] elements. */
export function clone(id, values) {
    const row = document.getElementById(id).content.firstElementChild.cloneNode(true);
    $$('[data-put]', row).forEach((el) => { el.textContent = values[el.dataset.put]; });
    return row;
}

/** Is the place inside this outline? Counts how many sides lie to one side of it. */
export function inside(corners, lat, lng) {
    return corners.reduce((is, [aLat, aLng], i) => {
        const [bLat, bLng] = corners.at(i - 1);
        return (aLat > lat) !== (bLat > lat) && lng < ((bLng - aLng) * (lat - aLat)) / (bLat - aLat) + aLng ? !is : is;
    }, false);
}
