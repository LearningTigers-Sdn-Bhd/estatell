<?php

namespace App\Actions\Packages;

/** What Update price parts did: how many rooms and tours changed, or the refusal message and the one it is about. */
final readonly class PricePartsUpdateResult
{
    public const string REFUSAL_REASON = 'reason';

    public const string REFUSAL_NOTHING = 'nothing_to_update';

    public const string REFUSAL_CHANGED = 'totals_changed';

    private function __construct(public ?string $refusal, public int $updated = 0) {}

    public static function done(int $updated): self
    {
        return new self(null, $updated);
    }

    public static function refused(string $refusal): self
    {
        return new self($refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
