<?php

namespace App\Actions\UnitOwners;

use App\Actions\Staff\CreateStaffWithTemporaryPassword;
use App\Enums\UnitOwnerLinkStatus;
use App\Enums\UnitOwnerLoginOutcome;
use App\Enums\UnitOwnerLoginRefusal;
use App\Models\UnitOwner;
use App\Models\User;
use App\Notifications\UnitOwnerLinkInvitation;
use App\Services\Staff\TemporaryPasswordGenerator;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class SetUnitOwnerLogin
{
    public function __construct(
        private UnitOwnerLoginCheck $check,
        private TemporaryPasswordGenerator $generator,
    ) {}

    public function __invoke(User $actor, UnitOwner $unitOwner, ?string $email, ?string $unitOwnerName = null): UnitOwnerLoginResult
    {
        $email = filled($email) ? mb_strtolower(trim((string) $email)) : null;

        try {
            return DB::transaction(function () use ($actor, $unitOwner, $email, $unitOwnerName): UnitOwnerLoginResult {
                $unitOwner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);

                if ($unitOwner->archived_at !== null) {
                    return UnitOwnerLoginResult::refused(UnitOwnerLoginRefusal::OwnerArchived);
                }

                $open = $unitOwner->openLink()->where('property_id', $unitOwner->property_id)->with('user')->lockForUpdate()->first();

                if ($this->check->matchesCurrentLogin($open?->user, $email)) {
                    return new UnitOwnerLoginResult(UnitOwnerLoginOutcome::Unchanged, $open);
                }

                $user = null;

                if ($email !== null) {
                    $candidate = $this->check->userFor($email);
                    $user = $candidate === null ? null : User::query()->lockForUpdate()->findOrFail($candidate->id);
                    $refusal = $this->check->candidateRefusal($unitOwner->property, $unitOwner, $email, $user);

                    if ($refusal !== null) {
                        return UnitOwnerLoginResult::refused($refusal);
                    }
                }

                $open?->update(['status' => UnitOwnerLinkStatus::Revoked, 'revoked_at' => now()]);

                if ($email === null) {
                    $this->log($actor, $unitOwner, 'unit-owner.login-removed', __('Unit owner login removed'));

                    return new UnitOwnerLoginResult(UnitOwnerLoginOutcome::Removed);
                }

                $existingLogin = $user !== null;
                $unitOwnerName ??= $unitOwner->name;
                $user ??= $this->createLogin($unitOwnerName, $email);
                $link = $unitOwner->links()->create([
                    'property_id' => $unitOwner->property_id,
                    'user_id' => $user->id,
                    'status' => $existingLogin ? UnitOwnerLinkStatus::Pending : UnitOwnerLinkStatus::Active,
                    'invited_by' => $actor->id,
                    'last_sent_at' => $existingLogin ? now() : null,
                    'accepted_at' => $existingLogin ? null : now(),
                ]);

                if ($existingLogin) {
                    $user->notify(new UnitOwnerLinkInvitation($link->id, $unitOwner->property->name, $unitOwnerName));
                }

                $this->log($actor, $unitOwner, 'unit-owner.login-set', __('Unit owner login set'));

                return new UnitOwnerLoginResult(
                    $existingLogin ? UnitOwnerLoginOutcome::Invited : UnitOwnerLoginOutcome::Created,
                    $link,
                );
            });
        } catch (UniqueConstraintViolationException $exception) {
            $constraint = $exception->errorInfo[2] ?? '';

            return match (true) {
                str_contains($constraint, '"unit_owner_users_open_user_unique"') => UnitOwnerLoginResult::refused(UnitOwnerLoginRefusal::TakenByOtherOwner),
                str_contains($constraint, '"users_email_unique"') => UnitOwnerLoginResult::refused(
                    $this->check->refusal($unitOwner->property, $unitOwner, $email) ?? UnitOwnerLoginRefusal::NotAvailable,
                ),
                default => throw $exception,
            };
        }
    }

    private function createLogin(string $unitOwnerName, string $email): User
    {
        $password = $this->generator->generate();
        $user = new User(['name' => $unitOwnerName, 'email' => $email, 'password' => $password]);
        $user->forceFill([
            'is_unit_owner' => true,
            'temporary_password' => $password,
            'temporary_password_expires_at' => now()->addDays(CreateStaffWithTemporaryPassword::VALID_DAYS),
            'must_change_password' => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function log(User $actor, UnitOwner $unitOwner, string $event, string $description): void
    {
        activity()->performedOn($unitOwner)->causedBy($actor)->event($event)
            ->withProperties(['property_id' => $unitOwner->property_id])
            ->log($description);
    }
}
