<?php

namespace App\Http\Requests\Reservations;

use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Reservations\NewAddOnData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Data\Reservations\PackageActivityPickData;
use App\Data\Reservations\UnitPickData;
use App\Data\Transportation\TransportLegData;
use App\Enums\BillingMode;
use App\Enums\CollectedTaxesPayer;
use App\Enums\IdentityDocumentType;
use App\Enums\PermissionEnum;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Requests\Concerns\ValidatesRemarks;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Http\Requests\Guests\PickableGuest;
use App\Http\Requests\Transportation\TransportLegRules;
use App\Models\Bed;
use App\Models\BookingSource;
use App\Models\Guest;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\Guests\CountryOptions;
use App\Services\Guests\IdentityNumber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

class StoreBookingRequest extends FormRequest
{
    use ValidatesRemarks;

    /**
     * The `can:reservations.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The ID number of each guest tab is stored without spaces or dashes, like the guest form.
     */
    protected function prepareForValidation(): void
    {
        $guests = $this->input('guests');

        if (! is_array($guests)) {
            return;
        }

        foreach ($guests as $index => $tab) {
            if (is_array($tab) && is_string($tab['identity_number'] ?? null)) {
                $guests[$index]['identity_number'] = app(IdentityNumber::class)->normalize($tab['identity_number']);
            }
        }

        $this->merge(['guests' => $guests]);
    }

    /**
     * Only the shape is checked here, plus the booking source rules (a Company / Travel agent source needs a company) and the walk-in rule that every unit needs a room or bed. `CreateBooking` and the
     * Actions under it check the stay, restrictions, availability and prices, and refuse with a code.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'booking_source_id' => ['required', 'integer', Rule::exists('booking_sources', 'id')->where('property_id', $this->property()->id)->where('is_active', true)],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'stay_type' => ['nullable', Rule::enum(StayType::class)],
            'departure_date' => ['required_unless:stay_type,day_use', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_if:stay_type,day_use', 'nullable', 'date_format:H:i'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_time' => ['nullable', 'date_format:H:i'],
            ...TransportLegRules::rules(),
            'activities' => ['prohibited_if:stay_type,day_use', 'nullable', 'array', 'max:30'],
            'activities.*.facility_id' => ['required', 'integer'],
            'activities.*.booking_date' => ['required', 'date_format:Y-m-d'],
            'activities.*.starts_at' => ['required', 'date_format:H:i'],
            'activities.*.ends_at' => ['required', 'date_format:H:i', 'after:activities.*.starts_at'],
            'activities.*.quantity' => ['required', 'integer', 'between:1,999'],
            'group_name' => ['nullable', 'string', 'max:150'],
            'company_id' => ['nullable', 'integer'],
            'sales_person_id' => ['nullable', 'integer'],
            'market_segment_id' => ['nullable', 'integer'],
            ...$this->remarkRules(),
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
            'billing_mode' => ['nullable', Rule::enum(BillingMode::class)],
            'collected_taxes_payer' => ['nullable', Rule::enum(CollectedTaxesPayer::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'guests' => ['required', 'array', 'min:1', 'max:20'],
            'guests.*.guest_id' => ['nullable', 'integer'],
            'guests.*.update_profile' => ['nullable', 'boolean'],
            'guests.*.stays_in' => ['nullable', 'integer', 'min:0', 'max:999'],
            ...GuestProfileRules::prefixed('guests.*.', $this->phoneRegion(), nameRequired: false),
            'guests.*.identity_type' => ['nullable', 'required_with:guests.*.identity_number', Rule::enum(IdentityDocumentType::class)],
            'guests.*.identity_number' => ['nullable', 'string', 'min:4', 'max:40'],
            'guests.*.identity_country_code' => ['nullable', Rule::in(app(CountryOptions::class)->codes())],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.room_type_id' => ['required', 'integer'],
            'lines.*.rate_plan_id' => ['required', 'integer'],
            'lines.*.adults' => ['required', 'integer', 'min:1', 'max:99'],
            'lines.*.child_ages' => ['nullable', 'array', 'max:20'],
            'lines.*.child_ages.*' => ['required', 'integer', 'between:0,17'],
            'lines.*.beds' => ['nullable', 'integer', 'min:1', 'max:99'],
            'lines.*.hours' => ['nullable', 'integer', 'between:1,24'],
            'lines.*.discount_id' => ['nullable', 'integer'],
            'lines.*.override_total' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.override_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.add_ons' => ['nullable', 'array', 'max:20'],
            'lines.*.declined_auto_add_ons' => ['nullable', 'array', 'max:20'],
            'lines.*.declined_auto_add_ons.*' => ['integer'],
            'lines.*.add_ons.*.charge_item_id' => ['required', 'integer'],
            'lines.*.add_ons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'lines.*.add_ons.*.unit_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.add_ons.*.service_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.room_id' => ['nullable', 'integer'],
            'lines.*.bed_ids' => ['nullable', 'array', 'max:99'],
            'lines.*.bed_ids.*' => ['nullable', 'integer'],
            'lines.*.whole_room_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'booking_source_id.required' => __('Pick a booking source.'),
            'booking_source_id.integer' => __('This booking source is not available. Pick another.'),
            'booking_source_id.exists' => __('This booking source is not available. Pick another.'),
            'lines.*.override_total.regex' => __('Enter an amount such as 840.00.'),
            ...TransportLegRules::messages(),
            'lines.*.add_ons.*.unit_amount.regex' => __('Enter an amount such as 25.00.'),
            'lines.*.child_ages.*.required' => __('Enter the age of every child.'),
            'lines.*.child_ages.*.integer' => __('Enter the age of every child.'),
            'lines.*.child_ages.*.between' => __('A child age must be from 0 to 17.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->checkGuests($validator);
            $this->checkBookingSource($validator);
            $this->checkOccupancy($validator);

            if ($validator->errors()->isNotEmpty() || ! $this->needsRoomPicks() || $this->property()->settings?->auto_assign_rooms) {
                return;
            }

            foreach ($this->input('lines', []) as $index => $line) {
                if ($this->isBedLine((int) $line['room_type_id']) && ! empty($line['whole_room_id'])) {
                    continue;
                }

                if ($this->isBedLine((int) $line['room_type_id'])) {
                    foreach (range(0, max(1, (int) ($line['beds'] ?? 1)) - 1) as $bed) {
                        if (empty($line['bed_ids'][$bed])) {
                            $validator->errors()->add("lines.{$index}.bed_ids.{$bed}", __('Select a bed.'));
                        }
                    }
                } elseif (empty($line['room_id'])) {
                    $validator->errors()->add("lines.{$index}.room_id", __('Select a room.'));
                }
            }
        }];
    }

    /**
     * Whether every unit needs a room or bed when the property does not assign rooms by itself. Only the walk-in form
     * does, because it checks the guest in. The Walk-in source on a booking for a later date does not.
     */
    protected function needsRoomPicks(): bool
    {
        return false;
    }

