<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One OTA booking on the Channel Manager. `error` and `retry` are set on the admin page only.
 */
class BookingRowData extends Data
{
    /**
     * @param  list<BookingRoomData>  $rooms
     * @param  list<BookingRevisionData>  $revisions
     */
    public function __construct(
        public int $id,
        public string $propertyCode,
        public string $propertyName,
        public BadgeData $status,
        public string $channel,
        public string $bookingCode,
        public ?string $guest,
        public ?string $arrival,
        public ?string $departure,
        public ?string $amount,
        public ?string $currency,
        public ?string $collectedBy,
        public ?string $reservationReference,
        public ?string $reservationUrl,
        public string $receivedAt,
        public ?string $error,
        public bool $retry,
        public array $rooms,
        public array $revisions,
    ) {}
}
