<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Area;
use App\Models\OrderRequest;
use App\Models\Partner;
use App\Models\User;
use App\Support\Once;
use App\Support\Shape;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** What the admin does with partners, areas, and orders from places nobody serves yet. Products are in CatalogueService. */
class AdminService
{
    public function __construct(private ShopService $shop, private Slots $slots) {}

    public function savePartner(int $id, string $name, string $owner, bool $active): void
    {
        DB::transaction(function () use ($id, $name, $owner, $active) {
            Partner::findOrFail($id)->update(['name' => $name, 'owner_name' => $owner, 'active' => $active]);
            User::where(['partner_id' => $id, 'role' => 'partner'])->update(['name' => $owner]);
        });
    }

    /** @param  array<int, array{float, float}>  $boundary */
    public function saveArea(string $key, ?int $id, string $name, int $partner, array $boundary, bool $active): Area
    {
        try {
            $saved = Once::run($key, "area.save.$id", function () use ($id, $name, $partner, $boundary, $active) {
                DB::statement("SELECT pg_advisory_xact_lock(hashtext('areas'))"); // two areas saved at once must see each other
                $area = $id ? Area::lockForUpdate()->findOrFail($id) : new Area;
                $area->fill(['name' => $name, 'partner_id' => $partner, 'boundary' => $boundary, 'active' => $active]);
                if ($area->isDirty('boundary')) {
                    $this->checkShape($boundary, $id);
                }
                if ($area->isDirty('partner_id')) {
                    $area->delivery_cost = null; // the new partner sets their own
                }
                $area->save();

                return $area->id;
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23503') {
                throw $e;
            }
            throw new UserError(t('errors.area_in_use'), 'partner_id'); // it already has customers or orders
        }

        return Area::with('partner')->findOrFail($saved);
    }

    /** One place belongs to one area, or a customer there would get whichever comes first. */
    private function checkShape(array $boundary, ?int $id): void
    {
        if (Shape::crosses($boundary)) {
            throw new UserError(t('js.crosses'), 'boundary');
        }
        $over = Area::where('id', '<>', $id ?? 0)->orderBy('id')->get()->filter(fn ($other) => Shape::overlap($boundary, $other->boundary));
        if ($over->isNotEmpty()) {
            throw new UserError(t('js.overlaps', ['names' => $over->pluck('name')->join(', ')]), 'boundary');
        }
    }

    /** The point every area's distance is measured from. */
    public function setCenter(string $key, float $lat, float $lng): void
    {
        Once::run($key, 'area.center', fn () => DB::table('map_center')->upsert(['one' => true, 'lat' => $lat, 'lng' => $lng], ['one']));
    }

    /** Only an area without customers, orders or trips. Any other can be closed. */
    public function deleteArea(int $id, string $key): string
    {
        try {
            return Once::run($key, "area.delete.$id", function () use ($id) {
                $area = Area::lockForUpdate()->findOrFail($id);
                $area->delete();

                return $area->name;
            });
        } catch (QueryException $e) {
            throw $e->getCode() === '23503' ? new UserError(t('errors.area_has_history')) : $e;
        }
    }

    /**
     * Hands a request to the partner of an area. It becomes a New order at that partner's prices and first open
     * time, under the same number. The partner calls the customer about the amount and the time.
     */
    public function giveRequest(int $id, string $key, int $area): void
    {
        Once::run($key, "request.give.$id", function () use ($id, $area) {
            $request = $this->waiting($id);
            $area = $this->shop->area($area);
            $slot = $this->shop->slotsOf($area->partner_id);
            if ($slot->isEmpty()) {
                throw new UserError(t('requests.no_slot'), 'area_id');
            }
            try {
                $lines = $this->shop->lines(array_column($request->items, 'quantity', 'catalogue_id'), $area->partner_id);
            } catch (UserError $e) {
                throw new UserError(t('requests.missing', ['names' => collect($request->items)->whereIn('catalogue_id', $e->data['gone'] ?? [])->pluck('name')->join(', ')]), 'area_id');
            }
            $order = $this->shop->write($area, [
                ...$request->only('number', 'name', 'phone', 'address', 'landmark', 'lat', 'lng', 'web_key', 'web_input'),
                ...$this->slots->pick($slot, $slot[0]['key']),
                ...OrderTotals::of($lines, $area->delivery_cost, $area->free_delivery_min),
            ], $lines);
            $request->update(['status' => 'given', 'order_id' => $order]);

            return $order;
        });
    }

    public function cancelRequest(int $id, string $key): void
    {
        Once::run($key, "request.cancel.$id", fn () => $this->waiting($id)->update(['status' => 'cancelled']));
    }

    private function waiting(int $id): OrderRequest
    {
        $request = OrderRequest::lockForUpdate()->findOrFail($id);
        if ($request->status !== 'waiting') {
            throw new UserError(t('requests.done_already'));
        }

        return $request;
    }
}
