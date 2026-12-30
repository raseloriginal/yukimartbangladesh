import './forms';
import './order';
import './prices';
import './map';
import './steppers';
import './trip';
import './trip-map';
import './amount';
import './live';
import './areas';
import './assign';
import './packets';
import './pwa';
import { $, $$, T } from './util';

// The admin's product form: photo preview and a new category.
const product = $('#product form');
if (product?.elements.photo) {
    const preview = $('[data-preview]', product);
    const show = (url) => {
        preview.style.backgroundImage = url ? `url("${url}")` : '';
        $('span', preview).hidden = Boolean(url);
    };
    product.elements.photo.addEventListener('change', (e) => show(e.target.files[0] && URL.createObjectURL(e.target.files[0])));

    const category = () => {
        const box = $('[data-new-category]', product);
        box.hidden = product.elements.category_id.value !== '';
        product.elements.new_category.disabled = box.hidden;
    };
    product.elements.category_id.addEventListener('change', category);

    $('#product').addEventListener('dialog:filled', ({ detail }) => { show(detail.photo_url); category(); });
} else if (product) {
    // The partner's prices of a product: a cost box for each supplier that carries it.
    const costs = () => $$('[data-carry]', product).forEach((row) => {
        const on = $('input[type=checkbox]', row).checked;
        $('[data-cost]', row).hidden = !on;
        $('[data-cost] input', row).disabled = !on;
        $('[data-not-here]', row).hidden = on;
    });
    product.addEventListener('change', costs);

    $('#product').addEventListener('dialog:filled', costs);
}

// Coupon form: the label says taka or percent.
const coupon = $('#coupon form');
if (coupon) {
    const label = () => $$('[data-type]', coupon).forEach((el) => { el.hidden = el.dataset.type !== coupon.elements.type.value; });
    coupon.addEventListener('change', label);
    $('#coupon').addEventListener('dialog:filled', label);
}

// Price history opens in a dialog.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-history]');
    if (!button) return;
    const dialog = $('#history');
    try {
        const reply = await fetch(button.dataset.history);
        if (!reply.ok) throw new Error();
        $('[data-body]', dialog).innerHTML = await reply.text();
    } catch {
        $('[data-body]', dialog).textContent = T.load_failed;
    }
    dialog.showModal();
});
