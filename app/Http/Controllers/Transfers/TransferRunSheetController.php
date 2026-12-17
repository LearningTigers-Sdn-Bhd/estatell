<?php

namespace App\Http\Controllers\Transfers;

use App\Actions\Transfers\AssignActivityTrip;
use App\Actions\Transfers\AssignTransfer;
use App\Actions\Transfers\AssignTransferRun;
use App\Actions\Transfers\SetTransferNote;
use App\Actions\Transfers\SetTransferTick;
use App\Data\Transfers\TransferDriverData;
use App\Data\Transfers\TransferVehicleData;
use App\Data\Transfers\VanRunData;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Enums\RunJobType;
use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfers\AssignActivityTripRequest;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Transfers\ActivityTrips;
use App\Services\Transfers\TransferRefusals;
use App\Services\Transfers\TransferRunSheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Front desk › Transfers: the run sheet of a date range (`date` to `to`, at most 31 days, List tab) or one date (Vans
 * board tab, which ignores `to`), van runs, and each transfer's Arrived or
 * Left tick and note. The page also gets the saved Transfer manifest layout for its Export menu and Columns Sheet.
 * See docs/24-transportation/09-transfers-page.md#list-tab.
 */
class TransferRunSheetController extends Controller
{
    public function index(Request $request, Property $property, TransferRunSheet $runSheet, ActivityTrips $activityTrips, CurrentBusinessDate $businessDate, PropertyToday $today, ReportLayoutResolver $layoutResolver): Response
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:list,vans'],
        ]);
        $businessDay = $businessDate->date($property) ?? $today->date($property);
        $date = isset($validated['date']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['date'])->startOfDay() : $businessDay;
        $view = $validated['view'] ?? 'list';
        $to = $view === 'list' && isset($validated['to']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->startOfDay() : $date;

        if ($to->lessThan($date)) {
            $to = $date;
        } elseif ($date->diffInDays($to) + 1 > TransferRunSheet::MAX_DAYS) {
            $to = $date->addDays(TransferRunSheet::MAX_DAYS - 1);
        }

        $user = $request->user();

        return Inertia::render('transfers/index', [
            'date' => $date->toDateString(),
            'to' => $to->toDateString(),
            'maxDays' => TransferRunSheet::MAX_DAYS,
            'today' => $businessDay->toDateString(),
            'view' => $view,
            'hasRoutes' => TransportRoute::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->exists(),
            'rows' => $runSheet->rows($property, $date, $user->can(PermissionEnum::GuestsView->value), $to),
            'jobs' => $runSheet->jobs($property, $date, $to),
            'activityTrips' => $activityTrips->trips($property, $date, $to, $user->can(PermissionEnum::GuestsView->value)),
            'jobTypes' => RunJobType::options(),
            'canAssign' => $user->can(PermissionEnum::ReservationsManage->value),
            'canEditColumns' => $user->can(PermissionEnum::SettingsManage->value),
            'layout' => $layoutResolver->resolve($property, ReportKey::TransferManifest),
            'orientationOptions' => PageOrientation::options(),
            'vehicles' => TransportVehicle::query()->ofMode(TransportMode::Road)
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (TransportVehicle $vehicle): TransferVehicleData => TransferVehicleData::fromModel($vehicle))
                ->all(),
            // Deleted drivers are off, so the pick lists skip them, but past runs still name them.
            'drivers' => TransportCrewMember::query()
                ->withTrashed()
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (TransportCrewMember $driver): TransferDriverData => TransferDriverData::fromModel($driver))
                ->all(),
        ]);
    }

    /**
     * Put the picked transfers on one van run (Put on a van on the Transfers page). A van or driver typed into the picker
     * comes as a name (`transfer_vehicle_name`, `transfer_driver_name`, `transfer_guide_name`), with an optional plate or phone for a new one. See docs/24-transportation/09-transfers-page.md#put-on-a-van.
     */
    public function assignRun(Request $request, Property $property, AssignTransferRun $assignRun, TransferRefusals $refusals): RedirectResponse
    {
        $validated = $request->validate([
            'transfer_ids' => ['required', 'array', 'min:1', 'max:100'],
            'transfer_ids.*' => ['integer', 'distinct'],
            'transfer_vehicle_id' => ['nullable', 'integer'],
            'transfer_driver_id' => ['nullable', 'integer'],
            'transfer_vehicle_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_vehicle_id'],
            'transfer_driver_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_driver_id'],
            'transfer_vehicle_registration' => ['nullable', 'string', 'max:30'],
            'transfer_vehicle_seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'transfer_driver_phone' => ['nullable', 'string', 'max:30', (new Phone)->country($property->country_code ?? 'MY')->international()],
            'transfer_guide_id' => ['nullable', 'integer'],
            'transfer_guide_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_guide_id'],
            'transfer_guide_phone' => ['nullable', 'string', 'max:30', (new Phone)->country($property->country_code ?? 'MY')->international()],
            'pickup_time' => ['nullable', 'date_format:H:i'],
        ]);
        $vehicleName = filled($validated['transfer_vehicle_name'] ?? null) ? trim($validated['transfer_vehicle_name']) : null;
        $driverName = filled($validated['transfer_driver_name'] ?? null) ? trim($validated['transfer_driver_name']) : null;

        $result = $assignRun(
            $request->user(),
            $property,
            array_values(array_map(intval(...), $validated['transfer_ids'])),
            new VanRunData(
                vehicleId: isset($validated['transfer_vehicle_id']) ? (int) $validated['transfer_vehicle_id'] : null,
                driverId: isset($validated['transfer_driver_id']) ? (int) $validated['transfer_driver_id'] : null,
                guideId: isset($validated['transfer_guide_id']) ? (int) $validated['transfer_guide_id'] : null,
                pickupTime: $validated['pickup_time'] ?? null,
                vehicleName: $vehicleName,
                driverName: $driverName,
                guideName: filled($validated['transfer_guide_name'] ?? null) ? trim($validated['transfer_guide_name']) : null,
                vehicleRegistration: $validated['transfer_vehicle_registration'] ?? null,
                vehicleSeats: filled($validated['transfer_vehicle_seats'] ?? null) ? (int) $validated['transfer_vehicle_seats'] : null,
                driverPhone: $validated['transfer_driver_phone'] ?? null,
                guidePhone: $validated['transfer_guide_phone'] ?? null,
            ),
        );

        $removed = ! isset($validated['transfer_vehicle_id']) && ! isset($validated['transfer_driver_id']) && $vehicleName === null && $driverName === null;

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => (string) current($refusals->errors((string) $result->refusal))]
            : ['type' => 'success', 'message' => $removed
                ? trans_choice(':count transfer removed from the van.|:count transfers removed from the van.', count($validated['transfer_ids']))
                : trans_choice(':count transfer put on the run.|:count transfers put on the run.', count($validated['transfer_ids']))]);

        return back();
    }

    /**
     * Puts an activity trip on a van, changes it, or takes it off. See docs/24-transportation/12-activity-trips.md.
     */
    public function assignActivityTrip(AssignActivityTripRequest $request, Property $property, AssignActivityTrip $assignTrip, TransferRefusals $refusals): RedirectResponse
    {
        $result = $assignTrip(
            $request->user(),
            $property,
            (int) $request->validated('facility_id'),
            $request->tripDate(),
            (string) $request->validated('starts_at'),
            (string) $request->validated('ends_at'),
            $request->picks(),
        );

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => (string) current($refusals->errors((string) $result->refusal))]
            : ['type' => 'success', 'message' => $request->removes() ? __('Activity trip removed from the van.') : __('Activity trip put on the van.')]);

        return back();
    }

    public function assign(Request $request, Property $property, UnitTransportLeg $transfer, AssignTransfer $assign, TransferRefusals $refusals): RedirectResponse
    {
        abort_unless($transfer->property_id === $property->id, 404);

        $validated = $request->validate([
            'transfer_vehicle_id' => ['nullable', 'integer'],
            'transfer_driver_id' => ['nullable', 'integer'],
        ]);

        $result = $assign(
            $request->user(),
            $transfer,
            isset($validated['transfer_vehicle_id']) ? (int) $validated['transfer_vehicle_id'] : null,
            isset($validated['transfer_driver_id']) ? (int) $validated['transfer_driver_id'] : null,
        );

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) current($refusals->errors((string) $result->refusal))]);
        }

        return back();
    }

    /**
     * Ticks the picked transfers (or un-ticks them with `ticked` false). A transfer already in the wanted state is
     * skipped. An id of another property is a 404.
     */
    public function tick(Request $request, Property $property, SetTransferTick $setTick): RedirectResponse
    {
        $validated = $request->validate([
            'transfer_ids' => ['required', 'array', 'min:1', 'max:100'],
            'transfer_ids.*' => ['integer', 'distinct'],
            'ticked' => ['required', 'boolean'],
        ]);
        $transfers = UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->whereKey($validated['transfer_ids'])->get();

        abort_unless($transfers->count() === count($validated['transfer_ids']), 404);

        foreach ($transfers as $transfer) {
            $setTick($request->user(), $transfer, (bool) $validated['ticked']);
        }

        return back();
    }

    /** The single Arrived or Left tick of a transfer row. A transfer of another property is a 404. */
    public function setTick(Request $request, Property $property, UnitTransportLeg $transfer, SetTransferTick $setTick): RedirectResponse
    {
        abort_unless($transfer->property_id === $property->id, 404);

        $validated = $request->validate(['ticked' => ['required', 'boolean']]);

        $setTick($request->user(), $transfer, (bool) $validated['ticked']);

        return back();
    }

    /** The Note field of a transfer row. A transfer of another property is a 404. */
    public function note(Request $request, Property $property, UnitTransportLeg $transfer, SetTransferNote $setNote): RedirectResponse
    {
        abort_unless($transfer->property_id === $property->id, 404);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        $setNote($request->user(), $transfer, $validated['note'] ?? null);

        return back();
    }
}
