<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\CollectionPoint;
use App\Models\Product;
use App\Models\SupplierProduct;
use App\Support\Once;

/** A partner's prices for the products the admin gave them. Price history is written by database triggers, so no screen can skip it. */
class ProductService
{
    /** @param  array<int, int>  $costs  supplier id => cost price */
    public function save(int $id, string $key, int $sellingPrice, array $costs): int
    {
        return Once::run($key, "product.save.$id", function () use ($id, $sellingPrice, $costs) {
            if (count($costs) !== CollectionPoint::where('kind', 'supplier')->whereKey(array_keys($costs))->count()) {
                throw new UserError(t('errors.reload'));
            }
            $product = Product::where('assigned', true)->lockForUpdate()->findOrFail($id);
            $product->update(['selling_price' => $sellingPrice]);

            // A switched-off supplier is not on the form, so its price is left alone.
            SupplierProduct::where('product_id', $product->id)->whereNotIn('point_id', array_keys($costs))
                ->whereIn('point_id', CollectionPoint::where('active', true)->select('id'))->delete();
            foreach ($costs as $point => $cost) {
                $row = SupplierProduct::where(['product_id' => $product->id, 'point_id' => $point]);
                $row->exists()
                    ? $row->update(['cost_price' => $cost])
                    : SupplierProduct::create(['product_id' => $product->id, 'point_id' => $point, 'cost_price' => $cost]);
            }

            return $product->id;
        });
    }

    /**
     * The Prices page. Everything is saved together or not at all.
     *
     * @param  list<array{product: int, point: ?int, old: ?int, new: int}>  $changes
     */
    public function savePrices(string $key, array $changes): int
    {
        return Once::run($key, 'prices.save', function () use ($changes) {
            // Same order every time, so two people saving at once cannot block each other forever.
            usort($changes, fn ($a, $b) => [$a['product'], $a['point'] ?? 0] <=> [$b['product'], $b['point'] ?? 0]);

            foreach ($changes as $change) {
                $product = Product::where('assigned', true)->lockForUpdate()->findOrFail($change['product']);
                $row = $change['point']
                    ? SupplierProduct::where(['product_id' => $product->id, 'point_id' => $change['point']])
                    : Product::whereKey($product->id);
                $column = $change['point'] ? 'cost_price' : 'selling_price';

                if ($row->value($column) !== $change['old']) {
                    throw new UserError(t('errors.price_changed_by_other', ['name' => $product->name]));
                }
                $row->update([$column => $change['new']]);
            }

            return count($changes);
        });
    }
}
