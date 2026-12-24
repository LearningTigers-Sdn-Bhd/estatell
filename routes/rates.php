<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Rates\DynamicRatesController;
use App\Http\Controllers\Rates\MarketCalendarController;
use App\Http\Controllers\Rates\RateCalendarController;
use Illuminate\Support\Facades\Route;

Route::prefix('rates')->name('rates.')->group(function () {
    Route::get('calendar', [RateCalendarController::class, 'index'])->middleware('can:'.PermissionEnum::RatesView->value)->name('calendar');
    Route::get('calendar/bulk', [RateCalendarController::class, 'bulk'])->middleware('can:'.PermissionEnum::RatesManage->value)->name('calendar.bulk');
    Route::put('calendar/bulk', [RateCalendarController::class, 'bulkSave'])->middleware('can:'.PermissionEnum::RatesManage->value)->name('calendar.bulk.save');
    Route::put('calendar/bulk/{ratePlan}', [RateCalendarController::class, 'bulkUpdate'])->middleware('can:'.PermissionEnum::RatesManage->value)->scopeBindings()->name('calendar.bulk.update');
    Route::get('calendar/night/{ratePlan}', [RateCalendarController::class, 'night'])->middleware('can:'.PermissionEnum::RatesManage->value)->scopeBindings()->name('calendar.night');
    Route::put('calendar/changes', [RateCalendarController::class, 'updateMany'])->middleware('can:'.PermissionEnum::RatesManage->value)->name('calendar.changes');
    Route::post('calendar/extend/{ratePlan}', [RateCalendarController::class, 'extend'])->middleware('can:'.PermissionEnum::RatesManage->value)->scopeBindings()->name('calendar.extend');

    Route::get('dynamic', [DynamicRatesController::class, 'edit'])->middleware(['dynamic-rates', 'can:'.PermissionEnum::RatesManage->value])->name('dynamic.edit');
    Route::put('dynamic', [DynamicRatesController::class, 'update'])->middleware(['dynamic-rates', 'can:'.PermissionEnum::RatesManage->value])->name('dynamic.update');

    Route::get('market-calendar', [MarketCalendarController::class, 'index'])->middleware(['market-calendar', 'can:'.PermissionEnum::RatesView->value])->name('market-calendar.index');
    Route::prefix('market-calendar')->name('market-calendar.')->middleware(['market-calendar', 'can:'.PermissionEnum::RatesManage->value])->scopeBindings()->group(function () {
        Route::post('calendars', [MarketCalendarController::class, 'storeCalendar'])->name('calendars.store');
        Route::put('calendars/{marketCalendar}', [MarketCalendarController::class, 'updateCalendar'])->whereNumber('marketCalendar')->name('calendars.update');
        Route::delete('calendars/{marketCalendar}', [MarketCalendarController::class, 'destroyCalendar'])->whereNumber('marketCalendar')->name('calendars.destroy');
        // A shared calendar is not one of the property's own, which scoped bindings look for.
        Route::put('calendars/{marketCalendar}/shown', [MarketCalendarController::class, 'showCalendar'])->withoutScopedBindings()->whereNumber('marketCalendar')->name('calendars.shown');
        Route::post('dates', [MarketCalendarController::class, 'storeDate'])->name('dates.store');
        Route::put('dates/{marketDate}', [MarketCalendarController::class, 'updateDate'])->whereNumber('marketDate')->name('dates.update');
        Route::delete('dates/{marketDate}', [MarketCalendarController::class, 'destroyDate'])->whereNumber('marketDate')->name('dates.destroy');
    });
});
