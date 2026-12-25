<?php

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Services\SupplierAccount;

/** The supplier's panel. It only shows; there is nothing to save here. */
class SupplierController extends Controller
{
    public function home(SupplierAccount $account)
    {
        return view('supplier.home', ['owed' => $account->payable(), 'today' => $account->today()]);
    }

    public function history(SupplierAccount $account)
    {
        return view('supplier.history', ['days' => $account->days()]);
    }

    public function products(SupplierAccount $account)
    {
        return view('supplier.products', ['products' => $account->products()]);
    }
}
