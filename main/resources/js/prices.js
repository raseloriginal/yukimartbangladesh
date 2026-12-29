import { $, $$, T, taka, text, toPaisa } from './util';
import { showError, clearErrors } from './forms';

const form = $('[data-prices]');

if (form) {
    const inputs = $$('input[data-old]', form);
    const save = $('[data-save]');
    const search = $('[data-search]', form);
    const supplier = $('[data-supplier]', form);

    // An empty box is a price that was never set.
    const changed = (input) => toPaisa(input.value) !== (input.dataset.old === '' ? null : Number(input.dataset.old));

    function mark() {
        let count = 0;
        $$('[data-product]', form).forEach((row) => {
            const cells = $$('input[data-old]', row);
            let rowChanged = false;
            cells.forEach((input) => {
                const isChanged = changed(input);
                input.classList.toggle('bg-marigold-light!', isChanged);
                input.classList.toggle('border-2', isChanged);
                rowChanged ||= isChanged;
                count += isChanged;
            });
            const [selling, ...costs] = cells.map((input) => toPaisa(input.value));
            $('[data-below]', row).hidden = selling === null || !costs.some((cost) => cost !== null && selling < cost);
            $('[data-changed]', row).hidden = !rowChanged;
        });
        save.disabled = count === 0;
        save.textContent = count ? text('price_save', { n: count }) : save.dataset.nothing;
        return count;
    }

    function filter() {
        const q = search.value.trim().toLowerCase();
        const only = supplier.value;
        $$('[data-product]', form).forEach((row) => {
            const has = !only || $(`input[data-point="${only}"]`, row);
            row.hidden = !(row.dataset.product.toLowerCase().includes(q) && has);
        });
        $$('[data-column]', form).forEach((cell) => { cell.hidden = Boolean(only) && cell.dataset.column !== only; });
    }

    form.addEventListener('input', (e) => e.target.matches('[data-old]') && mark());
    form.addEventListener('focusout', (e) => {
        if (!e.target.matches('[data-old]')) return;
        const paisa = toPaisa(e.target.value);
        if (paisa !== null) e.target.value = taka(paisa);
    });
    form.addEventListener('focusin', (e) => e.target.matches('[data-old]') && e.target.select());
    form.addEventListener('form:data', (event) => {
        clearErrors(form);
        const list = inputs.filter(changed);
        const bad = list.find((input) => !toPaisa(input.value));
        if (bad) {
            event.preventDefault();
            showError(form, T.price_bad);
            bad.setAttribute('aria-invalid', 'true');
            bad.focus();
            return;
        }
        list.forEach((input, i) => {
            event.detail.set(`changes[${i}][product]`, input.dataset.id);
            if (input.dataset.point) event.detail.set(`changes[${i}][point]`, input.dataset.point);
            event.detail.set(`changes[${i}][old]`, input.dataset.old);
            event.detail.set(`changes[${i}][new]`, input.value);
        });
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', (e) => e.key === 'Enter' && e.preventDefault());
    supplier.addEventListener('change', filter);
    addEventListener('beforeunload', (e) => { if (!form.dataset.saved && mark()) e.preventDefault(); });

    // Saved, and the page was brought up to date where it is.
    document.addEventListener('form:shown', () => { mark(); filter(); });

    mark();
    filter();
}
