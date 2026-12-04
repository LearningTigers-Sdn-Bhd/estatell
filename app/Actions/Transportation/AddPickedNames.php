<?php

namespace App\Actions\Transportation;

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Propaganistas\LaravelPhone\PhoneNumber;

class AddPickedNames
{
    public function __construct(
        private SaveTransportVehicle $saveVehicle,
        private SaveTransportCrewMember $saveCrewMember,
    ) {}

    /**
     * Turn the names staff typed into a vehicle or crew picker into ids. A name that matches a vehicle of the mode, or
     * a crew member, of the property (case and outer spaces ignored) is reused and turned back on when it is off.
     * Any other name is added with the name and, when staff typed them, the registration and seats (`$registration`,
     * `$seats`) or the phone (`$phones`, keyed by `key()`, read as a number of the property's country): a crew member is
     * own staff. These details only go on new rows; a listed row keeps its own. Runs in the caller's
     * transaction, so a refused run rolls the new rows back. See docs/24-transportation/05-vehicles-crew.md#add-by-name.
     *
     * @param  list<string>  $crewNames
     * @param  array<string, string>  $phones
     * @return array{vehicleId: ?int, crewIds: array<string, int>} the crew ids keyed by `AddPickedNames::key()`
     */
    public function __invoke(User $actor, Property $property, TransportMode $mode, ?string $vehicleName, array $crewNames, ?string $registration = null, array $phones = [], ?int $seats = null): array
    {
        return DB::transaction(function () use ($actor, $property, $mode, $vehicleName, $crewNames, $registration, $phones, $seats): array {
            $vehicleId = self::key($vehicleName) === '' ? null : $this->vehicle($actor, $property, $mode, trim((string) $vehicleName), self::filledOrNull($registration), $seats)->id;
            $crewIds = [];

            foreach ($crewNames as $name) {
                if (self::key($name) !== '' && ! isset($crewIds[self::key($name)])) {
                    $crewIds[self::key($name)] = $this->crewMember($actor, $property, trim($name), self::phone($property, $phones[self::key($name)] ?? null))->id;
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

    private static function filledOrNull(?string $value): ?string
    {
        return trim((string) $value) === '' ? null : trim((string) $value);
    }

    /** The phone in E.164; a number typed without a country code is read as one of the property's country. */
    private static function phone(Property $property, ?string $phone): ?string
    {
        $phone = self::filledOrNull($phone);

        return $phone === null ? null : (new PhoneNumber($phone, $property->country_code ?? 'MY'))->formatE164();
    }

    private function vehicle(User $actor, Property $property, TransportMode $mode, string $name, ?string $registration, ?int $seats): TransportVehicle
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
                return ($this->saveVehicle)($actor, $property, ['mode' => $mode->value, 'name' => $name, 'registration' => $registration, 'seats' => $seats, 'active' => true]);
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

    private function crewMember(User $actor, Property $property, string $name, ?string $phone): TransportCrewMember
    {
        $find = fn (): ?TransportCrewMember => TransportCrewMember::query()
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [self::key($name)])
            ->lockForUpdate()
            ->first();
        $crewMember = $find();

        if ($crewMember === null) {
            try {
                return ($this->saveCrewMember)($actor, $property, ['name' => $name, 'phone' => $phone, 'works_for' => null, 'active' => true]);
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
