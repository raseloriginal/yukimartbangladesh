import { $, $$, text } from './util';

// The admin ticks the products a partner sells.
const form = $('[data-assign]');
if (form) {
    const boxes = $$('input[name="products[]"]', form);
    const groups = $$('[data-group]', form);
    const search = $('[data-search]', form);
    const count = $('[data-count]');
    const all = $('[data-all]', form);
    const before = boxes.map((box) => box.checked);
    const shown = (root = form) => $$('[data-item]', root).filter((row) => !row.hidden).map((row) => $('input', row));
    const every = (list) => list.length > 0 && list.every((box) => box.checked);

    const draw = () => {
        count.textContent = text('assign_n', { n: boxes.filter((box) => box.checked).length, all: boxes.length });
        [[all, shown()], ...groups.map((group) => [$('[data-group-all]', group), shown(group)])].forEach(([box, list]) => {
            box.checked = every(list);
            box.indeterminate = !box.checked && list.some((b) => b.checked);
        });
    };
    form.addEventListener('change', ({ target }) => {
        const list = target === all ? shown() : target.matches('[data-group-all]') ? shown(target.closest('[data-group]')) : [];
        list.forEach((box) => { box.checked = target.checked; });
        draw();
    });
    search.addEventListener('input', () => {
        const q = search.value.normalize('NFC').trim().toLowerCase();
        $$('[data-item]', form).forEach((row) => { row.hidden = !row.dataset.item.normalize('NFC').toLowerCase().includes(q); });
        groups.forEach((group) => { group.hidden = !shown(group).length; });
        draw();
    });
    search.addEventListener('keydown', (e) => e.key === 'Enter' && e.preventDefault());
    addEventListener('beforeunload', (e) => { if (!form.dataset.saved && boxes.some((box, i) => box.checked !== before[i])) e.preventDefault(); });
    draw();
}

const pick = $('[data-pick-partner]');
pick?.addEventListener('change', () => { if (pick.value) location.assign(pick.value); });
