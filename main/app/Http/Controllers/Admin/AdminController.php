<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\TeamController;
use App\Models\Partner;
use App\Models\User;
use App\Services\AdminService;
use App\Services\LoginService;
use App\Support\Input;
use Closure;
use Illuminate\Http\Request;

/** Super Admin: adds partners, draws areas and gives them to partners. */
class AdminController extends Controller
{
    public function partners()
    {
        return view('admin.partners', ['partners' => Partner::with('areas', 'owner')->orderBy('id')->get()]);
    }

    public function newPartner()
    {
        return view('admin.partner-new');
    }

    public function addPartner(Request $request, LoginService $logins)
    {
        $request->merge(['slug' => strtolower(trim((string) $request->slug))]);
        $this->check($request, [
            ...$this->names(),
            'slug' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/'],
            'phone' => ['required', $this->phoneRule()],
        ]);
        $phone = Input::phone($request->phone);
        $password = $logins->addPartner((string) $request->input('_key'), [...$request->only('name', 'owner_name', 'slug'), 'phone' => $phone]);
        $partner = Partner::where('slug', $request->slug)->firstOrFail();

        return TeamController::passwordReply($partner->owner_name, $phone, $password, [
            'done' => t('admin.added', ['name' => $partner->name]), 'send_to' => t('admin.send_to', ['name' => $partner->owner_name]),
            'shop' => $partner->link(), 'areas_url' => route('admin.areas', ['partner' => $partner->id]),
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

        return TeamController::passwordReply($user->name, $user->phone, $logins->newPassword($user));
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
        $request->merge(['boundary' => json_decode((string) $request->boundary, true)]);
        $this->check($request, [
            'name' => ['required', 'string', 'max:60'],
            'partner_id' => ['required', 'integer', 'exists:partners,id'],
            'boundary' => ['required', 'array', 'list', 'max:100', $this->shapeRule()],
        ]);
        $boundary = array_map(fn ($corner) => [round($corner[0], 6), round($corner[1], 6)], $request->boundary);
        $admin->saveArea((string) $request->input('_key'), $id, $request->name, $request->integer('partner_id'), $boundary);

        return $this->done(t('areas.saved', ['name' => $request->name]), route('admin.areas'));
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
            if (array_filter((array) $value, fn ($c) => ! $place($c)) || count(array_unique((array) $value, SORT_REGULAR)) < 3) {
                $fail(t('js.corners'));
            }
        };
    }
}
