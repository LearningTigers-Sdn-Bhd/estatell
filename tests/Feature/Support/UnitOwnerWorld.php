<?php

use App\Enums\UnitStatus;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\UnitOwner;
use App\Models\UnitOwnerUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

/**
 * A Live property with the UnitOwners feature on, its settings row and one Room room type ("2BR Suite").
 * See docs/36-unit-owners/05-build-plan.md#shared-test-helper.
 */
function unitOwnerProperty(): Property
{
    $property = Property::factory()->create(['status' => 'live']);
    PropertySetting::query()->where('property_id', $property->id)->exists() || PropertySetting::factory()->for($property)->create();
    RoomType::factory()->for($property)->create(['name' => '2BR Suite']);
    Feature::for($property)->activate(UnitOwners::class);

    return $property;
}

/**
 * A complete, valid staff form payload for an individual unit owner.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function unitOwnerPayload(array $overrides = []): array
{
    return [
        'kind' => 'individual',
        'name' => 'Maple Suites',
        'identity_number' => '900101-14-5566',
        'gender' => 'female',
        'phone' => '+60123456789',
        'email' => 'maple@example.com',
        'address' => '12 Jalan Pantai, Langkawi',
        ...$overrides,
    ];
}

/**
 * A complete, valid staff form payload for a company unit owner.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function companyOwnerPayload(array $overrides = []): array
{
    return [
        'kind' => 'company',
        'name' => 'Maple Holdings Sdn Bhd',
        'registration_number' => '202001012345',
        'address' => 'Level 5, Menara Maple, Kuala Lumpur',
        'email' => 'office@maple.example.com',
        'pic_name' => 'Aisha Rahman',
        'pic_identity_number' => '850505-10-1234',
        'pic_gender' => 'female',
        'pic_phone' => '+60111222333',
        'pic_email' => 'aisha@maple.example.com',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makeUnitOwner(Property $property, array $attributes = []): UnitOwner
{
    return UnitOwner::factory()->create(['property_id' => $property->id, ...$attributes]);
}

/**
 * A room of the property's first Room room type, owned by `$owner` from `$startsOn` to `$endsOn` (null while open).
 */
function makeOwnedRoom(Property $property, UnitOwner $owner, string $number, string $startsOn = '2026-01-01', ?string $endsOn = null): Room
{
    $room = Room::factory()->create([
        'property_id' => $property->id,
        'room_type_id' => RoomType::query()->where('property_id', $property->id)->orderBy('id')->firstOrFail()->id,
        'number' => $number,
    ]);

    RoomOwnerContract::factory()->create([
        'property_id' => $property->id,
        'room_id' => $room->id,
        'unit_owner_id' => $owner->id,
        'starts_on' => $startsOn,
        'ends_on' => $endsOn,
    ]);

    return $room;
}

/**
 * A unit owner login with an Active link to the owner, or a Pending one when `$active` is false.
 */
function unitOwnerLogin(UnitOwner $owner, bool $active = true): User
{
    $user = User::factory()->unitOwner()->create();
    $link = UnitOwnerUser::factory()->for($owner)->state(['property_id' => $owner->property_id, 'user_id' => $user->id]);

    ($active ? $link : $link->pending())->create();

    return $user;
}

/**
 * A unit of the room from `$from` up to `$to` (the departure), one night per date. Options: `status` (a UnitStatus
 * value), `amount` per night, `adults`, `children`.
 *
 * @param  array{status?: string, amount?: string, adults?: int, children?: int}  $options
 */
function bookRoomNights(Room $room, string $from, string $to, array $options = []): ReservationUnit
{
    $status = $options['status'] ?? UnitStatus::Confirmed->value;
    $factory = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $room->property_id]));
    $factory = match ($status) {
        'checked_in' => $factory->checkedIn(),
        'checked_out' => $factory->checkedOut(),
        default => $factory,
    };
    $unit = $factory->create([
        'room_type_id' => $room->room_type_id,
        'arrival_date' => $from,
        'departure_date' => $to,
        ...($status === 'checked_in' || $status === 'checked_out' ? [] : ['status' => $status]),
        'adults' => $options['adults'] ?? 2,
        'children' => $options['children'] ?? 0,
    ]);

    for ($date = CarbonImmutable::parse($from); $date->lt(CarbonImmutable::parse($to)); $date = $date->addDay()) {
        UnitNight::factory()->create([
            'reservation_unit_id' => $unit->id,
            'rate_plan_id' => $unit->rate_plan_id,
            'date' => $date->toDateString(),
            'room_id' => $room->id,
            'amount' => $options['amount'] ?? '100.00',
        ]);
    }

    return $unit;
}
