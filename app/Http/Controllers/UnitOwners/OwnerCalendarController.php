<?php

namespace App\Http\Controllers\UnitOwners;

use App\Data\UnitOwners\OwnerCalendarRowData;
use App\Enums\OwnerNightState;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\OwnerCalendar;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerCalendarController extends Controller
{
    public function show(Request $request, Property $property, CurrentBusinessDate $businessDate, OwnerCalendar $calendar): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $scope = UnitOwnerScope::forLink($link);
        abort_unless($scope->propertyId() === $property->id, 404);

        $today = $businessDate->date($property) ?? now();
        $currentMonth = $today->startOfMonth();
        $month = $request->query('month', $currentMonth->format('Y-m'));
        abort_unless(is_string($month) && preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/', $month), 404);
        $start = CarbonImmutable::parse($month.'-01');
        abort_unless($start->betweenIncluded($currentMonth->subMonths(24), $currentMonth->addMonths(12)), 404);

        $room = $request->query('room');
        $roomId = filter_var($room, FILTER_VALIDATE_INT);
        abort_unless($room === null || ($roomId !== false && $scope->ownsRoom($roomId)), 404);

        $rows = $calendar->month($scope, $start);
        if ($room !== null) {
            $rows = array_values(array_filter($rows, fn (OwnerCalendarRowData $row): bool => $row->roomId === $roomId));
        }

        return Inertia::render('owner/calendar', [
            'propertyCode' => $property->code,
            'month' => $month,
            'days' => array_map(fn (int $day): string => $start->day($day)->toDateString(), range(1, $start->daysInMonth)),
            'rows' => $rows,
            'today' => $today->toDateString(),
            'stateOptions' => OwnerNightState::options(),
            'room' => $roomId === false ? null : $roomId,
        ]);
    }
}
