<?php

namespace App\Actions\Pos;

use App\Features\Pos;
use App\Models\PosStaffPin;
use App\Models\Property;
use App\Models\User;
use App\Services\Pos\PosPinHasher;
use App\Services\Pos\PosPinPolicy;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Set or change the signed-in staff member's own POS PIN. Managers can only revoke a PIN (`RevokePosStaffPin`), never set
 * one for someone else. The PIN is 4 to 6 digits, and at least 6 for a user holding an elevated POS permission. Returns
 * null when saved, or a refusal code (`native_pos_disabled`, `pin_invalid`, `pin_too_short_for_role`); a refusal writes nothing.
 */
class SetPosStaffPin
{
    public function __construct(private PosPinHasher $hasher, private PosPinPolicy $policy, private StaffProperties $staffProperties) {}

    /**
     * One PIN for every property with Native POS on that the user may open, long enough for their role at each.
     */
    public function __invoke(User $user, string $pin): ?string
    {
        $properties = Property::query()
            ->whereKey($this->staffProperties->activePropertyIds($user))
            ->orderBy('id')
            ->get()
            ->filter(fn (Property $property): bool => Feature::for($property)->active(Pos::class));

        if ($properties->isEmpty()) {
            return 'pos_disabled';
        }

        if (! $this->policy->isWellFormed($pin)) {
            return 'pin_invalid';
        }

        if (strlen($pin) < $properties->max(fn (Property $property): int => $this->policy->minimumLength($user, $property->id))) {
            return 'pin_too_short_for_role';
        }

        DB::transaction(function () use ($user, $properties, $pin): void {
            foreach ($properties as $property) {
                $staffPin = PosStaffPin::query()->where('property_id', $property->id)->where('user_id', $user->id)->first() ?? new PosStaffPin;
                $staffPin->fill(['pin_hash' => $this->hasher->make($pin), 'pin_length' => strlen($pin), 'active' => true]);
                $staffPin->property_id = $property->id;
                $staffPin->user_id = $user->id;
                $staffPin->save();

                activity()->performedOn($staffPin)->causedBy($user)->event('pos.pin_set')->withProperties(['property_id' => $property->id])->log('POS PIN set');
            }
        });

        return null;
    }
}
