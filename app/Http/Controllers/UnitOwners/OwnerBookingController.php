<?php

namespace App\Http\Controllers\UnitOwners;

use App\Data\Property\CurrencyData;
use App\Data\UnitOwners\OwnerStayRowData;
use App\Enums\SellUnit;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwnerUser;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\OwnerStays;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class OwnerBookingController extends Controller
{
    public function index(Request $request, Property $property, CurrentBusinessDate $businessDate, OwnerStays $stays): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $scope = UnitOwnerScope::forLink($link);
        abort_unless($scope->propertyId() === $property->id, 404);

        $room = $request->query('room');
        $roomId = filter_var($room, FILTER_VALIDATE_INT);
        abort_unless($room === null || ($roomId !== false && $scope->ownsRoom($roomId)), 404);

        $today = $businessDate->date($property) ?? now()->startOfDay();
        $from = $request->query('from', $today->subDays(30)->toDateString());
        $to = $request->query('to', $today->addDays(90)->toDateString());
        abort_if(Validator::make(['from' => $from, 'to' => $to], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->fails(), 422, __('Enter a valid booking date range.'));
        $from = CarbonImmutable::parse((string) $from);
        $to = CarbonImmutable::parse((string) $to);
        abort_if($to->gt($from->addDays(366)), 422, __('Choose a booking date range of 366 days or less.'));

        $property->loadMissing('settings');
        $showAmounts = $property->settings->unit_owner_show_amounts ?? false;
        $filters = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'room' => $roomId === false ? null : $roomId];
        $page = Paginator::resolveCurrentPage();
        abort_if($page > 10000, 404);
        $bookings = $stays->forRange($scope, $from, $to, $filters['room'], $page, $showAmounts)
            ->appends($filters);

        return Inertia::render('owner/bookings', [
            'propertyCode' => $property->code,
            'bookings' => OwnerStayRowData::collect($bookings, PaginatedDataCollection::class),
            'filters' => $filters,
            'roomOptions' => $scope->contracts()
                ->filter(fn (RoomOwnerContract $contract): bool => $contract->room->property_id === $scope->propertyId()
                    && $contract->room->roomType->property_id === $scope->propertyId()
                    && $contract->room->roomType->sell_unit === SellUnit::Room)
                ->unique('room_id')
                ->sortBy(fn (RoomOwnerContract $contract): string => $contract->room->number, SORT_NATURAL)
                ->map(fn (RoomOwnerContract $contract): array => ['value' => (string) $contract->room_id, 'label' => $contract->room->number])
                ->values()
                ->all(),
            'showAmounts' => $showAmounts,
            'currency' => $showAmounts ? CurrencyData::forProperty($property) : null,
        ]);
    }
}
