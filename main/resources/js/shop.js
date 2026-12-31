import './pwa';
import { clearErrors, showError } from './forms';
import { orderTotals } from './totals';
import { $, $$, T, clone, inside, taka, text, uuid } from './util';

/** The customer website. The bag lives on this phone; the server works every amount out again. */
const page = $('[data-shop]');
const data = $('#shop-config');
if (data) start(JSON.parse(data.textContent));

// Checking an order: the number from the last order is already written.
const myPhone = $('[data-my-phone]');
if (myPhone && !myPhone.value) {
    try { myPhone.value = JSON.parse(localStorage.getItem('me'))?.phone ?? ''; } catch { /* storage is off */ }
}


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
    const bagBox = box(() => localStorage, 'bag');
    const areaBox = box(() => localStorage, 'area');
    const draftBox = box(() => sessionStorage, 'checkout'); // only this tab: a phone may be shared
    const meBox = box(() => localStorage, 'me'); // who ordered last from this phone, until they say otherwise

    const read = () => Object.entries(bagBox.get() ?? {}).map(([id, n]) => [Number(id), Number(n)]);
    const saved = read();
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
    /** The chosen area's id. 0: "my area is not in the list". null: not chosen yet. */
    const keptArea = () => (areaBox.get() === 0 ? 0 : config.areas.find((a) => a.id === areaBox.get())?.id ?? null);
    let area = keptArea();
    /** Whoever serves the chosen area: prices, times and phone. Null without one. */
    const shop = () => (area ? config.shops[config.areas.find((a) => a.id === area).shop] : null);
    const areaCost = () => (area ? config.areas.find((a) => a.id === area).cost : null);
    const freeMin = () => shop()?.freeMin ?? null;
    /** The area's own price, or the lowest one before an area is chosen. Null: cannot be ordered. */
    const priceOf = (p) => (area ? shop().prices[p.id] ?? null : p.from);
    const priceText = (p) => (!area && p.varies ? text('from', { price: taka(p.from) }) : taka(priceOf(p)));
    const whyNot = () => (area ? T.not_in_area : T.not_now);
    const everything = () => [...bag].map(([id, quantity]) => ({ ...products.get(id), quantity, price: priceOf(products.get(id)) }));
    const lines = () => everything().filter((l) => l.price !== null);
    const totals = () => orderTotals(lines(), areaCost(), freeMin(), coupon);
    const setArea = (value) => {
        const before = shop();
        area = value === '' ? null : Number(value);
        areaBox.set(area);
        draw();
        return shop() !== before;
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
        const some = lines().length > 0;
        $$('[data-go], [data-bar]').forEach((el) => { el.hidden = !some; });
        $$('[data-filled]').forEach((el) => { el.hidden = !full; });
        $$('[data-empty]').forEach((el) => { el.hidden = full; });
        const show = { goods: taka(t.subtotal), discount: taka(t.discount), delivery: t.delivery === null ? '—' : t.delivery === 0 ? T.free : taka(t.delivery), total: taka(t.total) };
        $$('[data-total]').forEach((el) => { el.textContent = show[el.dataset.total]; });
        $$('[data-cost-later]').forEach((el) => { el.hidden = t.delivery !== null; el.textContent = area === 0 ? T.cost_by_phone : T.cost_later; });
        $$('[data-call]').forEach((el) => { el.hidden = !shop(); el.href = `tel:${shop()?.phone ?? ''}`; });
        $$('[data-phone]').forEach((el) => { el.textContent = shop()?.phoneLabel ?? ''; });
        // Nothing to say when delivery is never free, or costs nothing here anyway.
        const hint = freeMin() === null || areaCost() === 0 ? '' : t.free ? T.free_yes : text('free_more', { more: taka(freeMin() - t.subtotal + t.discount) });
        $$('[data-hint]').forEach((el) => { el.textContent = hint; el.hidden = !hint; });
        drawers.forEach((run) => run(t, hint));
    }

    const kind = page?.dataset.shop;
    if (kind === 'home') home();
    if (kind === 'bag') bagPage();
    if (kind === 'checkout') checkout();
    draw();

    // Coming back with the phone's back button: the bag may have changed on another page.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        if (kind === 'checkout') return location.reload(); // the order may be placed already
        bag.clear();
        read().forEach(([id, n]) => { if (products.has(id) && n > 0) bag.set(id, n); });
        area = keptArea();
        draw();
    });

    function home() {
        const askArea = areaPopup();

        // The bag's bar opens the sheet; a computer has the list beside the products.
        const sheet = $('#bag-sheet');
        bagList(sheet);
        $('[data-bar]').addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            sheet.showModal();
        });
        drawers.push(() => { if (sheet.open && !bag.size) sheet.close(); });

        const cards = $$('[data-product]').map((el) => ({ el, id: Number(el.dataset.product), of: el.dataset.of, name: plain($('[data-name]', el).textContent) }));
        page.addEventListener('click', (event) => {
            const button = event.target.closest('[data-add], [data-less]');
            if (!button) return;
            const card = button.closest('[data-product]');
            const id = Number(card.dataset.product);
            if (area === null && 'add' in button.dataset) return askArea(id);
            put(id, 'add' in button.dataset ? 1 : -1);
            bump($('[data-quantity]', card));
            bump($('[data-bag-count]'));
            // The pressed button may be hidden now: keep the keyboard in the same place.
            if (!button.offsetParent) $$('[data-add]', card).find((b) => b.offsetParent)?.focus();
        });
        drawers.push(() => {
            $('[data-when]').textContent = shop() ? shop().arrives ?? text('no_slots', { phone: shop().phoneLabel }) : area === 0 ? T.other_area_note : T.pick_area_note;
            cards.forEach(({ el, id }) => {
                const p = products.get(id);
                const can = priceOf(p) !== null;
                const n = bag.get(id) ?? 0;
                el.classList.toggle('order-last', !can); // what this area has comes first
                $('[data-price]', el).textContent = can ? priceText(p) : '';
                $('[data-no]', el).hidden = can;
                $('[data-no]', el).textContent = whyNot();
                $('[data-add]', el).hidden = !can || n > 0;
                $('[data-some]', el).hidden = !can || n === 0;
                $('[data-quantity]', el).textContent = n;
            });
            $('[data-bag-count]').textContent = text('bag_count', { n: lines().reduce((sum, l) => sum + l.quantity, 0) });
            $('aside [data-lines]').replaceChildren(...everything().map((l) => clone('aside-line', {
                name: `${l.name} ${l.unit}`, detail: l.price === null ? whyNot() : text('line', { n: l.quantity, price: priceText(l) }), sum: l.price === null ? '—' : taka(l.price * l.quantity),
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
            b.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' });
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

    /** Asks where the customer is: by the phone's location, or from the list. Nothing goes into the bag before that. */
    function areaPopup() {
        const picks = $$('[data-pick-area]', $('#ask-area'));
        const shownName = $('[data-area-name]');
        const nameOf = (id) => picks.find((b) => b.dataset.pickArea === String(id))?.textContent.trim();
        /** The chosen area: its name on top, and marked in the list. */
        const mark = () => {
            picks.forEach((b) => b.setAttribute('aria-pressed', area !== null && b.dataset.pickArea === String(area)));
            shownName.textContent = area === null ? shownName.dataset.unpicked : area === 0 ? T.other_area : nameOf(area) ?? shownName.dataset.unpicked;
        };
        $('[data-area-search]')?.addEventListener('input', (event) => {
            const q = plain(event.target.value);
            picks.forEach((b) => { b.hidden = b.dataset.pickArea !== '0' && !plain(b.textContent).includes(q); });
        });
        mark();
        drawers.push(mark);
        const dialog = $('#ask-area');
        const boundaries = Object.entries(JSON.parse($('#shop-boundaries').textContent));
        const button = $('[data-locate]', dialog);
        const problem = $('[data-locate-problem]', dialog);
        const later = box(() => sessionStorage, 'area-later'); // closed once: not again in this tab, until + is pressed
        let wanted = null; // the product whose + opened this
        let located = false;
        const say = (message) => {
            $('span', problem).textContent = message;
            problem.hidden = !message;
        };
        const choose = (id) => {
            const product = products.get(wanted);
            setArea(id);
            mark();
            dialog.close();
            // Found by the phone's location, the person has not seen which one: say it.
            if (located && area) toast(text('area_found', { name: nameOf(area) }));
            located = false;
            if (product && priceOf(product) !== null) put(product.id, 1);
        };
        dialog.addEventListener('close', () => { wanted = null; later.set(true); say(''); });
        dialog.addEventListener('click', (event) => {
            const pick = event.target.closest('[data-pick-area]');
            if (pick) choose(pick.dataset.pickArea);
        });
        button.addEventListener('click', () => {
            const label = $('span', button);
            const old = label.textContent;
            const done = (message) => {
                button.disabled = false;
                label.textContent = old;
                if (dialog.open) say(message);
            };
            say('');
            button.disabled = true;
            label.textContent = T.finding;
            if (!navigator.geolocation) return done(T.locate_off);
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                // A computer may only know the city: that would pick a wrong area.
                if (coords.accuracy > 1000) return done(T.locate_off);
                const found = areaAt(boundaries, coords.latitude, coords.longitude);
                done(found ? '' : T.locate_none);
                if (found && dialog.open) {
                    located = true;
                    choose(found[0]);
                }
            }, () => done(T.locate_off), { enableHighAccuracy: true, timeout: 15000 });
        });
        const open = (product = null) => {
            wanted = product;
            dialog.showModal();
        };
        // The first visit asks for the phone's location at once, so most people never have to read the list.
        if (area === null && !later.get()) {
            open();
            button.click();
        }
        return open;
    }

    function bagPage() {
        bagList(page);
    }

    /** The lines of the bag inside this box. A line that stays is only rewritten, so pictures do not blink. */
    function bagList(root) {
        const list = $('[data-bag-lines]', root);
        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-add], [data-less]');
            if (!button) return;
            const row = button.closest('[data-line]');
            put(Number(row.dataset.id), 'add' in button.dataset ? 1 : -1);
            bump($('[data-put=quantity]', row));
        });
        const make = (l) => {
            const row = clone('bag-line', { name: `${l.name} ${l.unit}`, each: '', quantity: '', sum: '' });
            row.dataset.line = '';
            row.dataset.id = l.id;
            if (l.photo) $('[data-photo]', row).replaceWith(Object.assign(new Image(), { src: l.photo, alt: '', className: $('[data-photo]', row).className }));
            $('[data-add]', row).setAttribute('aria-label', text('add', { name: l.name }));
            $('[data-less]', row).setAttribute('aria-label', text('less', { name: l.name }));
            return row;
        };
        drawers.push((t, hint) => {
            const old = new Map($$('[data-line]', list).map((row) => [Number(row.dataset.id), row]));
            everything().forEach((l, i) => {
                const row = old.get(l.id) ?? make(l);
                old.delete(l.id);
                const can = l.price !== null;
                const values = { each: can ? text('each', { price: priceText(l) }) : '', quantity: l.quantity, sum: can ? taka(l.price * l.quantity) : '—' };
                Object.entries(values).forEach(([name, value]) => { $(`[data-put=${name}]`, row).textContent = value; });
                $('[data-no]', row).hidden = can;
                $('[data-no] span', row).textContent = text('left_out', { why: whyNot() });
                if (list.children[i] !== row) list.insertBefore(row, list.children[i] ?? null);
            });
            old.forEach((row) => row.remove());
            $('[data-progress]', root).hidden = !hint;
            if (!hint) return;
            $('[data-progress-bar]', root).style.width = `${Math.min(100, (t.subtotal * 100) / freeMin())}%`;
            $('[data-taken]', root).textContent = text('taken', { goods: taka(t.subtotal) });
            $('[data-free-at]', root).textContent = text('free_at', { min: taka(freeMin()) });
        });
    }

    function checkout() {
        const form = page;
        const field = form.elements;
        const code = $('[data-coupon-code]');
        if (!lines().length) return location.replace(config.bag);

        // The key is kept with what was typed: trying again after lost internet, even on a reloaded page, never orders twice.
        const draft = draftBox.get() ?? { key: uuid() };
        form.dataset.key = draft.key;
        const typed = ['name', 'phone', 'area_name', 'address', 'landmark', 'lat', 'lng'];
        const kept = meBox.get();
        typed.forEach((name) => { field[name].value = draft[name] ?? kept?.[name] ?? ''; });
        const slots = () => $$('input[name=slot]', form);
        const chosenSlot = () => slots().find((r) => r.checked);
        /** The times of whoever serves the area. Without one, the customer hears the time on the phone. */
        const drawSlots = (open, wanted) => {
            const at = Math.max(0, open.findIndex((slot) => slot.key === wanted));
            $('[data-slots]').replaceChildren(...open.map((slot, i) => slotRow(slot, i === at, 'slot')));
        };
        const slotRow = (slot, checked, name) => {
            const label = clone('slot-choice', {});
            Object.assign($('input', label), { value: slot.key, checked, name });
            $('span', label).textContent = slot.label;
            return label;
        };
        drawSlots(shop()?.slots ?? [], draft.slot);
        const remember = () => draftBox.set({ key: draft.key, slot: chosenSlot()?.value, coupon: coupon?.code, ...Object.fromEntries(typed.map((name) => [name, field[name].value])) });
        remember();

        // Someone who ordered before sees their details in one card, and opens the boxes only to change them.
        const card = $('[data-me]');
        const boxes = [$('[data-you]'), $('[data-place]')];
        let asked = false; // the person opened the list of areas, or it has to be seen
        const areaName = () => $(`input[name=area_id][value="${area}"]`, form)?.closest('label').textContent.trim() ?? '';
        const showArea = () => {
            const known = area !== null && !asked;
            $('[data-area-pick]').hidden = known;
            $('[data-area-line]').hidden = !known || !card.hidden;
            $('[data-area-text]').textContent = areaName();
            $('[data-me-area] span').textContent = areaName();
            // With everything in the card, nothing is left to ask here. "অন্য এলাকা" still needs its name.
            $('[data-where]').hidden = !card.hidden && known && area !== 0;
        };
        const askArea = () => {
            asked = true;
            showArea();
        };
        const fold = (on) => {
            card.hidden = !on;
            boxes.forEach((part) => { part.hidden = on; });
            showArea();
        };
        const same = kept && ['name', 'phone', 'address', 'landmark', 'lat', 'lng'].every((name) => field[name].value === (kept[name] ?? ''));
        if (same && kept.name && kept.phone && kept.address) {
            $('[data-me-name]').textContent = kept.name;
            $('[data-me-phone]').textContent = kept.phone;
            $('[data-me-address]').textContent = [kept.address, kept.landmark].filter(Boolean).join(', ');
            $('[data-me-pin]').hidden = !kept.lat;
            fold(true);
        }
        showArea();
        $('[data-me-change]').addEventListener('click', () => { asked = true; fold(false); field.name.focus(); });
        $('[data-area-change]').addEventListener('click', () => { askArea(); $('input[name=area_id]:checked', form)?.focus(); });
        $('[data-me-forget]').addEventListener('click', () => {
            meBox.set(null);
            ['name', 'phone', 'address', 'landmark', 'lat', 'lng'].forEach((name) => { field[name].value = ''; });
            fold(false);
            remember();
            drawHere();
        });
        // The pin belongs to the saved address. Another address, another place.
        field.address.addEventListener('input', () => {
            if (kept?.lat && field.lat.value === kept.lat && field.address.value !== kept.address) setHere('', '');
        });

        const areas = $$('input[name=area_id]', form);
        areas.forEach((radio) => { radio.checked = area !== null && Number(radio.value) === area; });
        form.addEventListener('change', (event) => {
            if (event.target.name === 'area_id' && setArea(event.target.value)) {
                drawSlots(shop()?.slots ?? [], chosenSlot()?.value);
                // A coupon belongs to one partner. Its name goes back into the box, and is checked again there.
                const name = coupon?.code;
                if (name) setCoupon(null);
                if (name) code.value = name;
            }
            remember();
            if (event.target.name === 'area_id') showArea();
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
            body.set('area_id', area);
            lines().forEach((l) => body.set(`items[${l.id}]`, l.quantity));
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
        if (draft.coupon && shop()) useCoupon(draft.coupon);

        const dropGone = (ids) => {
            ids.forEach((id) => {
                if (shop()) delete shop().prices[id];
                else if (products.has(id)) products.get(id).from = null;
            });
            draw();
        };

        const note = $('[data-note]');
        form.addEventListener('form:data', (event) => {
            note.hidden = true;
            // A coupon that was typed but not used yet: show the new total before the order goes.
            if (shop() && code.value.trim() && !coupon) {
                event.preventDefault();
                useCoupon(code.value).then((ok) => {
                    note.hidden = !ok;
                    if (ok) note.scrollIntoView({ block: 'nearest' });
                });
                return;
            }
            lines().forEach((l) => event.detail.set(`items[${l.id}]`, l.quantity));
            event.detail.set('seen_total', totals().total);
        });

        const closed = $('#slot-closed');
        form.addEventListener('form:failed', ({ detail }) => {
            // Something in a folded box is refused: open the boxes, or the message cannot be seen.
            if (Object.keys(detail.errors ?? {}).some((name) => typed.includes(name))) fold(false);
            if (detail.errors?.area_id) askArea();
            const news = detail.data;
            if (detail.errors?.slot && news?.slots?.length) askSlot(news.slots);
            else closed.close();
            if (news?.gone) dropGone(news.gone);
            if (news?.prices) {
                Object.entries(news.prices).forEach(([id, price]) => {
                    if (shop()) shop().prices[id] = price;
                    else products.get(Number(id)).from = price;
                });
                if (shop()) {
                    config.areas.find((a) => a.id === area).cost = news.cost;
                    shop().freeMin = news.free_min;
                }
                if (coupon) coupon = news.coupon;
            }
            if (detail.errors?.coupon) setCoupon(null);
            draw();
        });

        /** Only the time is asked again. The same choices go into the page behind it. */
        function askSlot(open) {
            const old = chosenSlot()?.closest('label').textContent.trim();
            if (shop()) shop().slots = open;
            drawSlots(open);
            const list = $('[data-next-slots]', closed);
            list.replaceChildren(...open.map((slot, i) => slotRow(slot, i === 0, 'next_slot')));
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
            meBox.set(Object.fromEntries(typed.map((name) => [name, field[name].value])));
            bagBox.set(null);
            draftBox.set(null);
        });

        drawers.push((t) => {
            $('[data-lines]').replaceChildren(...lines().map((l) => clone('total-line', { name: text('line_name', { name: `${l.name} ${l.unit}`, n: l.quantity }), sum: taka(l.price * l.quantity) })));
            const out = everything().filter((l) => l.price === null);
            $('[data-left-out]').hidden = !out.length;
            $('[data-left-out] span').textContent = out.length ? text(area ? 'left_out_area' : 'left_out_now', { names: out.map((l) => l.name).join(', ') }) : '';
            $('[data-other]').hidden = area !== 0;
            $('[data-coupon]').hidden = !shop();
            const note = shop() ? (shop().slots.length ? '' : text('no_slots', { phone: shop().phoneLabel })) : area === 0 ? T.time_by_phone : T.time_later;
            $('[data-slots-note]').textContent = note;
            $('[data-slots-note]').hidden = !note;
            $('button[form=checkout]').disabled = !lines().length;
            $('[data-discount]').hidden = !coupon;
            $('[data-coupon-text]').textContent = coupon ? text('coupon_on', { amount: taka(t.discount) }) : '';
        });
    }
}

/** How far an area may be and still be taken as the person's own, in metres. */
const NEAR = 5000;

/** The area the place is inside; if none, the one whose edge is nearest, when that is near enough. */
function areaAt(boundaries, lat, lng) {
    const inAn = boundaries.find(([, corners]) => inside(corners, lat, lng));
    if (inAn) return inAn;
    // Flat metres around the person: exact enough over a few kilometres.
    const flat = ([a, b]) => [(b - lng) * 111320 * Math.cos((lat * Math.PI) / 180), (a - lat) * 110540];
    const away = (corners) => Math.min(...corners.map((corner, i) => {
        const [ax, ay] = flat(corner);
        const [bx, by] = flat(corners[(i + 1) % corners.length]);
        const along = Math.max(0, Math.min(1, -(ax * (bx - ax) + ay * (by - ay)) / ((bx - ax) ** 2 + (by - ay) ** 2 || 1)));
        return Math.hypot(ax + along * (bx - ax), ay + along * (by - ay));
    }));
    const [nearest] = boundaries.map((entry) => [away(entry[1]), entry]).sort((a, b) => a[0] - b[0]);
    return nearest && nearest[0] <= NEAR ? nearest[1] : null;
}

/** A number that changed jumps once. */
function bump(el) {
    if (!matchMedia('(prefers-reduced-motion: no-preference)').matches) return;
    el?.animate([{ scale: 1.35 }, { scale: 1 }], { duration: 220, easing: 'ease-out' });
}

/** A short message at the bottom that goes away by itself. */
function toast(message) {
    $('[data-toast]')?.remove();
    const note = Object.assign(document.createElement('div'), { className: 'fixed inset-x-4 bottom-24 z-[1001] mx-auto max-w-md rounded-box bg-ink px-4 py-3 text-center font-semibold text-white motion-safe:animate-[toast_5s_forwards]', textContent: message });
    note.dataset.toast = '';
    note.setAttribute('role', 'status');
    document.body.append(note);
    setTimeout(() => note.remove(), 5000);
}

/** The same letter can be typed in two ways (য়), and capital letters do not matter. */
function plain(value) {
    return value.normalize('NFC').trim().toLowerCase();
}
