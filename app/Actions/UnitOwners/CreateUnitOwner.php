<?php

namespace App\Actions\UnitOwners;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateUnitOwner
{
    public function __construct(private SetUnitOwnerLogin $setLogin) {}

    public function __invoke(User $actor, Property $property, string $name, ?string $phone, ?string $notes, ?string $email): UnitOwnerLoginResult
    {
        DB::beginTransaction();

        try {
            $unitOwner = $property->unitOwners()->create(['name' => $name, 'phone' => $phone, 'notes' => $notes]);
            $result = ($this->setLogin)($actor, $unitOwner, $email);

            if ($result->refusal !== null) {
                DB::rollBack();

                return $result;
            }

            activity()->performedOn($unitOwner)->causedBy($actor)->event('unit-owner.created')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Unit owner created'));
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        DB::commit();

        return $result;
    }
}
