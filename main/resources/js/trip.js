import { $, $$, T, digits, taka, text, toPaisa } from './util';
import { count } from './steppers';

// D3: what this quantity costs. An own store gives its oldest lot first.
const lotsCost = (lots, n) => lots.reduce(([left, sum], lot) => {
    const take = Math.min(left, lot.remaining);
    return [left - take, sum + (take === lot.remaining ? lot.remaining_cost : Math.floor((lot.remaining_cost * take) / lot.remaining))];
}, [n, 0])[1];

$$('[data-collect] [data-goods]').forEach((row) => {
    const { saved, savedCost, price, lots } = JSON.parse(row.dataset.goods);
    const show = () => {
        const n = count(row);
        const [label, sum] = $('[data-sum]', row).children;
        const more = n - saved;
        label.textContent = !saved && !lots ? text('units_price', { n, price: taka(price) }) : text('units', { n });
        sum.textContent = more < 0 ? '' : taka(savedCost + (lots ? lotsCost(lots, more) : more * price));
        $('[data-sum]', row).hidden = n === 0 || more < 0;
    };
    row.addEventListener('input', show);
    show();
});

// D4: the quantity is what is still needed; only the money is typed.
const outside = $('[data-outside]');
if (outside) {
    const show = () => {
        const n = Number($('[name=product_id]:checked', outside).dataset.quantity);
        const paid = toPaisa(outside.elements.paid.value);
        $('b[data-quantity]', outside).textContent = text('units', { n });
        const each = $('[data-each]', outside);
        each.hidden = !paid;
        if (paid) $('b', each).textContent = taka(Math.round(paid / n));
    };
    outside.addEventListener('input', show);
    show();
}

// D8: what stays due while he types.
const pay = $('[data-pay]');
if (pay) {
    const input = pay.elements.paid;
    const show = () => {
        const order = Number(pay.dataset.ask);
        const total = order + Number(pay.dataset.old);
        const typed = toPaisa(input.value);
        const over = typed !== null && typed > total;
        const due = typed === null || over ? null : total - typed;
        pay.elements.seen_total.value = total;
        $('[data-pay-order]', pay).textContent = taka(order);
        $('[data-pay-total]', pay).textContent = taka(total);
        $('[data-full]', pay).textContent = text('full', { total: taka(total) });
        $('[data-due]', pay).hidden = !due;
        $('[data-due-amount]', pay).textContent = taka(due ?? 0);
        // The word is about this order: it is paid first.
        $('[data-due-word]', pay).textContent = typed >= order ? T.old_left : typed ? T.partial : T.unpaid;
        $('[data-paid-full]', pay).hidden = due !== 0;
        const error = $('[data-error="paid"]', pay);
        error.hidden = !over;
        $('[data-message]', error).textContent = over ? text('too_much', { max: taka(total) }) : '';
        const finish = $('[data-finish]', pay);
        finish.disabled = typed === null || over;
        finish.textContent = text('finish', { amount: typed === null ? '৳…' : taka(typed) });
    };
    $('[data-full]', pay).addEventListener('click', () => {
        input.value = (Number(pay.dataset.ask) + Number(pay.dataset.old)) / 100;
        show();
    });
    pay.addEventListener('input', show);
    $('#pay').addEventListener('dialog:filled', show);

    // D8, taking less: the coupon ends and the delivery cost stays.
    const less = $('[data-less]');
    if (less) {
        const { delivery, discount, total } = JSON.parse(less.dataset.less);
        const old = Number(pay.dataset.old);
        const update = () => {
            let goods = 0;
            let units = 0;
            let all = true;
            $('[data-hidden-taken]', pay).replaceChildren(...$$('[data-item]', less).map((row) => {
                const n = Math.min(count(row), Number(row.dataset.quantity));
                goods += n * Number(row.dataset.price);
                units += n;
                all &&= n === Number(row.dataset.quantity);
                $('[data-back]', row).textContent = text('units', { n: row.dataset.quantity - n });
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = $('[data-stepper] input', row).name;
                hidden.value = n;
                hidden.defaultValue = n;
                return hidden;
            }));
            const order = all ? total : goods + delivery;
            pay.dataset.ask = order;
            $('[data-goods-total]', less).textContent = taka(goods);
            $('[data-less-total]', less).textContent = units ? taka(order + old) : '–';
            if (discount) {
                $('[data-coupon-lost]', less).hidden = all || !units;
                $('[data-coupon]', less).hidden = !all;
            }
            $('[data-none]', less).hidden = units > 0;
            const go = $('[data-less-go]');
            go.disabled = !units;
            go.textContent = text('deliver_some', { n: units });
        };
        less.addEventListener('input', update);
        update();
    }
}

