<?php

namespace App\Data\Guests;

use App\Models\Guest;
use App\Models\GuestNote;
use Spatie\LaravelData\Data;

/**
 * One note on the guest page. `propertyName` is set for a shared note that was written at another property.
 * Expects the relations that `GuestNotes::of()` loads.
 */
class GuestNoteData extends Data
{
    public function __construct(
        public int $id,
        public string $body,
        public ?string $authorName,
        public string $createdAt,
        public bool $isShared,
        public ?string $propertyName,
    ) {}

    public static function fromModel(GuestNote $note, Guest $guest): self
    {
        return new self(
            id: $note->id,
            body: $note->body,
            authorName: $note->author?->name,
            createdAt: $note->created_at->toIso8601String(),
            isShared: $note->is_shared,
            propertyName: $note->guest_id === $guest->id ? null : $note->guest->property->name,
        );
    }
}
