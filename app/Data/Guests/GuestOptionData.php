<?php

namespace App\Data\Guests;

use App\Models\Guest;
use App\Services\Guests\LinkedGuests;
use Spatie\LaravelData\Data;

/**
 * One result of the guest search, with the profile a form fills from it.
 */
class GuestOptionData extends Data
{
    /**
     * @param  list<string>  $alsoUpdates  The other properties where an edit of the guest is copied to.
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
    ) {}

    public static function fromModel(Guest $guest): self
    {
        return new self($guest->id, $guest->full_name, $guest->phone, $guest->email, $guest->is_vip, $guest->blacklisted_at !== null, GuestProfileData::fromModel($guest), app(LinkedGuests::class)->alsoUpdates($guest));
    }
}
