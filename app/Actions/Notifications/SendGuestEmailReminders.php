<?php

namespace App\Actions\Notifications;

use App\Enums\BookingSourceType;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailReminderOutcome;
use App\Enums\GuestEmailSendStatus;
use App\Enums\GuestEmailSkipReason;
use App\Enums\PropertyStatus;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\BookingHold;
use App\Models\GuestEmailReminderRun;
use App\Models\Property;
use App\Models\Reservation;
use App\Notifications\GuestEmailNotification;
use App\Notifications\GuestPaymentReminder;
use App\Notifications\PreArrivalInformation;
use App\Services\BookingEngine\BookingManageLink;
use App\Services\Notifications\BookingEmailValues;
use App\Services\Notifications\GuestEmailText;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends the Payment reminder and Pre-arrival information. `guest-emails:send-reminders` runs it every 15 minutes.
 * For each live property, between 09:00 and 20:00 hotel time, it finds the reservations whose target time (arrival
 * minus the days, at the send time, in hotel time) has passed. It writes a `guest_email_reminder_runs` row first; the
 * unique key stops a second send. Then it checks again and sends through `SendGuestEmail`, or records why it skipped.
 * A switched-off reminder still writes `turned_off` rows, so turning it back on never sends for targets already past.
 * An error on one reservation is reported and the rest carry on; an error before the send is tried again next run.
 * Returns how many emails were sent. See docs/38-guest-emails/05-automatic-emails.md#reminders.
 */
class SendGuestEmailReminders
{
    /** The days before arrival and the hotel time each reminder goes out. */
    private const array SCHEDULE = [
        'payment_reminder' => ['days' => 14, 'at' => '09:00', 'setting' => 'payment_reminder_enabled'],
        'pre_arrival' => ['days' => 2, 'at' => '10:00', 'setting' => 'pre_arrival_enabled'],
    ];

    /** Reminders go out only between these hotel times. A target outside them waits for the start. */
    private const string WINDOW_START = '09:00';

    private const string WINDOW_END = '20:00';

    /** A target older than this is skipped as `too_late`. */
    private const int MAX_DELAY_HOURS = 24;

    /** How far back a run looks, so a target missed by more than a day is recorded as `too_late`. */
    private const int LOOK_BACK_DAYS = 2;

    public function __construct(
        private SendGuestEmail $sendGuestEmail,
        private GuestEmailText $text,
        private BookingEmailValues $values,
        private BookingSummary $bookingSummary,
        private BookingManageLink $manageLink,
    ) {}

    public function __invoke(?CarbonImmutable $now = null): int
    {
        $now ??= now()->toImmutable();
        $sent = 0;

        Property::query()
            ->where('status', PropertyStatus::Live)
            ->with(['settings', 'emailSetting'])
            ->orderBy('id')
            ->each(function (Property $property) use ($now, &$sent): void {
                $sent += $this->forProperty($property, $now);
            });

        return $sent;
    }

    private function forProperty(Property $property, CarbonImmutable $now): int
    {
        $zone = $property->settings->time_zone ?? config('app.timezone');
        $local = $now->setTimezone($zone);

        if ($local->format('H:i') < self::WINDOW_START || $local->format('H:i') >= self::WINDOW_END) {
            return 0;
        }

        $sent = 0;
        foreach ([GuestEmail::PaymentReminder, GuestEmail::PreArrival] as $email) {
            $schedule = self::SCHEDULE[$email->value];
            $enabled = $property->emailSetting->{$schedule['setting']} ?? true;

            foreach ($this->targets($local, $schedule['days'], $schedule['at']) as $arrival => $target) {
                foreach ($this->reservations($property, $email, $arrival, $target) as $reservation) {
                    $sent += $this->remind($property, $reservation, $email, $target, $enabled, $now) ? 1 : 0;
                }
            }
        }

        return $sent;
    }

    /**
     * The target times that have passed in the look-back, by the arrival date they belong to.
     *
     * @return array<string, CarbonImmutable>
     */
    private function targets(CarbonImmutable $local, int $days, string $at): array
    {
        $targets = [];
        for ($back = 0; $back <= self::LOOK_BACK_DAYS; $back++) {
            $target = $local->subDays($back)->setTimeFromTimeString($at);

            if ($target->lessThanOrEqualTo($local)) {
                $targets[$target->addDays($days)->toDateString()] = $target;
            }
        }

        return $targets;
    }

