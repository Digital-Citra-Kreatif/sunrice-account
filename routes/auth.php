<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Spatie\Honeypot\ProtectAgainstSpam;
use Sunrice\Account\Http\Controllers\Auth;
use Sunrice\Account\Http\Middleware\RedirectIfAuthenticated;
use Sunrice\Account\Routing\AccountRoutes;

/** @var string $suffix */
Route::middleware(RedirectIfAuthenticated::class)->group(function () use ($suffix): void {
    $login = AccountRoutes::path('login');
    $register = AccountRoutes::path('register');
    $forgot = AccountRoutes::path('forgot_password');
    $reset = AccountRoutes::path('reset_password');
    Route::get($login, [Auth\LoginController::class, 'show'])->name('sunrice.account.login'.$suffix);
    Route::post($login, [Auth\LoginController::class, 'store'])->name('sunrice.account.login.attempt'.$suffix);
    Route::get($register, [Auth\RegisterController::class, 'show'])->name('sunrice.account.register'.$suffix);
    Route::post($register.'/email', [Auth\RegisterController::class, 'check'])->name('sunrice.account.register.check'.$suffix);
    Route::post($register, [Auth\RegisterController::class, 'store'])->middleware(ProtectAgainstSpam::class)->name('sunrice.account.register.store'.$suffix);
    Route::get($forgot, [Auth\ForgotPasswordController::class, 'show'])->name('sunrice.account.password.request'.$suffix);
    Route::post($forgot, [Auth\ForgotPasswordController::class, 'store'])->middleware(ProtectAgainstSpam::class)->name('sunrice.account.password.email'.$suffix);
    Route::get($reset.'/{token}', [Auth\ResetPasswordController::class, 'show'])->name('sunrice.account.password.reset'.$suffix);
    Route::post($reset, [Auth\ResetPasswordController::class, 'store'])->name('sunrice.account.password.update'.$suffix);
    // No honeypot: it's sent from the sign-in form (which a password manager may fill and send at once); throttled and behind the captcha.
    Route::post($login.'/code', [Auth\LoginCodeController::class, 'send'])->name('sunrice.account.code.send'.$suffix);
    Route::get($login.'/code', [Auth\LoginCodeController::class, 'show'])->name('sunrice.account.code'.$suffix);
    // One check at a time per session (a cache lock, `session.block_store`): parallel taps or guesses
    // read the session one after the other, never the same copy of the pending code.
    Route::post($login.'/code/check', [Auth\LoginCodeController::class, 'consume'])->block(10, 10)->name('sunrice.account.code.consume'.$suffix);
    Route::get($login.'/google', [Auth\GoogleController::class, 'redirect'])->name('sunrice.account.google'.$suffix);
});

// For guests (enter the email) and for a signed-in account still to verify its own (the link goes to it).
$verify = AccountRoutes::path('verify');
Route::get($verify, [Auth\VerificationController::class, 'show'])->name('sunrice.account.verification.notice'.$suffix);
Route::post($verify, [Auth\VerificationController::class, 'send'])->middleware(ProtectAgainstSpam::class)->name('sunrice.account.verification.send'.$suffix);
