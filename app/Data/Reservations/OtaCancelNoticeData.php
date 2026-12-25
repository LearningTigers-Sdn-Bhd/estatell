<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * What the cancel forms say about a booking made on an OTA. `bookingNumber` is the OTA's own number. `isLinked` is
 * true when the booking came through the channel manager, so the OTA's cancellation also arrives here by itself.
 */
class OtaCancelNoticeData extends Data
{
    public function __construct(
        public string $otaName,
        public ?string $bookingNumber,
        public bool $isLinked,
    ) {}
}
