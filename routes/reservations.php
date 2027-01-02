<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\ExtraBeds\UnitExtraBedController;
use App\Http\Controllers\Reservations\ArrivalImportController;
use App\Http\Controllers\Reservations\BookingSummaryController;
use App\Http\Controllers\Reservations\ConfirmationLetterController;
use App\Http\Controllers\Reservations\PackageBookingController;
use App\Http\Controllers\Reservations\ReservationAddOnController;
use App\Http\Controllers\Reservations\ReservationBookerController;
use App\Http\Controllers\Reservations\ReservationBookingController;
use App\Http\Controllers\Reservations\ReservationBookingDetailsController;
use App\Http\Controllers\Reservations\ReservationCityLedgerController;
use App\Http\Controllers\Reservations\ReservationController;
use App\Http\Controllers\Reservations\ReservationCreditMoveController;
use App\Http\Controllers\Reservations\ReservationDoorCardController;
use App\Http\Controllers\Reservations\ReservationDoorPinController;
use App\Http\Controllers\Reservations\ReservationExportController;
use App\Http\Controllers\Reservations\ReservationFolioController;
use App\Http\Controllers\Reservations\ReservationFolioLineController;
use App\Http\Controllers\Reservations\ReservationFolioManualController;
use App\Http\Controllers\Reservations\ReservationFolioMoveController;
use App\Http\Controllers\Reservations\ReservationGroupCheckOutController;
use App\Http\Controllers\Reservations\ReservationGroupController;
use App\Http\Controllers\Reservations\ReservationKeyCardController;
use App\Http\Controllers\Reservations\ReservationNightPriceController;
use App\Http\Controllers\Reservations\ReservationOldFolioController;
use App\Http\Controllers\Reservations\ReservationPaymentController;
use App\Http\Controllers\Reservations\ReservationPaymentProofController;
use App\Http\Controllers\Reservations\ReservationPricePartsController;
use App\Http\Controllers\Reservations\ReservationRemarksController;
use App\Http\Controllers\Reservations\ReservationRoutingController;
use App\Http\Controllers\Reservations\ReservationTransportController;
use App\Http\Controllers\Reservations\ReservationUnitAddOnController;
use App\Http\Controllers\Reservations\ReservationUnitController;
use App\Http\Controllers\Reservations\ReservationUnitPartyController;
use App\Http\Controllers\Reservations\ReservationUnitRemarksController;
use App\Http\Controllers\Reservations\ReservationUnitStayController;
use App\Http\Controllers\Reservations\ReservationUnitSwapController;
use App\Http\Controllers\Reservations\ReservationUnitTaxWaiverController;
use App\Http\Controllers\Reservations\ReservationViewController;
use App\Http\Controllers\Reservations\TripInvoiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('reservations')->name('reservations.')->scopeBindings()->group(function () {
    Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function () {
        Route::post('quote', [ReservationBookingController::class, 'quote'])->name('quote');
        Route::get('new', [ReservationBookingController::class, 'new'])->name('new');
        Route::get('package', [PackageBookingController::class, 'create'])->name('package.create');
        Route::post('package/quote', [PackageBookingController::class, 'quote'])->name('package.quote');
        Route::post('package', [PackageBookingController::class, 'store'])->name('package.store');
        Route::get('walk-in', [ReservationBookingController::class, 'walkIn'])->name('walk-in');
        Route::post('walk-in/payment', [ReservationBookingController::class, 'walkInPayment'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('walk-in-payment');
        Route::post('walk-in', [ReservationBookingController::class, 'storeWalkIn'])->middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->name('store-walk-in');
        Route::post('/', [ReservationBookingController::class, 'store'])->name('store');
        Route::middleware('can:'.PermissionEnum::FolioManual->value)->group(function () {
            Route::get('past', [ReservationBookingController::class, 'past'])->name('past');
            Route::get('migrated', [ReservationBookingController::class, 'migrated'])->name('migrated');
            Route::get('old', [ReservationBookingController::class, 'old'])->name('old');
            Route::post('past', [ReservationBookingController::class, 'storePast'])->name('store-past');
            Route::get('import', [ArrivalImportController::class, 'create'])->name('import');
            Route::post('import/preview', [ArrivalImportController::class, 'preview'])->name('import.preview');
            Route::post('import', [ArrivalImportController::class, 'store'])->name('import.store');
            Route::get('import-template.{format}', [ArrivalImportController::class, 'template'])->name('import-template');
        });
        Route::get('free-units', [ReservationBookingController::class, 'freeUnits'])->name('free-units');
        Route::get('night-availability', [ReservationBookingController::class, 'nightAvailability'])->name('night-availability');
        Route::get('day-use-offers', [ReservationBookingController::class, 'dayUseOffers'])->name('day-use-offers');
        Route::get('boat-seats', [ReservationBookingController::class, 'boatSeats'])->middleware('boats')->name('boat-seats');
    });

    Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function () {
        Route::get('/', [ReservationController::class, 'index'])->name('index');
        Route::post('export/pdf', [ReservationExportController::class, 'pdf'])->name('export.pdf');
        Route::post('export/spreadsheet', [ReservationExportController::class, 'spreadsheet'])->name('export.spreadsheet');
        Route::post('export/preview', [ReservationExportController::class, 'preview'])->middleware('can:'.PermissionEnum::SettingsManage->value)->name('export.preview');

        Route::prefix('views')->name('views.')->middleware('can:'.PermissionEnum::SettingsManage->value)->controller(ReservationViewController::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::prefix('{viewKey}')->where(['viewKey' => '[a-z_]+|[0-9]+'])->group(function () {
                Route::put('/', 'update')->name('update');
                Route::put('screen', 'saveScreen')->name('screen');
                Route::put('fields', 'updateFields')->name('fields.update');
                Route::delete('fields', 'resetFields')->name('fields.reset');
                Route::post('move', 'move')->name('move');
                Route::post('hide', 'hide')->name('hide');
                Route::post('show', 'show')->name('show');
                Route::post('reset', 'reset')->name('reset');
                Route::delete('/', 'destroy')->name('destroy');
            });
        });

        Route::prefix('{reservation}')->group(function () {
            Route::get('/', [ReservationController::class, 'show'])->name('show');
            Route::get('guests', [ReservationController::class, 'guests'])->name('guests');
            Route::get('add-ons', [ReservationController::class, 'addOns'])->name('add-ons');
            Route::get('facilities', [ReservationController::class, 'facilities'])->middleware('facilities')->name('facilities');
            Route::get('transport', [ReservationController::class, 'transport'])->middleware('transportation')->name('transport');
            Route::get('transfers', [ReservationController::class, 'redirectToTransport'])->name('transfers');
            Route::get('folio', [ReservationController::class, 'folio'])->name('folio');
            Route::get('emails', [ReservationController::class, 'emails'])->name('emails');
            Route::get('activity', [ReservationController::class, 'activity'])->name('activity');
            Route::get('booking-summary', [BookingSummaryController::class, 'pdf'])->name('booking-summary');
            Route::get('booking-summary/excel', [BookingSummaryController::class, 'excel'])->name('booking-summary.excel');
            Route::get('confirmation-letter', [ConfirmationLetterController::class, 'show'])->name('confirmation-letter');

            Route::middleware('can:'.PermissionEnum::FolioManual->value)->prefix('old-folio')->name('old-folio')->group(function () {
                Route::get('/', [ReservationOldFolioController::class, 'show']);
                Route::post('/', [ReservationOldFolioController::class, 'store'])->name('.store');
                Route::post('folios', [ReservationOldFolioController::class, 'storeFolio'])->name('.folios.store');
            });

            Route::prefix('folios/{folio}')->name('folios.')->group(function () {
                Route::post('charges', [ReservationFolioController::class, 'storeCharge'])->middleware('can:'.PermissionEnum::FolioPostCharge->value)->name('charges.store');
                Route::post('lines/{line}/reversal', [ReservationFolioController::class, 'reverse'])->middleware('can:'.PermissionEnum::FolioReverse->value)->name('lines.reverse');
                Route::post('discounts/quote', [ReservationFolioController::class, 'quoteDiscount'])->middleware('can:'.PermissionEnum::FolioDiscount->value)->name('discounts.quote');
                Route::post('discounts', [ReservationFolioController::class, 'storeDiscount'])->middleware('can:'.PermissionEnum::FolioDiscount->value)->name('discounts.store');
                Route::delete('lines/{line}/discount', [ReservationFolioController::class, 'destroyDiscount'])->middleware('can:'.PermissionEnum::FolioDiscount->value)->name('discounts.destroy');
                Route::post('rounding', [ReservationFolioController::class, 'storeRounding'])->middleware('can:'.PermissionEnum::FolioDiscount->value)->name('rounding.store');
                Route::delete('lines/{line}/rounding', [ReservationFolioController::class, 'destroyRounding'])->middleware('can:'.PermissionEnum::FolioDiscount->value)->name('rounding.destroy');
                Route::middleware('can:'.PermissionEnum::FolioManual->value)->prefix('manual')->name('manual')->group(function () {
                    Route::get('/', [ReservationFolioManualController::class, 'show']);
                    Route::post('start', [ReservationFolioManualController::class, 'start'])->name('.start');
                    Route::post('preview', [ReservationFolioManualController::class, 'preview'])->name('.preview');
                    Route::post('folios', [ReservationFolioManualController::class, 'storeFolio'])->name('.folios.store');
                    Route::post('/', [ReservationFolioManualController::class, 'store'])->name('.store');
                });
                Route::middleware('can:'.PermissionEnum::FolioManual->value)->prefix('lines/{line}')->name('lines.')->group(function () {
                    Route::post('edit', [ReservationFolioLineController::class, 'edit'])->name('edit');
                    Route::post('edit/preview', [ReservationFolioLineController::class, 'previewEdit'])->name('edit.preview');
                    Route::post('split', [ReservationFolioLineController::class, 'split'])->name('split');
                    Route::post('tax/remove', [ReservationFolioLineController::class, 'removeTax'])->name('tax.remove');
                    Route::post('tax', [ReservationFolioLineController::class, 'addTax'])->name('tax.add');
                    Route::post('tax/recalculate', [ReservationFolioLineController::class, 'recalculateTax'])->name('tax.recalculate');
                    Route::post('opening-balance', [ReservationFolioLineController::class, 'changeOpeningBalance'])->name('opening-balance');
                });
                Route::post('city-ledger', [ReservationCityLedgerController::class, 'settle'])->middleware('can:'.PermissionEnum::CityLedgerInvoice->value)->name('city-ledger');
                Route::post('close', [ReservationFolioController::class, 'close'])->middleware('can:'.PermissionEnum::FolioClose->value)->name('close');
                Route::post('reopen', [ReservationFolioController::class, 'reopen'])->name('reopen');
                Route::post('void-invoice-and-reopen', [ReservationFolioController::class, 'voidInvoiceAndReopen'])->middleware(['can:'.PermissionEnum::CityLedgerInvoice->value, 'can:'.PermissionEnum::FolioReopen->value])->name('void-invoice-and-reopen');
                Route::post('payments', [ReservationPaymentController::class, 'storeForFolio'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('payments.store');
                Route::post('payments/{payment}/refunds/quote', [ReservationPaymentController::class, 'quoteTripRefund'])->middleware('can:'.PermissionEnum::PaymentRefund->value)->name('payments.refunds.quote');
                Route::post('payments/{payment}/refunds', [ReservationPaymentController::class, 'refund'])->middleware('can:'.PermissionEnum::PaymentRefund->value)->name('payments.refunds.store');
                Route::post('payments/{payment}/void', [ReservationPaymentController::class, 'void'])->middleware('can:'.PermissionEnum::PaymentRefund->value)->name('payments.void');
                Route::post('credit-moves', [ReservationCreditMoveController::class, 'store'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('credit-moves.store');
                Route::post('lines/{line}/credit-move/undo', [ReservationCreditMoveController::class, 'undo'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('lines.credit-move.undo');
                Route::post('lines/{line}/tax-move/undo', [ReservationFolioMoveController::class, 'undoTaxMove'])->middleware('can:'.PermissionEnum::FolioTransfer->value)->name('lines.tax-move.undo');
                Route::post('refund-credit', [ReservationPaymentController::class, 'refundCredit'])->middleware('can:'.PermissionEnum::PaymentRefund->value)->name('refund-credit.store');
                Route::post('online-refunds/{gatewayRefund}/retry', [ReservationPaymentController::class, 'retryOnlineRefund'])->middleware('can:'.PermissionEnum::PaymentRefund->value)->name('online-refunds.retry');
                Route::get('voucher', [ReservationFolioController::class, 'voucher'])->middleware('can:'.PermissionEnum::FolioPrintVoucher->value)->name('voucher');
                Route::get('invoice', [ReservationFolioController::class, 'invoice'])->middleware('can:'.PermissionEnum::FolioPrintVoucher->value)->name('invoice');
                Route::post('e-invoice', [ReservationFolioController::class, 'submitEInvoice'])->middleware(['einvoicing', 'can:'.PermissionEnum::EInvoiceManage->value])->name('e-invoice');
                Route::post('e-invoice/cancel', [ReservationFolioController::class, 'cancelEInvoice'])->middleware(['einvoicing', 'can:'.PermissionEnum::EInvoiceManage->value])->name('e-invoice.cancel');
                Route::get('payments/{payment}/receipt', [ReservationPaymentController::class, 'receipt'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('payments.receipt');
            });

            Route::middleware('can:'.PermissionEnum::FolioTransfer->value)->group(function () {
                Route::post('folios/third-party', [ReservationRoutingController::class, 'storeThirdPartyFolio'])->name('folios.third-party.store');
                Route::post('units/{unit}/bill-to-guest', [ReservationRoutingController::class, 'billToGuest'])->name('units.bill-to-guest');
                Route::post('routing-rules', [ReservationRoutingController::class, 'storeRule'])->name('routing-rules.store');
                Route::delete('routing-rules/{routingRule}', [ReservationRoutingController::class, 'destroyRule'])->name('routing-rules.destroy');
                Route::get('folio/move', [ReservationFolioMoveController::class, 'show'])->name('folio.move');
                Route::post('folio/move/preview', [ReservationFolioMoveController::class, 'preview'])->name('folio.move.preview');
                Route::post('folio/move', [ReservationFolioMoveController::class, 'store'])->name('folio.move.store');
            });

            Route::get('payment-proofs/{paymentProof}', [ReservationPaymentProofController::class, 'file'])->name('payment-proofs.file');

            Route::middleware('can:'.PermissionEnum::PaymentRecord->value)->group(function () {
                Route::post('payment-proofs/{paymentProof}/accept', [ReservationPaymentProofController::class, 'accept'])->name('payment-proofs.accept');
                Route::post('payment-proofs/{paymentProof}/reject', [ReservationPaymentProofController::class, 'reject'])->name('payment-proofs.reject');
                Route::post('payments/quote', [ReservationPaymentController::class, 'quote'])->name('payments.quote');
                Route::post('units/{unit}/payments', [ReservationPaymentController::class, 'storeForUnit'])->name('units.payments.store');
            });

            Route::get('check-out/receipts', [ReservationGroupCheckOutController::class, 'receipts'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('check-out.receipts');

            Route::post('trip/payments/quote', [PackageBookingController::class, 'quoteTripPayment'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('trip.payments.quote');
            Route::post('trip/payments', [PackageBookingController::class, 'payTrip'])->middleware('can:'.PermissionEnum::PaymentRecord->value)->name('trip.payments.store');
            Route::get('trip/invoice', [TripInvoiceController::class, 'show'])->middleware('can:'.PermissionEnum::FolioPrintVoucher->value)->name('trip.invoice.show');
            Route::post('trip/invoice', [TripInvoiceController::class, 'store'])->middleware('can:'.PermissionEnum::FolioClose->value)->name('trip.invoice.store');
            Route::post('trip/invoice/reopen', [TripInvoiceController::class, 'reopen'])->middleware('can:'.PermissionEnum::FolioReopen->value)->name('trip.invoice.reopen');
            Route::post('trip/settle', [TripInvoiceController::class, 'settle'])->middleware('can:'.PermissionEnum::CityLedgerInvoice->value)->name('trip.settle');

            Route::middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->group(function () {
                Route::get('check-out', [ReservationGroupCheckOutController::class, 'show'])->name('check-out');
                Route::post('check-out/preview', [ReservationGroupCheckOutController::class, 'preview'])->name('check-out.preview');
                Route::post('check-out', [ReservationGroupCheckOutController::class, 'store'])->name('check-out.store');
            });

            Route::middleware('can:'.PermissionEnum::ReservationsChangePrice->value)->group(function () {
                Route::post('night-price/preview', [ReservationNightPriceController::class, 'groupPreview'])->name('night-price.preview');
                Route::post('night-price', [ReservationNightPriceController::class, 'groupStore'])->name('night-price');
                Route::post('price-parts/preview', [ReservationPricePartsController::class, 'preview'])->name('price-parts.preview');
                Route::post('price-parts', [ReservationPricePartsController::class, 'store'])->name('price-parts');
            });

            Route::post('tax-waivers', [ReservationUnitTaxWaiverController::class, 'storeGroup'])->middleware('can:'.PermissionEnum::FolioWaiveTax->value)->name('tax-waivers.store');

            Route::middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->group(function () {
                Route::post('check-in-all/preview', [ReservationUnitStayController::class, 'checkInAllPreview'])->name('check-in-all-preview');
                Route::post('check-in-all', [ReservationUnitStayController::class, 'checkInAll'])->name('check-in-all');
            });

            Route::prefix('units/{unit}')->name('units.')->group(function () {
                Route::middleware('can:'.PermissionEnum::FrontDeskUndoCheckIn->value)->group(function () {
                    Route::post('undo-check-in/preview', [ReservationUnitStayController::class, 'undoCheckInPreview'])->name('undo-check-in-preview');
                    Route::post('undo-check-in', [ReservationUnitStayController::class, 'undoCheckIn'])->name('undo-check-in');
                });

                Route::middleware('can:'.PermissionEnum::FrontDeskUndoCheckOut->value)->group(function () {
                    Route::post('undo-check-out/preview', [ReservationUnitStayController::class, 'undoCheckOutPreview'])->name('undo-check-out-preview');
                    Route::post('undo-check-out', [ReservationUnitStayController::class, 'undoCheckOut'])->name('undo-check-out');
                });

                Route::middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->group(function () {
                    Route::post('check-in/preview', [ReservationUnitStayController::class, 'checkInPreview'])->name('check-in-preview');
                    Route::post('check-in', [ReservationUnitStayController::class, 'checkIn'])->name('check-in');
                    Route::post('key-cards', [ReservationKeyCardController::class, 'store'])->middleware('door-locks:elock')->name('key-cards.store');
                    Route::post('door-cards', [ReservationDoorCardController::class, 'store'])->middleware('door-locks:ttlock')->name('door-cards.store');
                    Route::delete('door-cards/{doorCard}', [ReservationDoorCardController::class, 'destroy'])->middleware('door-locks:ttlock')->name('door-cards.destroy');
                    Route::post('door-pins/reissue', [ReservationDoorPinController::class, 'reissue'])->middleware('door-locks:ttlock')->name('door-pins.reissue');
                    Route::post('door-pins/{doorPasscode}/replace', [ReservationDoorPinController::class, 'replace'])->middleware('door-locks:ttlock')->name('door-pins.replace');
                });

                Route::middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->group(function () {
                    Route::post('check-out/preview', [ReservationUnitStayController::class, 'checkOutPreview'])->name('check-out-preview');
                    Route::post('check-out', [ReservationUnitStayController::class, 'checkOut'])->name('check-out');
                    Route::post('late-check-out/preview', [ReservationUnitStayController::class, 'lateCheckOutPreview'])->name('late-check-out-preview');
                    Route::post('late-check-out', [ReservationUnitStayController::class, 'lateCheckOut'])->name('late-check-out');
                });

                Route::middleware('can:'.PermissionEnum::ReservationsChangePrice->value)->group(function () {
                    Route::post('night-price/preview', [ReservationNightPriceController::class, 'preview'])->name('night-price.preview');
                    Route::post('night-price', [ReservationNightPriceController::class, 'store'])->name('night-price');
                });

                Route::middleware('can:'.PermissionEnum::FolioWaiveTax->value)->group(function () {
                    Route::post('tax-waivers', [ReservationUnitTaxWaiverController::class, 'store'])->name('tax-waivers.store');
                    Route::delete('tax-waivers/{taxId}', [ReservationUnitTaxWaiverController::class, 'destroy'])->whereNumber('taxId')->name('tax-waivers.destroy');
                });
            });

            Route::get('units/{unit}/voucher', [ReservationFolioController::class, 'unitVoucher'])->middleware('can:'.PermissionEnum::FolioPrintVoucher->value)->name('units.voucher');
        });
    });

    Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->prefix('{reservation}')->group(function () {
        Route::put('group', [ReservationGroupController::class, 'update'])->name('group.update');
        Route::put('booking-details', [ReservationBookingDetailsController::class, 'update'])->name('booking-details.update');
        Route::put('remarks', [ReservationRemarksController::class, 'update'])->name('remarks.update');
        Route::put('confirmation-letter', [ConfirmationLetterController::class, 'update'])->name('confirmation-letter.update');
        Route::delete('confirmation-letter', [ConfirmationLetterController::class, 'destroy'])->name('confirmation-letter.destroy');
        Route::post('confirmation-letter/template', [ConfirmationLetterController::class, 'storeTemplate'])->middleware('can:'.PermissionEnum::SettingsManage->value)->name('confirmation-letter.template.store');
        Route::put('booker', [ReservationBookerController::class, 'update'])->middleware('can:'.PermissionEnum::GuestsManage->value)->name('booker.update');
        Route::middleware('transportation')->put('transport', [ReservationTransportController::class, 'setMany'])->name('transport.set-many');
        Route::post('cancel/preview', [ReservationUnitStayController::class, 'cancelAllPreview'])->name('cancel-preview');
        Route::post('cancel', [ReservationUnitStayController::class, 'cancelAll'])->name('cancel');
        Route::post('dates/preview', [ReservationUnitStayController::class, 'groupDatesPreview'])->name('dates-preview');
        Route::put('dates', [ReservationUnitStayController::class, 'changeGroupDates'])->name('dates');
        Route::post('package/cancel-linked', [PackageBookingController::class, 'cancelLinked'])->name('package.cancel-linked');
        Route::post('trip/stays', [PackageBookingController::class, 'addStay'])->name('trip.stays.store');
        Route::post('trip/day-trips', [PackageBookingController::class, 'addDayTrip'])->name('trip.day-trips.store');
        Route::post('trip/day-trips/{event}/cancel', [PackageBookingController::class, 'cancelDayTrip'])->whereNumber('event')->name('trip.day-trips.cancel');
        Route::post('add-ons/preview', [ReservationAddOnController::class, 'preview'])->name('add-ons.preview');
        Route::post('add-ons', [ReservationAddOnController::class, 'store'])->name('add-ons.store');

        Route::prefix('units')->name('units.')->group(function () {
            Route::post('/', [ReservationUnitController::class, 'store'])->name('store');

            Route::prefix('{unit}')->group(function () {
                Route::post('guests', [ReservationUnitController::class, 'storeGuest'])->name('guests.store');
                Route::put('guests/{guestId}', [ReservationUnitController::class, 'updateGuest'])->whereNumber('guestId')->middleware('can:'.PermissionEnum::GuestsManage->value)->name('guests.update');
                Route::post('guests/{guestId}/replace', [ReservationUnitController::class, 'replaceGuest'])->whereNumber('guestId')->name('guests.replace');
                Route::post('guests/{guestId}/move', [ReservationUnitController::class, 'moveGuest'])->whereNumber('guestId')->name('guests.move');
                Route::delete('guests/{guestId}', [ReservationUnitController::class, 'destroyGuest'])->whereNumber('guestId')->name('guests.destroy');
                Route::middleware('transportation')->group(function () {
                    Route::put('transport/{mode}/{direction}', [ReservationTransportController::class, 'set'])->name('transport.set');
                    Route::delete('transport/{mode}/{direction}', [ReservationTransportController::class, 'clear'])->name('transport.clear');
                });
                Route::middleware('extra-beds')->prefix('extra-beds')->name('extra-beds.')->group(function () {
                    Route::post('/', [UnitExtraBedController::class, 'store'])->name('store');
                    Route::put('{extraBed}', [UnitExtraBedController::class, 'update'])->name('update');
                    Route::delete('{extraBed}', [UnitExtraBedController::class, 'destroy'])->name('destroy');
                });
                Route::post('add-ons', [ReservationUnitAddOnController::class, 'store'])->name('add-ons.store');
                Route::delete('add-ons/{addOn}', [ReservationUnitAddOnController::class, 'destroy'])->name('add-ons.destroy');

                Route::post('cancel/preview', [ReservationUnitStayController::class, 'cancelPreview'])->name('cancel-preview');
                Route::post('cancel', [ReservationUnitStayController::class, 'cancel'])->name('cancel');
                Route::post('no-show/preview', [ReservationUnitStayController::class, 'noShowPreview'])->name('no-show-preview');
                Route::post('no-show', [ReservationUnitStayController::class, 'noShow'])->name('no-show');
                Route::post('reinstate/preview', [ReservationUnitStayController::class, 'reinstatePreview'])->name('reinstate-preview');
                Route::post('reinstate', [ReservationUnitStayController::class, 'reinstate'])->name('reinstate');
                Route::post('party/preview', [ReservationUnitPartyController::class, 'preview'])->name('party.preview');
                Route::put('party', [ReservationUnitPartyController::class, 'store'])->name('party');
                Route::post('dates/preview', [ReservationUnitStayController::class, 'datesPreview'])->name('dates-preview');
                Route::put('dates', [ReservationUnitStayController::class, 'changeDates'])->name('dates');
                Route::post('early-check-out', [ReservationUnitStayController::class, 'earlyCheckOut'])->middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->name('early-check-out');
                Route::middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->group(function () {
                    Route::post('check-out-as-day-use', [ReservationUnitStayController::class, 'checkOutAsDayUse'])->name('check-out-as-day-use');
                    Route::post('check-out-as-day-use/preview', [ReservationUnitStayController::class, 'checkOutAsDayUsePreview'])->name('check-out-as-day-use.preview');
                });
                Route::post('move/preview', [ReservationUnitStayController::class, 'movePreview'])->name('move-preview');
                Route::post('move', [ReservationUnitStayController::class, 'move'])->name('move');
                Route::post('swap/preview', [ReservationUnitSwapController::class, 'preview'])->name('swap-preview');
                Route::post('swap', [ReservationUnitSwapController::class, 'store'])->name('swap');
                Route::put('remarks', [ReservationUnitRemarksController::class, 'update'])->name('remarks.update');
                Route::post('move-stay/preview', [ReservationUnitStayController::class, 'moveStayPreview'])->name('move-stay-preview');
                Route::post('move-stay', [ReservationUnitStayController::class, 'moveStay'])->name('move-stay');
            });
        });
    });
});
