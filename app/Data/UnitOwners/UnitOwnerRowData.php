<?php

namespace App\Data\UnitOwners;

use App\Data\Shared\BadgeData;
use App\Enums\UnitOwnerLinkStatus;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Spatie\LaravelData\Data;

/**
 * One unit owner row on Settings › Unit owners. See docs/36-unit-owners/03-staff-pages.md#props.
 */
class UnitOwnerRowData extends Data
{
    /**
     * @param  list<UnitOwnerUnitData>  $units
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public ?string $notes,
        public ?string $loginEmail,
        public ?BadgeData $loginStatus,
        public bool $canCopyMessage,
        public bool $canResend,
        public bool $canReset,
        public array $units,
    ) {}

    /** @return list<self> */
    public static function forProperty(Property $property, UnitOwnerLoginCheck $check, ?int $recentLinkId): array
    {
        return array_values($property->unitOwners()->active()
            ->with([
                'openLink' => fn ($query) => $query->where('property_id', $property->id)->with('user'),
                'contracts' => fn ($query) => $query->where('property_id', $property->id)
                    ->orderByRaw('ends_on IS NOT NULL')->orderBy('ends_on')->orderBy('starts_on')->with('room.roomType'),
            ])
            ->orderByRaw('lower(name)')
            ->get()
            ->map(fn (UnitOwner $unitOwner): self => self::fromModel($unitOwner, $check, $recentLinkId))
            ->all());
    }

    public static function fromModel(UnitOwner $unitOwner, UnitOwnerLoginCheck $check, ?int $recentLinkId): self
    {
        $link = $unitOwner->openLink;

        return new self(
            id: $unitOwner->id,
            name: $unitOwner->name,
            phone: $unitOwner->phone,
            notes: $unitOwner->notes,
            loginEmail: $link?->user->email,
            loginStatus: $link === null ? null : BadgeData::fromUnitOwnerLinkStatus($link->status),
            canCopyMessage: $check->canCopyMessage($link, $recentLinkId),
            canResend: $link?->status === UnitOwnerLinkStatus::Pending && $link->user->deactivated_at === null,
            canReset: $link?->status === UnitOwnerLinkStatus::Active && $link->user->deactivated_at === null && $link->user->must_change_password,
            units: array_values($unitOwner->contracts->map(UnitOwnerUnitData::fromModel(...))->all()),
        );
    }
}
