<?php

namespace App\Data\Guests;

use App\Models\Guest;
use App\Models\Property;
use App\Services\Guests\LinkedGuests;
use Spatie\LaravelData\Data;

/**
 * One result of the guest search, with the profile a form fills from it.
 */
class GuestOptionData extends Data
{
    /**
     * @param  list<string>  $alsoUpdates  The other properties where an edit of the guest is copied to.
     * @param  ?string  $propertyName  The property of a guest found at another property; null for a guest of this one.
     * @param  list<string>  $blacklistedAt  The other properties that blacklisted the person. Only staff with `guests.manage` get it.
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public ?string $phone,
        public ?string $email,
        public bool $isVip,
        public bool $isBlacklisted,
        public GuestProfileData $profile,
        public array $alsoUpdates,
        public ?string $propertyName = null,
        public array $blacklistedAt = [],
    ) {}

    public static function fromModel(Guest $guest): self
    {
        return new self($guest->id, $guest->full_name, $guest->phone, $guest->email, $guest->is_vip, $guest->blacklisted_at !== null, GuestProfileData::fromModel($guest), app(LinkedGuests::class)->alsoUpdates($guest));
    }

    /**
     * A result of the search that includes the group. The VIP mark, the blacklist reason and the blacklist itself of a
     * guest of another property stay there; only the names of the properties that blacklisted the person are sent.
     */
    public static function fromGroup(Guest $guest, Property $property): self
    {
        $linkedGuests = app(LinkedGuests::class);
        $blacklistedAt = $linkedGuests->blacklistedAt($guest, $property);

        if ($guest->property_id === $property->id) {
            $option = self::fromModel($guest);
            $option->blacklistedAt = $blacklistedAt;

            return $option;
        }

        $alsoUpdates = [$guest->property->name, ...$linkedGuests->alsoUpdates($guest)];
        sort($alsoUpdates);

        return new self($guest->id, $guest->full_name, $guest->phone, $guest->email, false, false, GuestProfileData::fromModel($guest, withBlacklistReason: false), $alsoUpdates, $guest->property->name, $blacklistedAt);
    }
}
