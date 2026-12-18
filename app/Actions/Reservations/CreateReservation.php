<?php

namespace App\Actions\Reservations;

use App\Actions\CityLedger\RecordCreditOverride;
use App\Actions\Folio\SyncRoutingRules;
use App\Actions\Webhooks\TriggerWebhook;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\CompanyStatus;
use App\Enums\DocumentType;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\WebhookEvent;
use App\Models\Bed;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Availability\FreeUnits;
use App\Services\CityLedger\CreditCheck;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Rates\QuoteParty;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\ReservationShortCode;
use App\Services\Reservations\SalesPeople;
use App\Services\Reservations\StayChargeTotal;
use Brick\Money\Money;
use Brick\Money\SplitMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class CreateReservation
{
    public function __construct(
        private AddUnit $addUnit,
        private NextDocumentNumber $nextDocumentNumber,
        private ReservationShortCode $reservationShortCode,
        private SyncRoutingRules $syncRoutingRules,
        private CreditCheck $creditCheck,
        private RecordCreditOverride $recordCreditOverride,
        private StayChargeTotal $stayChargeTotal,
        private SetReservationPaymentSchedule $setPaymentSchedule,
        private SalesPeople $salesPeople,
        private MarketSegments $marketSegments,
        private FreeUnits $freeUnits,
        private AssignBed $assignBed,
    ) {}

    /**
     * Create a reservation and its units in one transaction.
     *
     * A Bed room type line adds one unit for each bed. A whole-dorm line (`wholeRoomId`) adds one unit for each active bed of
     * that dorm, puts each on its bed, and splits the dorm's stay total over them (`addWholeRoom()`). A reservation is all overnight or all day use (`stay_types_mixed`), and day use never comes from a channel. When any line is refused, nothing is saved, the reference
     * number is not used up, nothing is logged, and the result names the line. `$fromChannel` and `$allowPastArrival` are passed to `AddUnit`. A sales person must be an active staff user of the property (`sales_person_not_available`), and a market segment an active segment of the property (`market_segment_not_available`). Each remark of `$data->remarks` becomes one `reservation_remarks` row (docs/12-reservations/16-remarks.md). A company that pays per booking gives the reservation its payment deadlines (`SetReservationPaymentSchedule`, not for channel bookings). `SyncRoutingRules` runs when the units are in, so a company or a group reservation gets its Master folio and rules. See docs/12-reservations/02-group-bookings.md.
     */
    public function __invoke(?User $actor, Property $property, NewReservationData $data, bool $fromChannel = false, bool $allowPastArrival = false): ReservationResult
    {
        if ($data->units === []) {
            return ReservationResult::refused(ReservationResult::REFUSAL_UNITS_REQUIRED);
        }

        if (! Guest::query()->where('property_id', $property->id)->notMerged()->whereNull('anonymized_at')->whereKey($data->bookerGuestId)->exists()) {
            return ReservationResult::refused(ReservationResult::REFUSAL_BOOKER_NOT_FOUND);
        }

        if ($data->companyId !== null && ! Company::query()->where('property_id', $property->id)->where('status', CompanyStatus::Active)->whereKey($data->companyId)->exists()) {
            return ReservationResult::refused(ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE);
        }

        if ($data->bookingSource->property_id !== $property->id) {
            return ReservationResult::refused(ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE);
        }

        if ($data->salesPersonId !== null && ! $this->salesPeople->isAvailable($property, $data->salesPersonId)) {
            return ReservationResult::refused(ReservationResult::REFUSAL_SALES_PERSON_NOT_AVAILABLE);
        }

        if ($data->marketSegmentId !== null && ! $this->marketSegments->isAvailable($property, $data->marketSegmentId)) {
            return ReservationResult::refused(ReservationResult::REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE);
        }

        $stayTypes = array_unique(array_map(fn (NewUnitData $line): string => $line->stayType->value, $data->units));

        if (count($stayTypes) > 1) {
            return ReservationResult::refused(ReservationResult::REFUSAL_STAY_TYPES_MIXED);
        }

        if ($fromChannel && $stayTypes === [StayType::DayUse->value]) {
            return ReservationResult::refused(ReservationResult::REFUSAL_DAY_USE_NOT_FOR_CHANNEL);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $data, $fromChannel, $allowPastArrival): ReservationResult {
                $roomTypes = RoomType::query()
                    ->where('property_id', $property->id)
                    ->whereIn('id', array_unique(array_map(fn (NewUnitData $line): int => $line->roomTypeId, $data->units)))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $reservation = new Reservation([
                    'booker_guest_id' => $data->bookerGuestId,
                    'company_id' => $data->companyId,
                    'group_name' => $data->groupName,
                    'billing_mode' => $data->billingMode,
                    'collected_taxes_payer' => $data->companyId === null ? null : $data->collectedTaxesPayer,
                    'external_reference' => $data->externalReference,
                    'notes' => $data->notes === null || trim($data->notes) === '' ? null : trim($data->notes),
                ]);
                $reservation->forceFill([
                    'property_id' => $property->id,
                    'booking_source_id' => $data->bookingSource->id,
                    'ota_commission' => $data->otaCommission,
                    'sales_person_id' => $data->salesPersonId,
                    'market_segment_id' => $data->marketSegmentId,
                    'reference' => ($this->nextDocumentNumber)($property, DocumentType::Reservation)->reference,
                    'short_code' => $this->reservationShortCode->generate($property),
                    'status' => ReservationStatus::Confirmed,
                    'created_by' => $actor?->id,
                ])->save();

                foreach ($data->remarks as $kind => $body) {
                    $remark = new ReservationRemark(['kind' => RemarkKind::from($kind), 'body' => $body]);
                    $remark->forceFill(['property_id' => $property->id, 'reservation_id' => $reservation->id])->save();
                }

                $roomCount = count(array_filter($data->units, fn (NewUnitData $line): bool => $line->stayType === StayType::Overnight && $roomTypes->get($line->roomTypeId)?->sell_unit === SellUnit::Room));

                $parties = $this->parties($data->units, $roomTypes);

                foreach ($data->units as $index => $line) {
                    $party = $parties[$line->ratePlanId] ?? null;

                    if ($line->wholeRoomId !== null && $line->stayType === StayType::Overnight) {
                        $this->addWholeRoom($actor, $reservation, $roomTypes->get($line->roomTypeId), $line, $index, $fromChannel, $allowPastArrival, $roomCount, $party);

                        continue;
                    }

                    foreach (range(1, $this->unitCount($roomTypes->get($line->roomTypeId), $line, $index)) as $ignored) {
                        $result = ($this->addUnit)($actor, $reservation, $line, $index, $fromChannel, $allowPastArrival, $roomCount, $party);

                        if ($result->isRefused()) {
                            throw new ReservationRefused($result);
                        }
                    }
                }

                $this->checkCredit($actor, $reservation, $data);

                if (! $fromChannel) {
                    ($this->setPaymentSchedule)($reservation);
                }

                ($this->syncRoutingRules)($reservation);

                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('reservation.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'reference' => $reservation->reference,
                        'booking_source_id' => $data->bookingSource->id,
                        'booking_source' => $data->bookingSource->name,
                        'sales_person_id' => $data->salesPersonId,
                        'market_segment_id' => $data->marketSegmentId,
                        'remarks' => array_keys($data->remarks),
                        'units' => $reservation->units()->count(),
                        'has_notes' => $reservation->notes !== null,
                    ])
                    ->log('Reservation created');

                app(TriggerWebhook::class)(WebhookEvent::BookingCreated, $property->id, Reservation::class, $reservation->id);

                return ReservationResult::created($reservation);
            });
        } catch (ReservationRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * Refuse a company that the stay charges with tax (`StayChargeTotal`) would take over its credit limit, unless `creditOverrideReason` is given
     * (the route passes it only to users with `company.credit-override`), which is then logged. A reservation without
     * a company is never checked. See docs/15-city-ledger/04-credit-control-and-reports.md.
     *
     * @throws ReservationRefused when the company would go over its limit and there is no override reason
     */
    private function checkCredit(?User $actor, Reservation $reservation, NewReservationData $data): void
    {
        $company = $data->companyId === null ? null : Company::query()->find($data->companyId);

        if ($company === null) {
            return;
        }

        $check = $this->creditCheck->check($company, $this->stayChargeTotal->forReservation($reservation));

        if ($check->allowed) {
            return;
        }

        if ($actor === null || trim((string) $data->creditOverrideReason) === '') {
            throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED));
        }

        ($this->recordCreditOverride)($actor, $company, $check, (string) $data->creditOverrideReason, 'create_reservation');
    }

    /**
     * Book a whole dorm: one bed unit for each active bed of the dorm, each put on its bed and marked with the dorm
     * (`whole_room_id`). Every bed must be free on every night (`whole_room_not_free`), so a dorm with even one bed sold
     * cannot be bought out. A line override is the dorm's stay total: it is split over the beds, a cent more on the first
     * beds until it adds up. See docs/12-reservations/03-bed-bookings.md.
     *
     * @throws ReservationRefused
     */
    private function addWholeRoom(?User $actor, Reservation $reservation, ?RoomType $roomType, NewUnitData $line, int $index, bool $fromChannel, bool $allowPastArrival, int $roomCount, ?QuoteParty $party): void
    {
        $refuse = fn (string $code): ReservationRefused => new ReservationRefused(ReservationResult::refused($code, $index));

        if ($roomType === null || $roomType->sell_unit !== SellUnit::Bed) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND);
        }

        $room = Room::query()->where('property_id', $reservation->property_id)->where('room_type_id', $roomType->id)->active()->find($line->wholeRoomId);
        $whole = collect($this->freeUnits->wholeRooms($roomType, $line->arrivalDate, $line->departureDate))->firstWhere('id', $line->wholeRoomId);

        if ($room === null || ! Bed::query()->where('room_id', $room->id)->active()->exists()) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND);
        }

        if ($whole === null || $whole->bedIds === []) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE);
        }

        $shares = $line->overrideTotal === null
            ? array_fill(0, count($whole->bedIds), null)
            : array_map(fn (Money $share): string => (string) $share->getAmount(), Money::of($line->overrideTotal, $reservation->property->settings->currency)->split(count($whole->bedIds), SplitMode::ToFirst));

        foreach ($whole->bedIds as $position => $bedId) {
            $bedLine = clone $line;
            $bedLine->beds = 1;
            $bedLine->overrideTotal = $shares[$position];
            $result = ($this->addUnit)($actor, $reservation, $bedLine, $index, $fromChannel, $allowPastArrival, $roomCount, $party);

            if ($result->isRefused()) {
                throw new ReservationRefused($result);
            }

            $unit = $result->unit ?? throw new LogicException('AddUnit returns the unit it added.');
            $unit->forceFill(['whole_room_id' => $room->id])->save();
            $assigned = ($this->assignBed)($actor, $unit, Bed::query()->findOrFail($bedId));

            if ($assigned->isRefused()) {
                throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE);
            }
        }
    }

    /**
     * How many units a line adds: one for each bed of a Bed room type, otherwise one. An unknown room type adds one
     * and `AddUnit` refuses it.
     *
     * @throws ReservationRefused when the bed count does not fit the room type
     */
    /**
     * The whole party of the booking on each overnight rate plan, by plan id: every unit's adults (a bed counts as one)
     * and child ages. A package priced by pax tier prices each unit from it.
     *
     * @param  list<NewUnitData>  $lines
     * @param  Collection<int, RoomType>  $roomTypes
     * @return array<int, QuoteParty>
     */
    private function parties(array $lines, Collection $roomTypes): array
    {
        $byPlan = [];

        foreach ($lines as $line) {
            if ($line->stayType !== StayType::Overnight) {
                continue;
            }

            $units = $roomTypes->get($line->roomTypeId)?->sell_unit === SellUnit::Bed ? max(1, $line->beds) : 1;

            foreach (range(1, $units) as $ignored) {
                $byPlan[$line->ratePlanId][] = [$line->adults, $line->childAges];
            }
        }

        return array_map(QuoteParty::ofLines(...), $byPlan);
    }

    private function unitCount(?RoomType $roomType, NewUnitData $line, int $index): int
    {
        if ($roomType === null) {
            return 1;
        }

        if ($line->stayType === StayType::DayUse) {
            return 1;
        }

        if ($roomType->sell_unit === SellUnit::Bed) {
            return $line->beds < 1 ? throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_INVALID_STAY, $index)) : $line->beds;
        }

        return $line->beds > 1 ? throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_INVALID_STAY, $index)) : 1;
    }
}
