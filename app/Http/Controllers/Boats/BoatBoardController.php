<?php

namespace App\Http\Controllers\Boats;

use App\Data\Boats\BoatCrewMemberData;
use App\Data\Boats\BoatData;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Enums\RunJobType;
use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Boats\BoatBoardRequest;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Services\Boats\BoatBoard;
use App\Services\Boats\BoatTripUsage;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reservations\ReservationFormOptions;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Boat Trips board: the boats of one date as groups, one per sailing, for the front desk. See docs/24-transportation/08-boat-trips-board.md.
 */
class BoatBoardController extends Controller
{
    public function index(BoatBoardRequest $request, Property $property, BoatBoard $board, BoatTripUsage $usage, ReservationFormOptions $options, ReportLayoutResolver $layoutResolver): Response
    {
        $user = $request->user();
        $businessDate = $usage->businessDate($property);
        $date = $request->input('date') ? CarbonImmutable::createFromFormat('Y-m-d', (string) $request->input('date'))->startOfDay() : $businessDate;
        $canManageSettings = $user->can(PermissionEnum::SettingsManage->value);
        $canManage = $user->can(PermissionEnum::ReservationsManage->value);
        $hasDepartures = $board->hasDepartures($property);

        return Inertia::render('boats/index', [
            'date' => $date->toDateString(),
            'today' => $businessDate->toDateString(),
            'isPast' => $date->toDateString() < $businessDate->toDateString(),
            'direction' => $request->direction(),
            'groups' => $board->groups($property, $date, $request->direction()),
            'hasDepartures' => $hasDepartures,
            'boats' => TransportVehicle::query()->ofMode(TransportMode::Boat)->where('property_id', $property->id)->orderBy('name')->get()->map(fn (TransportVehicle $boat): BoatData => BoatData::fromModel($boat))->all(),
            'crew' => TransportCrewMember::query()->withTrashed()->where('property_id', $property->id)->orderBy('name')->get()->map(fn (TransportCrewMember $member): BoatCrewMemberData => BoatCrewMemberData::fromModel($member))->all(),
            'boatDepartures' => Inertia::optional(fn () => $options->boatDepartures($property)),
            'boatPicks' => Inertia::optional(fn () => $board->picks($property, $date)),
            'jobTypes' => RunJobType::options(),
            'sailingCrews' => $hasDepartures ? $board->sailingCrews($property, $date) : [],
            'layout' => $layoutResolver->resolve($property, ReportKey::BoatManifest),
            'orientationOptions' => PageOrientation::options(),
            'can' => [
                'manage' => $canManage,
                'columns' => $canManageSettings,
            ],
            'settingsUrl' => ! $hasDepartures && $canManageSettings
                ? route('settings.transportation.routes.index', ['property' => $property->code], absolute: false)
                : null,
        ]);
    }
}
