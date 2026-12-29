<?php

namespace App\Actions\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Models\GuestIdentityDocument;
use App\Models\User;
use App\Services\Guests\LinkedGuests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UpdateIdentityDocument
{
    public function __construct(private LinkedGuests $linkedGuests, private SyncLinkedIdentityDocuments $syncLinkedIdentityDocuments) {}

    /**
     * Save the document's fields and scans. A new file replaces the old scan and the old file is deleted.
     * Changed fields are copied to the linked guests; scans are not.
     * Returns false when the guest was merged into another guest or anonymized.
     *
     * @param  User|null  $actor  Null when a device (the kiosk) saves the document.
     * @param  IdentityDocumentInputData  $data  The validated document fields, with the number normalized.
     * @param  list<string>  $removeScans  Scan collections to empty, for example `id_back`.
     * @param  bool  $syncLinked  False keeps the edit at this property, for a company user in the portal.
     */
    public function __invoke(?User $actor, GuestIdentityDocument $document, IdentityDocumentInputData $data, ?UploadedFile $frontScan = null, ?UploadedFile $backScan = null, array $removeScans = [], bool $syncLinked = true): bool
    {
        return DB::transaction(function () use ($actor, $document, $data, $frontScan, $backScan, $removeScans, $syncLinked): bool {
            $guest = $this->linkedGuests->lock($document->guest_id);

            if ($guest->merged_into_id !== null || $guest->anonymized_at !== null) {
                return false;
            }

            $document = GuestIdentityDocument::query()->findOrFail($document->id);
            [$previousType, $previousNumber] = [$document->type, $document->number];
            $document->fill([
                'type' => $data->type,
                'number' => $data->number,
                'issuing_country_code' => $data->issuingCountryCode ?? $data->type->defaultIssuingCountry(),
                'expires_on' => $data->expiresOn,
            ]);
            $changed = array_keys($document->getDirty());
            $document->save();
            $fieldsChanged = $changed !== [];

            foreach ([GuestIdentityDocument::FRONT_SCAN => $frontScan, GuestIdentityDocument::BACK_SCAN => $backScan] as $collection => $file) {
                if ($file !== null) {
                    $document->addMedia($file)->toMediaCollection($collection);
                    $changed[] = $collection;
                } elseif (in_array($collection, $removeScans, true) && $document->hasMedia($collection)) {
                    $document->clearMediaCollection($collection);
                    $changed[] = $collection;
                }
            }

            activity()
                ->performedOn($guest)
                ->causedBy($actor)
                ->event('guest.document_updated')
                ->withProperties(['property_id' => $guest->property_id, 'document_id' => $document->id, 'changed' => $changed])
                ->log('Guest ID document updated');

            if ($fieldsChanged && $syncLinked) {
                ($this->syncLinkedIdentityDocuments)($actor, $guest, $document, $previousType, $previousNumber);
            }

            return true;
        });
    }
}
