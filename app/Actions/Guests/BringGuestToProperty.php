<?php

namespace App\Actions\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\User;
use App\Services\Guests\LinkedGuests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BringGuestToProperty
{
    public function __construct(private CreateGuest $createGuest, private AddIdentityDocument $addIdentityDocument, private LinkedGuests $linkedGuests) {}

    /**
     * The guest to use at `$property` for a guest of another stay of a trip. At the guest's own property it is the same
     * guest. At a property that shares guests with it, it is the guest already linked there, or a new linked copy with
     * the VIP mark and the ID documents, without their scans. At any other property it is a new copy of the profile only.
     *
     * A merged guest is replaced by the guest that was kept. An anonymized guest is never used again: a copy takes its
     * place.
     * See docs/11-guests/06-shared-profiles.md#linking.
     */
    public function __invoke(?User $actor, Guest $guest, Property $property): Guest
    {
        return DB::transaction(function () use ($actor, $guest, $property): Guest {
            // The lock on the whole link stops two bookings from each making a linked copy of this person, also when they
            // start from guests of two properties.
            $guest = $this->lockKept($guest->id)->load('property.group');

            if ($guest->anonymized_at !== null) {
                return ($this->createGuest)($actor, $property, $this->fieldsOf($guest, GuestProfileRules::FIELDS));
            }

            if ($guest->property_id === $property->id) {
                return $guest;
            }

            if (! $this->linkedGuests->areShared($guest->property, $property)) {
                return ($this->createGuest)($actor, $property, $this->fieldsOf($guest, GuestProfileRules::FIELDS));
            }

            return $this->linkedAt($guest, $property) ?? $this->linkedCopy($actor, $guest, $property);
        });
    }

    /**
     * The open guest linked to `$guest` at the property. A merged guest can still have a link (`JoinGuestLinks`), which
     * leads to the guest that was kept. When that one is anonymized, the merged guest gives up the link, because a
     * property has one guest per key.
     */
    private function linkedAt(Guest $guest, Property $property): ?Guest
    {
        $linked = $guest->shared_key === null
            ? null
            : Guest::query()->where('property_id', $property->id)->where('shared_key', $guest->shared_key)->first();

        if ($linked === null) {
            return null;
        }

        $kept = $this->lockKept($linked->id);

        if ($kept->anonymized_at === null) {
            return $kept;
        }

        $linked->forceFill(['shared_key' => null])->save();

        return null;
    }

    private function linkedCopy(?User $actor, Guest $guest, Property $property): Guest
    {
        if ($guest->shared_key === null) {
            $guest->forceFill(['shared_key' => (string) Str::uuid()])->save();
        }

        $copy = ($this->createGuest)($actor, $property, $this->fieldsOf($guest, SyncLinkedGuests::FIELDS));

        foreach ($guest->documents()->orderBy('id')->get() as $document) {
            ($this->addIdentityDocument)($actor, $copy, $this->inputOf($document));
        }

        // Linked last, so adding the documents does not copy them back to the guest they came from.
        $copy->forceFill(['shared_key' => $guest->shared_key, 'is_vip' => $guest->is_vip])->save();

        return $copy;
    }

    private function inputOf(GuestIdentityDocument $document): IdentityDocumentInputData
    {
        return new IdentityDocumentInputData(
            type: $document->type,
            number: $document->number,
            issuingCountryCode: $document->issuing_country_code,
            expiresOn: $document->expires_on?->toDateString(),
        );
    }

    /**
     * The guest, or the guest that was kept when it was merged, locked with all of its linked guests.
     */
    private function lockKept(int $guestId): Guest
    {
        $keptId = Guest::query()->whereKey($guestId)->value('merged_into_id') ?? $guestId;
        $kept = $this->linkedGuests->lockMany([$guestId, $keptId])->findOrFail($keptId);

        // Merged by another request while this one waited for the lock.
        return $kept->merged_into_id === null ? $kept : $this->lockKept($kept->merged_into_id);
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function fieldsOf(Guest $guest, array $fields): array
    {
        return array_filter(
            array_intersect_key($guest->getAttributes(), array_flip($fields)),
            fn (mixed $value): bool => $value !== null,
        );
    }
}
