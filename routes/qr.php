<?php

use App\Http\Controllers\Pos\QrLogoController;
use App\Http\Controllers\Pos\QrOdsController;
use App\Http\Controllers\Pos\QrPaymentController;
use App\Http\Controllers\Pos\QrRoomController;
use App\Http\Controllers\Pos\QrTableController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
 * The guest's QR ordering pages, Pay-at-Table online checkout, and public pickup kiosk board (ODS). No login: the token
 * in the URL identifies the table, stay, or outlet, and a room also needs its PIN and the primary guest's last name.
 * Every page and every order is throttled by IP. See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
Route::prefix('q')->name('qr.')->group(function () {
    Route::get('logo/{token}', QrLogoController::class)->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1')->name('logo');

    Route::prefix('ods/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->name('ods.')->group(function () {
        Route::get('/', [QrOdsController::class, 'show'])->middleware('throttle:30,1')->name('show');
        Route::get('version', [QrOdsController::class, 'version'])->middleware('throttle:60,1')->name('version');
    });

    Route::prefix('table/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->name('table.')->group(function () {
        Route::get('/', [QrTableController::class, 'show'])->middleware('throttle:30,1')->name('show');
        Route::post('orders', [QrTableController::class, 'orders'])->middleware('throttle:10,15')->name('orders');
        Route::post('promo', [QrTableController::class, 'promo'])->middleware('throttle:15,15')->name('promo');
        Route::post('pay', [QrPaymentController::class, 'startTable'])->middleware('throttle:10,15')->name('pay.start');
        Route::post('pay/verify', [QrPaymentController::class, 'verifyTable'])->withoutMiddleware([PreventRequestForgery::class])->middleware('throttle:20,15')->name('pay.verify');
    });

    Route::prefix('room/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->name('room.')->group(function () {
        Route::get('/', [QrRoomController::class, 'show'])->middleware('throttle:30,1')->name('show');
        Route::post('unlock', [QrRoomController::class, 'unlock'])->middleware('throttle:10,15')->name('unlock');
        Route::post('orders', [QrRoomController::class, 'orders'])->middleware('throttle:10,15')->name('orders');
        Route::post('promo', [QrRoomController::class, 'promo'])->middleware('throttle:15,15')->name('promo');
        Route::post('pay', [QrPaymentController::class, 'startRoom'])->middleware('throttle:10,15')->name('pay.start');
        Route::post('pay/verify', [QrPaymentController::class, 'verifyRoom'])->withoutMiddleware([PreventRequestForgery::class])->middleware('throttle:20,15')->name('pay.verify');
    });
});
