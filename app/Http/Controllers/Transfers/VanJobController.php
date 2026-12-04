<?php

namespace App\Http\Controllers\Transfers;

use App\Actions\Transfers\DeleteVanJob;
use App\Actions\Transfers\SaveVanJob;
use App\Actions\Transfers\SetVanJobDone;
use App\Actions\Transfers\VanJobResult;
use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfers\SaveVanJobRequest;
use App\Models\Property;
use App\Models\TransportRun;
use App\Services\Transfers\TransferRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The van jobs of the Transfers page: add, edit, delete and the Done tick. A job of another property, or a run that is
 * not a van job, is a 404. A refusal is an error toast. See docs/24-transportation/09-transfers-page.md#van-jobs.
 */
class VanJobController extends Controller
{
    public function store(SaveVanJobRequest $request, Property $property, SaveVanJob $saveJob, TransferRefusals $refusals): RedirectResponse
    {
        return $this->respond(
            $saveJob($request->user(), $property, $request->jobDate(), $request->jobType(), (string) $request->validated('leaves_at'), $request->validated('note'), $request->vehicleId(), $request->driverId(), $request->validated('transfer_vehicle_name'), $request->validated('transfer_driver_name'), $request->validated('transfer_vehicle_registration'), $request->validated('transfer_driver_phone'), vehicleSeats: $request->vehicleSeats()),
            __('Van job added.'),
            $refusals,
        );
    }

    public function update(SaveVanJobRequest $request, Property $property, TransportRun $run, SaveVanJob $saveJob, TransferRefusals $refusals): RedirectResponse
    {
        $this->ensureJob($property, $run);

        return $this->respond(
            $saveJob($request->user(), $property, $request->jobDate(), $request->jobType(), (string) $request->validated('leaves_at'), $request->validated('note'), $request->vehicleId(), $request->driverId(), $request->validated('transfer_vehicle_name'), $request->validated('transfer_driver_name'), $request->validated('transfer_vehicle_registration'), $request->validated('transfer_driver_phone'), $run, $request->vehicleSeats()),
            __('Van job saved.'),
            $refusals,
        );
    }

    public function destroy(Request $request, Property $property, TransportRun $run, DeleteVanJob $deleteJob, TransferRefusals $refusals): RedirectResponse
    {
        $this->ensureJob($property, $run);

        return $this->respond($deleteJob($request->user(), $run), __('Van job deleted.'), $refusals);
    }

    public function done(Request $request, Property $property, TransportRun $run, SetVanJobDone $setDone): RedirectResponse
    {
        $this->ensureJob($property, $run);

        $validated = $request->validate(['done' => ['required', 'boolean']]);

        $setDone($request->user(), $run, (bool) $validated['done']);

        return back();
    }

    private function ensureJob(Property $property, TransportRun $job): void
    {
        abort_unless($job->property_id === $property->id && $job->kind === RunKind::Job && $job->mode === TransportMode::Road, 404);
    }

    private function respond(VanJobResult $result, string $success, TransferRefusals $refusals): RedirectResponse
    {
        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => (string) current($refusals->errors((string) $result->refusal))]
            : ['type' => 'success', 'message' => $success]);

        return back();
    }
}
