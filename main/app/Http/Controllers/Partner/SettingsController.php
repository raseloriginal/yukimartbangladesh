<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Coupon;
use App\Models\Slot;
use App\Support\Input;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function index()
    {
        return view('partner.settings', [
            'slots' => Slot::orderBy('starts_at')->get(),
            'coupons' => Coupon::orderBy('id')->get(),
            'areas' => Area::orderBy('id')->get(),
            'link' => $this->shopLink(),
            'freeMin' => auth()->user()->partner->free_delivery_min,
        ]);
    }

    /** The shop's link as a QR code, big enough to print. The link never changes, so printed codes keep working. */
    public function qr()
    {
        $png = (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class, 'outputBase64' => false, 'eccLevel' => EccLevel::M, 'scale' => 40, 'quietzoneSize' => 4,
        ])))->render($this->shopLink());

        return response($png, headers: [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="yukimart-'.auth()->user()->partner->slug.'-qr.png"',
        ]);
    }

    /** Always the website's own address (APP_URL), however this page was opened. */
    private function shopLink(): string
    {
        return rtrim(config('app.url'), '/').'/'.auth()->user()->partner->slug;
    }

    /** An empty cost means "not set" and hides the area from customers. ৳0 is a real cost. */
    public function saveCosts(Request $request)
    {
        $areas = Area::orderBy('id')->get();
        $this->check($request, [
            ...$areas->mapWithKeys(fn ($area) => ["cost.$area->id" => ['nullable', $this->takaRule(0)]])->all(),
            'free_min' => ['nullable', $this->takaRule()],
        ]);
        DB::transaction(function () use ($request, $areas) {
            foreach ($areas as $area) {
                if ($request->has("cost.$area->id")) {
                    $cost = $request->input("cost.$area->id");
                    $area->update(['delivery_cost' => $cost === null ? null : Input::taka($cost)]);
                }
            }
            auth()->user()->partner->update(['free_delivery_min' => $request->filled('free_min') ? Input::taka($request->free_min) : null]);
        });

        return $this->done(t('settings.saved'), route('settings'));
    }

    public function saveSlot(Request $request, ?int $id = null)
    {
        $this->check($request, [
            'name' => ['required', 'string', 'max:50'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'days' => ['required', 'array'],
            'days.*' => ['integer', 'between:0,6'],
        ]);
        $slot = $id ? Slot::findOrFail($id) : new Slot;
        $slot->fill($request->only('name', 'starts_at', 'ends_at') + [
            'days' => array_values(array_unique($request->input('days'))),
            'active' => $id === null || $request->boolean('active'),
        ])->save();

        return $this->done(t('settings.saved'), route('settings'));
    }

    public function saveCoupon(Request $request, ?int $id = null)
    {
        $percent = $request->input('type') === 'percent';
        $this->check($request, [
            'code' => ['required', 'string', 'max:30', function (string $field, string $value, Closure $fail) use ($id) {
                if (Coupon::whereRaw('lower(code) = lower(?)', [trim($value)])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                    $fail(t('settings.coupon_exists'));
                }
            }],
            'type' => ['required', 'in:fixed,percent'],
            'value' => ['required', $percent ? 'integer' : $this->takaRule(), ...($percent ? ['between:1,100'] : [])],
            'min_order' => ['nullable', $this->takaRule(0)],
            'expires_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $coupon = $id ? Coupon::findOrFail($id) : new Coupon;
        $coupon->fill([
            'code' => trim($request->code),
            'type' => $request->type,
            'value' => $percent ? $request->integer('value') : Input::taka($request->value),
            'min_order' => $request->filled('min_order') ? Input::taka($request->min_order) : 0,
            'expires_on' => $request->expires_on,
            'active' => $id === null || $request->boolean('active'),
        ])->save();

        return $this->done(t('settings.saved'), route('settings'));
    }
}
