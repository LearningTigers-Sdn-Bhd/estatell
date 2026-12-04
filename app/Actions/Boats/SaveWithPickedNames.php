<?php

namespace App\Actions\Boats;

use App\Actions\Transportation\AddPickedNames;
use App\Data\Boats\SailingData;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

class SaveWithPickedNames
{
    public function __construct(private AddPickedNames $addPickedNames) {}

    /**
     * Run a sailing or job save (`$save`) with the boat and crew staff typed by name turned into ids first, in one
     * transaction. When the save is refused, the boats and people it added are rolled back, so a refusal adds nothing.
     * With no names it only runs the save. See docs/24-transportation/05-vehicles-crew.md#add-by-name.
     *
     * @param  Closure(SailingData): SailingResult  $save
     */
    public function __invoke(User $actor, Property $property, SailingData $data, Closure $save): SailingResult
    {
        if (! $data->hasNames()) {
            return $save($data);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $data, $save): SailingResult {
                $picked = ($this->addPickedNames)($actor, $property, TransportMode::Boat, $data->boatName, $data->crewNames(), $data->boatRegistration, $data->crewPhones(), $data->boatSeats);
                $result = $save($data->withPickedIds($picked));

                if ($result->isRefused()) {
                    throw new PickedNamesRolledBack($result);
                }

                return $result;
            });
        } catch (PickedNamesRolledBack $rolledBack) {
            return $rolledBack->result;
        }
    }
}
