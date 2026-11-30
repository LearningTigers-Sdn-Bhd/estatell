<?php

namespace App\Actions\Boats;

use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Services\Transportation\DepartureValues;
use Carbon\CarbonImmutable;

class StoreMainSailing
{
    public function __construct(private SyncBoatSailingCrew $syncCrew, private DepartureValues $departureValues) {}

    /**
     * Store the main sailing of a departure on a date, copying the departure's default boat (else its route's) and crew. The caller holds
     * the departure lock and has checked that the date has no sailing of the departure yet. See
     * docs/24-transportation/04-sailings.md#main-sailing.
     */
    public function __invoke(TransportDeparture $departure, CarbonImmutable $date): TransportRun
    {
        $sailing = TransportRun::query()->create([
            'mode' => TransportMode::Boat,
            'property_id' => $departure->property_id,
            'date' => $date->toDateString(),
            'kind' => RunKind::Guests,
            'direction' => $departure->direction->value,
            'transport_departure_id' => $departure->id,
            'vehicle_id' => $this->departureValues->defaultVehicleId($departure),
        ]);

        $crew = $departure->crew()->get();

        ($this->syncCrew)(
            $sailing,
            $crew->first(fn ($member): bool => (bool) $member->pivot->in_charge)?->id,
            array_values($crew->reject(fn ($member): bool => (bool) $member->pivot->in_charge)->map(fn ($member): int => $member->id)->all()),
        );

        return $sailing;
    }
}
