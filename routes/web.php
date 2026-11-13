<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\App;
use App\Http\Controllers\Public\OfferPageController;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('app.overview') : view('welcome'))->name('home');

// ---- Authentication -------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:login');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/mfa', [AuthController::class, 'showMfa'])->name('mfa.challenge');
    Route::post('/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:login');
    Route::get('/onboarding', [App\OnboardingController::class, 'show'])->name('onboarding');
    Route::post('/onboarding', [App\OnboardingController::class, 'store']);
});

// ---- Public customer pages (no account) ----------------------------------
Route::get('/s/{token}', [OfferPageController::class, 'show'])->name('public.offer');
Route::post('/s/{token}', [OfferPageController::class, 'submit'])->middleware('throttle:orders')->name('public.submit');
Route::get('/r/{token}', [OfferPageController::class, 'receipt'])->middleware('throttle:60,1')->name('public.receipt');

// ---- Merchant app ---------------------------------------------------------
Route::prefix('app')->middleware(['auth', 'business', 'cap:view'])->name('app.')->group(function () {
    Route::get('/', [App\OverviewController::class, 'index'])->name('overview');
    Route::post('/switch/{business}', [App\OverviewController::class, 'switch'])->name('switch');

    // Opportunities
    Route::get('/opportunities', [App\OpportunityController::class, 'index'])->name('opportunities');
    Route::post('/opportunities/dismiss', [App\OpportunityController::class, 'dismiss'])->middleware('cap:draft_offers')->name('opportunities.dismiss');
    Route::post('/opportunities/review', [App\OpportunityController::class, 'review'])->middleware('cap:draft_offers')->name('opportunities.review');

    // Catalog
    Route::middleware('cap:catalog')->group(function () {
        Route::get('/products/create', [App\ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [App\ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [App\ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [App\ProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/confirm-cost', [App\ProductController::class, 'confirmCost'])->name('products.confirm-cost');
        Route::get('/import', [App\ImportController::class, 'create'])->name('import.create');
        Route::get('/import/sample.csv', [App\ImportController::class, 'sample'])->name('import.sample');
        Route::post('/import', [App\ImportController::class, 'preview'])->name('import.preview');
        Route::get('/import/{import}', [App\ImportController::class, 'show'])->name('import.show');
        Route::post('/import/{import}/confirm', [App\ImportController::class, 'confirm'])->name('import.confirm');
        Route::post('/import/{import}/discard', [App\ImportController::class, 'discard'])->name('import.discard');
        Route::get('/pairings', [App\PairingController::class, 'index'])->name('pairings');
        Route::post('/pairings', [App\PairingController::class, 'store'])->name('pairings.store');
        Route::delete('/pairings/{pair}', [App\PairingController::class, 'destroy'])->name('pairings.destroy');
        Route::post('/pairings/category', [App\PairingController::class, 'storeCategory'])->name('pairings.category');
        Route::delete('/pairings/category/{categoryPair}', [App\PairingController::class, 'destroyCategory'])->name('pairings.category.destroy');
        Route::post('/stock/movement', [App\StockController::class, 'store'])->name('stock.store');
        Route::post('/stock/confirm', [App\StockController::class, 'confirm'])->name('stock.confirm');
    });
    Route::get('/products', [App\ProductController::class, 'index'])->name('products.index');
    Route::get('/stock', [App\StockController::class, 'index'])->name('stock.index');
    Route::get('/stock/{product}', [App\StockController::class, 'show'])->name('stock.show');
    Route::post('/stock/{movement}/correct', [App\StockController::class, 'correct'])->middleware('cap:stock_correct')->name('stock.correct');

    // Offers
    Route::get('/offers', [App\OfferController::class, 'index'])->name('offers.index');
    Route::middleware('cap:draft_offers')->group(function () {
        Route::get('/offers/create', [App\OfferController::class, 'create'])->name('offers.create');
        Route::post('/offers', [App\OfferController::class, 'store'])->name('offers.store');
        Route::put('/offers/{offer}', [App\OfferController::class, 'update'])->name('offers.update');
        Route::post('/offers/{offer}/caption', [App\OfferController::class, 'caption'])->middleware(['cap:use_ai', 'throttle:ai'])->name('offers.caption');
        Route::post('/offers/{offer}/archive', [App\OfferController::class, 'archive'])->name('offers.archive');
    });
    Route::get('/offers/{offer}', [App\OfferController::class, 'show'])->name('offers.show');
    Route::middleware('cap:publish')->group(function () {
        Route::post('/offers/{offer}/publish', [App\OfferController::class, 'publish'])->name('offers.publish');
        Route::post('/offers/{offer}/pause', [App\OfferController::class, 'pause'])->name('offers.pause');
        Route::post('/offers/{offer}/end', [App\OfferController::class, 'end'])->name('offers.end');
    });

    // Orders
    Route::get('/orders', [App\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [App\OrderController::class, 'show'])->name('orders.show');
    Route::middleware('cap:confirm_orders')->group(function () {
        Route::post('/orders/{order}/confirm', [App\OrderController::class, 'confirm'])->name('orders.confirm');
        Route::post('/orders/{order}/decline', [App\OrderController::class, 'decline'])->name('orders.decline');
        Route::post('/orders/{order}/cancel', [App\OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('/orders/{order}/extend', [App\OrderController::class, 'extend'])->name('orders.extend');
        Route::post('/orders/{order}/assign', [App\OrderController::class, 'assign'])->name('orders.assign');
        Route::post('/orders/{order}/payment', [App\OrderController::class, 'payment'])->name('orders.payment');
    });
    Route::post('/orders/{order}/return', [App\OrderController::class, 'returnItems'])->middleware('cap:stock_correct')->name('orders.return');
    Route::middleware('cap:fulfil')->group(function () {
        Route::post('/orders/{order}/advance', [App\OrderController::class, 'advance'])->name('orders.advance');
        Route::post('/orders/{order}/complete', [App\OrderController::class, 'complete'])->name('orders.complete');
    });

    // Reports
    Route::get('/reports', [App\ReportController::class, 'index'])->middleware('cap:view_costs')->name('reports');

    // Team & settings (owner)
    Route::middleware('cap:team')->group(function () {
        Route::get('/team', [App\TeamController::class, 'index'])->name('team');
        Route::post('/team', [App\TeamController::class, 'store'])->name('team.store');
        Route::put('/team/{membership}', [App\TeamController::class, 'update'])->name('team.update');
        Route::delete('/team/{membership}', [App\TeamController::class, 'destroy'])->name('team.destroy');
    });
    Route::get('/security', [App\SecurityController::class, 'show'])->name('security');
    Route::post('/security/mfa', [App\SecurityController::class, 'enable'])->name('security.mfa');
    Route::post('/security/mfa/disable', [App\SecurityController::class, 'disable'])->name('security.mfa.disable');
    Route::post('/security/sessions', [App\SecurityController::class, 'logoutOthers'])->name('security.sessions');

    Route::middleware('cap:settings')->group(function () {
        Route::get('/settings', [App\SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/business', [App\SettingsController::class, 'business'])->name('settings.business');
        Route::post('/settings/pickup', [App\SettingsController::class, 'pickup'])->name('settings.pickup');
        Route::post('/settings/data', [App\SettingsController::class, 'data'])->name('settings.data');
        Route::post('/settings/pricing', [App\SettingsController::class, 'pricing'])->middleware('cap:margin_policy')->name('settings.pricing');
        Route::post('/settings/intake', [App\SettingsController::class, 'intake'])->name('settings.intake');
        Route::post('/settings/live', [App\SettingsController::class, 'live'])->name('settings.live');
        Route::post('/settings/support', [App\SettingsController::class, 'grantSupport'])->name('settings.support');
        Route::post('/settings/support/revoke', [App\SettingsController::class, 'revokeSupport'])->name('settings.support.revoke');
        Route::post('/settings/closure', [App\SettingsController::class, 'closure'])->name('settings.closure');
        Route::post('/settings/closure/cancel', [App\SettingsController::class, 'cancelClosure'])->name('settings.closure.cancel');
        Route::get('/activity', [App\SettingsController::class, 'activity'])->name('activity');
    });
    Route::middleware('cap:export')->group(function () {
        Route::get('/export/{what}', [App\ExportController::class, 'download'])->whereIn('what', ['products', 'orders', 'movements', 'all'])->name('export');
    });
});

// ---- Platform administration (no routine access to business content) ------
Route::prefix('admin')->middleware(['auth', 'platform'])->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('/support/{business}', [AdminController::class, 'enterSupport'])->name('support');
    Route::post('/support-exit', [AdminController::class, 'exitSupport'])->name('support.exit');
    Route::post('/plan/{business}', [AdminController::class, 'plan'])->name('plan');
});
