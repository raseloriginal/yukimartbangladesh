<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Category;
use App\Models\CollectionPoint;
use App\Models\Product;
use App\Models\SupplierProduct;
use App\Support\Once;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Price history is written by database triggers, so no screen can skip it. */
class ProductService
{
    /**
     * @param  array{name: string, unit: string, category_id: ?int, new_category: ?string, selling_price: int, active: bool}  $input
     * @param  array<int, int>  $costs  supplier id => cost price
     */
    public function save(?int $id, string $key, array $input, array $costs, ?UploadedFile $photo): int
    {
        $path = $photo ? $this->storePhoto($photo) : null;

        return Once::run($key, "product.save.$id", function () use ($id, $input, $costs, $path) {
            if (count($costs) !== CollectionPoint::where('kind', 'supplier')->whereKey(array_keys($costs))->count()) {
                throw new UserError(t('errors.reload'));
            }

            $fields = [
                'name' => $input['name'],
                'unit' => $input['unit'],
                'category_id' => $input['new_category'] ? Category::firstOrCreate(['name' => $input['new_category']])->id : $input['category_id'],
                'selling_price' => $input['selling_price'],
                'active' => $input['active'],
                ...($path ? ['photo' => $path] : []),
            ];
            $product = $id ? Product::lockForUpdate()->findOrFail($id) : new Product;
            $product->fill($fields)->save();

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
     * @param  list<array{product: int, point: ?int, old: int, new: int}>  $changes
     */
    public function savePrices(string $key, array $changes): int
    {
        return Once::run($key, 'prices.save', function () use ($changes) {
            // Same order every time, so two people saving at once cannot block each other forever.
            usort($changes, fn ($a, $b) => [$a['product'], $a['point'] ?? 0] <=> [$b['product'], $b['point'] ?? 0]);

            foreach ($changes as $change) {
                $product = Product::lockForUpdate()->findOrFail($change['product']);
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

    /** Re-encoded small, which also removes the place and phone details a camera hides in a photo. */
    private function storePhoto(UploadedFile $photo): string
    {
        $source = @imagecreatefromstring($photo->getContent());
        if (! $source) {
            throw new UserError(t('errors.photo'), 'photo');
        }
        $side = min(imagesx($source), imagesy($source));
        $size = min(480, $side);
        $square = imagecreatetruecolor($size, $size);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2), $size, $size, $side, $side);

        ob_start();
        imagewebp($square, null, 82);
        $path = 'products/'.Str::uuid().'.webp';
        Storage::disk('public')->put($path, ob_get_clean());

        return $path;
    }
}
