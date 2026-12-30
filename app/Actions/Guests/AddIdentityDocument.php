<?php

namespace App\Actions\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\User;
use App\Services\Guests\LinkedGuests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AddIdentityDocument
{
    public function __construct(private LinkedGuests $linkedGuests, private SyncLinkedIdentityDocuments $syncLinkedIdentityDocuments) {}

    /**
     * Add an ID document with its optional scans, and copy it without the scans to the linked guests. Returns null when
     * the guest was merged into another guest or anonymized, because those profiles are closed.
     *
     * @param  User|null  $actor  Null when a device (the kiosk) saves the document.
     * @param  IdentityDocumentInputData  $data  The validated document fields, with the number normalized.
     * @param  bool  $syncLinked  False keeps the edit at this property, for a company user in the portal.
     */
    public function __invoke(?User $actor, Guest $guest, IdentityDocumentInputData $data, ?UploadedFile $frontScan = null, ?UploadedFile $backScan = null, bool $syncLinked = true): ?GuestIdentityDocument
    {
        return DB::transaction(function () use ($actor, $guest, $data, $frontScan, $backScan, $syncLinked): ?GuestIdentityDocument {
            $guest = $this->linkedGuests->lock($guest->id);

            if ($guest->merged_into_id !== null || $guest->anonymized_at !== null) {
                return null;
            }

            $document = new GuestIdentityDocument([
                'type' => $data->type,
                'number' => $data->number,
                'issuing_country_code' => $data->issuingCountryCode ?? $data->type->defaultIssuingCountry(),
                'expires_on' => $data->expiresOn,
            ]);
            $document->guest_id = $guest->id;
            $document->save();

            $this->storeScan($document, $frontScan, GuestIdentityDocument::FRONT_SCAN);
            $this->storeScan($document, $backScan, GuestIdentityDocument::BACK_SCAN);

            activity()
                ->performedOn($guest)
                ->causedBy($actor)
                ->event('guest.document_added')
                ->withProperties(['property_id' => $guest->property_id, 'document_id' => $document->id, 'type' => $document->type->value])
                ->log('Guest ID document added');

            if ($syncLinked) {
                ($this->syncLinkedIdentityDocuments)($actor, $guest, $document);
            }

            return $document;
        });
    }

    private function storeScan(GuestIdentityDocument $document, ?UploadedFile $file, string $collection): void
    {
        if ($file !== null) {
            $document->addMedia($file)->toMediaCollection($collection);
        }
    }
}
