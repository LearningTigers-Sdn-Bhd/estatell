<?php

use App\Enums\PermissionEnum;
use App\Enums\RunJobType;
use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Boats\DateSailings;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TransferHelpers.php';

/**
 * The transfer fixture (business date 10 Oct) with Van 1 and Ali.
 *
 * @return array<string, mixed>
 */
function vanJobFixture(): array
{
    $fixture = transferFixture();
    $fixture['van'] = TransportVehicle::factory()->road()->for($fixture['property'])->create(['name' => 'Van 1', 'seats' => 10]);
    $fixture['driver'] = TransportCrewMember::factory()->for($fixture['property'])->create(['name' => 'Ali']);

    return $fixture;
}

/** @param  array<string, mixed>  $fixture */
function vanJobBody(array $fixture, array $overrides = []): array
{
    return [
        'date' => '2026-10-20',
        'job_type' => 'diesel',
        'leaves_at' => '08:00',
        'transfer_vehicle_id' => $fixture['van']->id,
        'transfer_driver_id' => $fixture['driver']->id,
        'note' => 'Shell Semporna',
        ...$overrides,
    ];
}

function vanJobDriver(TransportRun $job): ?int
{
    return $job->fresh()->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;
}

test('a van job is a road run of kind Job with its type, time, van, driver and note, and can be changed, ticked and deleted', function () {
    $fixture = vanJobFixture();
    $code = $fixture['property']->code;
    $this->actingAs($fixture['owner']);

    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Van job added.');

    $job = TransportRun::query()->sole();

    expect([$job->mode, $job->kind, $job->job_type, $job->direction, substr($job->leaves_at, 0, 5), $job->vehicle_id, $job->note])
        ->toBe([TransportMode::Road, RunKind::Job, RunJobType::Diesel, null, '08:00', $fixture['van']->id, 'Shell Semporna'])
        ->and(vanJobDriver($job))->toBe($fixture['driver']->id)
        ->and(Activity::query()->where('event', 'van_job.saved')->count())->toBe(1);

    $this->put(route('transfers.jobs.update', [$code, $job->id]), vanJobBody($fixture, ['job_type' => 'supplies', 'leaves_at' => '14:00', 'transfer_driver_id' => null, 'date' => '2026-10-25']))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Van job saved.');
    expect([$job->fresh()->job_type, substr($job->fresh()->leaves_at, 0, 5), $job->fresh()->date->toDateString()])->toBe([RunJobType::Supplies, '14:00', '2026-10-20'])
        ->and(vanJobDriver($job))->toBeNull();

    $this->put(route('transfers.jobs.done', [$code, $job->id]), ['done' => true])->assertRedirect();
    expect($job->fresh()->done_at)->not->toBeNull()
        ->and($job->fresh()->done_by)->toBe($fixture['owner']->id);

    $this->put(route('transfers.jobs.update', [$code, $job->id]), vanJobBody($fixture))
        ->assertSessionHas('inertia.flash_data.toast.message', 'This job is done. Untick Done first.');
    $this->delete(route('transfers.jobs.destroy', [$code, $job->id]))
        ->assertSessionHas('inertia.flash_data.toast.message', 'This job is done. Untick Done first.');

    $this->put(route('transfers.jobs.done', [$code, $job->id]), ['done' => false]);
    $this->delete(route('transfers.jobs.destroy', [$code, $job->id]))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Van job deleted.');

    expect(TransportRun::query()->count())->toBe(0)
        ->and(Activity::query()->whereIn('event', ['van_job.done', 'van_job.undone', 'van_job.deleted'])->count())->toBe(3);
});

test('a van and driver typed by name are added with the job, and a refused job adds neither', function () {
    $fixture = vanJobFixture();
    $code = $fixture['property']->code;
    $this->actingAs($fixture['owner']);

    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture, ['transfer_vehicle_id' => null, 'transfer_driver_id' => null, 'transfer_vehicle_name' => 'Van rent Ali', 'transfer_driver_name' => 'ali', 'transfer_vehicle_registration' => 'SAB 1234 A', 'transfer_vehicle_seats' => 8, 'transfer_driver_phone' => '0198765432']))
        ->assertSessionHasNoErrors();

    $job = TransportRun::query()->sole();
    expect($job->vehicle->name)->toBe('Van rent Ali')
        ->and([$job->vehicle->registration, $job->vehicle->seats])->toBe(['SAB 1234 A', 8])
        ->and($fixture['driver']->fresh()->phone)->toBeNull()
        ->and($job->vehicle->mode)->toBe(TransportMode::Road)
        ->and(vanJobDriver($job))->toBe($fixture['driver']->id);

    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture, ['date' => '2026-10-09', 'transfer_vehicle_id' => null, 'transfer_vehicle_name' => 'Late van']))
        ->assertSessionHas('inertia.flash_data.toast.message', 'This date is closed. Past dates are read only.');
    expect(TransportVehicle::query()->where('name', 'Late van')->exists())->toBeFalse();
});

