<?php

namespace App\Actions\Packages;

use App\Actions\FrontDesk\CancelUnits;
use App\Enums\PackageStayRole;
use App\Enums\PermissionEnum;
use App\Enums\UnitStatus;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Staff\StaffProperties;

class CancelLinkedPackageStay
{
    public const string REFUSAL_NOT_LINKED = 'package_stay_not_linked';

    public const string REFUSAL_NOT_PARTNER = 'package_stay_not_partner';

    public const string REFUSAL_ACCESS_DENIED = 'partner_access_denied';

    public const string REFUSAL_NOTHING_TO_CANCEL = 'nothing_to_cancel';

    public function __construct(private CancelUnits $cancelUnits, private StaffProperties $staffProperties) {}

    /**
     * Cancel, from one reservation of a package, a partner stay of the same package at another lodge: its Confirmed
     * units, through `CancelUnits`, with no fee (a partner stay is 0.00). The selling stay is never cancelled this way;
     * it holds the money, so staff cancel it in its own dialog.
     *
     * Returns the refusal code, or null when cancelled: `package_stay_not_linked` (not the same package),
     * `package_stay_not_partner`, `partner_access_denied` (no access or no `reservations.manage` at that lodge),
     * `nothing_to_cancel` (no Confirmed unit), or a refusal of `CancelUnits`. Logs `package.linked_stay_cancelled` on
     * `$from`. See docs/09-packages/04-cross-property-packages.md#reservation-page.
     */
    public function __invoke(User $actor, Reservation $from, int $linkedReservationId, ?string $reason = null): ?string
    {
        $own = PackageStay::query()->where('reservation_id', $from->id)->first();
        $linked = $own === null ? null : PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->where('reservation_id', $linkedReservationId)
            ->whereKeyNot($own->id)
            ->with('reservation.property')
            ->first();

        if ($linked === null) {
            return self::REFUSAL_NOT_LINKED;
        }

        if ($linked->role !== PackageStayRole::Partner) {
            return self::REFUSAL_NOT_PARTNER;
        }

        $reservation = $linked->reservation;

        if (! in_array($reservation->property_id, $this->staffProperties->activePropertyIds($actor), true) || ! $this->canManageAt($actor, $reservation->property_id)) {
            return self::REFUSAL_ACCESS_DENIED;
        }

        $unitIds = array_values(array_map(intval(...), $reservation->units()->where('status', UnitStatus::Confirmed->value)->pluck('id')->all()));

        if ($unitIds === []) {
            return self::REFUSAL_NOTHING_TO_CANCEL;
        }

        $reason = filled($reason) ? trim((string) $reason) : __('Package cancelled at :reference.', ['reference' => $from->reference]);
        $result = ($this->cancelUnits)($actor, $reservation, $unitIds, doNotCharge: true, reason: $reason);

        if ($result->isRefused()) {
            return (string) $result->refusal;
        }

        activity()
            ->performedOn($from)
            ->causedBy($actor)
            ->event('package.linked_stay_cancelled')
            ->withProperties(['property_id' => $from->property_id, 'linked_reservation_id' => $reservation->id, 'units' => count($unitIds)])
            ->log('Linked package stay cancelled');

        return null;
    }

    private function canManageAt(User $actor, int $propertyId): bool
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($propertyId);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can(PermissionEnum::ReservationsManage->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
