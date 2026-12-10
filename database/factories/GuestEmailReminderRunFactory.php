<?php

namespace Database\Factories;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailReminderOutcome;
use App\Models\GuestEmailReminderRun;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestEmailReminderRun>
 */
class GuestEmailReminderRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'property_id' => fn (array $attributes): int => Reservation::query()->findOrFail((int) $attributes['reservation_id'])->property_id,
            'email' => GuestEmail::PreArrival,
            'target_date' => '2026-10-14',
            'outcome' => GuestEmailReminderOutcome::Sent,
            'ran_at' => now(),
        ];
    }
}
