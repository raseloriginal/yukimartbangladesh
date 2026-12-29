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
use Illuminate\Support\Facades\DB;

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
        ]);
        $phone = Input::phone($request->phone);
        $password = $logins->addPartner((string) $request->input('_key'), [...$request->only('name', 'owner_name'), 'phone' => $phone]);
        $user = User::where(['role' => 'partner', 'phone' => $phone])->firstOrFail();

        return TeamController::passwordReply($user, $password, [
            'done' => t('admin.added', ['name' => $request->name]), 'send_to' => t('admin.send_to', ['name' => $user->name]),
            'areas_url' => route('admin.areas', ['partner' => $user->partner_id]), 'assign_url' => route('admin.assign', $user->partner_id),
        ]);
    }

    public function updatePartner(Request $request, int $id, AdminService $admin)
    {
        $this->check($request, $this->names());
        $admin->savePartner($id, $request->name, $request->owner_name, $request->boolean('active'));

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
            'center' => DB::table('map_center')->first(['lat', 'lng']),
        ]);
    }

    public function saveCenter(Request $request, AdminService $admin)
    {
        $this->check($request, ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $admin->setCenter((string) $request->input('_key'), round($request->float('lat'), 6), round($request->float('lng'), 6));

        return $this->done(t('areas.center_saved'), route('admin.areas'));
    }

    public function saveArea(Request $request, AdminService $admin, ?int $id = null)
    {
        $request->merge(['boundary' => json_decode((string) $request->boundary, true)]);
        $this->check($request, [
            'name' => ['required', 'string', 'max:60'],
            'partner_id' => ['required', 'integer', 'exists:partners,id'],
            'boundary' => ['required', 'array', 'list', 'max:100', $this->shapeRule()],
        ]);
        $boundary = Shape::clean(array_map(fn ($corner) => [round($corner[0], 6), round($corner[1], 6)], $request->boundary));
        $area = $admin->saveArea((string) $request->input('_key'), $id, $request->name, $request->integer('partner_id'), $boundary, $request->boolean('active', true));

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

    /** At least three different corners, each a place on the map. */
    private function shapeRule(): Closure
    {
        return function (string $field, mixed $value, Closure $fail) {
            $place = fn ($c) => is_array($c) && array_is_list($c) && count($c) === 2 && is_numeric($c[0]) && is_numeric($c[1]) && abs($c[0]) <= 90 && abs($c[1]) <= 180;
            if (array_filter((array) $value, fn ($c) => ! $place($c)) || count(array_unique((array) $value, SORT_REGULAR)) < 3 || Shape::area($value) < 1000) {
                $fail(t('js.corners'));
            }
        };
    }
}
