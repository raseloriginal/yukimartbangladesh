<?php

use App\Http\Controllers\LoginController;
use App\Http\Controllers\Partner\CustomerController;
use App\Http\Controllers\Partner\OrderController;
use App\Http\Controllers\Partner\PointController;
use App\Http\Controllers\Partner\ProductController;
use App\Http\Controllers\Partner\SettingsController;
use App\Http\Controllers\Partner\TeamController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');

Route::get('/', [LoginController::class, 'home']);
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'login']);
});
Route::post('logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Partner and staff: orders and customers.
Route::prefix('partner')->middleware(['auth', 'role:partner,staff'])->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders');
    Route::get('orders/new', [OrderController::class, 'create'])->name('orders.create');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{id}', [OrderController::class, 'update'])->name('orders.update');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{id}/slot', [OrderController::class, 'slot'])->name('orders.slot');
    Route::post('orders/{id}/save-address', [OrderController::class, 'saveAddress'])->name('orders.save-address');

    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup');
    Route::get('customers', [CustomerController::class, 'index'])->name('customers');
    Route::get('customers/{id}', [CustomerController::class, 'index'])->name('customers.show');
    Route::post('customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
    Route::post('customers/{id}/verify', [CustomerController::class, 'verify'])->name('customers.verify');

    Route::view('delivery', 'later', ['section' => 'delivery'])->name('delivery');
});

// Partner only: cost prices, stock, people, money and settings.
Route::prefix('partner')->middleware(['auth', 'role:partner'])->group(function () {
    Route::get('products', [ProductController::class, 'index'])->name('products');
    Route::post('products/{id?}', [ProductController::class, 'save'])->name('products.save');
    Route::get('prices', [ProductController::class, 'prices'])->name('prices');
    Route::get('products/{id}/history', [ProductController::class, 'history'])->name('prices.history');
    Route::post('prices', [ProductController::class, 'savePrices'])->name('prices.save');

    Route::get('suppliers', [PointController::class, 'suppliers'])->name('suppliers');
    Route::post('suppliers', [PointController::class, 'addSupplier'])->name('suppliers.add');
    Route::get('suppliers/{id}', [PointController::class, 'suppliers'])->name('suppliers.show');
    Route::post('suppliers/{id}', [PointController::class, 'updateSupplier'])->name('suppliers.update');

    Route::get('own-store/{id?}', [PointController::class, 'ownStore'])->name('own-store');
    Route::post('own-store/{id?}', [PointController::class, 'saveStore'])->name('own-store.save');
    Route::post('own-store/{id}/lots', [PointController::class, 'addLot'])->name('lots.add');

    Route::get('team', [TeamController::class, 'index'])->name('team');
    Route::post('team', [TeamController::class, 'store'])->name('team.add');
    Route::post('team/{id}', [TeamController::class, 'update'])->name('team.update');
    Route::post('people/{id}/new-password', [TeamController::class, 'newPassword'])->name('new-password');

    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('settings/costs', [SettingsController::class, 'saveCosts'])->name('settings.costs');
    Route::post('settings/slots/{id?}', [SettingsController::class, 'saveSlot'])->name('settings.slot');
    Route::post('settings/coupons/{id?}', [SettingsController::class, 'saveCoupon'])->name('settings.coupon');

    Route::view('money', 'later', ['section' => 'money'])->name('money');
});
