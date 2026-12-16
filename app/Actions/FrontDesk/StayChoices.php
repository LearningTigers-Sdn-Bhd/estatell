<?php

namespace App\Actions\FrontDesk;

/**
 * What staff chose in the Change dates form for the activities and dated add-ons the change touches, in place of what
 * the system suggests: move to a date, keep on its date, or cancel (an activity) or remove (an add-on). `overbook`
 * lets an activity move to a date that is full. The plans (`FacilityBookingStayPlan`, `AddOnStayPlan`) take a choice
 * over their own outcome. `StayChoiceCheck` refuses a choice that cannot apply before anything is saved.
 *
 * In a group change each unit runs the plans in turn: a choice applies the first time its booking or add-on comes up
 * and is then settled, so a later unit leaves it alone. See docs/18-front-desk/01-check-in-and-check-out.md.
 */
class StayChoices
{
    public const string MOVE = 'move';

    public const string KEEP = 'keep';

    /** Cancel an activity booking or remove an add-on. */
    public const string DROP = 'drop';

    private bool $checked = false;

    /** @var array<int, true> */
    private array $settledActivities = [];

    /** @var array<int, true> */
    private array $settledAddOns = [];

    /**
     * @param  array<int, array{outcome: string, date: ?string, overbook: bool}>  $activities  By facility booking id.
     * @param  array<int, array{outcome: string, date: ?string}>  $addOns  By unit add-on id.
     */
    public function __construct(
        public readonly array $activities = [],
        public readonly array $addOns = [],
    ) {}

    /**
     * The choices as the form sends them. `cancel` and `remove` both mean drop. Activity rows are left out when the user
     * may not book activities.
     *
     * @param  array<int, array{kind?: string, id?: int|string, outcome?: string, date?: ?string, overbook?: bool|string|int}>  $rows
     */
    public static function fromInput(array $rows, bool $canBookActivities): ?self
    {
        $activities = [];
        $addOns = [];

        foreach ($rows as $row) {
            $outcome = match ($row['outcome'] ?? null) {
                'move' => self::MOVE,
                'keep' => self::KEEP,
                'cancel', 'remove' => self::DROP,
                default => null,
            };
            $id = (int) ($row['id'] ?? 0);

            if ($outcome === null || $id <= 0) {
                continue;
            }

            $date = $outcome === self::MOVE ? ($row['date'] ?? null) : null;

            if (($row['kind'] ?? null) === 'activity' && $canBookActivities) {
                $activities[$id] = ['outcome' => $outcome, 'date' => $date, 'overbook' => filter_var($row['overbook'] ?? false, FILTER_VALIDATE_BOOLEAN)];
            } elseif (($row['kind'] ?? null) === 'add_on') {
                $addOns[$id] = ['outcome' => $outcome, 'date' => $date];
            }
        }

        return $activities === [] && $addOns === [] ? null : new self($activities, $addOns);
    }

    /**
     * @return array{outcome: string, date: ?string, overbook: bool}|null
     */
    public function activity(int $bookingId): ?array
    {
        return isset($this->settledActivities[$bookingId]) ? null : ($this->activities[$bookingId] ?? null);
    }

    /**
     * @return array{outcome: string, date: ?string}|null
     */
    public function addOn(int $addOnId): ?array
    {
        return isset($this->settledAddOns[$addOnId]) ? null : ($this->addOns[$addOnId] ?? null);
    }

    /** Whether `StayChoiceCheck` already passed them, for all the units of a group change. */
    public function isChecked(): bool
    {
        return $this->checked;
    }

    public function markChecked(): void
    {
        $this->checked = true;
    }

    public function isActivitySettled(int $bookingId): bool
    {
        return isset($this->settledActivities[$bookingId]);
    }

    public function isAddOnSettled(int $addOnId): bool
    {
        return isset($this->settledAddOns[$addOnId]);
    }

    public function settleActivity(int $bookingId): void
    {
        $this->settledActivities[$bookingId] = true;
    }

    public function settleAddOn(int $addOnId): void
    {
        $this->settledAddOns[$addOnId] = true;
    }
}
