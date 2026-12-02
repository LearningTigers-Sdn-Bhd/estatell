<?php

namespace App\Services\UnitOwners;

use App\Enums\UnitOwnerLinkStatus;
use App\Enums\UnitOwnerLoginRefusal;
use App\Models\PartnerInvitation;
use App\Models\Property;
use App\Models\StaffInvitation;
use App\Models\UnitOwner;
use App\Models\UnitOwnerUser;
use App\Models\User;

class UnitOwnerLoginCheck
{
    public function userFor(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
    }

    public function refusal(Property $property, ?UnitOwner $unitOwner, ?string $email): ?UnitOwnerLoginRefusal
    {
        if ($unitOwner?->archived_at !== null) {
            return UnitOwnerLoginRefusal::OwnerArchived;
        }

        if ($email === null || $this->matchesCurrentLogin($unitOwner?->openLink?->user, $email)) {
            return null;
        }

        return $this->candidateRefusal($property, $unitOwner, $email, $this->userFor($email));
    }

    public function candidateRefusal(Property $property, ?UnitOwner $unitOwner, string $email, ?User $user): ?UnitOwnerLoginRefusal
    {
        if ($user === null) {
            $openInvitation = StaffInvitation::query()->whereRaw('lower(email) = ?', [$email])->whereNull('accepted_at')->whereNull('revoked_at')->exists()
                || PartnerInvitation::query()->whereRaw('lower(email) = ?', [$email])->whereNull('accepted_at')->whereNull('revoked_at')->exists();

            return $openInvitation ? UnitOwnerLoginRefusal::OtherKindOfAccount : null;
        }

        if (! $user->is_unit_owner) {
            return UnitOwnerLoginRefusal::OtherKindOfAccount;
        }

        if ($user->deactivated_at !== null || ! $this->matchesCurrentLogin($user, $email)) {
            return UnitOwnerLoginRefusal::NotAvailable;
        }

        $takenHere = UnitOwnerUser::query()->open()
            ->where('property_id', $property->id)
            ->where('user_id', $user->id)
            ->when($unitOwner !== null, fn ($query) => $query->where('unit_owner_id', '<>', $unitOwner?->id))
            ->exists();

        return $takenHere ? UnitOwnerLoginRefusal::TakenByOtherOwner : null;
    }

    public function matchesCurrentLogin(?User $user, ?string $email): bool
    {
        return ($user === null ? null : mb_strtolower($user->email)) === $email;
    }

    public function recentLinkId(mixed $grant, ?User $staff): ?int
    {
        if (! is_array($grant) || $staff === null
            || ($grant['staff_id'] ?? null) !== $staff->id
            || ($grant['expires_at'] ?? 0) <= now()->getTimestamp()) {
            return null;
        }

        $linkId = $grant['link_id'] ?? null;

        return is_int($linkId) ? $linkId : null;
    }

    public function canCopyMessage(?UnitOwnerUser $link, ?int $recentLinkId): bool
    {
        if ($link === null || $link->id !== $recentLinkId || $link->status !== UnitOwnerLinkStatus::Active) {
            return false;
        }

        $user = $link->user;

        return $user->is_unit_owner
            && $user->deactivated_at === null
            && $user->must_change_password
            && $user->temporary_password !== null
            && $user->temporary_password_expires_at?->isFuture() === true;
    }
}
