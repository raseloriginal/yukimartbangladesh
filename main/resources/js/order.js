import { $, $$, T, clone, digits, phone, taka } from './util';
import { showError, clearErrors } from './forms';

/** The product list and totals on Add Order and on an open order. The server works everything out again. */
const form = $('[data-order]');

if (form) {
    const config = JSON.parse($('#order-config').textContent);
    const products = new Map(config.products.map((p) => [p.id, p]));
    const lines = new Map(config.lines.map((l) => [l.id, l]));
    let areaCost = config.areaCost;
    const original = JSON.stringify([...lines.values()].map((l) => [l.id, l.quantity]));

    const list = $('[data-lines]', form);
    const found = $('[data-found]', form);
    const search = $('[data-product-search]', form);

    function totals() {
        let subtotal = 0;
        lines.forEach((l) => { subtotal += l.price * l.quantity; });
        const c = config.coupon;
        let discount = 0;
        if (c && subtotal >= c.min) {
            discount = c.type === 'percent' ? Math.floor((subtotal * c.value) / 10000) * 100 : Math.min(c.value, subtotal);
        }
        const free = config.freeMin !== null && subtotal - discount >= config.freeMin;
        const delivery = free ? 0 : areaCost;
        return { subtotal, discount, delivery, free, total: subtotal - discount + (delivery ?? 0) };
    }

    function drawTotals() {
        const t = totals();
        $('[data-total=goods]', form).textContent = taka(t.subtotal);
        $('[data-total=delivery]', form).textContent = !lines.size || t.delivery === null ? '—' : t.free ? T.free : taka(t.delivery);
        $('[data-total=total]', form).textContent = lines.size && t.delivery !== null ? taka(t.total) : '—';
        const discount = $('[data-total=discount]', form);
        if (discount) discount.textContent = taka(t.discount);
        lines.forEach((l) => { $(`[data-line="${l.id}"] [data-sum]`, form).textContent = taka(l.price * l.quantity); });
        const save = $('[data-needs-change]');
        if (save) save.disabled = original === JSON.stringify([...lines.values()].map((l) => [l.id, l.quantity]));
    }

    function drawLines() {
        list.replaceChildren(...[...lines.values()].map((line) => {
            const row = clone('line-row', { name: line.name, unit: line.unit, price: taka(line.price) });
            row.dataset.line = line.id;
            const photo = $('[data-photo]', row);
            if (photo && line.photo) photo.replaceWith(picture(line.photo, photo.className));
            const input = $('input', row);
            input.value = line.quantity;
            input.setAttribute('aria-label', line.name);
            input.addEventListener('input', () => {
                line.quantity = Math.min(9999, Number(digits(input.value).replace(/\D/g, '')) || 0);
                drawTotals();
            });
            input.addEventListener('focus', () => input.select());
            input.addEventListener('blur', () => (line.quantity ? (input.value = line.quantity) : remove(line.id)));
            $('[data-step="-1"]', row).addEventListener('click', () => (line.quantity > 1 ? step(line, input, -1) : remove(line.id)));
            $('[data-step="1"]', row).addEventListener('click', () => step(line, input, 1));
            return row;
        }));
        $('[data-lines-box]', form).hidden = !lines.size;
        $('[data-no-lines]', form).hidden = lines.size > 0;
        drawTotals();
    }

    function step(line, input, by) {
        line.quantity = Math.min(9999, line.quantity + by);
        input.value = line.quantity;
        drawTotals();
    }

    function remove(id) {
        lines.delete(id);
        drawLines();
    }

    function picture(src, className) {
        return Object.assign(new Image(), { src, alt: '', className });
    }

    function drawFound() {
        const q = search.value.trim().toLowerCase();
        const hits = config.products.filter((p) => p.name.toLowerCase().includes(q));
        found.replaceChildren(...hits.slice(0, q ? 20 : 6).map((p) => {
            const row = clone('found-row', { name: p.name, unit: p.unit, price: taka(p.price) });
            if (p.photo) $('[data-photo]', row).replaceWith(picture(p.photo, $('[data-photo]', row).className));
            row.addEventListener('click', () => {
                const line = lines.get(p.id);
                if (line) line.quantity = Math.min(9999, line.quantity + 1);
                else lines.set(p.id, { ...p, quantity: 1 });
                drawLines();
            });
            return row;
        }));
        $('[data-none-found]', form).hidden = hits.length > 0;
    }

    form.addEventListener('form:data', (event) => {
        lines.forEach((l) => event.detail.set(`items[${l.id}]`, l.quantity));
        event.detail.set('seen_total', totals().total);
        if (form.hasAttribute('data-new-order') && !ready) {
            event.preventDefault();
            showError(form, T.pick_customer, 'phone');
        }
    });

    // A price changed while the order was being written: show the new amounts.
    form.addEventListener('form:failed', ({ detail }) => {
        if (!detail.data?.prices) return;
        for (const [id, price] of Object.entries(detail.data.prices)) {
            if (lines.has(Number(id))) lines.get(Number(id)).price = price;
            if (products.has(Number(id))) products.get(Number(id)).price = price;
        }
        config.freeMin = detail.data.free_min;
        drawLines();
        drawFound();
    });

    search.addEventListener('input', drawFound);
    search.addEventListener('keydown', (e) => e.key === 'Enter' && e.preventDefault());
    $('[data-more-products]', form)?.addEventListener('click', (e) => {
        $('[data-picker]', form).hidden = false;
        e.currentTarget.hidden = true;
        search.focus();
    });

    // Add Order: the phone number brings up a saved customer.
    let ready = false;
    if (form.hasAttribute('data-new-order')) {
        const number = form.elements.phone;
        const known = $('[data-known]', form);
        const fresh = $('[data-fresh]', form);
        const area = $('select[name=area_id]', fresh);
        let asked = '';

        const setNew = (on) => {
            fresh.hidden = !on;
            fresh.disabled = !on;
            form.elements.new_customer.value = on ? 1 : 0;
        };

        const lookup = async (force = false) => {
            const wanted = phone(number.value);
            if (wanted === asked && !force) return;
            asked = wanted;
            ready = false;
            areaCost = null;
            known.hidden = true;
            setNew(false);
            drawTotals();
            if (!/^01\d{9}$/.test(wanted)) return;
            clearErrors(form);
            try {
                const reply = await fetch(`${config.lookup}?phone=${wanted}`, { headers: { Accept: 'application/json' } });
                if (!reply.ok) throw new Error();
                const { customer } = await reply.json();
                if (wanted !== asked) return;
                ready = true;
                if (customer) {
                    const show = { name: customer.name, address: `${customer.area}, ${customer.address}`, landmark: customer.landmark, due: customer.due_label };
                    for (const [key, value] of Object.entries(show)) $(`[data-customer=${key}]`, known).textContent = value;
                    $('[data-has-due]', known).hidden = customer.due <= 0;
                    const edit = $('[data-open]', known);
                    edit.dataset.action = config.customer.replace('/0', `/${customer.id}`);
                    edit.dataset.fill = JSON.stringify(customer);
                    known.hidden = false;
                    areaCost = customer.delivery_cost;
                } else {
                    setNew(true);
                    areaCost = costOf(area);
                }
                drawTotals();
            } catch {
                if (wanted !== asked) return;
                asked = '';
                showError(form, T.offline_lookup, 'phone');
            }
        };
        const costOf = (select) => {
            const cost = select.selectedOptions[0]?.dataset.cost;
            return cost === undefined || cost === '' ? null : Number(cost);
        };

        number.addEventListener('input', () => lookup());
        number.addEventListener('focus', () => lookup());
        area.addEventListener('change', () => { areaCost = costOf(area); drawTotals(); });
        document.querySelector('#customer form')?.addEventListener('form:saved', () => {
            document.querySelector('#customer').close();
            lookup(true);
        });
        setNew(false);
        lookup();

        // Desktop shows slots as a list, a phone as one select. Both set the same field.
        const slot = form.elements.slot;
        $$('[data-slot]', form).forEach((input) => input.addEventListener('change', () => {
            slot.value = input.value;
            $$('[data-slot]', form).forEach((other) => {
                if (other.type === 'radio') other.checked = other.value === slot.value;
                else other.value = slot.value;
            });
        }));
    }

    drawLines();
    drawFound();
}
