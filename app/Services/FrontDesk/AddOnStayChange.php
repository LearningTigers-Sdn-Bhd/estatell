<?php

namespace App\Services\FrontDesk;

use App\Models\UnitAddOn;
use Carbon\CarbonImmutable;

/**
 * What a stay date change does to one dated add-on that is not nightly (`AddOnStayPlan`): it moves to `to`, it stays
 * on its date (the moved date is outside the new stay, the old one is not), or it is removed (both are outside).
 */
class AddOnStayChange
{
    public const string MOVE = 'move';

    public const string KEEP = 'keep';

    public const string REMOVE = 'remove';

    public function __construct(
        public readonly UnitAddOn $addOn,
        public readonly string $outcome,
        public readonly ?string $to = null,
    ) {}

    /** "{item} · {date}", the add-on as staff know it. */
    public function label(): string
    {
        return $this->addOn->chargeItem->name.' · '.$this->addOn->service_date?->translatedFormat('j M');
    }

    /** One line for the Change dates preview. */
    public function describe(): string
    {
        return match ($this->outcome) {
            self::MOVE => __(':addOn moves to :date', ['addOn' => $this->label(), 'date' => CarbonImmutable::parse((string) $this->to)->translatedFormat('j M')]),
            self::KEEP => __(':addOn stays on its date: the moved date is outside the new stay', ['addOn' => $this->label()]),
            default => __(':addOn is removed: it is outside the new stay', ['addOn' => $this->label()]),
        };
    }
}
