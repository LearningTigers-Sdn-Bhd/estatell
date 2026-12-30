<?php

namespace App\Actions\Guests;

use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\WebhookEvent;
use App\Models\Guest;
use App\Models\User;
use App\Services\Guests\GuestDifferences;
use App\Services\Guests\GuestName;
use App\Services\Guests\LinkedGuests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LinkGuests
{
    public function __construct(
        private LinkedGuests $linkedGuests,
        private GuestDifferences $differences,
        private GuestName $guestName,
        private SyncLinkedGuests $syncLinkedGuests,
        private SyncLinkedIdentityDocuments $syncLinkedIdentityDocuments,
        private SyncLinkedVip $syncLinkedVip,
    ) {}

    /**
     * Link a guest with the same person's guest at another property that shares guest profiles. Both get the details that
     * staff chose, empty details are filled from the one that has them, and each gets the ID documents it does not have,
     * without scans. Guests that either one was linked to join the link. When one of them
     * is a VIP, all become VIP. Notes, tags and blacklist stay.
     *
     * Returns false and writes nothing when either guest is merged or anonymized, the properties do not share guests,
     * the link would hold two guests of one property (merge those first), or a differing detail has no choice.
     * See docs/11-guests/06-shared-profiles.md#linking-guests-who-already-exist.
     *
     * @param  array<string, string>  $choices  `GuestDifferences::HERE` or `THERE` for each differing detail.
     */
    public function __invoke(?User $actor, Guest $guest, int $otherId, array $choices): bool
    {
        return DB::transaction(function () use ($actor, $guest, $otherId, $choices): bool {
            $locked = $this->linkedGuests->lockMany([$guest->id, $otherId])->load(LinkedGuests::RELATIONS)->keyBy('id');
            $guest = $locked->get($guest->id);
            $other = $locked->get($otherId);

            if ($guest === null || $other === null || ! $this->linkedGuests->canLink($guest, $other)) {
                return false;
            }

            $resolved = $this->differences->resolve($guest, $other, $choices);

            if ($resolved === null) {
                return false;
            }

            $key = $guest->shared_key ?? $other->shared_key ?? (string) Str::uuid();

            if ($other->shared_key !== null) {
                Guest::query()->where('shared_key', $other->shared_key)->update(['shared_key' => $key]);
            }

            $other->forceFill($resolved);
            $changed = array_keys($other->getDirty());
            $other->refresh()->forceFill(['shared_key' => $key])->save();

            $guest->forceFill($resolved);
            $changedHere = array_keys($guest->getDirty());
            $guest->name_key = $this->guestName->key($guest->full_name);
            $guest->shared_key = $key;
            $guest->save();

            foreach ([[$guest, $other], [$other, $guest]] as [$linked, $with]) {
                activity()
                    ->performedOn($linked)
                    ->causedBy($actor)
                    ->event('guest.linked')
                    ->withProperties([
                        'property_id' => $linked->property_id,
                        'from_property_id' => $guest->property_id,
                        'linked_property_id' => $with->property_id,
                    ])
                    ->log('Guest linked');
            }

            if ($changedHere !== []) {
                activity()
                    ->performedOn($guest)
                    ->causedBy($actor)
                    ->event('guest.updated')
                    ->withProperties(['property_id' => $guest->property_id, 'changed' => $changedHere, 'from_property_id' => $other->property_id])
                    ->log('Guest updated');

                app(TriggerWebhook::class)(WebhookEvent::GuestUpdated, $guest->property_id, Guest::class, $guest->id);
            }

            ($this->syncLinkedGuests)($actor, $guest, array_values(array_unique([...$changed, ...$changedHere])));

            $vip = $guest->is_vip ? $guest : $other;

            if ($vip->is_vip) {
                ($this->syncLinkedVip)($actor, $vip);
            }

            foreach ([$guest, $other] as $source) {
                foreach ($source->documents()->orderBy('id')->get() as $document) {
                    ($this->syncLinkedIdentityDocuments)($actor, $source, $document);
                }
            }

            return true;
        });
    }
}
