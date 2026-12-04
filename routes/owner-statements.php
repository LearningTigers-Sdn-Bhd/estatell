<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\OwnerStatements\OwnerPayoutController;
use App\Http\Controllers\OwnerStatements\OwnerStatementController;
use App\Http\Controllers\OwnerStatements\OwnerStatementPdfController;
use App\Http\Controllers\OwnerStatements\PropertyCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('finance')->name('finance.')->middleware('unit-owners')->scopeBindings()->group(function () {
    $view = 'can:'.PermissionEnum::OwnerStatementsView->value;
    $manage = 'can:'.PermissionEnum::OwnerStatementsManage->value;

    Route::prefix('owner-statements')->name('owner-statements.')
        ->where(['month' => '\d{4}-\d{2}'])->whereNumber('unitOwner')
        ->group(function () use ($view, $manage) {
            Route::get('/', [OwnerStatementController::class, 'index'])->middleware($view)->name('index');
            Route::post('issue-all/{month}', [OwnerStatementController::class, 'issueAll'])->middleware($manage)->name('issue-all');
            Route::get('{unitOwner}/{month}', [OwnerStatementController::class, 'show'])->middleware($view)->name('show');
            Route::post('{unitOwner}/{month}', [OwnerStatementController::class, 'issue'])->middleware($manage)->name('issue');
            Route::put('{unitOwner}/{month}/payment', [OwnerPayoutController::class, 'payment'])->middleware($manage)->name('payment.update');
            Route::get('{unitOwner}/{month}/pdf', [OwnerStatementPdfController::class, 'show'])
                ->middleware([$view, 'throttle:30,1'])->name('pdf');
        });

    Route::prefix('property-costs')->name('property-costs.')->whereNumber('propertyCost')->group(function () use ($view, $manage) {
        Route::get('/', [PropertyCostController::class, 'index'])->middleware($view)->name('index');
        Route::post('/', [PropertyCostController::class, 'store'])->middleware($manage)->name('store');
        Route::put('{propertyCost}', [PropertyCostController::class, 'update'])->middleware($manage)->name('update');
        Route::post('{propertyCost}/stop', [PropertyCostController::class, 'stop'])->middleware($manage)->name('stop');
        Route::delete('{propertyCost}', [PropertyCostController::class, 'destroy'])->middleware($manage)->name('destroy');
    });
});
