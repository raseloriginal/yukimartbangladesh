import { $$ } from './util';

// Ticking off the packets at the supplier. Kept on this phone, so a reload does not lose them.
const KEY = 'packed';
const read = () => {
    try { return new Set(JSON.parse(localStorage.getItem(KEY)) ?? []); } catch { return new Set(); }
};
const boxes = $$('[data-packed]');
if (boxes.length) {
    const done = read();
    boxes.forEach((box) => { box.checked = done.has(box.dataset.packed); });
    document.addEventListener('change', ({ target }) => {
        if (!target.matches('[data-packed]')) return;
        const now = read();
        if (target.checked) now.add(target.dataset.packed);
        else now.delete(target.dataset.packed);
        // The same packet is listed on the page and on the supplier's sheet.
        boxes.filter((box) => box.dataset.packed === target.dataset.packed).forEach((box) => { box.checked = target.checked; });
        try { localStorage.setItem(KEY, JSON.stringify([...now].slice(-500))); } catch { /* the ticks stay until the page closes */ }
    });
}
