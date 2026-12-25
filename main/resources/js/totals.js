/** The same sum as OrderTotals.php, only to show it. areaCost null = not known yet. */
export function orderTotals(lines, areaCost, freeMin, coupon = null) {
    let subtotal = 0;
    for (const line of lines) subtotal += line.price * line.quantity;
    let discount = 0;
    if (coupon && subtotal >= coupon.min) {
        discount = coupon.type === 'percent' ? Math.floor((subtotal * coupon.value) / 10000) * 100 : Math.min(coupon.value, subtotal);
    }
    const free = freeMin !== null && subtotal - discount >= freeMin;
    const delivery = free ? 0 : areaCost;
    return { subtotal, discount, delivery, free, total: subtotal - discount + (delivery ?? 0) };
}
