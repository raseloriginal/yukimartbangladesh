import './pwa';
import { clearErrors, showError } from './forms';
import { orderTotals } from './totals';
import { $, $$, T, clone, taka, text, uuid } from './util';

/** The customer website. The bag lives on this phone; the server works every amount out again. */
const page = $('[data-shop]');
const data = $('#shop-config');
if (data) start(JSON.parse(data.textContent));

// Coming back with the phone's back button: read the bag again.
window.addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });

/** Storage can be full or switched off; then the page still works until it is closed. */
function box(store, name) {
    let kept = null;
    return {
        get() {
            try { return JSON.parse(store().getItem(name)) ?? kept; } catch { return kept; }
        },
        set(value) {
            kept = value;
            try { value === null ? store().removeItem(name) : store().setItem(name, JSON.stringify(value)); } catch { /* kept is enough */ }
        },
    };
}

function start(config) {
    const products = new Map(config.products.map((p) => [p.id, p]));
    const bagBox = box(() => localStorage, `bag:${config.slug}`);
    const areaBox = box(() => localStorage, `area:${config.slug}`);
    const draftBox = box(() => sessionStorage, `checkout:${config.slug}`); // only this tab: a phone may be shared

    const saved = Object.entries(bagBox.get() ?? {}).map(([id, n]) => [Number(id), Number(n)]);
    const bag = new Map(saved.filter(([id, n]) => products.has(id) && n > 0));
    const keep = () => bagBox.set(Object.fromEntries(bag));
    if (bag.size < saved.length) {
        const gone = $('[data-gone]');
        if (gone) {
            $('span', gone).textContent = T.gone;
            gone.hidden = false;
        }
        keep();
    }

    let coupon = null;
    let area = config.areas.length === 1 ? config.areas[0].id : config.areas.find((a) => a.id === areaBox.get())?.id ?? null;
    /** Known once an area is chosen, or when every area costs the same. */
    const areaCost = () => {
        if (area) return config.areas.find((a) => a.id === area).cost;
        const costs = new Set(config.areas.map((a) => a.cost));
        return costs.size === 1 ? [...costs][0] : null;
    };
    const lines = () => [...bag].map(([id, quantity]) => ({ ...products.get(id), quantity }));
    const totals = () => orderTotals(lines(), areaCost(), config.freeMin, coupon);
    const setArea = (id) => {
        area = Number(id) || null;
        areaBox.set(area);
        draw();
    };
    const put = (id, by) => {
        const n = Math.min(9999, (bag.get(id) ?? 0) + by);
        if (n > 0) bag.set(id, n);
        else bag.delete(id);
        keep();
        draw();
    };

    const drawers = [];
    function draw() {
        const t = totals();
        const full = bag.size > 0;
        $$('[data-filled], [data-go], [data-bar]').forEach((el) => { el.hidden = !full; });
        $$('[data-empty]').forEach((el) => { el.hidden = full; });
        const show = { goods: taka(t.subtotal), discount: taka(t.discount), delivery: t.delivery === null ? '—' : t.delivery === 0 ? T.free : taka(t.delivery), total: taka(t.total) };
        $$('[data-total]').forEach((el) => { el.textContent = show[el.dataset.total]; });
        $$('[data-cost-later]').forEach((el) => { el.hidden = t.delivery !== null; });
        // Nothing to say when delivery is never free, or costs nothing here anyway.
        const hint = config.freeMin === null || areaCost() === 0 ? '' : t.free ? T.free_yes : text('free_more', { more: taka(config.freeMin - t.subtotal + t.discount) });
        $$('[data-hint]').forEach((el) => { el.textContent = hint; el.hidden = !hint; });
        drawers.forEach((run) => run(t, hint));
    }

    const kind = page?.dataset.shop;
    if (kind === 'home') home();
    if (kind === 'bag') bagPage();
    if (kind === 'checkout') checkout();
    draw();

    function home() {
        const areaSelect = $('[data-area]');
        if (areaSelect) {
            areaSelect.value = area ?? '';
            areaSelect.addEventListener('change', () => setArea(areaSelect.value));
        }

        const cards = $$('[data-product]').map((el) => ({ el, id: Number(el.dataset.product), of: el.dataset.of, name: plain($('[data-name]', el).textContent) }));
        page.addEventListener('click', (event) => {
            const button = event.target.closest('[data-add], [data-less]');
            if (!button) return;
            const card = button.closest('[data-product]');
            put(Number(card.dataset.product), 'add' in button.dataset ? 1 : -1);
            // The pressed button may be hidden now: keep the keyboard in the same place.
            if (!button.offsetParent) $$('[data-add]', card).find((b) => b.offsetParent)?.focus();
        });
        drawers.push((t) => {
            cards.forEach(({ el, id }) => {
                const n = bag.get(id) ?? 0;
                $('[data-add]', el).hidden = n > 0;
                $('[data-some]', el).hidden = n === 0;
                $('[data-quantity]', el).textContent = n;
            });
            $('[data-bag-count]').textContent = text('bag_count', { n: [...bag.values()].reduce((a, b) => a + b, 0) });
            $('[data-lines]').replaceChildren(...lines().map((l) => clone('aside-line', {
                name: `${l.name} ${l.unit}`, detail: text('line', { n: l.quantity, price: taka(l.price) }), sum: taka(l.price * l.quantity),
            })));
        });

        // A category or a search is part of the address, so the back button closes it.
        const search = $('[data-search]');
        const buttons = $$('[data-category]');
        if (!cards.length) return;
        const read = () => {
            const at = new URLSearchParams(location.search);
            return { cat: at.get('cat') ?? '', q: at.get('q') ?? '' };
        };
        const filter = () => {
            const { cat, q } = read();
            const wanted = plain(q);
            let n = 0;
            cards.forEach(({ el, of, name }) => {
                const on = (!cat || of === cat) && name.includes(wanted);
                el.hidden = !on;
                n += on;
            });
            const chosen = buttons.find((b) => b.dataset.category === cat);
            buttons.forEach((b) => b.setAttribute('aria-pressed', b === chosen));
            const open = Boolean(cat || wanted);
            page.dataset.view = open ? 'list' : 'home';
            const title = $('[data-title]');
            title.hidden = !open;
            title.textContent = n ? text('list_title', { name: chosen ? chosen.textContent.trim() : text('quoted', { q: q.trim() }), n }) : text('not_found', { q: q.trim() });
            $('[data-none]').hidden = n > 0;
            if (search.value !== q) search.value = q;
        };
        const go = (values) => {
            const wasOpen = page.dataset.view === 'list';
            const address = new URLSearchParams(Object.entries(values).filter(([, v]) => v)).toString();
            const url = location.pathname + (address ? `?${address}` : '');
            if (wasOpen) history.replaceState(history.state, '', url);
            else history.pushState({ opened: true }, '', url);
            filter();
        };
        const goHome = () => {
            if (history.state?.opened) return history.back();
            history.replaceState(null, '', location.pathname);
            filter();
        };
        buttons.forEach((b) => b.addEventListener('click', () => {
            if (b.getAttribute('aria-pressed') === 'true') return goHome();
            go({ cat: b.dataset.category });
            window.scrollTo(0, 0);
        }));
        search.addEventListener('input', () => (search.value ? go({ q: search.value }) : go({})));
        search.addEventListener('keydown', (e) => { if (e.key === 'Enter') search.blur(); });
        $('[data-home]').addEventListener('click', (e) => { e.preventDefault(); goHome(); });
        window.addEventListener('popstate', filter);
        filter();
    }

    function bagPage() {
        const list = $('[data-lines]');
        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-add], [data-less]');
            if (!button) return;
            const { id } = button.closest('[data-line]').dataset;
            const which = 'add' in button.dataset ? '[data-add]' : '[data-less]';
            put(Number(id), which === '[data-add]' ? 1 : -1);
            $(`[data-line][data-id="${id}"] ${which}`)?.focus();
        });
        drawers.push((t, hint) => {
            list.replaceChildren(...lines().map((l) => {
                const row = clone('bag-line', { name: `${l.name} ${l.unit}`, each: text('each', { price: taka(l.price) }), quantity: l.quantity, sum: taka(l.price * l.quantity) });
                row.dataset.line = '';
                row.dataset.id = l.id;
                if (l.photo) $('[data-photo]', row).replaceWith(Object.assign(new Image(), { src: l.photo, alt: '', className: $('[data-photo]', row).className }));
                $('[data-add]', row).setAttribute('aria-label', text('add', { name: l.name }));
                $('[data-less]', row).setAttribute('aria-label', text('less', { name: l.name }));
                return row;
            }));
            $('[data-progress]').hidden = !hint;
            if (!hint) return;
            $('[data-progress-bar]').style.width = `${Math.min(100, (t.subtotal * 100) / config.freeMin)}%`;
            $('[data-taken]').textContent = text('taken', { goods: taka(t.subtotal) });
            $('[data-free-at]').textContent = text('free_at', { min: taka(config.freeMin) });
        });
    }

    function checkout() {
        const form = page;
        const field = form.elements;
        const code = $('[data-coupon-code]');
        if (!bag.size) return location.replace(config.bag);

        // The key is kept with what was typed: trying again after lost internet, even on a reloaded page, never orders twice.
        const draft = draftBox.get() ?? { key: uuid() };
        form.dataset.key = draft.key;
        const typed = ['name', 'phone', 'address', 'landmark', 'lat', 'lng'];
        typed.forEach((name) => { field[name].value = draft[name] ?? ''; });
        const slots = () => $$('input[name=slot]', form);
        const chosenSlot = () => slots().find((r) => r.checked);
        (slots().find((r) => r.value === draft.slot) ?? slots()[0]).checked = true;
        const remember = () => draftBox.set({ key: draft.key, slot: chosenSlot()?.value, coupon: coupon?.code, ...Object.fromEntries(typed.map((name) => [name, field[name].value])) });
        remember();

        const areas = $$('input[name=area_id]', form);
        areas.forEach((radio) => { radio.checked = Number(radio.value) === area; });
        form.addEventListener('change', (event) => {
            if (event.target.name === 'area_id') setArea(event.target.value);
            remember();
        });
        form.addEventListener('input', remember);

        // "আমি এখন এই ঠিকানায় আছি"
        const here = $('[data-here]');
        const drawHere = () => {
            const on = field.lat.value !== '';
            here.hidden = on;
            $('[data-here-help]').hidden = on;
            $('[data-here-done]').hidden = !on;
        };
        const setHere = (lat, lng) => { field.lat.value = lat; field.lng.value = lng; remember(); drawHere(); };
        here.addEventListener('click', () => {
            const label = $('span', here);
            const old = label.textContent;
            const back = () => { here.disabled = false; label.textContent = old; };
            clearErrors(form);
            here.disabled = true;
            label.textContent = T.finding;
            const failed = () => { back(); showError(form, T.gps_off, 'lat'); };
            if (!navigator.geolocation) return failed();
            navigator.geolocation.getCurrentPosition(({ coords }) => { back(); setHere(coords.latitude.toFixed(6), coords.longitude.toFixed(6)); }, failed, { enableHighAccuracy: true, timeout: 15000 });
        });
        $('[data-here-undo]').addEventListener('click', () => { setHere('', ''); here.focus(); });
        drawHere();

        const setCoupon = (found) => {
            coupon = found;
            field.coupon.value = found?.code ?? '';
            code.value = '';
            $('[data-coupon-form]').hidden = Boolean(found);
            $('[data-coupon-on]').hidden = !found;
            remember();
            draw();
        };
        /** Asks the server for the coupon's terms. True when it can be used. */
        const useCoupon = async (name) => {
            clearErrors(form);
            const body = new FormData();
            body.set('coupon', name);
            bag.forEach((n, id) => body.set(`items[${id}]`, n));
            const button = $('[data-coupon-use]');
            button.disabled = true;
            try {
                const reply = await fetch(config.coupon, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content } });
                const json = await reply.json().catch(() => ({}));
                if (reply.ok) {
                    setCoupon(json.coupon);
                    return true;
                }
                if (json.data?.gone) dropGone(json.data.gone);
                showError(form, reply.status === 419 ? T.expired : reply.status === 422 ? json.message : T.failed, 'coupon');
            } catch {
                showError(form, T.offline_coupon, 'coupon');
            } finally {
                button.disabled = false;
            }
            return false;
        };
        $('[data-coupon-use]').addEventListener('click', () => useCoupon(code.value));
        code.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); useCoupon(code.value); } });
        $('[data-coupon-drop]').addEventListener('click', () => { setCoupon(null); code.focus(); });
        if (draft.coupon) useCoupon(draft.coupon);

        const dropGone = (ids) => {
            ids.forEach((id) => bag.delete(id));
            keep();
            if (!bag.size) location.assign(config.bag);
        };

        const note = $('[data-note]');
        form.addEventListener('form:data', (event) => {
            note.hidden = true;
            // A coupon that was typed but not used yet: show the new total before the order goes.
            if (code.value.trim() && !coupon) {
                event.preventDefault();
                useCoupon(code.value).then((ok) => {
                    note.hidden = !ok;
                    if (ok) note.scrollIntoView({ block: 'nearest' });
                });
                return;
            }
            bag.forEach((n, id) => event.detail.set(`items[${id}]`, n));
            event.detail.set('seen_total', totals().total);
        });

        const closed = $('#slot-closed');
        form.addEventListener('form:failed', ({ detail }) => {
            const news = detail.data;
            if (detail.errors?.slot && news?.slots?.length) askSlot(news.slots);
            else closed.close();
            if (news?.gone) dropGone(news.gone);
            if (news?.prices) {
                Object.entries(news.prices).forEach(([id, price]) => { products.get(Number(id)).price = price; });
                config.areas.forEach((a) => { a.cost = news.costs[a.id] ?? a.cost; });
                config.freeMin = news.free_min;
                if (coupon) coupon = news.coupon;
            }
            if (detail.errors?.coupon) setCoupon(null);
            draw();
        });

        /** Only the time is asked again. The same choices go into the page behind it. */
        function askSlot(open) {
            const old = chosenSlot()?.closest('label').textContent.trim();
            const row = (slot, i, name) => {
                const label = clone('slot-choice', {});
                const radio = $('input', label);
                Object.assign(radio, { value: slot.key, checked: i === 0, name });
                $('span', label).textContent = slot.label;
                return label;
            };
            $('[data-slots]').replaceChildren(...open.map((slot, i) => row(slot, i, 'slot')));
            const list = $('[data-next-slots]', closed);
            list.replaceChildren(...open.map((slot, i) => row(slot, i, 'next_slot')));
            list.onchange = (e) => {
                slots().forEach((r) => { r.checked = r.value === e.target.value; });
                remember();
            };
            $('#slot-closed-title').textContent = text('closed_title', { slot: old });
            clearErrors(form);
            remember();
            if (!closed.open) closed.showModal();
        }

        form.addEventListener('form:ok', () => {
            bagBox.set(null);
            draftBox.set(null);
        });

        drawers.push((t) => {
            $('[data-lines]').replaceChildren(...lines().map((l) => clone('total-line', { name: text('line_name', { name: `${l.name} ${l.unit}`, n: l.quantity }), sum: taka(l.price * l.quantity) })));
            $('[data-discount]').hidden = !coupon;
            $('[data-coupon-text]').textContent = coupon ? text('coupon_on', { amount: taka(t.discount) }) : '';
        });
    }
}

/** The same letter can be typed in two ways (য়), and capital letters do not matter. */
function plain(value) {
    return value.normalize('NFC').trim().toLowerCase();
}
