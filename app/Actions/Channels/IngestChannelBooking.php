<?php

namespace App\Actions\Channels;

use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\FrontDesk\CancelUnits;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\Guests\CreateGuest;
use App\Actions\Notifications\NotifyConnectionProblem;
use App\Actions\Reservations\AddUnit;
use App\Actions\Reservations\AddUnitAddOn;
use App\Actions\Reservations\AttachGuest;
use App\Actions\Reservations\ChangeNightPrice;
use App\Actions\Reservations\ChangeUnitParty;
use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\EnsureOtaBookingSource;
use App\Actions\Reservations\UpdateReservationOtaCommission;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\ChannelAlertEvent;
use App\Enums\GuestMatchReason;
use App\Enums\NotificationType;
use App\Enums\RevisionKind;
use App\Enums\UnitStatus;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\Guest;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Models\User;
use App\Notifications\ChannelBookingCancelled;
use App\Notifications\ChannelBookingReceived;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelRevisionRefused;
use App\Services\Channels\ChannelRoomMatch;
use App\Services\Channels\ChannelRoomMatcher;
use App\Services\Channels\ChannelUnmappedRates;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use App\Services\Guests\GuestMatcher;
use App\Services\Reservations\AutoAddOns;
use App\Services\Staff\PropertyOwners;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class IngestChannelBooking
{
    public function __construct(
        private ChannelRevisionMapper $mapper,
        private ChannelRoomMatcher $roomMatcher,
        private ChannelUnmappedRates $unmappedRates,
        private PropertyOwners $propertyOwners,
        private GuestMatcher $guestMatcher,
        private CreateGuest $createGuest,
        private EnsureOtaBookingSource $ensureOtaBookingSource,
        private CreateReservation $createReservation,
        private AddUnit $addUnit,
        private ChangeUnitDates $changeUnitDates,
        private ChangeNightPrice $changeNightPrice,
        private CancelUnits $cancelUnits,
        private NotifyChannelReservationStaff $notifyStaff,
        private ChannelDriverManager $drivers,
        private AutoAssignBookedUnit $autoAssignBookedUnit,
        private AttachGuest $attachGuest,
        private PostOtaCollectedPayment $postOtaCollectedPayment,
        private AutoAddOns $autoAddOns,
        private AddUnitAddOn $addUnitAddOn,
        private ChangeUnitParty $changeUnitParty,
        private RecordChannelAlert $recordChannelAlert,
        private NotifyConnectionProblem $notifyConnectionProblem,
        private UpdateReservationOtaCommission $updateReservationOtaCommission,
    ) {}

    /**
     * Save one booking revision as a reservation and tell the provider it is saved. The revision is saved first, then
     * acknowledged: a revision that is saved but not yet acknowledged only repeats the acknowledgement, so nothing is
     * booked twice. A refused revision keeps its `error`, is not acknowledged, and shows on the admin Channels tab. A
     * New revision creates a reservation with one unit for each room; a Modified one moves the units to the new rooms
     * and dates (`ChannelRoomMatcher`), and a kept room takes the revision's guests through `ChangeUnitParty`, so the
     * manifest, meals and per-guest add-ons such as a jetty fee follow; a Cancelled one cancels the units without a fee, and is accepted even when that is not possible (staff are told). OTA bookings are always
     * accepted: availability, restrictions and missing prices do not refuse them. The reservation is created by the
     * property's owner. A New or Modified revision the OTA collected posts what is still due as an OTA collected payment
     * (`PostOtaCollectedPayment`). Staff are notified after the save. See docs/21-channels/05-booking-ingestion.md.
     */
    public function __invoke(ChannelBookingRevision $revision): ChannelActionResult
    {
        if ($revision->acknowledged_at !== null) {
            return ChannelActionResult::ok(__('Already acknowledged.'));
        }

        $revision->loadMissing('channelProperty.property.settings');
        $this->skipSuperseded($revision);

        if ($revision->processed_at === null) {
            try {
                $saved = DB::transaction(fn (): array => $this->save($revision));
            } catch (ChannelRevisionRefused $refused) {
                $revision->update(['error' => $refused->getMessage()]);

                return ChannelActionResult::failed($refused->getMessage());
            }

            if ($saved['manual'] !== null) {
                $this->askStaff($revision, $saved['reservation'], $saved['channel_name'], $saved['manual']);
            } elseif ($saved['reservation'] !== null) {
                $this->notify($saved['reservation'], $saved['kind'], $saved['channel_name']);
            }

            if ($saved['guess'] !== null && $saved['reservation'] !== null) {
                $this->askWhichRoom($revision, $saved['reservation'], $saved['channel_name'], $saved['guess']);
            }
        }

        return $this->acknowledge($revision);
    }

    /**
     * Mark a revision that failed before a newer one of the same booking was saved as done. The newer one holds the
     * whole booking, so saving this one now would put old dates, rooms or prices back.
     */
    private function skipSuperseded(ChannelBookingRevision $revision): void
    {
        if ($revision->processed_at !== null) {
            return;
        }

        $newer = ChannelBookingRevision::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('external_booking_id', $revision->external_booking_id)
            ->where('id', '>', $revision->id)
            ->whereNotNull('processed_at')
            ->latest('id')
            ->first(['id', 'reservation_id']);

        if ($newer !== null) {
            $revision->update(['processed_at' => now(), 'reservation_id' => $newer->reservation_id, 'error' => null]);
        }
    }

    /**
     * `manual` says why a cancellation could not be applied, for the staff. It is null when all is saved. `guess` says
     * which room was cancelled when more than one fitted. `kind` is Cancelled for a Modified revision whose rooms are
     * all cancelled.
     *
     * @return array{reservation: Reservation|null, channel_name: string, kind: RevisionKind, manual: string|null, guess: string|null}
     *
     * @throws ChannelRevisionRefused
     */
    private function save(ChannelBookingRevision $revision): array
    {
        $property = $revision->channelProperty->property;
        $payload = $revision->payload;
        $actor = $this->propertyOwners->firstFor($property) ?? throw new ChannelRevisionRefused(__('The property has no owner to book as.'));
        $otaName = (string) ($payload['ota_name'] ?? '');
        $channel = $this->mapper->channel($otaName);
        $channelName = $this->mapper->channelName($channel, $otaName);

        $existing = $this->existingReservation($revision);

        if ($existing === null && $revision->kind === RevisionKind::Modified) {
            throw new ChannelRevisionRefused(__('The earlier revision of this booking is not saved yet.'));
        }

        $kind = $existing !== null && $this->mapper->allRoomsCancelled($payload) ? RevisionKind::Cancelled : $revision->kind;
        $manual = null;
        $guess = null;

        if ($kind === RevisionKind::Cancelled) {
            $manual = $existing === null ? __('The booking is not in estatell under this number.') : $this->cancel($actor, $existing, $channelName);
            $reservation = $existing;
        } else {
            $this->guardCurrency($property, $payload);
            $lines = $this->mapper->units($revision->channelProperty, $payload, $channelName);
            $reservation = $existing ?? $this->create($actor, $property, $payload, $lines, $channel, $otaName, $this->unmappedRates->note($revision->channelProperty, $payload, $channelName));
            ['unit_ids' => $unitIds, 'guess' => $guess] = $existing === null
                ? ['unit_ids' => [], 'guess' => null]
                : $this->modify($actor, $existing, $lines, $this->mapper->rooms($revision->channelProperty, $payload), $channelName);
            ($this->updateReservationOtaCommission)($actor, $reservation, $this->mapper->otaCommission($payload));
            ($this->postOtaCollectedPayment)($actor, $reservation, $revision, $unitIds);
        }

        $revision->update(['processed_at' => now(), 'reservation_id' => $reservation?->id, 'error' => null]);

        return ['reservation' => $reservation, 'channel_name' => $channelName, 'kind' => $kind, 'manual' => $manual, 'guess' => $guess];
    }

    private function existingReservation(ChannelBookingRevision $revision): ?Reservation
    {
        $reservationId = ChannelBookingRevision::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('external_booking_id', $revision->external_booking_id)
            ->whereNotNull('reservation_id')
            ->whereKeyNot($revision->id)
            ->latest('id')
            ->value('reservation_id');

        return $reservationId === null ? null : Reservation::query()->whereKey($reservationId)->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ChannelRevisionRefused
     */
    private function guardCurrency(Property $property, array $payload): void
    {
        $currency = strtoupper((string) ($payload['currency'] ?? ''));

        if ($currency !== '' && $currency !== $property->settings->currency->getCurrencyCode()) {
            throw new ChannelRevisionRefused(__('The booking is in :currency, and the property uses :property.', ['currency' => $currency, 'property' => $property->settings->currency->getCurrencyCode()]));
        }
    }

    /**
     * Save a new OTA booking. Each unit gets the booker as its primary guest, so the Timeline shows a name, and then a
     * room from `AutoAssignBookedUnit`. `$unmappedRateNote` says a room was on an OTA rate not mapped at the channel
     * manager; it follows the guest's notes.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<NewUnitData>  $lines
     *
     * @throws ChannelRevisionRefused
     */
    private function create(User $actor, Property $property, array $payload, array $lines, OtaChannel $channel, string $otaName, ?string $unmappedRateNote = null): Reservation
    {
        $booker = $this->resolveGuest($actor, $property, $payload);
        $notes = implode("\n\n", array_filter([trim((string) ($payload['notes'] ?? '')), $this->mapper->servicesNote($payload, $channel->name), $unmappedRateNote], filled(...)));
        $result = ($this->createReservation)($actor, $property, new NewReservationData(
            bookerGuestId: $booker->id,
            bookingSource: ($this->ensureOtaBookingSource)($property, $channel, $otaName),
            units: $lines,
            externalReference: filled($payload['unique_id'] ?? null) ? (string) $payload['unique_id'] : null,
            otaCommission: $this->mapper->otaCommission($payload),
            notes: $notes === '' ? null : mb_substr($notes, 0, 2000),
        ), fromChannel: true);

        if ($result->isRefused()) {
            throw new ChannelRevisionRefused(__('estatell refused the booking (:code).', ['code' => $result->refusal]));
        }

        foreach ($result->reservation->units()->orderBy('id')->get() as $unit) {
            ($this->attachGuest)($actor, $unit, $booker);
            ($this->autoAssignBookedUnit)($actor, $unit);
            $this->addChannelAddOns($actor, $unit);
        }

        return $result->reservation;
    }

    /**
     * Move the units of the reservation to the rooms of the revision, as `ChannelRoomMatcher` pairs them. A unit with
     * other dates keeps its room and changes dates, a room with no unit is added, and a unit with no room is cancelled.
     * So a room with another type or rate plan replaces its unit. New rooms are added before old ones are cancelled,
     * because cancelling the last unit closes the reservation. Nothing is charged for the changes: the channel decides.
     * An added unit gets the booker as primary guest. With `auto_assign_rooms` on, an added unit, and a Confirmed unit
     * whose date change left a night without a room, gets one from `AutoAssignBookedUnit`. A kept
     * unit is then priced as the channel says: each night that differs from the revision's day amount (or from the
     * room amount spread over the nights, when the revision has no days) gets that price through `ChangeNightPrice`,
     * so the reservation total matches the OTA. A night that estatell cannot reprice is left as it is: the booking is
     * still accepted.
     *
     * @param  list<NewUnitData>  $lines
     * @param  array<int, array<string, mixed>>  $rooms  The rooms of the revision, in the order of `$lines`.
     * @return array{unit_ids: list<int>, guess: string|null} The unit of each room in order, and what staff must check when a cancelled unit was a guess.
     *
     * @throws ChannelRevisionRefused
     */
    private function modify(User $actor, Reservation $reservation, array $lines, array $rooms, string $channelName): array
    {
        $units = $reservation->units()->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])->with(['nights.room', 'nights.bed', 'roomType'])->orderBy('id')->get();
        $reason = __('Changed on :channel', ['channel' => $channelName]);
        $match = $this->roomMatcher->match($units, $lines, $rooms);
        $guess = $match->guessed === [] ? null : $this->describeGuess($match);
        $unitIds = [];
        $added = [];

        foreach ($lines as $index => $line) {
            $unit = $match->kept[$index] ?? null;

            if ($unit === null) {
                $added[] = $unit = $this->addLine($actor, $reservation, $line, $index);
            } else {
                $this->updateKept($actor, $unit, $line, $rooms[$index] ?? [], $reason);
            }

            $unitIds[] = $unit->id;
        }

        if ($match->removed !== []) {
            $this->cancelLive($actor, $reservation, array_map(fn (ReservationUnit $unit): int => $unit->id, $match->removed), $reason);
        }

        foreach ($added as $unit) {
            ($this->autoAssignBookedUnit)($actor, $unit->refresh());
        }

        return ['unit_ids' => $unitIds, 'guess' => $guess];
    }

    /**
     * Give a kept unit the dates, guests and prices of its room.
     *
     * @param  array<string, mixed>  $room
     *
     * @throws ChannelRevisionRefused
     */
    private function updateKept(User $actor, ReservationUnit $unit, NewUnitData $line, array $room, string $reason): void
    {
        if (! $unit->arrival_date->equalTo($line->arrivalDate) || ! $unit->departure_date->equalTo($line->departureDate)) {
            $result = ($this->changeUnitDates)($actor, $unit, $line->arrivalDate, $line->departureDate, true, $reason, null, $reason);

            if ($result->isRefused()) {
                throw new ChannelRevisionRefused(__('estatell refused the date change (:code).', ['code' => $result->refusal]));
            }

            if ($result->unassignedNights > 0) {
                ($this->autoAssignBookedUnit)($actor, $unit->refresh());
            }
        }

        $this->syncParty($actor, $unit->refresh(), $line);
        $this->repriceNights($actor, $unit, $line, $room, $reason);
    }

    /**
     * The rooms cancelled by a guess, for the staff. Read before the cancel, which takes the room off the unit.
     */
    private function describeGuess(ChannelRoomMatch $match): string
    {
        $label = function (ReservationUnit $unit): string {
            $numbers = $unit->nights->map(fn (UnitNight $night): ?string => $night->room === null ? null : trim($night->room->number.' '.$night->bed?->label))->filter()->unique()->implode(', ');

            return $unit->roomType->name.($numbers === '' ? '' : ' '.$numbers);
        };

        return __('More than one room fitted the change, so Estatell chose. Check that the right room was cancelled: :rooms.', [
            'rooms' => implode('; ', array_map($label, $match->guessed)),
        ]);
    }

    /**
     * Give the nights of a kept unit the prices of the revision, so the unit total is the OTA's. Nights with the
     * right price are skipped, and nights that need the same price are changed together.
     *
     * @param  array<string, mixed>  $room
     */
    private function repriceNights(User $actor, ReservationUnit $unit, NewUnitData $line, array $room, string $reason): void
    {
        $nights = $unit->nights()->orderBy('date')->get();
        $targets = $this->nightPrices(array_values($nights->map(fn ($night): string => $night->date->toDateString())->all()), $line, $room);
        $groups = [];

        foreach ($nights as $night) {
            $target = $targets[$night->date->toDateString()] ?? null;

            if ($target !== null && ! BigDecimal::of($night->amount)->isEqualTo($target)) {
                $groups[$target][] = $night;
            }
        }

        foreach ($groups as $price => $group) {
            ($this->changeNightPrice)($actor, $unit, $group, (string) $price, $reason);
        }
    }

    /**
     * The price of each night, as `Y-m-d` => `0.00`: the day amounts of the revision when it has one for every
     * night, otherwise the room amount spread over the nights (the last night takes the remainder), as a new booking
     * does. Empty when the revision has no amount.
     *
     * @param  list<string>  $dates
     * @param  array<string, mixed>  $room
     * @return array<string, string>
     */
    private function nightPrices(array $dates, NewUnitData $line, array $room): array
    {
        $days = is_array($room['days'] ?? null) ? $room['days'] : [];

        if ($dates !== [] && array_all($dates, fn (string $date): bool => isset($days[$date]) && is_numeric($days[$date]))) {
            return array_combine($dates, array_map(fn (string $date): string => number_format((float) $days[$date], 2, '.', ''), $dates));
        }

        if ($dates === [] || $line->overrideTotal === null) {
            return [];
        }

        $total = BigDecimal::of($line->overrideTotal);
        $even = $total->dividedBy(count($dates), 2, RoundingMode::Down);
        $prices = array_fill(0, count($dates) - 1, (string) $even);
        $prices[] = (string) $total->minus($even->multipliedBy(count($dates) - 1))->toScale(2);

        return array_combine($dates, $prices);
    }

    /**
     * Add a room of the revision. The caller gives it a room number after the removed units are cancelled.
     *
     * @throws ChannelRevisionRefused
     */
    private function addLine(User $actor, Reservation $reservation, NewUnitData $line, int $index): ReservationUnit
    {
        $result = ($this->addUnit)($actor, $reservation, $line, $index, fromChannel: true);

        if ($result->unit === null) {
            throw new ChannelRevisionRefused(__('estatell refused room :number (:code).', ['number' => $index + 1, 'code' => $result->refusal]));
        }

        if ($reservation->booker !== null) {
            ($this->attachGuest)($actor, $result->unit, $reservation->booker);
        }

        $this->addChannelAddOns($actor, $result->unit->refresh());

        return $result->unit;
    }

    /**
     * Give a kept unit the adults and child ages of the revision. The OTA price stays (the nights are priced from the
     * revision next), and a refusal (a dorm bed, a day use unit) leaves the guests as they were: an OTA booking is
     * always accepted. See docs/12-reservations/14-change-guests.md#channel-bookings.
     */
    private function syncParty(User $actor, ReservationUnit $unit, NewUnitData $line): void
    {
        $ages = $line->childAges;
        $current = array_map(intval(...), $unit->childAges()->pluck('age')->all());
        sort($ages);
        sort($current);

        if ($unit->adults === $line->adults && $ages === $current) {
            return;
        }

        ($this->changeUnitParty)($actor, $unit, $line->adults, $line->childAges, channelRevision: true);
    }

    /**
     * Add the charge items that go on every channel booking (`auto_add_channels`), such as a jetty fee the guest pays
     * at the property. They are added after the unit, one by one, so an add-on the unit refuses is skipped: an OTA
     * booking is always accepted. See docs/12-reservations/04-add-ons.md#added-automatically.
     */
    private function addChannelAddOns(User $actor, ReservationUnit $unit): void
    {
        foreach ($this->autoAddOns->forChannelUnit($unit->property) as $addOn) {
            ($this->addUnitAddOn)($actor, $unit, $addOn);
        }
    }

    /**
     * Cancel the units whose guests have not arrived. Returns why staff must look at the booking: a guest is or was in
     * the room, or estatell refused. Null when everything is cancelled. The cancellation is accepted either way: the
     * OTA has already cancelled it.
     */
    private function cancel(User $actor, Reservation $reservation, string $channelName): ?string
    {
        $units = $reservation->units()->get();
        $ids = array_values($units->where('status', UnitStatus::Confirmed)->map(fn (ReservationUnit $unit): int => $unit->id)->all());

        if ($ids !== []) {
            try {
                $this->cancelLive($actor, $reservation, $ids, __('Cancelled on :channel', ['channel' => $channelName]));
            } catch (ChannelRevisionRefused $refused) {
                return $refused->getMessage();
            }
        }

        return match (true) {
            $units->contains('status', UnitStatus::CheckedIn) => __('The guest is checked in, so nothing was cancelled for that room.'),
            $units->contains('status', UnitStatus::CheckedOut) => __('The guest has already stayed and checked out.'),
            default => null,
        };
    }

    /**
     * Tell the reservation staff and the admins about a cancellation estatell accepted but could not apply.
     */
    private function askStaff(ChannelBookingRevision $revision, ?Reservation $reservation, string $channelName, string $reason): void
    {
        $property = $revision->channelProperty->property;
        $payload = $revision->payload;
        $booking = (string) ($payload['unique_id'] ?? $revision->external_booking_id);
        $details = [
            __(':booking, :from to :to.', ['booking' => $booking, 'from' => (string) ($payload['arrival_date'] ?? '-'), 'to' => (string) ($payload['departure_date'] ?? '-')]),
            $reason,
            $reservation === null
                ? __('If it was entered by hand, cancel it here.')
                : __('Check the reservation and what :channel pays.', ['channel' => $channelName]),
        ];

        if ($reservation !== null && is_numeric($payload['amount'] ?? null)) {
            $details[] = __('The booking total is now :currency :amount.', ['currency' => (string) ($payload['currency'] ?? ''), 'amount' => (string) $payload['amount']]);
        }

        ($this->recordChannelAlert)($revision->channelProperty, ChannelAlertEvent::CancellationNotApplied, [
            'booking_id' => $revision->external_booking_id,
            'message' => implode(' ', $details),
        ]);
        ($this->notifyConnectionProblem)(
            $property,
            NotificationType::ChannelCancellationNotApplied,
            __(':channel cancelled a booking. Check it', ['channel' => $channelName]),
            implode(' ', $details),
            $reservation === null
                ? route('reservations.index', ['property' => $property->code])
                : route('reservations.show', ['property' => $property->code, 'reservation' => $reservation->id]),
        );
    }

    /**
     * Tell the reservation staff that the OTA changed the rooms and estatell had to choose which one to cancel.
     */
    private function askWhichRoom(ChannelBookingRevision $revision, Reservation $reservation, string $channelName, string $guess): void
    {
        $property = $revision->channelProperty->property;

        ($this->notifyConnectionProblem)(
            $property,
            NotificationType::ChannelCancellationNotApplied,
            __(':channel changed a booking. Check the room', ['channel' => $channelName]),
            implode(' ', [(string) ($revision->payload['unique_id'] ?? $revision->external_booking_id).'.', $guess]),
            route('reservations.show', ['property' => $property->code, 'reservation' => $reservation->id]),
        );
    }

    /**
     * @param  list<int>  $unitIds
     *
     * @throws ChannelRevisionRefused
     */
    private function cancelLive(User $actor, Reservation $reservation, array $unitIds, string $reason): void
    {
        $result = ($this->cancelUnits)($actor, $reservation, $unitIds, doNotCharge: true, reason: $reason);

        if ($result->isRefused()) {
            throw new ChannelRevisionRefused(__('estatell could not cancel a room (:code).', ['code' => $result->refusal]));
        }
    }

    /**
     * The booker: an existing guest of the property with the same name and email/phone, or a new guest.
     * An OTA booking must never be attached to an existing guest if the name differs.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveGuest(User $actor, Property $property, array $payload): Guest
    {
        $details = $this->mapper->guest($payload);
        $phone = $this->guestMatcher->normalizePhone($details['phone'], $property);

        $matches = $this->guestMatcher->find($property, $details['full_name'], $details['email'], $phone);

        $match = array_find($matches, function (array $candidate): bool {
            $hasName = in_array(GuestMatchReason::Name, $candidate['reasons'], true)
                || in_array(GuestMatchReason::NameAndBirthDate, $candidate['reasons'], true);

            $hasContact = in_array(GuestMatchReason::Email, $candidate['reasons'], true)
                || in_array(GuestMatchReason::Phone, $candidate['reasons'], true)
                || in_array(GuestMatchReason::IdNumber, $candidate['reasons'], true);

            return $hasName && $hasContact;
        });

        return $match['guest'] ?? ($this->createGuest)($actor, $property, array_filter([
            'full_name' => $details['full_name'],
            'email' => $details['email'],
            'phone' => $phone,
            'country_code' => $details['country_code'],
        ], fn (mixed $value): bool => $value !== null));
    }

    private function notify(Reservation $reservation, RevisionKind $kind, string $channelName): void
    {
        match ($kind) {
            RevisionKind::New => ($this->notifyStaff)($reservation, ChannelBookingReceived::class, $channelName),
            RevisionKind::Cancelled => ($this->notifyStaff)($reservation, ChannelBookingCancelled::class, $channelName),
            RevisionKind::Modified => null,
        };
    }

    /**
     * Tell the provider the revision is saved. When the call fails the revision stays saved and unacknowledged, and the
     * next feed pull repeats only this step.
     */
    private function acknowledge(ChannelBookingRevision $revision): ChannelActionResult
    {
        try {
            $this->drivers->forProvider($revision->channelProperty->provider)->acknowledge($revision->revision_id);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::failed(__('Saved, but the Channel Manager did not take the acknowledgement yet. It will be sent again.'));
        }

        $revision->update(['acknowledged_at' => now()]);

        ChannelAlert::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('revision_id', $revision->revision_id)
            ->open()
            ->update(['resolved_at' => now()]);

        return ChannelActionResult::ok(__('Booking saved.'));
    }
}
