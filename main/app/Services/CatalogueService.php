<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Catalogue;
use App\Models\Category;
use App\Models\Partner;
use App\Support\Once;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The admin's product list, and which partner sells what. Prices belong to the partner. */
class CatalogueService
{
    /** @param  array{name: string, unit: string, category_id: ?int, new_category: ?string, active: bool, per_order: bool}  $input */
    public function save(?int $id, string $key, array $input, ?UploadedFile $photo): int
    {
        $path = $photo ? $this->storePhoto($photo) : null;

        try {
            return Once::run($key, "catalogue.save.$id", function () use ($id, $input, $path) {
                $item = $id ? Catalogue::lockForUpdate()->findOrFail($id) : new Catalogue;
                $item->fill([
                    'name' => $input['name'],
                    'unit' => $input['unit'],
                    'category_id' => $input['new_category'] ? Category::firstOrCreate(['name' => $input['new_category']])->id : $input['category_id'],
                    'active' => $input['active'],
                    'per_order' => $input['per_order'],
                    ...($path ? ['photo' => $path] : []),
                ])->save();

                return $item->id;
            });
        } catch (UniqueConstraintViolationException) {
            throw new UserError(t('errors.product_exists'), 'name');
        }
    }

    /** Gives the partner exactly these products. @param  list<int>  $products */
    public function assign(int $partner, string $key, array $products): void
    {
        Once::run($key, "assign.$partner", function () use ($partner, $products) {
            Partner::lockForUpdate()->findOrFail($partner);
            DB::select('SELECT app.assign_products(?, ?)', [$partner, '{'.implode(',', $products).'}']);

            return $partner;
        });
    }

    /** Rows of partner_id, catalogue_id and priced. */
    public function assigned(): Collection
    {
        return collect(DB::select('SELECT * FROM app.assigned()'));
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