    /**
     * A room line cannot hold more guests than its room type takes, the same limit as the company portal and Change
     * guests. A dorm line has no limit, and channel bookings and imports do not come through this request.
     */
    private function checkOccupancy(Validator $validator): void
    {
        /** @var Property $property */
        $property = $this->route('property');
        $roomTypes = RoomType::query()->where('property_id', $property->id)->get(['id', 'sell_unit', 'max_adults', 'max_children'])->keyBy('id');

        foreach ($this->input('lines', []) as $index => $line) {
            $roomType = $roomTypes->get((int) ($line['room_type_id'] ?? 0));

            if ($roomType === null || $roomType->sell_unit === SellUnit::Bed) {
                continue;
            }

            if ((int) ($line['adults'] ?? 0) > $roomType->max_adults) {
                $validator->errors()->add("lines.{$index}.adults", __('This room type takes up to :max adults.', ['max' => $roomType->max_adults]));
            }

            if (count((array) ($line['child_ages'] ?? [])) > $roomType->max_children) {
                $validator->errors()->add("lines.{$index}.child_ages", __('This room type takes up to :max children.', ['max' => $roomType->max_children]));
            }
        }
    }

    public function toBookingData(): NewBookingData
    {
        $arrival = CarbonImmutable::parse($this->validated('arrival_date'));
        $stayType = StayType::tryFrom((string) $this->validated('stay_type')) ?? StayType::Overnight;
        $isDayUse = $stayType === StayType::DayUse;
        $departure = $isDayUse ? $arrival : CarbonImmutable::parse($this->validated('departure_date'));
        $units = [];
        $picks = [];
        $unitIndex = 0;
        $legs = $isDayUse ? [] : $this->legs();

        foreach ($this->validated('lines') as $line) {
            $isBed = $this->isBedLine((int) $line['room_type_id']);
            $wholeRoomId = $isBed && ! $isDayUse && ! empty($line['whole_room_id']) ? (int) $line['whole_room_id'] : null;
            $beds = match (true) {
                $wholeRoomId !== null => max(1, $this->activeBeds($wholeRoomId)),
                $isBed => max(1, (int) ($line['beds'] ?? 1)),
                default => 1,
            };

            $units[] = new NewUnitData(
                roomTypeId: (int) $line['room_type_id'],
                ratePlanId: (int) $line['rate_plan_id'],
                arrivalDate: $arrival,
                departureDate: $departure,
                arrivalTime: $this->validated('arrival_time'),
                departureTime: $this->validated('departure_time'),
                stayType: $stayType,
                startTime: $isDayUse ? $this->validated('start_time') : null,
                hours: $isDayUse && isset($line['hours']) ? (int) $line['hours'] : null,
                roomId: $isDayUse && isset($line['room_id']) ? (int) $line['room_id'] : null,
                adults: (int) $line['adults'],
                childAges: array_values(array_map(intval(...), $line['child_ages'] ?? [])),
                beds: $beds,
                discountId: isset($line['discount_id']) ? (int) $line['discount_id'] : null,
                overrideTotal: $line['override_total'] ?? null,
                overrideReason: $line['override_reason'] ?? null,
                restrictionOverrideReason: $line['restriction_override_reason'] ?? null,
                addOns: array_values(array_map(fn (array $addOn): NewAddOnData => new NewAddOnData(
                    chargeItemId: (int) $addOn['charge_item_id'],
                    quantity: isset($addOn['quantity']) ? (int) $addOn['quantity'] : null,
                    unitAmount: $addOn['unit_amount'] ?? null,
                    serviceDate: isset($addOn['service_date']) ? CarbonImmutable::parse($addOn['service_date']) : null,
                ), $line['add_ons'] ?? [])),
                declinedAutoAddOns: array_values(array_map(intval(...), $line['declined_auto_add_ons'] ?? [])),
                legs: $legs,
                wholeRoomId: $wholeRoomId,
            );

            foreach (range(0, $beds - 1) as $bed) {
                if (! $isDayUse && $wholeRoomId === null) {
                    $picks[] = $isBed
                        ? new UnitPickData($unitIndex, bedId: isset($line['bed_ids'][$bed]) ? (int) $line['bed_ids'][$bed] : null)
                        : new UnitPickData($unitIndex, roomId: isset($line['room_id']) ? (int) $line['room_id'] : null);
                }

                $unitIndex++;
            }
        }

        return new NewBookingData(
            bookingSource: $this->bookingSource() ?? throw new LogicException('The booking source was validated.'),
            units: $units,
            guests: $this->guestTabs(),
            picks: $picks,
            billingMode: BillingMode::tryFrom((string) $this->validated('billing_mode')) ?? BillingMode::MasterPays,
            collectedTaxesPayer: CollectedTaxesPayer::tryFrom((string) $this->validated('collected_taxes_payer')),
            externalReference: $this->validated('external_reference'),
            groupName: $this->validated('group_name'),
            companyId: $this->user()->can(PermissionEnum::CompanyView->value) && $this->filled('company_id') ? $this->integer('company_id') : null,
            creditOverrideReason: $this->user()->can(PermissionEnum::CompanyCreditOverride->value) ? $this->validated('credit_override_reason') : null,
            notes: $this->validated('notes'),
            salesPersonId: $this->filled('sales_person_id') ? $this->integer('sales_person_id') : null,
            marketSegmentId: $this->filled('market_segment_id') ? $this->integer('market_segment_id') : null,
            remarks: $this->remarks(),
            activities: $isDayUse ? [] : $this->activities(),
        );
    }

