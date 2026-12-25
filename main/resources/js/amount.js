import { $, $$, taka, text, toPaisa } from './util';

// Money received or paid: one tap for the full amount, or any amount up to the limit.
$$('[data-amount]').forEach((form) => {
    const max = Number(form.dataset.max);
    const input = form.elements.amount;
    const go = $('[data-go]', form);
    const show = () => {
        const typed = toPaisa(input.value);
        const over = typed > max;
        const good = typed > 0 && !over;
        $('[data-left]', form).textContent = taka(good ? max - typed : max);
        const error = $('[data-error="amount"]', form);
        error.hidden = !over;
        $('[data-message]', error).textContent = over ? form.dataset.over.replace(':typed', taka(typed)) : '';
        go.disabled = !good;
        go.textContent = good ? text(form.dataset.done, { amount: taka(typed) }) : go.dataset.label;
    };
    form.addEventListener('input', show);
    form.closest('dialog').addEventListener('dialog:filled', show);
    $$('[data-quick]', form).forEach((button) => button.addEventListener('click', () => {
        // Whole taka are typed; paisa left over from an uneven price stay on the balance.
        input.value = Math.floor(button.dataset.quick / 100);
        show();
    }));
});
