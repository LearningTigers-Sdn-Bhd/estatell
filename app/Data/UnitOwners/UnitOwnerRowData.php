<?php

namespace App\Data\UnitOwners;

use App\Data\Shared\BadgeData;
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
        public array $units,
    ) {}
}
