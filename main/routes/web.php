<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CatalogueController;
use App\Http\Controllers\AppController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\Partner\CustomerController;
use App\Http\Controllers\Partner\MoneyController;
use App\Http\Controllers\Partner\OrderController;
use App\Http\Controllers\Partner\PointController;
use App\Http\Controllers\Partner\ProductController;
use App\Http\Controllers\Partner\SettingsController;
use App\Http\Controllers\Partner\TeamController;
use App\Http\Controllers\Partner\TripController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\Supplier\SupplierController;
use App\Http\Controllers\Trip\TripController as MyTripController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');
Route::pattern('order', '[0-9]{1,18}');
Route::pattern('point', '[0-9]{1,18}');
Route::pattern('product', '[0-9]{1,18}');

Route::pattern('panel', 'admin|partner|delivery|supplier');

Route::withoutMiddleware('web')->controller(AppController::class)->group(function () {
    Route::get('app.webmanifest', 'manifest')->name('manifest');
    Route::get('{panel}/app.webmanifest', 'panelManifest')->name('manifest.panel');
    Route::get('offline', 'offline')->name('offline');
});

// The customer website: one shop for everyone. Nobody logs in here.
Route::middleware('shop')->controller(ShopController::class)->name('shop')->group(function () {
    Route::get('/', 'home');
    Route::get('bag', 'bag')->name('.bag');
    Route::get('checkout', 'checkout')->name('.checkout');
    Route::post('checkout', 'place')->name('.place');
    Route::post('coupon', 'coupon')->name('.coupon');
    Route::get('placed', 'placed')->name('.placed');
    Route::get('orders', 'find')->name('.find');
    Route::post('orders', 'look')->name('.look');
    Route::get('orders/all', 'orders')->name('.orders');
    Route::get('orders/{number}', 'order')->name('.order')->whereNumber('number');
});

// The panels: /admin, /partner, /delivery and /supplier, each with its own login page.
foreach (['admin', 'partner', 'delivery'] as $panel) {
    Route::get($panel, [LoginController::class, 'open'])->name("panel.$panel");
}
Route::redirect('login', '/partner/login')->name('login.old');
Route::get('{panel}/login', [LoginController::class, 'show'])->name('login');
Route::post('{panel}/login', [LoginController::class, 'login'])->name('login.check');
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
    Route::view('account', 'account')->name('account');
    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup');
    Route::get('customers', [CustomerController::class, 'index'])->name('customers');
    Route::get('customers/{id}', [CustomerController::class, 'index'])->name('customers.show');
    Route::post('customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
    Route::post('customers/{id}/verify', [CustomerController::class, 'verify'])->name('customers.verify');

    Route::get('dispatch', [TripController::class, 'dispatchForm'])->name('dispatch');
    Route::post('dispatch', [TripController::class, 'dispatch']);
});

// Partner only: cost prices, stock, people, money and settings.
Route::prefix('partner')->middleware(['auth', 'role:partner'])->group(function () {
    Route::get('products', [ProductController::class, 'index'])->name('products');
    Route::post('products/{id}', [ProductController::class, 'save'])->name('products.save');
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

    Route::get('trips', [TripController::class, 'index'])->name('trips');
    Route::get('trips/{id}', [TripController::class, 'show'])->name('trips.show');
    Route::post('trips/{id}/cash', [TripController::class, 'addCash'])->name('trips.cash');
    Route::post('trips/{id}/confirm', [TripController::class, 'confirm'])->name('trips.confirm');
    Route::post('trips/{id}/decline', [TripController::class, 'decline'])->name('trips.decline');
    Route::post('trips/{id}/extra', [TripController::class, 'correctExtra'])->name('trips.extra');
    Route::post('team/{id}/received', [TeamController::class, 'received'])->name('team.received');

    Route::get('dues', [MoneyController::class, 'dues'])->name('dues');
    Route::get('dues/{id}', [MoneyController::class, 'dues'])->name('dues.show');
    Route::post('dues/{id}', [MoneyController::class, 'receive'])->name('dues.receive');
    Route::get('payables', [MoneyController::class, 'payables'])->name('payables');
    Route::get('payables/{id}', [MoneyController::class, 'payables'])->name('payables.show');
    Route::post('payables/{id}', [MoneyController::class, 'pay'])->name('payables.pay');
});

