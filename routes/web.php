<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Petugas\DashboardController as PetugasDashboardController;
use App\Http\Controllers\Warga\DashboardController as WargaDashboardController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// 1. Smart Root Redirect (Prevents infinite loop when already logged in)
Route::get('/', function () {
    if (Auth::check()) {
        /** @var User $user */
        $user = Auth::user();

        return match ($user->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'petugas' => redirect()->route('petugas.dashboard'),
            default => redirect()->route('warga.dashboard'),
        };
    }

    return redirect()->route('login');
});

// Fallback for Laravel's default 'guest' middleware redirect
Route::get('/home', fn () => redirect('/'));

// 2. Guest Routes (Only accessible when logged out)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.post')->middleware('throttle:5,1');

    // Google OAuth 2.0 (Exclusively for Warga / Nasabah)
    Route::get('/auth/google', [GoogleAuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
});

// 3. Logout Route
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// 4. Role-Protected Dashboards (Using CheckRole Middleware)
Route::middleware(['auth', 'role:petugas'])->prefix('petugas')->name('petugas.')->group(function () {
    Route::get('/dashboard', [PetugasDashboardController::class, 'index'])->name('dashboard');
    Route::post('/pickup/{pickup}/start', [PetugasDashboardController::class, 'start'])->name('pickup.start');
    Route::post('/pickup/{pickup}/weigh', [PetugasDashboardController::class, 'weigh'])->name('pickup.weigh');
    Route::post('/pickup/{pickup}/reweigh', [PetugasDashboardController::class, 'reweigh'])->name('pickup.reweigh');
    Route::post('/pickup/{pickup}/cancel-weigh', [PetugasDashboardController::class, 'cancelWeigh'])->name('pickup.cancel-weigh');
    Route::post('/pickup/{pickup}/finish', [PetugasDashboardController::class, 'finish'])->name('pickup.finish');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::post('/categories', [AdminDashboardController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [AdminDashboardController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminDashboardController::class, 'destroyCategory'])->name('categories.destroy');

    Route::post('/commodities', [AdminDashboardController::class, 'storeCommodity'])->name('commodities.store');
    Route::put('/commodities/{commodity}', [AdminDashboardController::class, 'updateCommodity'])->name('commodities.update');
    Route::delete('/commodities/{commodity}', [AdminDashboardController::class, 'destroyCommodity'])->name('commodities.destroy');

    Route::post('/weighings', [AdminDashboardController::class, 'storeDropOff'])->name('weighings.store');

    Route::post('/vouchers/{voucher}/validate', [AdminDashboardController::class, 'validateVoucher'])->name('vouchers.validate');
    Route::get('/sales/export', [AdminDashboardController::class, 'exportSales'])->name('sales.export');
    Route::post('/sales', [AdminDashboardController::class, 'storeSale'])->name('sales.store');
});

Route::middleware(['auth', 'role:warga'])->prefix('warga')->name('warga.')->group(function () {
    Route::get('/dashboard', [WargaDashboardController::class, 'index'])->name('dashboard');
    Route::post('/pickup', [WargaDashboardController::class, 'storePickup'])->name('pickup.store');
    Route::post('/pickup/{pickup}/cancel', [WargaDashboardController::class, 'cancelPickup'])->name('pickup.cancel');
    Route::post('/profile', [WargaDashboardController::class, 'updateProfile'])->name('profile.update');
    Route::post('/redeem', [WargaDashboardController::class, 'redeemCommodity'])->name('commodity.redeem');
});
