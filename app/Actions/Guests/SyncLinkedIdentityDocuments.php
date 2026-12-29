<?php

namespace App\Actions\Guests;

use App\Enums\IdentityDocumentType;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\User;
use App\Services\Guests\LinkedGuests;

class SyncLinkedIdentityDocuments
{
    public function __construct(private LinkedGuests $linkedGuests) {}

    /**
     * Copy an added or changed ID document to the linked guests at the other properties. It updates the document that had
     * the same number there, else the oldest one of the same type, else it adds one. Scans are not shared: each property
     * keeps the ones it has.
     *
     * The Action that saved the document calls this in its own transaction, after it locked the guests with
     * `LinkedGuests::lock()`. See docs/11-guests/06-shared-profiles.md#syncing.
     *
     * @param  IdentityDocumentType|null  $previousType  The type before the edit; null for a new document.
     * @param  string|null  $previousNumber  The number before the edit; null for a new document.
     */
    public function __invoke(?User $actor, Guest $guest, GuestIdentityDocument $document, ?IdentityDocumentType $previousType = null, ?string $previousNumber = null): void
    {
        $type = $previousType ?? $document->type;
        $number = $previousNumber ?? $document->number;

        foreach ($this->linkedGuests->of($guest) as $linked) {
            $sameType = $linked->documents()->where('type', $type)->oldest('id')->get();
            $copy = $sameType->firstWhere('number', $number) ?? $sameType->first() ?? new GuestIdentityDocument;
            $isNew = ! $copy->exists;

            $copy->fill([
                'type' => $document->type,
                'number' => $document->number,
                'issuing_country_code' => $document->issuing_country_code,
                'expires_on' => $document->expires_on,
            ]);
            $changed = array_keys($copy->getDirty());

            if ($changed === []) {
                continue;
            }

            $copy->guest_id = $linked->id;
            $copy->save();

            activity()
                ->performedOn($linked)
                ->causedBy($actor)
                ->event($isNew ? 'guest.document_added' : 'guest.document_updated')
                ->withProperties([
                    'property_id' => $linked->property_id,
                    'document_id' => $copy->id,
                    ...($isNew ? ['type' => $copy->type->value] : ['changed' => $changed]),
                    'from_property_id' => $guest->property_id,
                ])
                ->log($isNew ? 'Guest ID document added' : 'Guest ID document updated');
        }
    }
}
