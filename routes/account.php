<?php

declare(strict_types=1);

/*
 * The account pages, under the account prefix in every language
 * (AccountRoutes::register()). $suffix is '' or '.locale'.
 */

use Illuminate\Support\Facades\Route;
use Sunrice\Account\Http\Controllers\Auth;
use Sunrice\Account\Http\Controllers\DashboardController;
use Sunrice\Account\Http\Controllers\ProfileController;
use Sunrice\Account\Http\Middleware\Authenticate;

/** @var string $suffix */
Route::middleware(Authenticate::class)->group(function () use ($suffix): void {
    Route::get('/', [DashboardController::class, 'landing'])->name('sunrice.account.dashboard'.$suffix);
    Route::get('overview', [DashboardController::class, 'overview'])->name('sunrice.account.overview'.$suffix);
    Route::get('announcement', [DashboardController::class, 'announcement'])->name('sunrice.account.announcement'.$suffix);
    Route::get('profile', [ProfileController::class, 'show'])->name('sunrice.account.profile'.$suffix);
    Route::put('profile', [ProfileController::class, 'update'])->name('sunrice.account.profile.update'.$suffix);
    Route::put('profile/password', [ProfileController::class, 'password'])->name('sunrice.account.profile.password'.$suffix);
    Route::post('profile/delete', [ProfileController::class, 'requestDeletion'])->name('sunrice.account.profile.delete'.$suffix);
    Route::post('logout', [Auth\LoginController::class, 'destroy'])->name('sunrice.account.logout'.$suffix);
});
