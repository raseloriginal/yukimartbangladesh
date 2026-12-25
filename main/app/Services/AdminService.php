<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Area;
use App\Models\Partner;
use App\Models\User;
use App\Support\Once;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** What the admin does: partners and areas. Everything inside a business belongs to its partner. */
class AdminService
{
    public function savePartner(int $id, string $name, string $owner, bool $active): void
    {
        DB::transaction(function () use ($id, $name, $owner, $active) {
            Partner::findOrFail($id)->update(['name' => $name, 'owner_name' => $owner, 'active' => $active]);
            User::where(['partner_id' => $id, 'role' => 'partner'])->update(['name' => $owner]);
        });
    }

    /** @param  array<int, array{float, float}>  $boundary */
    public function saveArea(string $key, ?int $id, string $name, int $partner, array $boundary): void
    {
        try {
            Once::run($key, "area.save.$id", function () use ($id, $name, $partner, $boundary) {
                $area = $id ? Area::lockForUpdate()->findOrFail($id) : new Area;
                $area->fill(['name' => $name, 'partner_id' => $partner, 'boundary' => $boundary]);
                if ($area->isDirty('partner_id')) {
                    $area->delivery_cost = null; // the new partner sets their own
                }
                $area->save();
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23503') {
                throw $e;
            }
            throw new UserError(t('errors.area_in_use'), 'partner_id'); // it already has customers or orders
        }
    }
}
