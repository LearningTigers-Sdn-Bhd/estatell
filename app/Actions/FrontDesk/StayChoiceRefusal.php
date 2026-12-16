<?php

namespace App\Actions\FrontDesk;

/**
 * Why a staff choice for an activity or add-on cannot apply (`StayChoiceCheck`): the form field it belongs to
 * (`stay_choices.activity_{id}`, `stay_choices.add_on_{id}`, or `stay_choices` when the list changed since the form
 * opened) and the message, which names the booking or add-on.
 */
class StayChoiceRefusal
{
    public const string CODE = 'stay_choice_refused';

    public function __construct(
        public readonly string $field,
        public readonly string $message,
    ) {}

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return [$this->field => $this->message];
    }
}
