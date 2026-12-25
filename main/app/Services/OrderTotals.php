<?php

namespace App\Services;

/** The one place that works out what an order costs. All amounts are paisa. */
class OrderTotals
{
    /**
     * @param  iterable<array{price: int, quantity: int}>  $items
     * @param  array{type: string, value: int, min: int}|null  $coupon
     */
    public static function of(iterable $items, int $areaCost, ?int $freeMin, ?array $coupon = null): array
    {
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }

        // The coupon is on goods only, never on delivery. Percent is rounded down to whole taka.
        $discount = 0;
        if ($coupon && $subtotal >= $coupon['min']) {
            $discount = $coupon['type'] === 'percent'
                ? intdiv($subtotal * $coupon['value'], 10000) * 100
                : min($coupon['value'], $subtotal);
        }

        // Free delivery is judged on what is left after the discount.
        $free = $freeMin !== null && $subtotal - $discount >= $freeMin;
        $delivery = $free ? 0 : $areaCost;

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'delivery_cost' => $delivery,
            'total' => $subtotal - $discount + $delivery,
        ];
    }
}
