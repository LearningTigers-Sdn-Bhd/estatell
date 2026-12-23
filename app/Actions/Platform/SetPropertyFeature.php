<?php

namespace App\Actions\Platform;

use App\Actions\AiAssistant\StartPropertyAiRules;
use App\Actions\Rates\SendHolidayRates;
use App\Enums\PlatformFeature;
use App\Events\RatesChanged;
use App\Models\Property;
use App\Models\User;
use App\Services\Channels\ChannelAriWindow;
use App\Services\Pos\OpenPosShifts;
use Laravel\Pennant\Feature;

class SetPropertyFeature
{
    public function __construct(
        private OpenPosShifts $openPosShifts,
        private StartPropertyAiRules $startAiRules,
        private SendHolidayRates $sendHolidayRates,
    ) {}

    /**
     * Turn a feature on or off for one property and log the change. Does nothing when the value is unchanged. A feature with
     * parts (`PlatformFeature::choiceOptions()`) also takes the ticked parts in `$providers`: lock providers for Door locks
     * (`ttlock`, `elock`), modes for Transportation (`boat`, `road`). None given means every part. Other features ignore it.
     * Turning the AI assistant on puts a property with no AI rules on the Default template.
     * Dynamic rates change what every night sells at, so the channels get every price again when the hotel's switch is on. So do Holidays and events, when its dynamic rates use holidays.
     * Native POS cannot be turned off while the property has an unclosed register shift (`open_pos_shifts_exist`): the
     * call returns that refusal code and changes nothing. Otherwise it returns null.
     *
     * @param  list<string>|null  $providers
     */
    public function __invoke(User $admin, Property $property, PlatformFeature $feature, bool $active, ?array $providers = null): ?string
    {
        if (! $active && $feature === PlatformFeature::Pos && $this->openPosShifts->exist($property)) {
            return 'open_pos_shifts_exist';
        }

        $features = Feature::for($property);
        $current = $features->value($feature->featureClass());
        $wasActive = $current !== false;

        $options = $feature->choiceOptions();
        $value = $options === null ? true : $this->choiceValue($options, $providers);

        if ($active) {
            if ($current === $value) {
                return null;
            }

            $features->activate($feature->featureClass(), $value);

            if ($feature === PlatformFeature::AiAssistant) {
                ($this->startAiRules)($property);
            }
        } else {
            if (! $wasActive) {
                return null;
            }

            $features->deactivate($feature->featureClass());
        }

        if ($feature === PlatformFeature::DynamicRates && $property->dynamicRateSetting()->where('enabled', true)->exists()) {
            RatesChanged::dispatch($property->id, now()->toDateString(), now()->addDays(ChannelAriWindow::DAYS)->toDateString());
        }

        if ($feature === PlatformFeature::MarketCalendar) {
            ($this->sendHolidayRates)(propertyId: $property->id);
        }

        $event = ! $active ? 'feature.deactivated' : ($wasActive ? 'feature.updated' : 'feature.activated');
        $verb = ! $active ? 'turned off' : ($wasActive ? 'changed' : 'turned on');

        activity()
            ->performedOn($property)
            ->causedBy($admin)
            ->event($event)
            ->withProperties(['feature' => $feature->value] + ($active && $options !== null ? ['providers' => $value] : []))
            ->log("{$feature->label()} {$verb}");

        return null;
    }

    /**
     * The parts to store, in option order, never empty: an unknown or empty choice means every part.
     *
     * @param  list<array{value: string, label: string}>  $options
     * @param  list<string>|null  $providers
     * @return list<string>
     */
    private function choiceValue(array $options, ?array $providers): array
    {
        $values = array_column($options, 'value');
        $chosen = array_values(array_filter($values, fn (string $value): bool => in_array($value, $providers ?? [], true)));

        return $chosen === [] ? $values : $chosen;
    }
}
