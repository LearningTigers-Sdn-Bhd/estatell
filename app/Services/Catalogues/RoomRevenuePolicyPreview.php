<?php

namespace App\Services\Catalogues;

use App\Data\Catalogues\RoomRevenuePolicyPreviewData;
use App\Data\Catalogues\RoomRevenuePolicyPreviewLineData;
use App\Data\Catalogues\RoomRevenuePreviewData;
use App\Enums\PolicyChargeMode;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomRevenuePolicyStep;
use App\Models\Tax;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Shows what a policy would charge on a sample stay of three nights at 100.00, with the taxes of its code.
 * The policy does not need to be saved. The sample uses the booked rate, so a Current rate policy shows the same figures.
 */
class RoomRevenuePolicyPreview
{
    public const SAMPLE_AMOUNT = '100.00';

    public const SAMPLE_NIGHTS = 3;

    private const FOREIGN_NATIONALITY = 'SG';

    public function __construct(
        private PolicyChargeCalculator $calculator,
        private TaxCalculator $taxCalculator,
        private RoomRevenueTaxIds $roomRevenueTaxIds,
        private CancellationSteps $cancellationSteps,
    ) {}

    /**
     * @param  list<int>|null  $taxIds  Unsaved tax choice of a policy with its own taxes. Null uses the saved taxes of the policy.
     */
    public function calculate(Property $property, RoomRevenuePolicy $policy, ?array $taxIds = null): RoomRevenuePolicyPreviewData
    {
        $night = Money::of(self::SAMPLE_AMOUNT, $property->settings->currency->getCurrencyCode());
        $taxes = $property->taxes()->whereKey($taxIds ?? $this->roomRevenueTaxIds->forPolicy($property, $policy))->get();

        $lines = array_map(
            fn (array $case): RoomRevenuePolicyPreviewLineData => $this->line($property, $case['policy'], $taxes, $case['label'], $case['free'], $night, $case['nights'] ?? $this->nightsCovered($case['policy']->applies_to)),
            $this->cases($policy),
        );

        return new RoomRevenuePolicyPreviewData(self::SAMPLE_AMOUNT, self::SAMPLE_NIGHTS, $lines);
    }

    /**
     * A Nightly no-show shows a guest who misses one night and a guest who never comes.
     *
     * @return list<array{label: string, policy: RoomRevenuePolicy, free: bool, nights?: int}>
     */
    private function cases(RoomRevenuePolicy $policy): array
    {
        return match ($policy->code) {
            SystemTransactionCode::CancellationRevenue => $this->cancellationCases($policy),
            SystemTransactionCode::NoShowRevenue => $policy->applies_to === PolicyScope::Nightly
                ? [
                    ['label' => __('Guest misses night 1 and arrives on night 2'), 'policy' => $policy, 'free' => false, 'nights' => 1],
                    ['label' => __('Guest does not arrive on any night'), 'policy' => $policy, 'free' => false, 'nights' => self::SAMPLE_NIGHTS],
                ]
                : [['label' => __('Guest does not arrive'), 'policy' => $policy, 'free' => false]],
            SystemTransactionCode::EarlyDepartureRevenue => [['label' => __('Guest leaves after 1 of :nights nights', ['nights' => self::SAMPLE_NIGHTS]), 'policy' => $policy, 'free' => false]],
            default => [['label' => __('Guest checks out late'), 'policy' => $policy, 'free' => false]],
        };
    }

    /**
     * One case per step, at its days, and one on the arrival day when the last step starts earlier.
     *
     * @return list<array{label: string, policy: RoomRevenuePolicy, free: bool}>
     */
    private function cancellationCases(RoomRevenuePolicy $policy): array
    {
        $steps = $this->cancellationSteps->of($policy);

        if ($steps->isEmpty()) {
            return [['label' => __('Cancelled before arrival'), 'policy' => $policy, 'free' => false]];
        }

        $cases = array_values($steps->map(fn (RoomRevenuePolicyStep $step): array => [
            'label' => $this->daysLabel($step->days_before),
            'policy' => $this->cancellationSteps->chargedAt($policy, $step),
            'free' => $this->cancellationSteps->isFree($step),
        ])->all());

        $last = $steps->last();

        if ($last->days_before > 0) {
            $cases[] = [
                'label' => $this->daysLabel(0),
                'policy' => $this->cancellationSteps->chargedAt($policy, $last),
                'free' => $this->cancellationSteps->isFree($last),
            ];
        }

        return $cases;
    }

