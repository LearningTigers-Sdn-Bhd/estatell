<?php

namespace App\Actions\Transportation;

/**
 * What `SetTransportLegs` returns: done, or the first refusal with the unit it belongs to and that unit's label. A
 * refusal writes and logs nothing, because every change of the batch is rolled back. `postedChargeKept` is true when any
 * changed leg kept a posted charge row.
 */
class TransportLegsResult
{
    private function __construct(
        public readonly ?string $refusal = null,
        public readonly ?int $unitId = null,
        public readonly ?string $unitLabel = null,
        public readonly bool $postedChargeKept = false,
        public readonly ?string $detail = null,
    ) {}

    public static function done(bool $postedChargeKept = false): self
    {
        return new self(postedChargeKept: $postedChargeKept);
    }

    public static function refused(string $refusal, int $unitId, string $unitLabel, ?string $detail = null): self
    {
        return new self($refusal, $unitId, $unitLabel, detail: $detail);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
