<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\TeamController;
use App\Models\OrderRequest;
use App\Models\Partner;
use App\Models\User;
use App\Services\AdminService;
use App\Services\CatalogueService;
use App\Services\LoginService;
use App\Services\ShopService;
use App\Support\Input;
use App\Support\Shape;
use Closure;
use Illuminate\Http\Request;

/** Super Admin: adds partners, draws areas and gives them to partners, and passes on orders nobody serves yet. */
class AdminController extends Controller
{
    public function partners(CatalogueService $catalogue)
    {
        return view('admin.partners', [
            'partners' => Partner::with('areas', 'owner')->orderBy('id')->get(),
            'products' => $catalogue->assigned()->countBy('partner_id'),
        ]);
    }

    public function newPartner()
    {
        return view('admin.partner-new');
    }

    public function addPartner(Request $request, LoginService $logins)
    {
        $this->check($request, [
            ...$this->names(),
            'phone' => ['required', $this->phoneRule()],
            ...$this->office('required'),
        ]);
        $phone = Input::phone($request->phone);
        $password = $logins->addPartner((string) $request->input('_key'), [...$request->only('name', 'owner_name'), 'phone' => $phone, ...$this->officeAt($request)]);
        $user = User::where(['role' => 'partner', 'phone' => $phone])->firstOrFail();

        return TeamController::passwordReply($user, $password, [
            'done' => t('admin.added', ['name' => $request->name]), 'send_to' => t('admin.send_to', ['name' => $user->name]),
            'areas_url' => route('admin.areas', ['partner' => $user->partner_id]), 'assign_url' => route('admin.assign', $user->partner_id),
        ]);
    }

    public function updatePartner(Request $request, int $id, AdminService $admin)
    {
        $this->check($request, [...$this->names(), ...$this->office('nullable', 'required_with:lng')]);
        $admin->savePartner($id, $request->name, $request->owner_name, $request->boolean('active'), $this->officeAt($request));

        return $this->done(t('admin.saved'), route('admin.partners'));
    }

    public function newPassword(int $id, LoginService $logins)
    {
        $user = User::where('role', 'partner')->findOrFail($id);

        return TeamController::passwordReply($user, $logins->newPassword($user));
    }

    public function areas(Request $request)
    {
        return view('admin.areas', [
            'partners' => Partner::with('areas')->orderBy('id')->get(),
            'for' => $request->integer('partner'),
        ]);
    }

    public function saveArea(Request $request, AdminService $admin, ?int $id = null)
    {
        $request->merge(['boundary' => json_decode((string) $request->boundary, true), 'center' => json_decode((string) $request->center, true)]);
        $this->check($request, [
            'name' => ['required', 'string', 'max:60'],
            'partner_id' => ['required', 'integer', 'exists:partners,id'],
            'boundary' => ['required', 'array', 'list', 'max:100', $this->shapeRule()],
            'center' => ['nullable', 'array', $this->placeRule()],
        ]);
        $boundary = Shape::clean(array_map(fn ($corner) => [round($corner[0], 6), round($corner[1], 6)], $request->boundary));
        $center = $request->center ? array_map(fn ($n) => round((float) $n, 6), $request->center) : null;
        $area = $admin->saveArea((string) $request->input('_key'), $id, $request->name, $request->integer('partner_id'), $boundary, $request->boolean('active', true), $center);

        return $this->done(t($area->active && $area->delivery_cost === null ? 'areas.saved_no_cost' : 'areas.saved', ['name' => $area->name, 'partner' => $area->partner->name]), route('admin.areas'));
    }

    public function deleteArea(Request $request, int $id, AdminService $admin)
    {
        return $this->done(t('areas.deleted', ['name' => $admin->deleteArea($id, (string) $request->input('_key'))]), route('admin.areas'));
    }

    /** Orders from places no partner serves yet. */
    public function requests(ShopService $shop)
    {
        return view('admin.requests', [
            'requests' => OrderRequest::orderByRaw("status <> 'waiting'")->orderByDesc('id')->paginate(50),
            'areas' => $shop->areas(),
            'partners' => Partner::pluck('name', 'id'),
        ]);
    }

    public function giveRequest(Request $request, int $id, AdminService $admin)
    {
        $this->check($request, ['area_id' => ['required', 'integer']]);
        $admin->giveRequest($id, (string) $request->input('_key'), $request->integer('area_id'));

        return $this->done(t('requests.given_now'), route('admin.requests'));
    }

    public function cancelRequest(Request $request, int $id, AdminService $admin)
    {
        $admin->cancelRequest($id, (string) $request->input('_key'));

        return $this->done(t('requests.cancelled_now'), route('admin.requests'));
    }

    private function names(): array
    {
        return ['name' => ['required', 'string', 'max:100'], 'owner_name' => ['required', 'string', 'max:100']];
    }

    /** The office pin from the map: two hidden fields. */
    private function office(string ...$rules): array
    {
        return ['lat' => [...$rules, 'numeric', 'between:-90,90'], 'lng' => ['required_with:lat', 'nullable', 'numeric', 'between:-180,180']];
    }

    /** Empty when no pin was put, so an old office stays. */
    private function officeAt(Request $request): array
    {
        return $request->filled('lat') ? ['office_lat' => round((float) $request->lat, 6), 'office_lng' => round((float) $request->lng, 6)] : [];
    }

    /** A place on the map: [lat, lng]. */
    private function placeRule(): Closure
    {
        return function (string $field, mixed $value, Closure $fail) {
            if (! $this->isPlace($value)) {
                $fail(t('js.center_needed'));
            }
        };
    }

    private function isPlace(mixed $c): bool
    {
        return is_array($c) && array_is_list($c) && count($c) === 2 && is_numeric($c[0]) && is_numeric($c[1]) && abs($c[0]) <= 90 && abs($c[1]) <= 180;
    }

    /** At least three different corners, each a place on the map. */
    private function shapeRule(): Closure
    {
        return function (string $field, mixed $value, Closure $fail) {
            if (array_filter((array) $value, fn ($c) => ! $this->isPlace($c)) || count(array_unique((array) $value, SORT_REGULAR)) < 3 || Shape::area($value) < 1000) {
                $fail(t('js.corners'));
            }
        };
    }
}
