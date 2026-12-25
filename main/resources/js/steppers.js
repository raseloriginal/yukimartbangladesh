import { $, $$, digits } from './util';

const box = (el) => el.closest('[data-stepper]');

/** Keeps the number whole and between its limits, then tells the page. */
function set(stepper, value) {
    const min = Number(stepper.dataset.min);
    const max = Number(stepper.dataset.max);
    const n = Math.min(max, Math.max(min, Number.isFinite(value) ? value : min));
    $('input', stepper).value = n;
    const [less, more] = $$('button', stepper);
    less.disabled = n <= min;
    more.disabled = n >= max;
    [less, more].forEach((b) => b.classList.toggle('opacity-40', b.disabled));
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-stepper] [data-by]');
    if (!button) return;
    const input = $('input', box(button));
    set(box(button), Number(input.value) + Number(button.dataset.by));
    input.dispatchEvent(new Event('input', { bubbles: true }));
});
document.addEventListener('focusin', (event) => { if (event.target.matches('[data-stepper] input')) event.target.select(); });
document.addEventListener('change', (event) => {
    if (!event.target.matches('[data-stepper] input')) return;
    set(box(event.target), parseInt(digits(event.target.value), 10));
    event.target.dispatchEvent(new Event('input', { bubbles: true }));
});
$$('[data-stepper]').forEach((stepper) => set(stepper, Number($('input', stepper).value)));

/** The number while it is still being typed. */
export const count = (root) => parseInt(digits($('[data-stepper] input', root).value), 10) || 0;
