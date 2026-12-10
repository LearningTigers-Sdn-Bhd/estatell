<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\SendingHealthData;
use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\PropertyEmailSetting;
use App\Notifications\EmailHealthWarning;
use App\Services\Notifications\SendingHealth;
use App\Services\Staff\PropertyStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Warns staff who manage settings when a live property's guest emails are past a warning line (`SendingHealth`): hard
 * bounces, complaints, a low content score or emails that looked like promotions. At most once a week per property
 * (`property_email_settings.warned_at`). Nothing is paused. `guest-emails:check-health` runs it every hour. Returns how
 * many properties were warned. See docs/38-guest-emails/08-deliverability.md#owner-warning.
 */
class CheckGuestEmailHealth
{
    public const int DAYS_BETWEEN_WARNINGS = 7;

    public function __construct(private SendingHealth $sendingHealth, private PropertyStaff $propertyStaff) {}

    public function __invoke(): int
    {
        $warned = 0;

        Property::query()
            ->where('status', PropertyStatus::Live)
            ->with('emailSetting')
            ->orderBy('id')
            ->each(function (Property $property) use (&$warned): void {
                $warned += $this->check($property) ? 1 : 0;
            });

        return $warned;
    }

    private function check(Property $property): bool
    {
        $since = now()->subDays(self::DAYS_BETWEEN_WARNINGS);

        if ($property->emailSetting?->warned_at?->greaterThan($since)) {
            return false;
        }

        $health = $this->sendingHealth->for($property);

        if (! $health->needsAttention()) {
            return false;
        }

        // Claim this week's warning in one update, so two runs at once send it once.
        $setting = $property->emailSetting()->firstOrCreate();
        $claimed = PropertyEmailSetting::query()
            ->whereKey($setting->getKey())
            ->where(fn (Builder $query): Builder => $query->whereNull('warned_at')->orWhere('warned_at', '<=', $since))
            ->update(['warned_at' => now()]);

        if ($claimed !== 1) {
            return false;
        }

        $message = new EmailHealthWarning($property->code, $property->name, $this->findings($health));
        Notification::send($this->propertyStaff->withPermission($property->id, (string) $message->type->recipientPermission()), $message);

        return true;
    }

    /**
     * One sentence per measure past its warning line.
     *
     * @return list<string>
     */
    private function findings(SendingHealthData $health): array
    {
        $findings = [];

        if ($health->bouncedWarning) {
            $findings[] = __(':percent% of guest emails bounced this week (:bounced of :sent).', ['percent' => $health->bouncedPercent, 'bounced' => $health->bounced, 'sent' => $health->sent])
                .($health->bounceDomains === [] ? '' : ' '.__('Most bounces: :domains.', ['domains' => implode(', ', array_map(fn (array $row): string => "{$row['domain']} ({$row['count']})", $health->bounceDomains))]));
        }

        if ($health->complaintsWarning) {
            $findings[] = trans_choice('{1} 1 guest marked an email as spam this week.|[2,*] :count guests marked an email as spam this week.', $health->complaints, ['count' => $health->complaints]);
        }

        if ($health->contentWarning) {
            $findings[] = __('The content score of your guest emails is :score/10 (:band).', ['score' => $health->contentScore, 'band' => $health->contentBand?->label]);
        }

        foreach ($health->promotions as $promotion) {
            $findings[] = trans_choice('{1} 1 :email email looked like a promotion.|[2,*] :count :email emails looked like promotions.', $promotion['count'], ['count' => $promotion['count'], 'email' => $promotion['label']]);
        }

        return $findings;
    }
}
