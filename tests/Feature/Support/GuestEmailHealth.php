<?php

use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use App\Models\Property;

/**
 * Guest emails sent by the property, each linked to a mail log row with the given delivery status.
 *
 * @param  array<string, mixed>  $send
 * @param  array<string, mixed>  $event
 */
function healthSends(Property $property, int $count, array $send = [], array $event = []): void
{
    for ($i = 0; $i < $count; $i++) {
        $mail = MailEvent::factory()->create(['property_id' => $property->id, 'status' => MailStatus::Delivered, ...$event]);
        GuestEmailSend::factory()->linkedTo($mail)->create(['property_id' => $property->id, ...$send]);
    }
}
