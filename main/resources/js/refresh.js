import { $, $$ } from './util';

/**
 * Brings the open page up to date without opening it again: only what differs is changed, so the person stays
 * where they were. Gives false when the page cannot do that safely; then the caller opens it the usual way.
 */

// These pages keep their own numbers in the script. They are always opened afresh.
const OWN_STATE = '[data-order], [data-assign], [data-draw], [data-trip-map], [data-collect], [data-outside], [data-returns], [data-settle], [data-pay], [data-stepper], [data-location], [data-shop], [data-before-login]';

/** Parts a script attaches to once, when the page opens. A new one would be dead until then. */
const scripted = (root) => [
    ...$$('[data-areas]', root).map(() => 'areas'),
    ...$$('[data-map]', root).map((el) => `map ${el.closest('dialog')?.id} ${JSON.stringify(el.dataset)}`),
    ...$$('[data-amount]', root).map((el) => `amount ${el.closest('dialog').id}`),
    ...$$('[data-prices] input[data-old]', root).map((el) => `price ${el.dataset.id} ${el.dataset.point}`),
    ...$$('[data-prices], #product form, #coupon form, [data-pick-partner]', root).map((el) => `${el.tagName} ${el.closest('[id]')?.id}`),
];

/** What the page says, and the newest order on it. */
export const sign = (page) => ({
    words: $('main', page)?.textContent.replace(/\s+/g, ' ').trim(),
    newest: Math.max(0, ...$$('[data-newest]', page).map((el) => Number(el.dataset.newest))),
});

// Read before any other script has touched the page.
export let shown = sign(document);
let has = scripted(document);

const KEPT = 'toast';
try {
    const message = sessionStorage.getItem(KEPT);
    sessionStorage.removeItem(KEPT);
    if (message) document.body.insertAdjacentHTML('beforeend', message);
} catch { /* storage is switched off: only the message is lost */ }

export async function fetchPage(url, headers = {}) {
    const reply = await fetch(url, { headers });
    return { reply, page: reply.ok ? new DOMParser().parseFromString(await reply.text(), 'text/html') : null };
}

const keyOf = (node) => (node.nodeType === 1 ? node.id || node.dataset.key || node.dataset.product || '' : '');

/** Makes "old" read like "fresh", keeping every element that is still there, with what is attached to it. */
function morph(old, fresh) {
    if (old.nodeType !== 1) {
        if (old.data !== fresh.data) old.data = fresh.data;
        return;
    }
    // Whether something is folded out is the person's choice.
    const mine = (name) => name === 'open' && (old.tagName === 'DETAILS' || old.tagName === 'DIALOG');
    // The area map draws itself again from this; what Leaflet put on the element stays.
    if (old.matches('[data-areas]')) return void old.setAttribute('data-areas', fresh.getAttribute('data-areas'));
    for (const { name } of [...old.attributes]) if (!fresh.hasAttribute(name) && !mine(name)) old.removeAttribute(name);
    for (const { name, value } of fresh.attributes) if (old.getAttribute(name) !== value && !mine(name)) old.setAttribute(name, value);
    if (old.matches('[data-map]')) return; // the map draws its own inside

    const left = [...old.childNodes].filter((node) => !node.dataset || !('keep' in node.dataset));
    [...fresh.childNodes].forEach((next, i) => {
        const at = left.findIndex((node) => node.nodeName === next.nodeName && keyOf(node) === keyOf(next));
        const node = at < 0 ? document.importNode(next, true) : left.splice(at, 1)[0];
        if (old.childNodes[i] !== node) old.insertBefore(node, old.childNodes[i] ?? null);
        if (at >= 0) morph(node, next);
    });
    left.forEach((node) => node.remove());
}

export async function refresh(url = location.href) {
    if ($(OWN_STATE)) return false;
    let got;
    try {
        got = await fetchPage(url);
    } catch {
        return false;
    }
    const { reply, page } = got;
    if (!page || reply.redirected) return false;
    if ($(OWN_STATE, page) || scripted(page).some((part) => !has.includes(part))) {
        // The message was given out with this copy: carry it to the page that opens next.
        try { sessionStorage.setItem(KEPT, $('[data-key=toast]', page)?.outerHTML ?? ''); } catch { /* as above */ }
        return false;
    }
    $('[data-key=toast]')?.remove(); // a new one starts its five seconds afresh
    morph(document.body, page.body);
    shown = sign(page);
    has = scripted(page);
    if (new URL(url, location.href).pathname !== location.pathname) history.replaceState(null, '', url);
    document.dispatchEvent(new CustomEvent('page:refreshed'));
    return true;
}
