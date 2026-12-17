<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Transfers\TransferExportController;
use App\Http\Controllers\Transfers\TransferRunSheetController;
use App\Http\Controllers\Transfers\VanJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('transfers')->name('transfers.')->middleware('transfers')->group(function () {
    Route::get('/', [TransferRunSheetController::class, 'index'])->middleware('can:'.PermissionEnum::ReservationsView->value)->name('index');

    Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function () {
        Route::post('pdf', [TransferExportController::class, 'pdf'])->name('pdf');
        Route::post('spreadsheet', [TransferExportController::class, 'spreadsheet'])->name('spreadsheet');
    });

    Route::put('run', [TransferRunSheetController::class, 'assignRun'])->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('run');
    Route::put('activity-trip', [TransferRunSheetController::class, 'assignActivityTrip'])->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('activity-trip');
    Route::put('tick', [TransferRunSheetController::class, 'tick'])->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('tick');
    Route::put('{transfer}/tick', [TransferRunSheetController::class, 'setTick'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('set-tick');
    Route::put('{transfer}/note', [TransferRunSheetController::class, 'note'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('note');
    Route::put('{transfer}/assign', [TransferRunSheetController::class, 'assign'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('assign');

    Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function () {
        Route::post('jobs', [VanJobController::class, 'store'])->name('jobs.store');
        Route::put('jobs/{run}', [VanJobController::class, 'update'])->whereNumber('run')->name('jobs.update');
        Route::delete('jobs/{run}', [VanJobController::class, 'destroy'])->whereNumber('run')->name('jobs.destroy');
        Route::put('jobs/{run}/done', [VanJobController::class, 'done'])->whereNumber('run')->name('jobs.done');
    });
});
