<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One property on the admin Channel Manager overview.
 */
class AdminPropertyRowData extends Data
{
    /**
     * @param  list<string>  $live
     */
    public function __construct(
        public string $code,
        public string $name,
        public array $live,
        public int $notFinished,
        public ?string $lastSentAt,
        public BadgeData $status,
    ) {}
}
