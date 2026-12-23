<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\OwnerStatements\CostCategoryController;
use App\Http\Controllers\OwnerStatements\OwnerPayoutController;
use App\Http\Controllers\UnitOwners\RoomOwnershipController;
use App\Http\Controllers\UnitOwners\UnitOwnerController;
use App\Http\Controllers\UnitOwners\UnitOwnerLoginController;
use Illuminate\Support\Facades\Route;

/*
 * Settings › Unit owners: owners, ownership dates and portal logins. Required inside the live `/p/{code}` group.
 * See docs/36-unit-owners/03-staff-pages.md#routes.
 */
Route::prefix('settings/unit-owners')
    ->name('settings.unit-owners.')
    ->middleware(['unit-owners', 'can:'.PermissionEnum::SettingsManage->value])
    ->scopeBindings()
    ->group(function () {
        Route::get('/', [UnitOwnerController::class, 'index'])->name('index');
        Route::get('configuration', [UnitOwnerController::class, 'configuration'])->name('configuration');
        Route::post('/', [UnitOwnerController::class, 'store'])->name('store');
        Route::put('amounts', [UnitOwnerController::class, 'amounts'])->name('amounts.update');
        Route::put('statements', [UnitOwnerController::class, 'statements'])->name('statements.update');
        Route::put('ota-commissions/{bookingSource}', [UnitOwnerController::class, 'otaCommission'])
            ->whereNumber('bookingSource')->name('ota-commission.update');

        Route::prefix('cost-categories')->name('cost-categories.')->whereNumber('customCostCategory')->group(function () {
            Route::post('/', [CostCategoryController::class, 'store'])->name('store');
            Route::put('built-in/{category}', [CostCategoryController::class, 'builtIn'])->name('built-in');
            Route::put('{customCostCategory}', [CostCategoryController::class, 'update'])->name('update');
            Route::delete('{customCostCategory}', [CostCategoryController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('{unitOwner}')->whereNumber('unitOwner')->group(function () {
            Route::put('/', [UnitOwnerController::class, 'update'])->name('update');
            Route::delete('/', [UnitOwnerController::class, 'destroy'])->name('destroy');
            Route::put('bank', [OwnerPayoutController::class, 'bank'])->name('bank.update');

            Route::middleware('throttle:20,1')->prefix('login')->name('login.')->group(function () {
                Route::post('resend', [UnitOwnerLoginController::class, 'resend'])->name('resend');
                Route::post('reset', [UnitOwnerLoginController::class, 'reset'])->name('reset');
                Route::post('message', [UnitOwnerLoginController::class, 'message'])->name('message');
            });

            Route::post('units', [RoomOwnershipController::class, 'store'])->name('units.store');
            Route::post('units/{contract}/end', [RoomOwnershipController::class, 'end'])->whereNumber('contract')->name('units.end');
            Route::put('units/{contract}/share', [RoomOwnershipController::class, 'share'])->whereNumber('contract')->name('units.share');
        });
    });
