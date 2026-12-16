<?php

namespace App\Actions\FrontDesk;

/**
 * What `ShiftAddOnsWithStay` did: how many dated add-ons moved with the stay, and those it left on their date or
 * removed, each as "{item} · {date}".
 */
class AddOnsShifted
{
    /**
     * @param  list<string>  $kept
     * @param  list<string>  $removed
     */
    public function __construct(
        public readonly int $moved = 0,
        public readonly array $kept = [],
        public readonly array $removed = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public function plus(self $other): self
    {
        return new self($this->moved + $other->moved, [...$this->kept, ...$other->kept], [...$this->removed, ...$other->removed]);
    }
}