// Delivery man: his own trips.
Route::prefix('trip')->middleware(['auth', 'role:delivery_man'])->controller(MyTripController::class)->group(function () {
    Route::get('/', 'mine')->name('trips.mine');
    Route::view('account', 'account')->name('trip.account');
    Route::prefix('{id}')->name('trip.')->group(function () {
        Route::get('collect', 'collect')->name('collect');
        Route::post('collect/{point}', 'saveCollected')->name('collect.save');
        Route::get('outside', 'outside')->name('outside');
        Route::post('outside', 'saveOutside')->name('outside.save');
        Route::post('outside/{product}', 'correctOutside')->name('outside.correct');
        Route::get('collected', 'collected')->name('collected');
        Route::post('collected', 'complete')->name('collected.save');
        Route::get('deliveries', 'deliveries')->name('deliveries');
        Route::get('orders/{order}', 'order')->name('order');
        Route::post('orders/{order}', 'deliver')->name('order.save');
        Route::get('orders/{order}/less', 'less')->name('less');
        Route::get('orders/{order}/cancel', 'cancelPage')->name('cancel');
        Route::post('orders/{order}/cancel', 'cancel')->name('cancel.save');
        Route::post('orders/{order}/payment', 'correctPayment')->name('payment');
        Route::post('orders/{order}/location', 'saveLocation')->name('location');
        Route::get('returns', 'returns')->name('returns');
        Route::post('returns', 'saveReturns')->name('returns.save');
        Route::get('settlement', 'settlement')->name('settlement');
        Route::post('settlement', 'submit')->name('settlement.save');
        Route::post('settlement/withdraw', 'withdraw')->name('withdraw');
    });
});

// Supplier: only looks at their own account.
Route::prefix('supplier')->middleware(['auth', 'role:supplier'])->controller(SupplierController::class)->name('supplier')->group(function () {
    Route::get('/', 'home');
    Route::get('history', 'history')->name('.history');
    Route::get('products', 'products')->name('.products');
    Route::view('account', 'account')->name('.account');
});

// Super Admin: products, who sells what, partners, areas, and orders nobody serves yet.
Route::prefix('admin')->middleware(['auth', 'role:admin'])->controller(AdminController::class)->name('admin.')->group(function () {
    Route::get('partners', 'partners')->name('partners');
    Route::get('partners/new', 'newPartner')->name('partners.new');
    Route::post('partners', 'addPartner')->name('partners.add');
    Route::post('partners/{id}', 'updatePartner')->name('partners.update');
    Route::post('people/{id}/new-password', 'newPassword')->name('new-password');
    Route::get('areas', 'areas')->name('areas');
    Route::post('areas/{id?}', 'saveArea')->name('areas.save');
    Route::post('areas/{id}/delete', 'deleteArea')->name('areas.delete');
    Route::get('requests', 'requests')->name('requests');
    Route::view('account', 'account')->name('account');
    Route::post('requests/{id}/give', 'giveRequest')->name('requests.give');
    Route::post('requests/{id}/cancel', 'cancelRequest')->name('requests.cancel');
});
Route::prefix('admin')->middleware(['auth', 'role:admin'])->controller(CatalogueController::class)->name('admin.')->group(function () {
    Route::get('products', 'index')->name('products');
    Route::post('products/{id?}', 'save')->name('products.save');
    Route::get('assign/{id?}', 'assignForm')->name('assign');
    Route::post('assign/{id}', 'assign')->name('assign.save');
});
