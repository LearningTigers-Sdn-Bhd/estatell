<?php

namespace App\Data\UnitOwners;

use App\Data\OwnerStatements\OwnerBankAccountData;
use App\Data\OwnerStatements\OwnerBankChangeData;
use App\Data\Shared\BadgeData;
use App\Enums\Gender;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitOwnerLinkStatus;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\OwnerPayouts;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Spatie\LaravelData\Data;

/**
 * One unit owner row on Settings › Unit owners. See docs/36-unit-owners/03-staff-pages.md#props.
 */
class UnitOwnerRowData extends Data
{
    /**
     * @param  list<UnitOwnerUnitData>  $units
     * @param  list<OwnerBankChangeData>  $bankHistory
     */
    public function __construct(
        public int $id,
        public UnitOwnerKind $kind,
        public string $name,
        public ?string $identityNumber,
        public ?Gender $gender,
        public ?string $phone,
        public ?string $email,
        public ?string $address,
        public ?string $registrationNumber,
        public ?string $picName,
        public ?string $picIdentityNumber,
        public ?Gender $picGender,
        public ?string $picPhone,
        public ?string $picEmail,
        public ?string $notes,
        public ?string $loginEmail,
        public ?BadgeData $loginStatus,
        public bool $canCopyMessage,
        public bool $canResend,
        public bool $canReset,
        public array $units,
        public ?OwnerBankAccountData $bank,
        public array $bankHistory,
    ) {}

    /** @return list<self> */
    public static function forProperty(Property $property, UnitOwnerLoginCheck $check, ?int $recentLinkId): array
    {
        $owners = $property->unitOwners()->active()
            ->with([
                'bankAccount',
                'openLink' => fn ($query) => $query->where('property_id', $property->id)->with('user'),
                'contracts' => fn ($query) => $query->where('property_id', $property->id)
                    ->orderByRaw('ends_on IS NOT NULL')->orderBy('ends_on')->orderBy('starts_on')->with('room.roomType'),
            ])
            ->orderByRaw('lower(name)')
            ->get();
        $history = OwnerPayouts::bankHistories($owners->pluck('id')->all(), 20);

        return array_values($owners
            ->map(fn (UnitOwner $unitOwner): self => self::fromModel($unitOwner, $check, $recentLinkId, $history[$unitOwner->id] ?? []))
            ->all());
    }

    /** @param list<OwnerBankChangeData> $bankHistory */
    public static function fromModel(UnitOwner $unitOwner, UnitOwnerLoginCheck $check, ?int $recentLinkId, array $bankHistory = []): self
    {
        $link = $unitOwner->openLink;

        return new self(
            id: $unitOwner->id,
            kind: $unitOwner->kind,
            name: $unitOwner->name,
            identityNumber: $unitOwner->identity_number,
            gender: $unitOwner->gender,
            phone: $unitOwner->phone,
            email: $unitOwner->email,
            address: $unitOwner->address,
            registrationNumber: $unitOwner->registration_number,
            picName: $unitOwner->pic_name,
            picIdentityNumber: $unitOwner->pic_identity_number,
            picGender: $unitOwner->pic_gender,
            picPhone: $unitOwner->pic_phone,
            picEmail: $unitOwner->pic_email,
            notes: $unitOwner->notes,
            loginEmail: $link?->user->email,
            loginStatus: $link === null ? null : BadgeData::fromUnitOwnerLinkStatus($link->status),
            canCopyMessage: $check->canCopyMessage($link, $recentLinkId),
            canResend: $link?->status === UnitOwnerLinkStatus::Pending && $link->user->deactivated_at === null,
            canReset: $link?->status === UnitOwnerLinkStatus::Active && $link->user->deactivated_at === null && $link->user->must_change_password,
            units: array_values($unitOwner->contracts->map(UnitOwnerUnitData::fromModel(...))->all()),
            bank: $unitOwner->bankAccount === null ? null : OwnerBankAccountData::fromModel($unitOwner->bankAccount),
            bankHistory: $bankHistory,
        );
    }
}
