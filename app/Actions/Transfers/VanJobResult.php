<?php

namespace App\Actions\Transfers;

use App\Models\TransportRun;

/** What a van job Action did: the job, or why it was refused. The words are in `TransferRefusals`. */
class VanJobResult
{
    public const REFUSAL_DATE_CLOSED = 'date_closed';

    public const REFUSAL_JOB_NOT_FOUND = 'job_not_found';

    public const REFUSAL_JOB_DONE = 'job_done';

    private function __construct(
        public readonly ?string $refusal = null,
        public readonly ?TransportRun $job = null,
    ) {}

    public static function done(?TransportRun $job = null): self
    {
        return new self(job: $job);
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
