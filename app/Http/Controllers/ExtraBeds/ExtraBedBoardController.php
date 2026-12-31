<?php

namespace App\Http\Controllers\ExtraBeds;

use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\ExtraBeds\ExtraBedBoard;
use App\Services\ExtraBeds\ExtraBedToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Front desk › Extra beds. `?date=` is the first night shown; it starts on the business date. */
class ExtraBedBoardController extends Controller
{
    public function __invoke(Request $request, Property $property, ExtraBedBoard $board, ExtraBedToday $extraBedToday): Response
    {
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $today = $extraBedToday->date($property);
        $from = isset($validated['date']) ? CarbonImmutable::parse($validated['date']) : $today;

        return Inertia::render('front-desk/extra-beds', [
            'from' => $from->toDateString(),
            'today' => $today->toDateString(),
            'nights' => array_map(fn (int $day): string => $from->addDays($day)->toDateString(), range(0, ExtraBedBoard::NIGHTS - 1)),
            'stock' => $board->stock($property, $from),
            'assignments' => $board->assignments($property, $from, $request->user()->can(PermissionEnum::GuestsView->value)),
            'canOpenReservation' => $request->user()->can(PermissionEnum::ReservationsView->value),
            'canManageTypes' => $request->user()->can(PermissionEnum::SettingsManage->value),
        ]);
    }
}
