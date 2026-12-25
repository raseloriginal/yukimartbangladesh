<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // Row Level Security hides other partners' areas, so this also rejects those.
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')],
            'address' => ['required', 'string', 'max:300'],
            'landmark' => ['required', 'string', 'max:300'],
        ];
    }

    public function index(Request $request, ?int $id = null)
    {
        $search = trim((string) $request->query('q'));
        $phone = Input::phone($search);
        $customers = Customer::with('area')->withSum('ledger as due', 'amount')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                ->when($phone !== '', fn ($q) => $q->orWhereLike('phone', "%$phone%"))))
            ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString();

        return view('partner.customers', [
            'customers' => $customers,
            'chosen' => $id ? $this->details($id) : null,
            'orders' => $id ? Order::select('orders.*')->withDues()->with('items')->where('customer_id', $id)->orderByDesc('number')->limit(50)->get() : [],
            'areas' => Area::orderBy('id')->get(),
        ]);
    }

    /** The Add Order page asks for a saved customer as soon as 11 digits are typed. */
    public function lookup(Request $request)
    {
        $customer = Customer::with('area')->withSum('ledger as due', 'amount')->where('phone', Input::phone($request->query('phone')))->first();

        return response()->json(['customer' => $customer ? [
            ...$customer->only('id', 'name', 'area_id', 'address', 'landmark'),
            'area' => $customer->area->name,
            'delivery_cost' => $customer->area->delivery_cost,
            'has_location' => $customer->lat !== null,
            'due' => (int) $customer->due,
            'due_label' => taka((int) $customer->due),
        ] : null]);
    }

    public function update(Request $request, int $id)
    {
        $input = $this->check($request, self::rules());
        $customer = Customer::findOrFail($id);
        $customer->fill($input);
        if ($customer->isDirty(['area_id', 'address'])) {
            $customer->fill(['lat' => null, 'lng' => null]); // the saved pin was for the old address
        }
        $customer->save();

        return $this->done(t('customers.saved'), $request->boolean('stay') ? null : route('customers.show', $id));
    }

    public function verify(int $id)
    {
        Customer::findOrFail($id)->update(['verified_at' => now()]);

        return $this->done(t('customers.verified_now'), route('customers.show', $id));
    }

    private function details(int $id): Customer
    {
        return Customer::with('area')->withSum('ledger as due', 'amount')->findOrFail($id);
    }
}
