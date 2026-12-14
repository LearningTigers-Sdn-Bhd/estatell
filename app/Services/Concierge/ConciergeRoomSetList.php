<?php

namespace App\Services\Concierge;

/**
 * The room sets for a party. `$overLimit` is true when the party needs more rooms than the hotel's limit or the plans
 * allow, so the chat hands over for a group booking instead.
 */
final readonly class ConciergeRoomSetList
{
    /** @param list<ConciergeRoomSet> $sets */
    public function __construct(public array $sets = [], public bool $overLimit = false) {}

    public static function none(): self
    {
        return new self;
    }

    public static function overLimit(): self
    {
        return new self(overLimit: true);
    }
}
