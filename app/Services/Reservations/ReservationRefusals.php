<?php

namespace App\Services\Reservations;

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\PostingResult;
use App\Actions\FrontDesk\ChangeGroupDatesResult;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Reservations\AddOnResult;
use App\Actions\Reservations\ArrivalImportResult;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\AttachGuestResult;
use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\GroupAddOnResult;
use App\Actions\Reservations\GroupNightPriceResult;
use App\Actions\Reservations\GroupUpdateResult;
use App\Actions\Reservations\NightPriceResult;
use App\Actions\Reservations\ReservationResult;
use App\Services\Folio\IncomingScheduledCharges;
use App\Services\Packages\InclusionSplit;
use App\Services\Packages\PackagePartyPrice;
use App\Services\Packages\PackageStayDates;
use App\Services\Rates\RateQuote;
use Carbon\CarbonInterface;

/**
 * Turns the refusal codes of the reservation Actions into a message and the form field it belongs to. The reservation
 * page and the booking form share it. A refusal with no matching field uses `form`, a message for the whole form.
 */
class ReservationRefusals
{
    public const string FORM = 'form';

    /**
     * The errors to flash back to a form, keyed by field name. `$detail` is the amount held (`master_has_payments`, as
     * `MYR 1,000.00`), the invoice number (`master_has_ar_invoice`) or the message naming the priced guest ranges
     * (`package_price_missing`).
     *
     * @return array<string, string>
     */
    public function errors(string $code, ?CarbonInterface $date = null, bool $canOverrideRestrictions = false, ?string $detail = null): array
    {
        [$field, $message] = $this->entry($code, $date, $canOverrideRestrictions, $detail);

        return [$field => $message];
    }

    /**
     * The errors to flash back to the Edit group form. `$amount` is the money the Master folio holds, as `MYR 1,000.00`.
     *
     * @return array<string, string>
     */
    public function groupErrors(string $code, ?string $amount = null): array
    {
        return match ($code) {
            GroupUpdateResult::REFUSAL_MASTER_HAS_PAYMENTS => ['billing_mode' => __('The Master folio holds :amount in payments. Refund it before changing the billing mode.', ['amount' => $amount])],
            default => [self::FORM => __('This change was refused.')],
        };
    }

    /**
     * The errors to flash back to the group add-on Dialog. A refusal that depends on the unit (closed, its stay, its
     * dates) is a form error that starts with the unit label, so staff know which room to fix. The others belong to a
     * field, as for one unit.
     *
     * @return array<string, string>
     */
    public function groupAddOnErrors(string $code, ?string $unit = null): array
    {
        $message = match ($code) {
            GroupAddOnResult::REFUSAL_NO_UNITS => __('Pick at least one unit.'),
            AddOnResult::REFUSAL_UNIT_NOT_OPEN => __('This unit is closed, so it cannot change.'),
            AddOnResult::REFUSAL_NIGHTLY_ITEM_FOR_DAY_USE => __('A nightly item cannot be added to a day use unit.'),
            AddOnResult::REFUSAL_SERVICE_DATE_OUTSIDE_STAY => __('The service date is not within this stay.'),
            AddOnResult::REFUSAL_SERVICE_DATE_IN_PAST => __('The date or the nights of this stay are already past.'),
            default => null,
        };

        if ($message === null) {
            return $this->errors($code);
        }

        return [self::FORM => $unit === null ? $message : $unit.': '.$message];
    }

    /**
     * The errors to flash back to a unit action form (cancel, no-show, reinstate, change dates), keyed by field name.
     * A code the form does not know falls back to the shared list.
     *
     * @param  list<string>  $rooms  `UnitStayResult::$rooms`: the rooms named by `balance_not_settled` and
     *                               `folio_receives_scheduled_charges`.
     * @return array<string, string>
     */
    public function unitErrors(string $code, ?CarbonInterface $date = null, bool $canOverrideRestrictions = false, bool $canOverrideCard = false, array $rooms = []): array
    {
        $entry = $this->unitEntry($code, $canOverrideRestrictions, $canOverrideCard, $rooms) ?? $this->entry($code, $date, $canOverrideRestrictions);

        return [$entry[0] => $entry[1]];
    }