test('a van job needs a note for Other and an available van and driver', function () {
    $fixture = vanJobFixture();
    $code = $fixture['property']->code;
    $boat = TransportVehicle::factory()->boat()->for($fixture['property'])->create();
    $offDriver = TransportCrewMember::factory()->for($fixture['property'])->inactive()->create();
    $this->actingAs($fixture['owner']);

    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture, ['job_type' => 'other', 'note' => '']))->assertSessionHasErrors(['note' => 'Say what the job is.']);
    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture, ['transfer_vehicle_id' => $boat->id]))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Pick an available vehicle.');
    $this->post(route('transfers.jobs.store', $code), vanJobBody($fixture, ['transfer_driver_id' => $offDriver->id]))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Pick an available driver.');

    expect(TransportRun::query()->count())->toBe(0);
});

test('van and boat jobs stay on their own pages, and van jobs need reservations.manage on the same property', function () {
    $fixture = vanJobFixture();
    $property = $fixture['property'];
    Feature::for($property)->activate(Transportation::class, ['boat', 'road']);
    $code = $property->code;
    $boatJob = TransportRun::query()->create(['property_id' => $property->id, 'mode' => TransportMode::Boat, 'kind' => RunKind::Job, 'job_type' => RunJobType::Diesel, 'date' => '2026-10-20', 'leaves_at' => '09:00:00']);
    $vanJob = TransportRun::query()->create(['property_id' => $property->id, 'mode' => TransportMode::Road, 'kind' => RunKind::Job, 'job_type' => RunJobType::Diesel, 'date' => '2026-10-20', 'leaves_at' => '08:00:00']);
    $other = vanJobFixture();
    $viewer = User::factory()->for($property)->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($fixture['owner']);
    $this->put(route('transfers.jobs.done', [$code, $boatJob->id]), ['done' => true])->assertNotFound();
    $this->put(route('boats.jobs.done', [$code, $vanJob->id]), ['done' => true])->assertNotFound();
    $this->delete(route('transfers.jobs.destroy', [$other['property']->code, $vanJob->id]))->assertNotFound();

    expect(app(DateSailings::class)->jobs($property, CarbonImmutable::parse('2026-10-20'))->pluck('id')->all())->toBe([$boatJob->id]);

    $this->actingAs($viewer)->post(route('transfers.jobs.store', $code), vanJobBody($fixture))->assertForbidden();
    expect(TransportRun::query()->count())->toBe(2);
});

test('the Transfers page lists the van jobs of the date and marks deleted drivers', function () {
    $fixture = vanJobFixture();
    $property = $fixture['property'];
    $gone = TransportCrewMember::factory()->for($property)->create(['name' => 'Zul']);
    $gone->delete();
    $this->actingAs($fixture['owner'])->post(route('transfers.jobs.store', $property->code), vanJobBody($fixture));
    TransportRun::query()->create(['property_id' => $property->id, 'mode' => TransportMode::Road, 'kind' => RunKind::Job, 'job_type' => RunJobType::Diesel, 'date' => '2026-10-21', 'leaves_at' => '08:00:00']);

    $this->get(route('transfers.index', [$property->code, 'date' => '2026-10-20']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('jobs', 1)
            ->where('jobs.0.leavesAt', '08:00')
            ->where('jobs.0.vehicle', 'Van 1')
            ->where('jobs.0.driver', 'Ali')
            ->where('jobs.0.done', false)
            ->has('jobTypes')
            ->where('drivers', fn ($drivers): bool => collect($drivers)->firstWhere('name', 'Zul')['deleted'] === true
                && collect($drivers)->firstWhere('name', 'Ali')['deleted'] === false));
});
