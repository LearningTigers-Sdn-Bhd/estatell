<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Facilities\FacilityBookingController;
use App\Http\Controllers\Facilities\FacilityOwnerController;
use App\Http\Controllers\Facilities\TourController;
use Illuminate\Support\Facades\Route;

/*
 * Facility bookings, on events and reservations. Settings › Facilities is in settings.php; the reservation page's
 * Facilities tab is in reservations.php.
 * See docs/33-facilities/04-facility-bookings.md#routes.
 */
Route::prefix('facility-bookings')
    ->name('facility-bookings.')
    ->middleware(['facilities', 'can:'.PermissionEnum::FacilitiesBook->value])
    ->scopeBindings()
    ->group(function () {
        Route::post('/', [FacilityBookingController::class, 'store'])->name('store');
        Route::post('quote', [FacilityBookingController::class, 'quote'])->name('quote');
        Route::post('walk-in', [FacilityBookingController::class, 'storeWalkIn'])
            ->middleware(['can:'.PermissionEnum::EventsManage->value, 'can:'.PermissionEnum::GuestsManage->value])
            ->name('walk-in');
        Route::get('owners/reservations', [FacilityOwnerController::class, 'reservations'])
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->name('owners.reservations');
        Route::get('owners/reservations/{reservation}', [FacilityOwnerController::class, 'reservation'])
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->name('owners.reservation');
        Route::get('owners/events', [FacilityOwnerController::class, 'events'])
            ->middleware('can:'.PermissionEnum::EventsView->value)
            ->name('owners.events');
        Route::get('owners/events/{event}', [FacilityOwnerController::class, 'event'])
            ->middleware('can:'.PermissionEnum::EventsView->value)
            ->name('owners.event');
        Route::get('owners/walk-in', [FacilityOwnerController::class, 'walkIn'])
            ->middleware(['can:'.PermissionEnum::EventsManage->value, 'can:'.PermissionEnum::GuestsManage->value])
            ->name('owners.walk-in');
        Route::put('{facilityBooking}', [FacilityBookingController::class, 'update'])->name('update');
        Route::post('{facilityBooking}/post', [FacilityBookingController::class, 'post'])
            ->middleware('can:'.PermissionEnum::FolioPostCharge->value)
            ->name('post');
        Route::post('{facilityBooking}/cancel', [FacilityBookingController::class, 'cancel'])->name('cancel');
        Route::post('reservations/{reservation}/folios', [FacilityBookingController::class, 'storeFolio'])
            ->middleware('can:'.PermissionEnum::FolioTransfer->value)
            ->name('folios.store');
    });

/*
 * Tours: day packages booked on an event or a reservation, or for a walk-in. See
 * docs/09-packages/05-day-packages.md#book-a-tour.
 */
Route::prefix('tours')
    ->name('tours.')
    ->middleware(['facilities', 'can:'.PermissionEnum::FacilitiesBook->value])
    ->group(function () {
        Route::post('/', [TourController::class, 'store'])->name('store');
        Route::post('quote', [TourController::class, 'quote'])->name('quote');
        Route::post('walk-in', [TourController::class, 'storeWalkIn'])
            ->middleware(['can:'.PermissionEnum::EventsManage->value, 'can:'.PermissionEnum::GuestsManage->value])
            ->name('walk-in');
    });
