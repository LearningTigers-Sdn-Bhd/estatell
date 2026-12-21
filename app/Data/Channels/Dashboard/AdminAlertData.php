<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One alert on the admin Activity page.
 */
class AdminAlertData extends Data
{
    public function __construct(
        public int $id,
        public string $propertyCode,
        public string $propertyName,
        public BadgeData $event,
        public ?string $detail,
        public string $createdAt,
        public ?string $resolvedAt,
    ) {}
}
