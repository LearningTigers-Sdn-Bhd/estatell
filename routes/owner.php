<?php

use App\Http\Controllers\Property\PropertyLogoController;
use App\Http\Controllers\UnitOwners\OwnerBankController;
use App\Http\Controllers\UnitOwners\OwnerBookingController;
use App\Http\Controllers\UnitOwners\OwnerCalendarController;
use App\Http\Controllers\UnitOwners\OwnerController;
use App\Http\Controllers\UnitOwners\OwnerLinkController;
use App\Http\Controllers\UnitOwners\OwnerPaymentController;
use App\Http\Controllers\UnitOwners\OwnerStatementController;
use App\Http\Controllers\UnitOwners\OwnerStatementPdfController;
use App\Http\Controllers\UnitOwners\OwnerSummaryController;
use Illuminate\Support\Facades\Route;

/*
 * The owner portal: pages for unit owner logins. Read-only except the owner's bank details. See docs/36-unit-owners/04-owner-portal.md#routes.
 */
Route::middleware(['auth', 'verified'])->prefix('owner')->name('owner.')->group(function () {
    Route::get('/', [OwnerController::class, 'index'])->name('index');

    Route::middleware('throttle:20,1')->prefix('links/{unitOwnerUser}')->name('links.')->group(function () {
        Route::post('accept', [OwnerLinkController::class, 'accept'])->name('accept');
        Route::post('decline', [OwnerLinkController::class, 'decline'])->name('decline');
    });

    Route::middleware('unit-owner')->prefix('{property:code}')->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->group(function () {
        Route::get('/', [OwnerController::class, 'show'])->name('show');
        Route::get('logo', [PropertyLogoController::class, 'show'])->name('logo');
        Route::get('calendar', [OwnerCalendarController::class, 'show'])->name('calendar');
        Route::get('bookings', [OwnerBookingController::class, 'index'])->name('bookings');
        Route::get('summary', [OwnerSummaryController::class, 'show'])->name('summary');
        Route::get('bank', [OwnerBankController::class, 'show'])->name('bank');
        Route::put('bank', [OwnerBankController::class, 'update'])->middleware('throttle:20,1')->name('bank.update');
        Route::get('statements', [OwnerStatementController::class, 'index'])->name('statements');
        Route::get('statements/{month}', [OwnerStatementController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('statement');
        Route::post('statements/{month}/payment', [OwnerPaymentController::class, 'store'])
            ->where('month', '\d{4}-\d{2}')->middleware('throttle:20,1')->name('statement.payment');
        Route::get('statements/{month}/pdf', [OwnerStatementPdfController::class, 'show'])
            ->where('month', '\d{4}-\d{2}')->middleware('throttle:30,1')->name('statement.pdf');
    });
});
