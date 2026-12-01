<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Transfers\TransferExportController;
use App\Http\Controllers\Transfers\TransferRunSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('transfers')->name('transfers.')->middleware('transfers')->group(function () {
    Route::get('/', [TransferRunSheetController::class, 'index'])->middleware('can:'.PermissionEnum::ReservationsView->value)->name('index');

    Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function () {
        Route::post('pdf', [TransferExportController::class, 'pdf'])->name('pdf');
        Route::post('spreadsheet', [TransferExportController::class, 'spreadsheet'])->name('spreadsheet');
    });

    Route::put('run', [TransferRunSheetController::class, 'assignRun'])->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('run');
    Route::put('tick', [TransferRunSheetController::class, 'tick'])->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('tick');
    Route::put('{transfer}/tick', [TransferRunSheetController::class, 'setTick'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('set-tick');
    Route::put('{transfer}/note', [TransferRunSheetController::class, 'note'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('note');
    Route::put('{transfer}/assign', [TransferRunSheetController::class, 'assign'])->whereNumber('transfer')->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('assign');
});
