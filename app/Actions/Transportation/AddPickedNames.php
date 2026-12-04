<?php

namespace App\Actions\Transportation;

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AddPickedNames
{
    public function __construct(
        private SaveTransportVehicle $saveVehicle,
        private SaveTransportCrewMember $saveCrewMember,
    ) {}

    /**
     * Turn the names staff typed into a vehicle or crew picker into ids. A name that matches a vehicle of the mode, or
     * a crew member, of the property (case and outer spaces ignored) is reused and turned back on when it is off.
     * Any other name is added with the name only: a vehicle with no registration and no seats, a crew member with no
     * phone who is own staff. Runs in the caller's transaction, so a refused run rolls the new rows back.
     * See docs/24-transportation/05-vehicles-crew.md#add-by-name.
     *
     * @param  list<string>  $crewNames
     * @return array{vehicleId: ?int, crewIds: array<string, int>} the crew ids keyed by `AddPickedNames::key()`
     */
    public function __invoke(User $actor, Property $property, TransportMode $mode, ?string $vehicleName, array $crewNames): array
    {
        return DB::transaction(function () use ($actor, $property, $mode, $vehicleName, $crewNames): array {
            $vehicleId = self::key($vehicleName) === '' ? null : $this->vehicle($actor, $property, $mode, trim((string) $vehicleName))->id;
            $crewIds = [];

            foreach ($crewNames as $name) {
                if (self::key($name) !== '' && ! isset($crewIds[self::key($name)])) {
                    $crewIds[self::key($name)] = $this->crewMember($actor, $property, trim($name))->id;
                }
            }

            return ['vehicleId' => $vehicleId, 'crewIds' => $crewIds];
        });
    }

    /** How names are matched: lower case, without outer spaces. */
    public static function key(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    private function vehicle(User $actor, Property $property, TransportMode $mode, string $name): TransportVehicle
    {
        $find = fn (): ?TransportVehicle => TransportVehicle::query()
            ->ofMode($mode)
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [self::key($name)])
            ->lockForUpdate()
            ->first();
        $vehicle = $find();

        if ($vehicle === null) {
            try {
                return ($this->saveVehicle)($actor, $property, ['mode' => $mode->value, 'name' => $name, 'registration' => null, 'seats' => null, 'active' => true]);
            } catch (UniqueConstraintViolationException) {
                // Someone added the same name a moment ago: use theirs.
                $vehicle = $find() ?? throw new \LogicException('The vehicle name is taken but not found.');
            }
        }

        if (! $vehicle->active) {
            return ($this->saveVehicle)($actor, $property, ['name' => $vehicle->name, 'registration' => $vehicle->registration, 'seats' => $vehicle->seats, 'active' => true], $vehicle);
        }

        return $vehicle;
    }

    private function crewMember(User $actor, Property $property, string $name): TransportCrewMember
    {
        $find = fn (): ?TransportCrewMember => TransportCrewMember::query()
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [self::key($name)])
            ->lockForUpdate()
            ->first();
        $crewMember = $find();

        if ($crewMember === null) {
            try {
                return ($this->saveCrewMember)($actor, $property, ['name' => $name, 'phone' => null, 'works_for' => null, 'active' => true]);
            } catch (UniqueConstraintViolationException) {
                $crewMember = $find() ?? throw new \LogicException('The crew name is taken but not found.');
            }
        }

        if (! $crewMember->active) {
            return ($this->saveCrewMember)($actor, $property, ['name' => $crewMember->name, 'phone' => $crewMember->phone, 'works_for' => $crewMember->works_for, 'active' => true], $crewMember);
        }

        return $crewMember;
    }
}
