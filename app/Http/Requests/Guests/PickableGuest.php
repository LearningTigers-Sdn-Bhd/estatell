<?php

namespace App\Http\Requests\Guests;

use App\Enums\PermissionEnum;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use App\Services\Guests\GroupGuests;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A guest that staff may pick in a form: an open guest of the property or, with `guests.manage`, one of another property
 * that shares guest profiles with it.
 */
class PickableGuest implements ValidationRule
{
    public function __construct(private ?Property $property, private User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->property === null || self::find($this->property, $this->user, (int) $value) === null) {
            $fail('validation.exists')->translate();
        }
    }

    public static function find(Property $property, User $user, int $guestId): ?Guest
    {
        $guest = Guest::query()->where('property_id', $property->id)->notMerged()->whereNull('anonymized_at')->find($guestId);

        if ($guest !== null || ! $user->can(PermissionEnum::GuestsManage->value)) {
            return $guest;
        }

        return app(GroupGuests::class)->find($property, $guestId);
    }
}
