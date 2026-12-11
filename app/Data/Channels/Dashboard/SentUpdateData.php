<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One update on the Activity page. `error`, `taskId` and `attempts` are null on the hotel's page.
 */
class SentUpdateData extends Data
{
    public function __construct(
        public int $id,
        public string $propertyCode,
        public string $propertyName,
        public string $what,
        public string $roomType,
        public ?string $ratePlan,
        public string $dateFrom,
        public string $dateTo,
        public BadgeData $status,
        public string $at,
        public ?string $error,
        public ?string $taskId,
        public ?int $attempts,
    ) {}
}
