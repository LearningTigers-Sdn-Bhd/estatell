<?php

namespace App\Actions\FrontDesk;

use Brick\Money\Money;

/**
 * What `ChangeGroupDates` returns: how many units changed dates, how many of them have added nights that could not
 * keep their room or bed, and the sums of the changed units' night amounts before and after, or a refusal code with
 * the unit that caused it, and what the change did to facility bookings and dated add-ons (`stayEffects`). A refusal means nothing was written.
 * A refused staff choice (`stay_choice_refused`) comes with `choiceRefusal`.
 */
class ChangeGroupDatesResult
{
    public const REFUSAL_NO_UNITS = 'no_units_selected';

    public const REFUSAL_SHORTER_IN_HOUSE = 'shorter_in_house';

    private function __construct(
        public readonly ?string $refusal,
        public readonly int $changed = 0,
        public readonly int $unassignedUnits = 0,
        public readonly ?Money $previousTotal = null,
        public readonly ?Money $newTotal = null,
        public readonly ?int $failedUnitId = null,
        public readonly ?string $failedUnit = null,
        public readonly StayChangeEffects $stayEffects = new StayChangeEffects,
        public readonly ?StayChoiceRefusal $choiceRefusal = null,
    ) {}

    public static function done(int $changed, int $unassignedUnits, Money $previousTotal, Money $newTotal, ?StayChangeEffects $stayEffects = null): self
    {
        return new self(null, $changed, $unassignedUnits, $previousTotal, $newTotal, stayEffects: $stayEffects ?? StayChangeEffects::none());
    }

    /**
     * @param  string|null  $unit  The label of the unit that refused, for the message.
     */
    public static function refused(string $refusal, ?int $unitId = null, ?string $unit = null): self
    {
        return new self($refusal, failedUnitId: $unitId, failedUnit: $unit);
    }

    public static function refusedChoice(StayChoiceRefusal $refusal): self
    {
        return new self(StayChoiceRefusal::CODE, choiceRefusal: $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