    /**
     * The active beds of a room of the property: a whole-dorm line books one unit for each. `CreateReservation` refuses a
     * room that is not a dorm of the line's room type.
     */
    private function activeBeds(int $roomId): int
    {
        return Bed::query()->active()->where('room_id', $roomId)->whereHas('room', fn ($rooms) => $rooms->where('property_id', $this->property()->id))->count();
    }

    /**
     * The booking source of the request, found in the property. Null until the id passed its rule.
     */
    protected function bookingSource(): ?BookingSource
    {
        if (! $this->bookingSourceLoaded) {
            $this->bookingSourceLoaded = true;
            $this->bookingSource = $this->integer('booking_source_id') === 0 ? null : BookingSource::query()
                ->where('property_id', $this->property()->id)
                ->where('is_active', true)
                ->find($this->integer('booking_source_id'));
        }

        return $this->bookingSource;
    }

    private ?BookingSource $bookingSource = null;

    private bool $bookingSourceLoaded = false;

    /**
     * The type of the source sets the rules. The server checks the type and the staff member's permission, not the form
     * mode, because both modes post to the same route.
     */
    private function checkBookingSource(Validator $validator): void
    {
        if ($validator->errors()->has('booking_source_id') || $this->bookingSource() === null) {
            return;
        }

        $type = $this->bookingSource()->type;

        if ($type->isBookingEngine()) {
            $validator->errors()->add('booking_source_id', __('This booking source is not available. Pick another.'));

            return;
        }

        if ($type->requiresCompany() && ! $this->user()->can(PermissionEnum::CompanyView->value)) {
            $validator->errors()->add('booking_source_id', __('This booking source is not available. Pick another.'));
        } elseif ($type->requiresCompany() && ! $this->filled('company_id')) {
            $validator->errors()->add('company_id', __('Select the company.'));
        }
    }

