<?php

namespace App\Models;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailReminderOutcome;
use App\Enums\GuestEmailSkipReason;
use Carbon\CarbonImmutable;
use Database\Factories\GuestEmailReminderRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reminder for one target date of a reservation. The row is written before the reminder is sent; its unique key
 * stops a second send. See docs/38-guest-emails/05-automatic-emails.md#storage.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_id
 * @property GuestEmail $email
 * @property CarbonImmutable $target_date
 * @property GuestEmailReminderOutcome|null $outcome Empty while the run is still going.
 * @property GuestEmailSkipReason|null $skip_reason
 * @property int|null $guest_email_send_id
 * @property CarbonImmutable $ran_at
 */
#[Fillable(['property_id', 'reservation_id', 'email', 'target_date', 'outcome', 'skip_reason', 'guest_email_send_id', 'ran_at'])]
class GuestEmailReminderRun extends Model
{
    /** @use HasFactory<GuestEmailReminderRunFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email' => GuestEmail::class,
            'target_date' => 'immutable_date',
            'outcome' => GuestEmailReminderOutcome::class,
            'skip_reason' => GuestEmailSkipReason::class,
            'ran_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<GuestEmailSend, $this> */
    public function guestEmailSend(): BelongsTo
    {
        return $this->belongsTo(GuestEmailSend::class);
    }
}
