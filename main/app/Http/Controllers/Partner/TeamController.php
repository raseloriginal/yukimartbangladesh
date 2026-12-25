<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\LoginService;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeamController extends Controller
{
    /** The password leaves the server once, in this reply. Only its hash is kept. */
    public static function passwordReply(string $name, string $phone, string $password, array $more = []): JsonResponse
    {
        return response()->json([
            'message' => t('password.ready'),
            'login' => $more + ['name' => $name, 'phone' => phone_label($phone), 'password' => substr($password, 0, 4).'-'.substr($password, 4), 'url' => route('login')],
        ])->header('Cache-Control', 'no-store');
    }

    public function index()
    {
        return view('partner.team', [
            'deliveryMen' => User::where('role', 'delivery_man')->select('users.*')
                ->addSelect(['short' => DB::table('delivery_man_ledger')->selectRaw('coalesce(sum(amount), 0)')->whereColumn('delivery_man_id', 'users.id')])
                ->orderBy('id')->get(),
            'staff' => User::where('role', 'staff')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, LoginService $logins)
    {
        $this->check($request, [
            'role' => ['required', 'in:staff,delivery_man'],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', $this->phoneRule()],
        ]);
        $phone = Input::phone($request->phone);

        return self::passwordReply($request->name, $phone, $logins->addPerson((string) $request->input('_key'), $request->role, $request->name, $phone));
    }

    public function update(Request $request, int $id)
    {
        $this->check($request, ['name' => ['required', 'string', 'max:100']]);
        User::whereIn('role', ['staff', 'delivery_man'])->findOrFail($id)
            ->update(['name' => $request->name, 'active' => $request->boolean('active')]);

        return $this->done(t('team.saved'), route('team'));
    }

    /** টাকা পেয়েছি */
    public function received(Request $request, int $id, LedgerService $ledger)
    {
        $this->check($request, ['amount' => ['required', $this->takaRule()]]);
        $ledger->receiveFromMan($id, (string) $request->input('_key'), Input::taka($request->amount));

        return $this->done(t('team.received'), route('team'));
    }

    /** For staff, delivery men and suppliers. Row Level Security limits it to this partner's people. */
    public function newPassword(int $id, LoginService $logins)
    {
        $user = User::whereIn('role', ['staff', 'delivery_man', 'supplier'])->findOrFail($id);

        return self::passwordReply($user->name, $user->phone, $logins->newPassword($user));
    }
}
