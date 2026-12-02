<?php

namespace App\Actions\UnitOwners;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateUnitOwner
{
    public function __construct(private SetUnitOwnerLogin $setLogin) {}

    /**
     * @param  array<string, mixed>  $details  The columns of the unit owner, see UnitOwnerRequest::details().
     */
    public function __invoke(User $actor, Property $property, array $details, ?string $email): UnitOwnerLoginResult
    {
        DB::beginTransaction();

        try {
            $unitOwner = $property->unitOwners()->create($details);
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
