<?php

namespace App\Actions\Guests;

use App\Actions\Webhooks\TriggerWebhook;
use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\WebhookEvent;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\User;
use App\Services\Guests\GuestName;
use App\Services\Guests\LinkedGuests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UpdateGuest
{
    public function __construct(private SyncGuestTags $syncGuestTags, private GuestName $guestName, private AddIdentityDocument $addIdentityDocument, private UpdateIdentityDocument $updateIdentityDocument, private LinkedGuests $linkedGuests, private SyncLinkedGuests $syncLinkedGuests) {}

    /**
     * Save the guest's profile fields and tags, and copy the changed fields to its linked guests. Returns false
     * when the guest was merged into another guest or anonymized, because those profiles are closed.
     *
     * @param  array<string, mixed>  $attributes  Validated profile fields.
     * @param  list<string>|null  $tagNames  The tags to keep, replacing the guest's tags. Null leaves the tags alone.
     * @param  bool  $replaceIdentity  False keeps the ID documents on file: one with another number is added beside them. For a form that does not show the ID on file.
     * @param  bool  $syncLinked  False keeps the edit at this property, for a company user in the portal.
     */
    public function __invoke(?User $actor, Guest $guest, array $attributes, ?array $tagNames = null, ?IdentityDocumentInputData $identity = null, ?UploadedFile $identityPhoto = null, ?int $identityDocumentId = null, bool $syncLinked = true, bool $replaceIdentity = true): bool
    {
        return DB::transaction(function () use ($actor, $guest, $attributes, $tagNames, $identity, $identityPhoto, $identityDocumentId, $syncLinked, $replaceIdentity): bool {
            $guest = $this->linkedGuests->lock($guest->id);

            if ($guest->merged_into_id !== null || $guest->anonymized_at !== null) {
                return false;
            }

            $guest->fill($attributes);
            $changed = array_keys($guest->getDirty());
            $guest->name_key = $this->guestName->key($guest->full_name);
            $guest->save();

            if ($tagNames !== null) {
                ($this->syncGuestTags)($guest, $tagNames);
            }

            if ($identity !== null) {
                $document = $identityDocumentId !== null
                    ? $guest->documents()->findOrFail($identityDocumentId)
                    : $guest->documents()->where('type', $identity->type)->oldest('id')->get()
                        ->first(fn (GuestIdentityDocument $document): bool => $replaceIdentity || $document->number === $identity->number);

                if ($document === null) {
                    ($this->addIdentityDocument)($actor, $guest, $identity, $identityPhoto, syncLinked: $syncLinked);
                } else {
                    $identity->expiresOn = $document->expires_on?->toDateString();
                    ($this->updateIdentityDocument)($actor, $document, $identity, $identityPhoto, syncLinked: $syncLinked);
                }
            }

            activity()
                ->performedOn($guest)
                ->causedBy($actor)
                ->event('guest.updated')
                ->withProperties(['property_id' => $guest->property_id, 'changed' => $changed])
                ->log('Guest updated');

            app(TriggerWebhook::class)(WebhookEvent::GuestUpdated, $guest->property_id, Guest::class, $guest->id);

            if ($syncLinked) {
                ($this->syncLinkedGuests)($actor, $guest, $changed);
            }

            return true;
        });
    }
}
