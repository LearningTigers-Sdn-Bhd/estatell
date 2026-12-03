<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Models\Reservation;
use App\Models\ReservationConfirmationLetter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationConfirmationLetter>
 */
class ReservationConfirmationLetterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'property_id' => fn (array $attributes): int => Reservation::query()->findOrFail((int) $attributes['reservation_id'])->property_id,
            'locale' => Locale::English,
            'body' => "Dear {{guest_name}},\n\n{{booking_details}}\n\nSee you soon.",
            'updated_by' => User::factory(),
        ];
    }
}