    private function daysLabel(int $days): string
    {
        return match ($days) {
            0 => __('Cancelled on the arrival day'),
            1 => __('Cancelled 1 day before arrival'),
            default => __('Cancelled :days days before arrival', ['days' => $days]),
        };
    }

    private function nightsCovered(PolicyScope $scope): int
    {
        return match ($scope) {
            PolicyScope::WholeStay => self::SAMPLE_NIGHTS,
            PolicyScope::UnusedNights => self::SAMPLE_NIGHTS - 1,
            PolicyScope::FirstNight, PolicyScope::OneCharge, PolicyScope::Nightly => 1,
        };
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     */
    private function line(Property $property, RoomRevenuePolicy $policy, Collection $taxes, string $label, bool $free, Money $night, int $nights): RoomRevenuePolicyPreviewLineData
    {
        $base = $night->multipliedBy($nights);
        $amount = match (true) {
            $free => Money::zero($base->getCurrency()),
            $policy->applies_to === PolicyScope::Nightly => $this->calculator->amount($policy, $night)->multipliedBy($nights),
            default => $this->calculator->amount($policy, $base),
        };
        $steps = $this->steps($policy, $base, $amount, $free, $nights);

        if ($amount->isZero()) {
            return new RoomRevenuePolicyPreviewLineData($label, true, null, null, null, $steps);
        }

        $local = $this->taxCalculator->calculateWithTaxes($property, $taxes, $amount, '1', $property->country_code);
        $foreign = $this->taxCalculator->calculateWithTaxes($property, $taxes, $amount, '1', self::FOREIGN_NATIONALITY);

        return new RoomRevenuePolicyPreviewLineData(
            $label,
            false,
            (string) $amount->getAmount(),
            $local->isCalculated() ? (string) $local->grossAmount->getAmount() : null,
            $foreign->isCalculated() ? (string) $foreign->grossAmount->getAmount() : null,
            $steps,
            RoomRevenuePreviewData::fromCalculation(['sampleAmount' => $amount, 'localGuest' => $local, 'foreignGuest' => $foreign]),
        );
    }

    /** @return list<string> */
    private function steps(RoomRevenuePolicy $policy, Money $base, Money $amount, bool $freeWindow, int $nights): array
    {
        $currency = $base->getCurrency()->getCurrencyCode();
        $steps = [];

        if ($policy->code === SystemTransactionCode::EarlyDepartureRevenue) {
            $steps[] = __(':booked booked nights − 1 night stayed = :unused unused nights.', ['booked' => self::SAMPLE_NIGHTS, 'unused' => self::SAMPLE_NIGHTS - 1]);
        }

        if ($freeWindow) {
            $steps[] = __('Free at this step: :currency 0.00.', ['currency' => $currency]);
        } elseif ($policy->charge_mode === PolicyChargeMode::Free) {
            $steps[] = __('Free policy: :currency 0.00.', ['currency' => $currency]);
        } elseif ($policy->charge_mode === PolicyChargeMode::FixedAmount && $policy->applies_to === PolicyScope::Nightly) {
            $steps[] = __($nights === 1 ? 'Fixed fee × :nights missed night = :currency :amount.' : 'Fixed fee × :nights missed nights = :currency :amount.', ['nights' => $nights, 'currency' => $currency, 'amount' => (string) $amount->getAmount()]);
        } elseif ($policy->charge_mode === PolicyChargeMode::FixedAmount) {
            $steps[] = __('Fixed fee × 1 charge = :currency :amount.', ['currency' => $currency, 'amount' => (string) $amount->getAmount()]);
        } else {
            $steps[] = __($nights === 1 ? ':nights night × :currency :night = :currency :base.' : ':nights nights × :currency :night = :currency :base.', ['nights' => $nights, 'currency' => $currency, 'night' => self::SAMPLE_AMOUNT, 'base' => (string) $base->getAmount()]);
            $steps[] = __(':currency :base × :percent% = :currency :amount.', ['currency' => $currency, 'base' => (string) $base->getAmount(), 'percent' => $policy->percent, 'amount' => (string) $amount->getAmount()]);
        }

        if ($amount->isZero()) {
            $steps[] = __('No charge, so no taxes are added.');
        }

        return $steps;
    }
}