    /**
     * The errors of the Swap room Dialog. A refusal of a field it does not have shows on the guest picked.
     *
     * @return array<string, string>
     */
    public function swapErrors(AssignmentResult $result): array
    {
        $message = match ($result->refusal) {
            AssignmentResult::REFUSAL_SWAP_UNIT_NOT_FOUND => __('Choose a guest to swap with.'),
            AssignmentResult::REFUSAL_SWAP_NO_ROOM => __('Each guest needs one room or bed for the rest of the stay before a swap.'),
            AssignmentResult::REFUSAL_SWAP_WHOLE_DORM => __('A bed of a whole dorm booking cannot be swapped.'),
            AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN => __(':place is taken on :date, so these stays cannot swap.', ['place' => $result->place, 'date' => $result->date?->format('d M Y')]),
            AssignmentResult::REFUSAL_UNIT_NOT_OPEN => __('One of the stays is closed, so it cannot change.'),
            AssignmentResult::REFUSAL_DAY_USE_UNIT => __('A day use stay cannot be swapped.'),
            AssignmentResult::REFUSAL_NIGHT_IN_PAST => __('One of the stays has no night left to swap.'),
            AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED => __('The room types differ, and one of them is not sold on the other guest\'s rate plan.'),
            AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED => __('Different room types can swap only before either stay starts.'),
            AssignmentResult::REFUSAL_UNCHANGED => __('Both guests are already in this room.'),
            default => null,
        };

        return $message === null ? $this->unitErrors((string) $result->refusal, $result->date) : ['other_unit_id' => $message];
    }

    /**
     * The errors of the Change price Dialog: a refusal of a field it does not have shows at the top of the form.
     *
     * @return array<string, string>
     */
    public function nightPriceErrors(string $code): array
    {
        $errors = $this->unitErrors($code);
        $field = (string) array_key_first($errors);

        return in_array($field, ['night_ids', 'price', 'reason'], true) ? $errors : [self::FORM => $errors[$field]];
    }

    /**
     * The errors to flash back to the group Change price Dialog. The price and the reason keep their fields; any other
     * refusal is a form error that starts with the unit label, so staff know which room to fix.
     *
     * @return array<string, string>
     */
    public function groupNightPriceErrors(string $code, ?string $unit = null): array
    {
        if ($code === GroupNightPriceResult::REFUSAL_NO_UNITS) {
            return ['unit_ids' => __('Tick at least one unit.')];
        }

        $errors = $this->nightPriceErrors($code);
        $field = (string) array_key_first($errors);

        if (in_array($field, ['price', 'reason'], true)) {
            return $errors;
        }

        return [self::FORM => $unit === null ? $errors[$field] : $unit.': '.$errors[$field]];
    }

    /**
     * The errors to flash back to Change dates for several units. A problem with the dates or the override reason keeps
     * its field; any other refusal is a form error. The message starts with the unit label, so staff know which room to
     * fix, except for an arrival in the past and the override reason, which are the same for every unit.
     *
     * @return array<string, string>
     */
    public function groupDatesErrors(string $code, ?string $unit = null, bool $canOverrideRestrictions = false): array
    {
        if ($code === ChangeGroupDatesResult::REFUSAL_NO_UNITS) {
            return ['unit_ids' => __('Pick at least one unit.')];
        }

        $errors = $this->unitErrors($code, canOverrideRestrictions: $canOverrideRestrictions);
        $field = (string) array_key_first($errors);

        if ($code === UnitStayResult::REFUSAL_ARRIVAL_IN_PAST || $field === 'restriction_override_reason') {
            return $errors;
        }

        return [in_array($field, ['arrival_date', 'departure_date'], true) ? $field : self::FORM => $unit === null ? $errors[$field] : $unit.': '.$errors[$field]];
    }