    protected function property(): Property
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property;
    }

    /**
     * The legs of the Transport block, set on every unit of the booking, in travel order. A road leg is left out while
     * Land transfers is off; a boat leg is kept, so `SetTransportLeg` refuses it while Boats is off (as before step 12).
     *
     * @return list<TransportLegData>
     */
    private function legs(): array
    {
        if (! $this->takesLegs()) {
            return [];
        }

        $legs = $this->validated('legs');
        $modes = Transportation::allows($this->property(), TransportMode::Road) ? [TransportMode::Boat, TransportMode::Road] : [TransportMode::Boat];

        return TransportLegRules::inputs(is_array($legs) ? $legs : null, $modes);
    }

    /**
     * The ticked package activities. `BookPackageActivities` checks that a plan of the booking suggests each one.
     *
     * @return list<PackageActivityPickData>
     */
    private function activities(): array
    {
        return array_map(
            fn (array $pick): PackageActivityPickData => new PackageActivityPickData(
                facilityId: (int) $pick['facility_id'],
                bookingDate: (string) $pick['booking_date'],
                startsAt: (string) $pick['starts_at'],
                endsAt: (string) $pick['ends_at'],
                quantity: (int) $pick['quantity'],
            ),
            array_values($this->validated('activities') ?? []),
        );
    }

    /**
     * Whether the booking takes legs. A past stay takes none: nobody travels to a stay that began before today.
     */
    protected function takesLegs(): bool
    {
        return true;
    }

    /**
     * Whether the user may create guests and change their profiles. Without it, a tab takes only an existing guest.
     */
    public function canManageGuests(): bool
    {
        return $this->user()->can(PermissionEnum::GuestsManage->value);
    }

    /**
     * Every tab after the booker needs a unit to stay in, every guest needs a nationality, and creating or updating a
     * guest needs `guests.manage`.
     */
    private function checkGuests(Validator $validator): void
    {
        foreach ($this->input('guests', []) as $index => $tab) {
            if ($index > 0 && ! isset($tab['stays_in'])) {
                $validator->errors()->add("guests.{$index}.stays_in", __('Choose the unit this guest stays in.'));
            }

            $this->checkNationality($validator, $index, $tab);
            $this->checkIdentity($validator, $index, $tab);

            if ($this->canManageGuests()) {
                if (GuestProfileRules::clearsName($tab)) {
                    $validator->errors()->add("guests.{$index}.full_name", __('Enter the guest\'s name.'));
                }

                continue;
            }

            if (empty($tab['guest_id'])) {
                $validator->errors()->add("guests.{$index}.full_name", __('Pick an existing guest.'));
            } elseif (! empty($tab['update_profile'])) {
                $validator->errors()->add("guests.{$index}.update_profile", __('You may not change a guest\'s profile.'));
            }
        }
    }

    /**
     * An ID is saved only for a new guest (a linked guest keeps the IDs on its profile, so one sent for it is ignored).
     * It needs `guests.view-documents` like the guest form, and a MyKad number has 12 digits.
     *
     * @param  array<string, mixed>  $tab
     */
    private function checkIdentity(Validator $validator, int|string $index, array $tab): void
    {
        if (blank($tab['identity_number'] ?? null) || ! empty($tab['guest_id'])) {
            return;
        }

        $key = "guests.{$index}.identity_number";

        if (! $this->user()->can(PermissionEnum::GuestsViewDocuments->value)) {
            $validator->errors()->add($key, __('You may not add an ID.'));
        } elseif (($tab['identity_type'] ?? null) === IdentityDocumentType::MyKad->value && ! preg_match('/^\d{12}$/', (string) $tab['identity_number'])) {
            $validator->errors()->add($key, __('A MyKad number has 12 digits.'));
        }
    }

    /**
     * Taxes for foreign guests need the nationality, so a booking never saves a guest without one. A new guest sends
     * it. A picked guest keeps the one on file, unless an updated profile sends the field, which must then be filled.
     * A guest that cannot be found is left to `CreateBooking`, which refuses it.
     *
     * @param  array<string, mixed>  $tab
     */
    private function checkNationality(Validator $validator, int $index, array $tab): void
    {
        $key = "guests.{$index}.nationality_code";

        if (empty($tab['guest_id'])) {
            if (blank($tab['nationality_code'] ?? null)) {
                $validator->errors()->add($key, __('Pick the nationality.'));
            }

            return;
        }

        if (! empty($tab['update_profile']) && array_key_exists('nationality_code', $tab)) {
            if (blank($tab['nationality_code'])) {
                $validator->errors()->add($key, __('Pick the nationality.'));
            }

            return;
        }

        $guest = PickableGuest::find($this->property(), $this->user(), (int) $tab['guest_id']);

        if ($guest === null || filled($guest->nationality_code)) {
            return;
        }

        if ($this->canManageGuests()) {
            $validator->errors()->add($key, __('This guest has no nationality. Pick one.'));
        } else {
            $validator->errors()->add("guests.{$index}.full_name", __('This guest has no nationality. Ask someone who can edit guests to add it.'));
        }
    }

    /**
     * @return list<NewBookingGuestData>
     */
    private function guestTabs(): array
    {
        $region = $this->phoneRegion();
        $tabs = $this->validated('guests');

        // The validated array lists a tab where its first present field appears, so put the tabs back in form order.
        ksort($tabs);

        return array_map(fn (array $tab): NewBookingGuestData => new NewBookingGuestData(
            guestId: empty($tab['guest_id']) ? null : (int) $tab['guest_id'],
            profile: GuestProfileRules::attributes($tab, $region),
            updateProfile: (bool) ($tab['update_profile'] ?? false),
            unitIndex: isset($tab['stays_in']) ? (int) $tab['stays_in'] : null,
            identity: empty($tab['guest_id']) && filled($tab['identity_number'] ?? null)
                ? new IdentityDocumentInputData(IdentityDocumentType::from($tab['identity_type']), $tab['identity_number'], ($tab['identity_country_code'] ?? null) ?: null, null)
                : null,
        ), array_values($tabs));
    }

    private function phoneRegion(): string
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property->country_code ?? 'MY';
    }

    /**
     * How many units each line adds: the beds of a Bed line, otherwise one. `BookingErrorKeys` uses it to find the line
     * of a unit.
     *
     * @return list<int>
     */
    public function unitsPerLine(): array
    {
        return array_values(array_map(
            fn (array $line): int => $this->isBedLine((int) $line['room_type_id']) ? max(1, (int) ($line['beds'] ?? 1)) : 1,
            $this->input('lines', []),
        ));
    }

    /**
     * @var array<int, bool>|null
     */
    private ?array $bedTypes = null;

    protected function isBedLine(int $roomTypeId): bool
    {
        if ($this->bedTypes === null) {
            /** @var Property $property */
            $property = $this->route('property');
            $this->bedTypes = RoomType::query()
                ->where('property_id', $property->id)
                ->whereIn('id', array_map(fn (array $line): int => (int) ($line['room_type_id'] ?? 0), $this->input('lines', [])))
                ->get(['id', 'sell_unit'])
                ->mapWithKeys(fn (RoomType $roomType): array => [$roomType->id => $roomType->sell_unit === SellUnit::Bed])
                ->all();
        }

        return $this->bedTypes[$roomTypeId] ?? false;
    }
}
