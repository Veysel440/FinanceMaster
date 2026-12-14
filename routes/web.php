<?php

use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\Auth\SessionController;
use App\Http\Controllers\Web\PreferenceController;
use Illuminate\Support\Facades\Route;

/*
 * Blade arayüzü. Yollar eski Next.js ön yüzüyle aynıdır: e-postalardaki
 * bağlantılar (FRONTEND_URL + /login, /sifre-yenile, /budgets …) değişmeden
 * çalışır. Hız sınırları API'deki karşılıklarıyla aynıdır.
 */

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('iki-adimli-dogrulama', [SessionController::class, 'twoFactor'])->name('two-factor.create');
    Route::post('iki-adimli-dogrulama', [SessionController::class, 'verifyTwoFactor'])->middleware('throttle:two-factor')->name('two-factor.store');
    Route::post('iki-adimli-dogrulama/vazgec', [SessionController::class, 'cancelTwoFactor'])->name('two-factor.cancel');

    Route::post('demo', [SessionController::class, 'startDemo'])->middleware('throttle:3,10,demo-start')->name('demo.start');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1,register')->name('register.store');

    Route::get('sifremi-unuttum', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('sifremi-unuttum', [PasswordResetController::class, 'email'])->middleware('throttle:forgot-password')->name('password.email');
    Route::get('sifre-yenile', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('sifre-yenile', [PasswordResetController::class, 'update'])->middleware('throttle:reset-password')->name('password.update');
});

Route::post('dil', [PreferenceController::class, 'locale'])->middleware('throttle:20,1,locale')->name('locale.update');

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
    Route::post('gizlilik-modu', [PreferenceController::class, 'privacy'])->middleware('throttle:30,1,privacy-mode')->name('privacy.toggle');

    // Faz 1'de genel bakış sayfası buraya gelir.
    Route::view('/', 'dashboard')->name('dashboard');
});

// Eşleşmeyen web adresleri de web grubundan geçer: 404 sayfası kullanıcının
// dilinde ve güvenlik başlıklarıyla döner. api/ altı JSON zarfında kalır.
Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '^(?!api(/|$)).*');