    /**
     * Confirmed reservations whose first stay not yet arrived starts on the date, booked before the target. The Payment
     * reminder leaves out bookings a company pays and OTA bookings, which the OTA collects.
     *
     * @return iterable<Reservation>
     */
    private function reservations(Property $property, GuestEmail $email, string $arrival, CarbonImmutable $target): iterable
    {
        return Reservation::query()
            ->where('property_id', $property->id)
            ->where('status', ReservationStatus::Confirmed)
            ->where('created_at', '<=', $target->setTimezone(config('app.timezone')))
            ->whereHas('units', fn (Builder $units): Builder => $units->where('status', UnitStatus::Confirmed)->where('arrival_date', $arrival))
            ->whereDoesntHave('units', fn (Builder $units): Builder => $units->where('status', UnitStatus::Confirmed)->where('arrival_date', '<', $arrival))
            ->when($email === GuestEmail::PaymentReminder, fn (Builder $query): Builder => $query
                ->whereNull('company_id')
                ->whereHas('bookingSource', fn (Builder $source): Builder => $source->withTrashed()->where('type', '!=', BookingSourceType::Ota)))
            ->orderBy('id')
            ->lazyById(100);
    }

    /**
     * One reservation's error never stops the run. An error before the send removes its run row, so the next run tries
     * again while the target is under a day old. Once the send has started the row stays: a missed reminder is better
     * than a double one.
     */
    private function remind(Property $property, Reservation $reservation, GuestEmail $email, CarbonImmutable $target, bool $enabled, CarbonImmutable $now): bool
    {
        $run = GuestEmailReminderRun::query()->createOrFirst(
            ['reservation_id' => $reservation->id, 'email' => $email, 'target_date' => $target->toDateString()],
            ['property_id' => $property->id, 'ran_at' => $now],
        );

        if (! $run->wasRecentlyCreated) {
            return false;
        }

        try {
            $notification = $this->prepare($property, $reservation, $email, $target, $enabled, $now, $run);
        } catch (Throwable $exception) {
            $run->delete();
            report($exception);

            return false;
        }

        if ($notification === null) {
            return false;
        }

        try {
            $send = ($this->sendGuestEmail)($property->id, $reservation, $email, (string) $reservation->booker->email, $notification);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $refused = $send->status === GuestEmailSendStatus::Skipped;

        $run->update([
            'outcome' => $refused ? GuestEmailReminderOutcome::Skipped : GuestEmailReminderOutcome::Sent,
            'skip_reason' => $refused ? GuestEmailSkipReason::AddressRefused : null,
            'guest_email_send_id' => $send->id,
        ]);

        return ! $refused;
    }

    /**
     * Check again just before sending and build the email, or record why it is skipped and return null.
     */
    private function prepare(Property $property, Reservation $reservation, GuestEmail $email, CarbonImmutable $target, bool $enabled, CarbonImmutable $now, GuestEmailReminderRun $run): ?GuestEmailNotification
    {
        $reservation->refresh()->load('booker');
        $balance = null;
        $skip = match (true) {
            ! $enabled => GuestEmailSkipReason::TurnedOff,
            $target->diffInHours($now) > self::MAX_DELAY_HOURS => GuestEmailSkipReason::TooLate,
            $reservation->status !== ReservationStatus::Confirmed => GuestEmailSkipReason::Cancelled,
            blank($reservation->booker->email) => GuestEmailSkipReason::NoEmail,
            default => null,
        };

        if ($skip === null && $email === GuestEmail::PaymentReminder) {
            $balance = $this->bookingSummary->for($property, $reservation)->balanceDue;
            $skip = $balance === null || BigDecimal::of($balance)->isLessThanOrEqualTo(0) ? GuestEmailSkipReason::Paid : null;
        }

        if ($skip !== null) {
            $run->update(['outcome' => GuestEmailReminderOutcome::Skipped, 'skip_reason' => $skip]);

            return null;
        }

        return $this->notification($property, $reservation, $email, $balance);
    }

    private function notification(Property $property, Reservation $reservation, GuestEmail $email, ?string $balance): GuestEmailNotification
    {
        $hold = BookingHold::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)->first();
        $manageUrl = $hold === null ? null : $this->manageLink->url($hold->setRelation('property', $property));
        $guestName = Str::of((string) $reservation->booker->full_name)->trim()->before(' ')->toString() ?: __('guest');

        $text = $this->text->for($property, $email);
        $values = $this->values->for($property, $reservation, $guestName, $manageUrl, $text['subject'].$text['body']);
        $values['balance'] = $balance === null ? '' : $this->values->money($property, $balance);
        $content = $this->text->compose($text, $values);

        return match ($email) {
            GuestEmail::PaymentReminder => new GuestPaymentReminder($content['subject'], $content['paragraphs'], $property->name, $reservation->reference, $reservation->short_code, $values['arrival'], $values['departure'], $values['balance']),
            default => new PreArrivalInformation($content['subject'], $content['paragraphs'], $property->name, $reservation->reference, $reservation->short_code, $values['arrival'], $values['departure'], $manageUrl),
        };
    }
}
