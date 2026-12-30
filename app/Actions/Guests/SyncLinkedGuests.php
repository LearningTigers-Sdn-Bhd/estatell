<?php

namespace App\Actions\Guests;

use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\WebhookEvent;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Guest;
use App\Models\User;
use App\Services\Guests\GuestDifferences;
use App\Services\Guests\GuestName;
use App\Services\Guests\LinkedGuests;

class SyncLinkedGuests
{
    /**
     * The profile fields that linked guests share. Everything else stays at each property.
     */
    public const array FIELDS = [...GuestProfileRules::FIELDS, 'tin', 'state_code'];

    public function __construct(private LinkedGuests $linkedGuests, private GuestName $guestName, private GuestDifferences $differences) {}

    /**
     * Copy an edit of a guest to its linked guests at the other properties: only the fields that changed, a cleared one
     * too. A cleared nationality is not copied, because the night audit refuses a room charge with a foreign-only tax
     * while the guest has none. Posted charges are never touched. Each guest that changes gets its own log and webhook.
     *
     * The Action that made the edit calls this in its own transaction, after it locked the guests with
     * `LinkedGuests::lock()`. See docs/11-guests/06-shared-profiles.md#syncing.
     *
     * @param  list<string>  $changed  The attributes that the edit changed.
     * @param  bool  $keepExisting  Fill blanks only: a detail that a linked guest already has is not replaced. The address is one detail, so a different address gets no parts of this one.
     */
    public function __invoke(?User $actor, Guest $guest, array $changed, bool $keepExisting = false): void
    {
        $fields = array_values(array_filter(
            array_intersect(self::FIELDS, $changed),
            fn (string $field): bool => $field !== 'nationality_code' || filled($guest->nationality_code),
        ));

        if ($fields === []) {
            return;
        }

        foreach ($this->linkedGuests->of($guest) as $linked) {
            $kept = $keepExisting && in_array('address', $this->differences->conflicts($guest, $linked), true)
                ? GuestDifferences::DETAILS['address']
                : [];

            foreach (array_diff($fields, $kept) as $field) {
                if (! $keepExisting || blank($linked->getAttribute($field))) {
                    $linked->setAttribute($field, $guest->getAttribute($field));
                }
            }

            $copied = array_keys($linked->getDirty());

            if ($copied === []) {
                continue;
            }

            $linked->name_key = $this->guestName->key($linked->full_name);
            $linked->save();

            activity()
                ->performedOn($linked)
                ->causedBy($actor)
                ->event('guest.updated')
                ->withProperties(['property_id' => $linked->property_id, 'changed' => $copied, 'from_property_id' => $guest->property_id])
                ->log('Guest updated');

            app(TriggerWebhook::class)(WebhookEvent::GuestUpdated, $linked->property_id, Guest::class, $linked->id);
        }
    }
}