    /**
     * The message of a refused Change guests: its own codes, else the shared unit and quote messages. `$detail` names the
     * priced guest ranges (`package_price_missing`).
     */
    public function partyMessage(string $code, ?string $detail = null): string
    {
        return match ($code) {
            UnitPartyChangePreview::REFUSAL_UNIT_NOT_OPEN => __('Only a confirmed or checked-in room can change its guests.'),
            UnitPartyChangePreview::REFUSAL_DAY_USE => __('A day use booking keeps its guests. Cancel it and book again.'),
            UnitPartyChangePreview::REFUSAL_BED_UNIT => __('A bed takes one guest. Add or remove beds instead.'),
            UnitPartyChangePreview::REFUSAL_TOO_MANY_GUESTS => __('This room type takes fewer guests.'),
            UnitPartyChangePreview::REFUSAL_NOTHING_CHANGED => __('The guests are the same as now.'),
            PackagePartyPrice::REFUSAL_NIGHTS_CHARGED => __('Every package night is charged. Post the difference as a charge on the folio.'),
            RateQuote::REFUSAL_PACKAGE_PRICE_MISSING => $detail ?? __('The package has no price for this party. Check its pax tiers in Settings › Rate plans.'),
            RateQuote::REFUSAL_PACKAGE_MIN_GUESTS => __('This room type needs more guests for this package price.'),
            default => (string) array_values($this->unitErrors($code))[0],
        };
    }

    /**
     * The message alone, for a toast or a preview. `$rooms` carries the same details as `unitErrors()`.
     *
     * @param  list<string>  $rooms
     */
    public function message(string $code, ?CarbonInterface $date = null, array $rooms = []): string
    {
        return ($this->unitEntry($code, false, false, $rooms) ?? $this->entry($code, $date, false))[1];
    }

