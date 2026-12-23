<?php

namespace App\Actions\Rates;

use App\Enums\NotificationType;
use App\Enums\PropertyStatus;
use App\Features\MarketCalendar;
use App\Models\MarketDate;
use App\Models\MarketDateReminder;
use App\Models\Property;
use App\Notifications\LocalEventComing;
use App\Services\Staff\PropertyStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;

/**
 * Reminds staff who manage rates of the events that count for their live property, 60 and 14 days before the first day.
 * Only shared calendars that admins turned reminders on for send them. An event added late gets only the reminder it is due now. Each goes out once per property (`market_date_reminders`).
 * A property with the MarketCalendar feature off gets none. Returns how many were sent. See docs/08-rates/05-market-calendar.md#reminders.
 */
class SendMarketDateReminders
{
    /** Shortest first, so a date takes the closest one it has reached. */
    public const array DAYS_BEFORE = [14, 60];

    public function __construct(private PropertyStaff $propertyStaff) {}

    public function __invoke(): int
    {
        $today = today('Asia/Kuala_Lumpur');
        $sent = 0;

        $due = MarketDate::query()
            ->whereHas('calendar', fn (Builder $query): Builder => $query->whereNull('property_id')->where('reminds_hotels', true))
            ->whereDate('starts_on', '>=', $today->toDateString())
            ->whereDate('starts_on', '<=', $today->addDays(max(self::DAYS_BEFORE))->toDateString());

        if (! $due->exists()) {
            return 0;
        }

        Property::query()->where('status', PropertyStatus::Live)->orderBy('id')->each(function (Property $property) use ($due, $today, &$sent): void {
            if (! Feature::for($property)->active(MarketCalendar::class)) {
                return;
            }

            foreach ((clone $due)->shownTo($property)->orderBy('starts_on')->get() as $date) {
                $daysLeft = (int) $today->diffInDays($date->starts_on->shiftTimezone($today->getTimezone()));

                foreach (self::DAYS_BEFORE as $daysBefore) {
                    if ($daysLeft <= $daysBefore) {
                        $sent += $this->remind($property, $date, $daysBefore) ? 1 : 0;

                        break;
                    }
                }
            }
        });

        return $sent;
    }

    private function remind(Property $property, MarketDate $date, int $daysBefore): bool
    {
        // Claim the reminder in one insert, so two runs at once send it once.
        $claimed = MarketDateReminder::query()->insertOrIgnore([
            'market_date_id' => $date->id,
            'property_id' => $property->id,
            'days_before' => $daysBefore,
        ]);

        if ($claimed !== 1) {
            return false;
        }

        Notification::send(
            $this->propertyStaff->withPermission($property->id, (string) NotificationType::LocalEventComing->recipientPermission()),
            LocalEventComing::forDate($property, $date),
        );

        return true;
    }
}
