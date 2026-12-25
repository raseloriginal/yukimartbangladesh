<?php

namespace App\Services;

use App\Models\CollectionPoint;
use App\Models\Lot;
use App\Models\Product;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

class LotService
{
    /** Goods bought for the partner's own store. */
    public function add(string $key, int $store, int $product, int $quantity, int $costPrice, string $boughtOn): int
    {
        return Once::run($key, 'lot.add', function () use ($store, $product, $quantity, $costPrice, $boughtOn) {
            CollectionPoint::where('kind', 'own_store')->findOrFail($store);
            Product::findOrFail($product);
            $cost = $quantity * $costPrice;

            $lot = Lot::create([
                'point_id' => $store, 'product_id' => $product, 'bought_on' => $boughtOn, 'created_by' => auth()->id(),
                'quantity' => $quantity, 'remaining' => $quantity, 'total_cost' => $cost, 'remaining_cost' => $cost,
            ]);
            DB::table('lot_movements')->insert([
                'partner_id' => $lot->partner_id, 'lot_id' => $lot->id, 'quantity' => $quantity, 'cost' => $cost,
                'reason' => 'bought', 'user_id' => auth()->id(),
            ]);

            return $lot->id;
        });
    }
}