    /**
     * @param  list<string>  $rooms
     * @return array{0: string, 1: string}|null
     */
    private function unitEntry(string $code, bool $canOverrideRestrictions, bool $canOverrideCard = false, array $rooms = []): ?array
    {
        return match ($code) {
            UnitStayResult::REFUSAL_INVALID_STATUS => [self::FORM, __('This unit cannot do that in its current status.')],
            UnitStayResult::REFUSAL_NOT_SAME_DAY => [self::FORM, __('Only an overnight unit that arrived on the business date can check out as day use.')],
            UnitStayResult::REFUSAL_PAST_MIDNIGHT => [self::FORM, __('The guest stayed past midnight, so this is a night. Use normal or early check-out.')],
            UnitStayResult::REFUSAL_BED_UNIT => [self::FORM, __('A dorm bed cannot check out as day use. Use Undo check-in or check out on the departure date.')],
            UnitStayResult::REFUSAL_HOURS_INVALID => ['end', __('Choose an end time after the start on the business date.')],
            UnitStayResult::REFUSAL_START_TIME_INVALID => ['start', __('Choose a start time before 23:00 on the business date.')],
            UnitStayResult::REFUSAL_AMOUNT_REQUIRED => ['amount', __('Enter an amount of 0 or more for this day use.')],
            UnitStayResult::REFUSAL_NO_BUSINESS_DATE => [self::FORM, __('This property has no open business date yet.')],
            UnitStayResult::REFUSAL_STAY_ENDED => [self::FORM, __('The stay has ended.')],
            UnitStayResult::REFUSAL_ARRIVED_AT_IN_FUTURE => ['arrived_at', __('The arrival time cannot be later than now.')],
            UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED => [self::FORM, __('The guest cannot check in before the arrival date.')],
            UnitStayResult::REFUSAL_NO_ROOM_ASSIGNED => [self::FORM, __('Assign a room or bed for tonight before checking in.')],
            UnitStayResult::REFUSAL_CARD_MISSING => [self::FORM, $canOverrideCard
                ? __('A registration card is not signed. Sign it, or tick Check in without a card.')
                : __('A registration card is not signed. Sign it first, or ask someone who may check in without a card.')],
            UnitStayResult::REFUSAL_NATIONALITY_REQUIRED => ['nationality_code', __('A tax depends on nationality. Choose the guest\'s nationality.')],
            UnitStayResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => ['credit_override_reason', __('This company is over its credit limit.')],
            UnitStayResult::REFUSAL_BEFORE_DEPARTURE_DATE => [self::FORM, __('The guest cannot check out before the departure date. Change the dates first.')],
            UnitStayResult::REFUSAL_BALANCE_NOT_SETTLED => [self::FORM, $rooms === []
                ? __('The unit folio is not settled. Collect the balance or refund the deposit first.')
                : __('The unit folio is not settled. It holds :amounts. Collect it, or move those charges first.', ['amounts' => implode(', ', $rooms)])],
            UnitStayResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES => [self::FORM, IncomingScheduledCharges::message($rooms)],
            UnitStayResult::REFUSAL_ARRIVED_TODAY => [self::FORM, __('This unit arrived today, so there is no night to remove. It can check out on its departure date. If it checked in by mistake, use Undo check-in.')],
            UnitStayResult::REFUSAL_NIGHT_AUDIT_PENDING => [self::FORM, __('The night audit for :date has not run. Run it first, so the night of :date is charged.', ['date' => $rooms[0] ?? ''])],
            UnitStayResult::REFUSAL_UNDO_TOO_LATE => [self::FORM, __('The business date has changed since this was done, so it cannot be undone.')],
            UnitStayResult::REFUSAL_ROOM_TAKEN => [self::FORM, __('Another guest holds this room tonight, so the check-out cannot be undone.')],
            FolioStatusResult::REFUSAL_HAS_AR_INVOICE => [self::FORM, __('A folio of this unit was settled to the city ledger, so the check-out cannot be undone. Issue a credit note on its AR invoice instead.')],
            FolioStatusResult::REFUSAL_HAS_E_INVOICE => [self::FORM, __('A folio of this unit is on an e-invoice sent to LHDN, so the check-out cannot be undone. Post a late charge on a new folio instead.')],
            UnitStayResult::REFUSAL_NIGHT_POSTED => [self::FORM, __('A night or day use block is already posted for this unit, so the check-in cannot be undone.')],
            UnitStayResult::REFUSAL_LEFT_YESTERDAY_UNAVAILABLE => [self::FORM, __('The night of yesterday is already charged or the night audit has run, so the guest cannot be checked out for yesterday. Check them out today.')],
            UnitStayResult::REFUSAL_NOT_EARLY => [self::FORM, __('The departure date is today or past, so check out the normal way.')],
            UnitStayResult::REFUSAL_NOT_DEPARTURE_DATE => [self::FORM, __('A late check-out is only for the departure date.')],
            UnitStayResult::REFUSAL_TIME_NOT_LATER => ['new_time', __('Choose a time later than the current departure time.')],
            'refund_exceeds_payment' => ['refund_amount', __('The refund is more than the deposit held.')],
            UnitStayResult::REFUSAL_DAMAGE_NOT_ALLOWED => ['damage_amount', __('The Damage charge item is turned off. Turn it on in Charge items first.')],
            UnitStayResult::REFUSAL_DAMAGE_PRICE_FIXED => ['damage_amount', __('The Damage charge item has a fixed price. Enter that price, or allow price changes on the item.')],
            'method_not_available' => ['payment_method_id', __('This payment method is not available.')],
            'reference_required' => ['reference', __('This payment method needs a reference.')],
            'folio_not_open' => [self::FORM, __('The unit folio is closed, so it cannot change.')],
            PostingResult::REFUSAL_UNIT_NOT_POSTABLE => [self::FORM, __('A charge cannot be posted to this unit. Check that the guest is checked in and that you still have access to this property.')],
            PostingResult::REFUSAL_CHARGE_NOT_FOUND => [self::FORM, __('A charge of this unit is not available. Turn it on in Charge items first.')],
            PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED => [self::FORM, __('The price of an add-on no longer matches its charge item. Remove the add-on and add it again.')],
            PostingResult::REFUSAL_FOLIO_SETTLED => [self::FORM, __('A folio of these nights is settled to the city ledger, so it cannot change. Issue a credit note on its AR invoice instead.')],
            NightPriceResult::REFUSAL_NIGHTS_INVALID => ['night_ids', __('Tick at least one night of this unit.')],
            NightPriceResult::REFUSAL_PRICE_INVALID => ['price', __('Enter a valid price, numbers only, e.g. 220.50.')],
            InclusionSplit::REFUSAL_EXCEEDS_NIGHT_AMOUNT => ['price', __('The price is less than the inclusions of the night.')],
            UnitStayResult::REFUSAL_REASON_REQUIRED => ['reason', __('Enter a reason.')],
            UnitStayResult::REFUSAL_FEE_CHANGED => ['expected_fee', __('The fee changed while this form was open. Check the new amount and confirm again.')],
            UnitStayResult::REFUSAL_POLICY_NOT_FOUND => [self::FORM, __('The policy for this fee is missing. Check Room revenue in settings.')],
            UnitStayResult::REFUSAL_NOT_AVAILABLE => [self::FORM, count($rooms) === 2
                ? __('Room :room is booked by another guest for :date. Move one of them first.', ['room' => $rooms[0], 'date' => $rooms[1]])
                : __('No unit of this room type is free for these dates.')],
            UnitStayResult::REFUSAL_NOT_OVERDUE => [self::FORM, __('This guest was not due to leave yesterday.')],
            UnitStayResult::REFUSAL_INVALID_STAY => ['departure_date', __('Departure must be after arrival.')],
            UnitStayResult::REFUSAL_DATES_UNCHANGED => ['departure_date', __('The dates are the same as now.')],
            ChangeGroupDatesResult::REFUSAL_SHORTER_IN_HOUSE => [self::FORM, __('Checked-in guests can only stay longer here. To leave earlier, change one unit at a time, because a fee can apply.')],
            UnitStayResult::REFUSAL_ARRIVAL_LOCKED => ['arrival_date', __('Arrival cannot change once the guest is in the house.')],
            UnitStayResult::REFUSAL_ARRIVAL_IN_PAST => ['arrival_date', __('Arrival cannot be before the business date.')],
            UnitStayResult::REFUSAL_DEPARTURE_IN_PAST => ['departure_date', __('Departure cannot be before the business date.')],
            UnitStayResult::REFUSAL_ENDED_BEFORE_TODAY => ['departure_date', __('This stay ended before the business date. Enter it as a Past stay instead.')],
            UnitStayResult::REFUSAL_PACKAGE_PLAN => [self::FORM, __('A package plan sells a fixed number of nights, so its dates cannot change here.')],
            PackageStayDates::REFUSAL_EXTRA_PLAN_MISSING => [self::FORM, __('Nights beyond the package need an Extra nights plan for this room type. Set one on the package in Settings › Rate plans.')],
            UnitStayResult::REFUSAL_DAY_USE_UNIT => [self::FORM, __('A day use has one date and fixed hours, so its dates cannot change.')],
            UnitStayResult::REFUSAL_RESTRICTED => $canOverrideRestrictions
                ? ['restriction_override_reason', __('The new nights break a rate restriction. Enter a reason to change the dates anyway.')]
                : [self::FORM, __('The new nights break a rate restriction, for example a minimum stay. Ask someone who may book past restrictions.')],
            default => null,
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function entry(string $code, ?CarbonInterface $date, bool $canOverrideRestrictions, ?string $detail = null): array
    {
        $day = $date?->format('d M Y') ?? '';

        return match ($code) {
            ArrivalImportResult::REFUSAL_HAS_PROBLEMS => [self::FORM, __('Some rows have problems. Fix the file and upload it again.')],
            ArrivalImportResult::REFUSAL_NOTHING_TO_IMPORT => [self::FORM, __('Nothing to import: every row is skipped or already imported.')],
            ArrivalImportResult::REFUSAL_NO_OLD_SYSTEM_METHOD => [self::FORM, __('This property has no Old system payment method, so deposits cannot be recorded.')],
            ReservationResult::REFUSAL_RESERVATION_CLOSED => [self::FORM, __('This reservation is closed, so it cannot change.')],
            ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE => ['booking_source_id', __('This booking source is not available. Pick another.')],
            ReservationResult::REFUSAL_BOOKING_SOURCE_LOCKED => ['booking_source_id', __('The source of an online or channel manager booking cannot change.')],
            ReservationResult::REFUSAL_EXTERNAL_REFERENCE_LOCKED => ['external_reference', __('This reference came from the channel manager, so it cannot change.')],
            ReservationResult::REFUSAL_COMPANY_LOCKED => ['company_id', __('This reservation is closed, so its company cannot change.')],
            ReservationResult::REFUSAL_COMPANY_REQUIRED => ['company_id', __('Select the company.')],
            ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE => ['company_id', __('This company is not available. Pick an active company.')],
            ReservationResult::REFUSAL_SALES_PERSON_NOT_AVAILABLE => ['sales_person_id', __('This staff member is not available. Pick an active staff member.')],
            ReservationResult::REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE => ['market_segment_id', __('This market segment is not available. Pick an active segment.')],
            ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND => ['whole_room_id', __('Pick a dorm of this room type.')],
            ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE => ['whole_room_id', __('A whole dorm can be booked only when every bed is free on every night. Pick another dorm or other dates.')],
            ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY => ['rate_plan_id', __('This rate plan is for certain companies only. Pick one of them on the reservation first.')],
            ReservationResult::REFUSAL_COMPANY_PLAN_CONFLICT => ['company_id', __('Units use plans only the old company can book.')],
            ReservationResult::REFUSAL_COMPANY_TRIP_CONFLICT => ['company_id', __('A stay or day trip of this trip at another lodge uses a rate only the old company can book. Cancel it first.')],
            ReservationResult::REFUSAL_ROOMS_BELOW_MIN => ['rate_plan_id', __('This rate needs more rooms in one booking. Pick another rate.')],
            ReservationResult::REFUSAL_ROOMS_ABOVE_MAX => ['rate_plan_id', __('This rate is for fewer rooms in one booking. Pick the group rate.')],
            ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => ['credit_override_reason', __('This company is over its credit limit.')],
            ReservationResult::REFUSAL_MASTER_HAS_PAYMENTS => ['company_id', __('Refund the :amount payment on the Master folio first, then change the company.', ['amount' => $detail])],
            ReservationResult::REFUSAL_MASTER_HAS_AR_INVOICE => ['company_id', __('Void invoice :number first, then change the company.', ['number' => $detail])],
            ReservationResult::REFUSAL_UNITS_REQUIRED => [self::FORM, __('Add at least one room or bed.')],
            ReservationResult::REFUSAL_BOOKER_NOT_FOUND => ['guest_id', __('The booker is not one of this property\'s guests.')],
            ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND => ['room_type_id', __('This room type is not for sale.')],
            ReservationResult::REFUSAL_RATE_PLAN_CHANGED => ['rate_plan_id', __('The rate plan changed while you were booking. Check the price and try again.')],
            ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED => ['rate_plan_id', __('This rate plan is not sold for the room type.')],
            ReservationResult::REFUSAL_INVALID_STAY => ['departure_date', __('Departure must be after arrival.')],
            ReservationResult::REFUSAL_ARRIVAL_IN_PAST => ['arrival_date', __('Arrival cannot be before today.')],
            ReservationResult::REFUSAL_ADULTS_REQUIRED => ['adults', __('At least one adult is required.')],
            ReservationResult::REFUSAL_CHILD_AGE_INVALID => ['child_ages', __('A child age must be from 0 to 17.')],
            ReservationResult::REFUSAL_DISCOUNT_NOT_ALLOWED => [self::FORM, __('This discount cannot be used on rooms.')],
            ReservationResult::REFUSAL_RESTRICTED => $canOverrideRestrictions
                ? ['restriction_override_reason', __('This stay breaks a rate restriction. Enter a reason to book it anyway.')]
                : [self::FORM, __('This stay breaks a rate restriction, for example a minimum stay. Ask someone who may book past restrictions.')],
            ReservationResult::REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED => [self::FORM, __('You may not book past rate restrictions.')],
            ReservationResult::REFUSAL_NOT_AVAILABLE => ['room_type_id', $day === '' ? __('No unit is available for these dates.') : __('No unit is available on :date.', ['date' => $day])],
            ReservationResult::REFUSAL_OVERRIDE_REASON_REQUIRED => ['override_reason', __('Enter a reason for the price override.')],
            ReservationResult::REFUSAL_AMOUNT_REQUIRED => ['override_total', __('Enter an amount of 0 or more for this day use.')],
            ReservationResult::REFUSAL_OVERRIDE_INVALID => ['override_total', __('Enter an amount such as 840.00.')],
            ReservationResult::REFUSAL_STAY_TYPE_MISMATCH => [self::FORM, __('This reservation is all overnight or all day use. Start a new booking for the other kind.')],
            ReservationResult::REFUSAL_STAY_TYPES_MIXED => [self::FORM, __('A booking is all overnight or all day use. Book the other kind separately.')],
            ReservationResult::REFUSAL_DAY_USE_NOT_FOR_CHANNEL => [self::FORM, __('Day use is sold at the front desk only.')],
            ReservationResult::REFUSAL_OUTSIDE_SOLD_BETWEEN => ['start_time', __('The block must start and end inside the hours this plan is sold.')],
            ReservationResult::REFUSAL_START_TIME_INVALID => ['start_time', __('Start on the hour or the half hour, and end on the same day.')],
            ReservationResult::REFUSAL_ROOM_REQUIRED => ['room_id', __('Choose a room. Day use is sold by room.')],
            RateQuote::REFUSAL_PLAN_NOT_DAY_USE => ['rate_plan_id', __('Pick a day use plan for a day use booking.')],
            RateQuote::REFUSAL_NO_HOUR_PRICE => ['hours', __('No price is set for this number of hours on this date.')],
            RateQuote::REFUSAL_HOURS_NOT_SOLD => ['hours', __('This plan does not sell that number of hours.')],
            AddOnResult::REFUSAL_NIGHTLY_ITEM_FOR_DAY_USE => ['charge_item_id', __('A nightly item cannot be added to a day use unit.')],
            AssignmentResult::REFUSAL_DAY_USE_UNIT => [self::FORM, __('The room of a day use unit is chosen at booking.')],
            RateQuote::REFUSAL_PLAN_NOT_NIGHTLY => ['rate_plan_id', __('This is a day use plan. It cannot be booked for nights.')],
            RateQuote::REFUSAL_PLAN_ARCHIVED => ['rate_plan_id', __('This rate plan is archived.')],
            RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD => ['room_type_id', __('This room type is not sold on this rate plan.')],
            RateQuote::REFUSAL_STAY_LENGTH_MISMATCH => ['departure_date', __('This package sells a fixed number of nights.')],
            RateQuote::REFUSAL_RATE_MISSING => [self::FORM, $day === '' ? __('No rate is set for these dates.') : __('No rate is set for :date.', ['date' => $day])],
            RateQuote::REFUSAL_PACKAGE_PRICE_MISSING => [self::FORM, $detail ?? __('The package has no price for these dates.')],
            RateQuote::REFUSAL_PACKAGE_MIN_GUESTS => ['adults', __('This room type needs more guests for this package price.')],
            RateQuote::REFUSAL_PACKAGE_BELOW_INCLUSIONS => [self::FORM, __('The package price is less than its inclusions.')],
            RateQuote::REFUSAL_PACKAGE_BELOW_PARTS => [self::FORM, __('The price parts and inclusions of the package add up to more than its price. Check them in Pricing rules.')],
            RateQuote::REFUSAL_RATE_BELOW_INCLUSIONS => [self::FORM, $day === '' ? __('The rate is less than its inclusions.') : __('The rate on :date is less than its inclusions.', ['date' => $day])],
            RateQuote::REFUSAL_CHILD_PRICE_MISSING => ['child_ages', __('No child price is set for these ages.')],
            RateQuote::REFUSAL_BEDS_REQUIRED => [self::FORM, __('At least one bed is required.')],
            AttachGuestResult::REFUSAL_GUEST_NOT_FOUND => ['guest_id', __('This guest cannot be found.')],
            AttachGuestResult::REFUSAL_ALREADY_ATTACHED => ['guest_id', __('This guest already stays in this unit.')],
            AttachGuestResult::REFUSAL_BED_UNIT_FULL => [self::FORM, __('A bed unit holds one guest.')],
            AttachGuestResult::REFUSAL_UNIT_FULL => [self::FORM, __('This unit is full. Raise its adults or children first.')],
            AttachGuestResult::REFUSAL_HAS_REGISTRATION_CARD => [self::FORM, __('This guest has a registration card on this unit, so they cannot be changed.')],
            AddOnResult::REFUSAL_UNIT_NOT_OPEN => [self::FORM, __('This unit is closed, so it cannot change.')],
            AddOnResult::REFUSAL_CHARGE_ITEM_NOT_FOUND => ['charge_item_id', __('This charge item is not available.')],
            AddOnResult::REFUSAL_SERVICE_DATE_OUTSIDE_STAY => ['service_date', __('The service date must be within the stay.')],
            AddOnResult::REFUSAL_SERVICE_DATE_IN_PAST => ['service_date', __('The service date cannot be before today.')],
            AddOnResult::REFUSAL_QUANTITY_INVALID => ['quantity', __('Enter a quantity from 1 to 999.')],
            AddOnResult::REFUSAL_AMOUNT_INVALID => ['unit_amount', __('Enter an amount such as 25.00.')],
            AddOnResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED => ['unit_amount', __('This item does not allow a different amount.')],
            AssignmentResult::REFUSAL_REASON_REQUIRED => ['reason', __('Enter a reason.')],
            AssignmentResult::REFUSAL_NIGHT_INVALID => ['from_night', __('Choose a night inside the stay.')],
            AssignmentResult::REFUSAL_NIGHT_IN_PAST => ['from_night', __('A move cannot start before the business date.')],
            AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED => [self::FORM, __('This room type is not sold on the unit\'s rate plan.')],
            AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED => ['from_night', __('A move to another room type must start on the arrival night.')],
            AssignmentResult::REFUSAL_UNCHANGED => [self::FORM, __('The unit is already there from this night.')],
            AssignmentResult::REFUSAL_ROOM_NOT_FOUND => ['room_id', __('This room cannot be picked.')],
            AssignmentResult::REFUSAL_BED_NOT_FOUND => ['bed_id', __('This bed cannot be picked.')],
            AssignmentResult::REFUSAL_ROOM_NOT_FREE => ['room_id', $day === '' ? __('This room is not free for the stay.') : __('This room is not free on :date.', ['date' => $day])],
            AssignmentResult::REFUSAL_BED_NOT_FREE => ['bed_id', $day === '' ? __('This bed is not free for the stay.') : __('This bed is not free on :date.', ['date' => $day])],
            BookingResult::REFUSAL_BOOKER_REQUIRED => ['guest_id', __('Choose the booker.')],
            BookingResult::REFUSAL_GUEST_NAME_REQUIRED => ['full_name', __('Enter the guest\'s name or pick an existing guest.')],
            BookingResult::REFUSAL_UNIT_NOT_FOUND => [self::FORM, __('This unit is not on the booking.')],
            BookingResult::REFUSAL_REASON_REQUIRED => ['reason', __('Enter a reason.')],
            BookingResult::REFUSAL_NIGHT_AUDIT_PENDING => [self::FORM, __('Run the night audit first.')],
            BookingResult::REFUSAL_PAST_STAY_NIGHTS_ONLY => [self::FORM, __('A migrated or old stay is for nights. Day use cannot be entered here.')],
            BookingResult::REFUSAL_PAST_DAY_USE_CHECKED_OUT_ONLY => [self::FORM, __('A past day use has ended. Save it as already checked out.')],
            BookingResult::REFUSAL_ARRIVAL_NOT_PAST => ['arrival_date', __('The stay starts today or later. Use New booking or Walk-in.')],
            BookingResult::REFUSAL_ARRIVAL_BEFORE_GO_LIVE => ['arrival_date', __('A day use cannot be before your go-live date.')],
            BookingResult::REFUSAL_ARRIVAL_NOT_BEFORE_GO_LIVE => ['arrival_date', __('Use Past stay for a stay that began after go-live.')],
            BookingResult::REFUSAL_MIGRATION_WINDOW_CLOSED => [self::FORM, __('The migration window is closed, so a stay cannot be brought in from the old system.')],
            PostingResult::REFUSAL_OPENING_AMOUNT_INVALID => ['opening_amount', __('Enter an amount such as 1,080.00. A minus amount is a credit.')],
            BookingResult::REFUSAL_DEPARTURE_AFTER_TODAY => ['departure_date', __('The guest has left, so departure cannot be after today. Choose Still in house.')],
            BookingResult::REFUSAL_DEPARTURE_BEFORE_GO_LIVE => ['departure_date', __('The guest left before go-live. Use Old stay.')],
            BookingResult::REFUSAL_DEPARTURE_NOT_BEFORE_GO_LIVE => ['departure_date', __('This stay ends on or after go-live. Use Migrated stay.')],
            BookingResult::REFUSAL_DEPARTURE_NOT_AFTER_TODAY => ['departure_date', __('The guest is still in the house, so departure must be after today.')],
            default => $this->unitEntry($code, $canOverrideRestrictions) ?? [self::FORM, __('This change was refused.')],
        };
    }
}