// Save the location: standing at the door, the phone says where that is.
$('[data-location]')?.addEventListener('form:data', (event) => {
    const form = event.target;
    if (form.dataset.found) {
        delete form.dataset.found;
        return;
    }
    event.preventDefault();
    const button = $('button', form);
    button.disabled = true;
    navigator.geolocation.getCurrentPosition(({ coords }) => {
        button.disabled = false;
        form.elements.lat.value = coords.latitude.toFixed(6);
        form.elements.lng.value = coords.longitude.toFixed(6);
        form.dataset.found = '1';
        form.requestSubmit(button);
    }, (error) => {
        button.disabled = false;
        const slot = $('[data-error=""]', form);
        $('[data-message]', slot).textContent = error.code === 1 ? T.gps_blocked : T.gps_failed;
        slot.hidden = false;
    }, { enableHighAccuracy: true, timeout: 15000 });
});

// D10: what goes back must add up.
const returns = $('[data-returns]');
if (returns) {
    const show = () => {
        let help = '';
        $$('[data-product]', returns).forEach((product) => {
            const steppers = $$('[data-stepper] input', product);
            if (!steppers.length) return;
            const left = Number(product.dataset.sum) - steppers.reduce((sum, input) => sum + (parseInt(digits(input.value), 10) || 0), 0);
            const line = left ? text(left > 0 ? 'returns_left' : 'returns_over', { n: Math.abs(left) }) : '';
            const slot = $('[data-left-text]', product);
            slot.textContent = line;
            slot.hidden = !line;
            help ||= line;
        });
        $('[data-returns-go]').disabled = help !== '';
        const slot = $('[data-returns-help]');
        slot.textContent = help;
        slot.hidden = !help;
    };
    returns.addEventListener('input', show);
    show();
}

// D11: what to hand in, and whether the counted cash matches.
const settle = $('[data-settle]');
if (settle) {
    const { base, outside: bought } = JSON.parse(settle.dataset.settle);
    const show = () => {
        const typed = settle.elements.other.value.trim();
        const other = typed === '' ? 0 : toPaisa(typed);
        const cash = toPaisa(settle.elements.cash.value);
        const payable = base - (other ?? 0);
        settle.elements.seen_payable.value = payable;
        const why = settle.elements.why.value.trim();
        $('[data-sum-other]', settle).textContent = taka(other ?? 0);
        $('[data-sum-why]', settle).textContent = why ? text('other', { why }) : T.other_empty;
        $('[data-sum-expenses]', settle).textContent = taka(bought + (other ?? 0));
        $('[data-sum-payable]', settle).textContent = taka(payable);
        const difference = payable - cash;
        const state = cash === null || other === null || payable < 0 ? null : difference > 0 ? 'short' : difference < 0 ? 'over' : 'equal';
        $$('[data-result]', settle).forEach((el) => {
            el.hidden = el.dataset.result !== state;
            $('[data-difference]', el).textContent = taka(Math.abs(difference));
        });
        const error = $('[data-error="other"]', settle);
        error.hidden = payable >= 0;
        $('[data-message]', error).textContent = payable < 0 ? T.negative : '';
    };
    settle.addEventListener('input', show);
    show();
}
