<?php

use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Http\Controllers\Reports\ActivityLogController;
use App\Http\Controllers\Reports\AgentPaymentsReportController;
use App\Http\Controllers\Reports\ArrivalsReportController;
use App\Http\Controllers\Reports\BookingPerformanceReportController;
use App\Http\Controllers\Reports\CheckedOutReportController;
use App\Http\Controllers\Reports\DailyReportController;
use App\Http\Controllers\Reports\DeparturesReportController;
use App\Http\Controllers\Reports\DepositLiabilityReportController;
use App\Http\Controllers\Reports\FacilityBookingsReportController;
use App\Http\Controllers\Reports\FolioLedgerReportController;
use App\Http\Controllers\Reports\GuestListController;
use App\Http\Controllers\Reports\HistoryForecastReportController;
use App\Http\Controllers\Reports\HousekeepingReportController;
use App\Http\Controllers\Reports\HouseStatusReportController;
use App\Http\Controllers\Reports\InHouseReportController;
use App\Http\Controllers\Reports\InvoiceSummaryReportController;
use App\Http\Controllers\Reports\MealCountsReportController;
use App\Http\Controllers\Reports\NightAuditHistoryReportController;
use App\Http\Controllers\Reports\NightAuditPacketController;
use App\Http\Controllers\Reports\NonNationalGuestsReportController;
use App\Http\Controllers\Reports\OccupancyReportController;
use App\Http\Controllers\Reports\OutstandingBalanceReportController;
use App\Http\Controllers\Reports\PaymentsReportController;
use App\Http\Controllers\Reports\PoliceReportController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Reports\ReportLayoutController;
use App\Http\Controllers\Reports\RevenueReportController;
use App\Http\Controllers\Reports\RoomsOnBooksController;
use App\Http\Controllers\Reports\SentEmailController;
use App\Http\Controllers\Reports\TaxReportController;
use App\Http\Middleware\EnsureReportIsAvailable;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->middleware(['can:'.PermissionEnum::ReportsView->value, EnsureReportIsAvailable::class])->group(function () {
    Route::get('activity-log', ActivityLogController::class)->name('activity-log');
    Route::get('sent-emails', SentEmailController::class)->middleware('can:'.PermissionEnum::ReservationsView->value)->name('sent-emails');
    Route::get('guest-list', GuestListController::class)->name('guest-list');
    Route::get('daily-report', DailyReportController::class)->name('daily-report');
    Route::get('rooms-on-books', RoomsOnBooksController::class)->name('rooms-on-books');
    Route::get('arrivals', ArrivalsReportController::class)->name('arrivals');
    Route::get('departures', DeparturesReportController::class)->name('departures');
    Route::get('checked-out', CheckedOutReportController::class)->name('checked-out');
    Route::get('in-house', InHouseReportController::class)->name('in-house');
    Route::get('occupancy', OccupancyReportController::class)->name('occupancy');
    Route::get('history-forecast', HistoryForecastReportController::class)->name('history-forecast');
    Route::get('revenue', RevenueReportController::class)->name('revenue');
    Route::get('booking-performance', BookingPerformanceReportController::class)->name('booking-performance');
    Route::get('payments', PaymentsReportController::class)->name('payments');
    Route::get('folio-ledger', FolioLedgerReportController::class)->name('folio-ledger');
    Route::get('tax', TaxReportController::class)->name('tax');
    Route::get('meal-counts', MealCountsReportController::class)->name('meal-counts');
    Route::get('facility-bookings', FacilityBookingsReportController::class)->name('facility-bookings');
    Route::get('outstanding-balance', OutstandingBalanceReportController::class)->name('outstanding-balance');
    Route::get('deposit-liability', DepositLiabilityReportController::class)->name('deposit-liability');
    Route::get('invoice-summary', InvoiceSummaryReportController::class)->name('invoice-summary');
    Route::get('non-national-guests', NonNationalGuestsReportController::class)->name('non-national-guests');
    Route::get('police-report', PoliceReportController::class)->name('police-report');
    Route::get('housekeeping', [HousekeepingReportController::class, 'show'])->name('housekeeping');
    Route::get('housekeeping-items', [HousekeepingReportController::class, 'items'])->name('housekeeping-items');
    Route::get('housekeeping-log', [HousekeepingReportController::class, 'log'])->name('housekeeping-log');
    Route::get('house-status', HouseStatusReportController::class)->name('house-status');
    Route::get('agent-payments', AgentPaymentsReportController::class)->name('agent-payments');
    Route::get('night-audit-history', NightAuditHistoryReportController::class)->name('night-audit-history');
    Route::get('night-audit-history/{date}/packet', NightAuditPacketController::class)->name('night-audit-packet');

    Route::post('{report}/pdf', [ReportExportController::class, 'pdf'])->whereIn('report', ReportKey::exportableValues())->name('pdf');
    Route::post('{report}/spreadsheet', [ReportExportController::class, 'spreadsheet'])->whereIn('report', ReportKey::exportableValues())->name('spreadsheet');

    Route::prefix('{report}/layout')->name('layout.')->middleware('can:'.PermissionEnum::SettingsManage->value)->group(function () {
        Route::put('/', [ReportLayoutController::class, 'update'])->name('update');
        Route::delete('/', [ReportLayoutController::class, 'destroy'])->name('destroy');
        Route::post('preview', [ReportLayoutController::class, 'preview'])->whereIn('report', ReportKey::exportableValues())->name('preview');
    });
});
