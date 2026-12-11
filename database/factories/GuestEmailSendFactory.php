<?php

namespace Database\Factories;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestEmailSend>
 */
class GuestEmailSendFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $to = fake()->unique()->safeEmail();

        return [
            'property_id' => Property::factory(),
            'reservation_id' => null,
            'email' => GuestEmail::BookingConfirmation,
            'recipients' => json_encode(['to' => [$to], 'cc' => [], 'bcc' => []]),
            'recipient' => $to,
            'recipient_count' => 1,
            'from_address' => 'bookings@guests.estatell.com',
            'subject' => fake()->sentence(4),
            'body_html' => '<p>'.fake()->sentence().'</p>',
            'mail_event_id' => null,
            'status' => GuestEmailSendStatus::Sent,
            'error' => null,
            'sent_at' => now(),
        ];
    }

    public function forReservation(Reservation $reservation): static
    {
        return $this->state(['property_id' => $reservation->property_id, 'reservation_id' => $reservation->id]);
    }

    public function to(string $address): static
    {
        return $this->state(['recipients' => json_encode(['to' => [$address], 'cc' => [], 'bcc' => []]), 'recipient' => $address]);
    }

    public function skipped(): static
    {
        return $this->state(['status' => GuestEmailSendStatus::Skipped, 'error' => GuestEmailSendError::AddressRefused]);
    }

    public function linkedTo(MailEvent $event): static
    {
        return $this->state(['mail_event_id' => $event->id, 'status' => GuestEmailSendStatus::Sent]);
    }
}
