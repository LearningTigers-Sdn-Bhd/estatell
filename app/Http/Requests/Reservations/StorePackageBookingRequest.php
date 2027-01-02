<?php

namespace App\Http\Requests\Reservations;

use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\PackageActivityPickData;
use App\Enums\BillingMode;
use App\Enums\CollectedTaxesPayer;
use App\Enums\PermissionEnum;
use App\Enums\SellUnit;
use App\Http\Requests\Concerns\ValidatesRemarks;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Http\Requests\Guests\PickableGuest;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * The New trip page: the package it started from (optional), the booker (an existing guest or a new one), the rooms (adults and child
 * ages per room, the same at every lodge), and the stays in date order, each with its lodge, dates, room type and optional rate plan. `CreatePackageBooking`
 * checks the lodges, dates and prices.
 * See docs/09-packages/04-cross-property-packages.md#booking.
 */
class StorePackageBookingRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rate_plan_id' => ['nullable', 'integer'],
            'booking_source_id' => ['required', 'integer', Rule::exists('booking_sources', 'id')->where('property_id', $this->property()->id)->where('is_active', true)],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'guest_id' => ['nullable', 'integer', new PickableGuest($this->property(), $this->user())],
            ...GuestProfileRules::prefixed('booker.', $this->property()->country_code ?? 'MY', nameRequired: false),
            'booker.full_name' => ['required_without:guest_id', 'nullable', 'string', 'max:150'],
            'rooms' => ['required', 'array', 'min:1', 'max:20'],
            'rooms.*.adults' => ['required', 'integer', 'between:1,20'],
            'rooms.*.child_ages' => ['nullable', 'array', 'max:10'],
            'rooms.*.child_ages.*' => ['integer', 'between:0,17'],
            'rooms.*.room_types' => ['nullable', 'array', 'max:6'],
            'rooms.*.room_types.*' => ['nullable', 'integer'],
            'legs' => ['required', 'array', 'min:1', 'max:6'],
            'legs.*.property_id' => ['nullable', 'integer'],
            'legs.*.arrival_date' => ['required', 'date_format:Y-m-d'],
            'legs.*.departure_date' => ['required', 'date_format:Y-m-d', 'after:legs.*.arrival_date'],
            'legs.*.room_type_id' => ['required_with:legs.*.property_id', 'nullable', 'integer'],
            'legs.*.rate_plan_id' => ['nullable', 'integer'],
            'legs.*.hotel_name' => ['required_without:legs.*.property_id', 'nullable', 'string', 'max:150'],
            'legs.*.confirmation_number' => ['nullable', 'string', 'max:60'],
            'legs.*.notes' => ['nullable', 'string', 'max:500'],
            'legs.*.override_total' => ['nullable', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            'legs.*.override_reason' => ['required_with:legs.*.override_total', 'nullable', 'string', 'max:500'],
            'activities' => ['nullable', 'array', 'max:30'],
            'activities.*.facility_id' => ['required', 'integer'],
            'activities.*.booking_date' => ['required', 'date_format:Y-m-d'],
            'activities.*.starts_at' => ['required', 'date_format:H:i'],
            'activities.*.ends_at' => ['required', 'date_format:H:i', 'after:activities.*.starts_at'],
            'activities.*.quantity' => ['required', 'integer', 'between:1,999'],
            'override_total' => ['nullable', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            'override_reason' => ['required_with:override_total', 'nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'company_id' => ['nullable', 'integer'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
            'billing_mode' => ['nullable', Rule::enum(BillingMode::class)],
            'collected_taxes_payer' => ['nullable', Rule::enum(CollectedTaxesPayer::class)],
            'sales_person_id' => ['nullable', 'integer'],
            'market_segment_id' => ['nullable', 'integer'],
            'day_trips' => ['nullable', 'array', 'max:10'],
            ...AddDayTripRequest::fieldRules('day_trips.*.'),
            ...$this->remarkRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'booker.full_name.required_without' => __('Pick a guest or enter a name.'),
            'legs.*.room_type_id.required_with' => __('Pick a room type.'),
            'legs.*.hotel_name.required_without' => __('Enter the hotel name.'),
            'legs.*.departure_date.after' => __('The departure must be after the arrival.'),
            'override_reason.required_with' => __('Say why the package price changed.'),
            'legs.*.override_reason.required_with' => __('Say why the price changed.'),
            ...AddDayTripRequest::fieldMessages('day_trips.*.'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->checkOccupancy($validator);
            $this->checkBookingSource($validator);
        }];
    }

    /**
     * A Company / Travel agent source needs a company and `company.view`, as on the booking form. The booking engine source is never offered.
     */
    private function checkBookingSource(Validator $validator): void
    {
        $source = $validator->errors()->has('booking_source_id') ? null : BookingSource::query()->where('property_id', $this->property()->id)->find($this->integer('booking_source_id'));

        if ($source === null) {
            return;
        }

        if ($source->type->isBookingEngine() || ($source->type->requiresCompany() && ! $this->user()->can(PermissionEnum::CompanyView->value))) {
            $validator->errors()->add('booking_source_id', __('This booking source is not available. Pick another.'));
        } elseif ($source->type->requiresCompany() && ! $this->filled('company_id')) {
            $validator->errors()->add('company_id', __('Select the company.'));
        }
    }

    /**
     * Each room goes to a room type at each lodge (its own pick, else the stay's room type), so a room cannot hold more
     * adults or children than any of those room types takes: the same limit as the booking form. A room type sold by the bed has no limit, since
     * each guest takes a bed of their own. See docs/09-packages/04-cross-property-packages.md#booking.
     */
    private function checkOccupancy(Validator $validator): void
    {
        $legs = array_filter((array) $this->input('legs', []), fn (mixed $leg): bool => is_array($leg) && ! empty($leg['property_id']) && ! empty($leg['room_type_id']));
        $rooms = array_filter((array) $this->input('rooms', []), is_array(...));
        $typeIds = [];

        foreach ($legs as $legIndex => $leg) {
            $typeIds[] = (int) $leg['room_type_id'];

            foreach ($rooms as $room) {
                $typeIds[] = (int) ($room['room_types'][$legIndex] ?? 0);
            }
        }

        $roomTypes = RoomType::query()
            ->with('property:id,name')
            ->whereIn('id', array_filter($typeIds))
            ->get(['id', 'property_id', 'name', 'sell_unit', 'max_adults', 'max_children']);

        foreach ($rooms as $index => $room) {
            $adults = (int) ($room['adults'] ?? 0);
            $children = count((array) ($room['child_ages'] ?? []));

            foreach ($legs as $legIndex => $leg) {
                $typeId = (int) ($room['room_types'][$legIndex] ?? 0) ?: (int) $leg['room_type_id'];
                $roomType = $roomTypes->first(fn (RoomType $type): bool => $type->id === $typeId && $type->property_id === (int) $leg['property_id']);

                if ($roomType === null) {
                    if ($typeId !== (int) $leg['room_type_id']) {
                        $validator->errors()->add("rooms.{$index}.room_types.{$legIndex}", __('Pick a room type of this lodge.'));
                    }

                    continue;
                }

                if ($roomType->sell_unit === SellUnit::Bed) {
                    continue;
                }

                if ($adults > $roomType->max_adults && ! $validator->errors()->has("rooms.{$index}.adults")) {
                    $validator->errors()->add("rooms.{$index}.adults", __(':room at :property takes up to :max adults.', ['room' => $roomType->name, 'property' => $roomType->property->name, 'max' => $roomType->max_adults]));
                }

                if ($children > $roomType->max_children && ! $validator->errors()->has("rooms.{$index}.children")) {
                    $validator->errors()->add("rooms.{$index}.children", __(':room at :property takes up to :max children.', ['room' => $roomType->name, 'property' => $roomType->property->name, 'max' => $roomType->max_children]));
                }
            }
        }
    }

    public function toData(): PackageBookingData
    {
        $sellerId = $this->property()->id;
        $rooms = array_values($this->validated('rooms'));
        $legs = array_values($this->validated('legs'));
        // The package's activities go on its own stay, at the lodge that sells it.
        $packageLodgeId = $this->filled('rate_plan_id') ? (int) RatePlan::query()->whereKey($this->integer('rate_plan_id'))->value('property_id') : $sellerId;
        $activityLeg = array_key_first(array_filter($legs, fn (array $leg): bool => isset($leg['property_id']) && (int) $leg['property_id'] === $packageLodgeId && empty($leg['rate_plan_id'])));

        return new PackageBookingData(
            ratePlanId: $this->filled('rate_plan_id') ? $this->integer('rate_plan_id') : null,
            bookingSource: BookingSource::query()->where('property_id', $sellerId)->find($this->integer('booking_source_id')) ?? throw new LogicException('The booking source was validated.'),
            legs: array_map(fn (array $leg, int $legIndex): PackageLegInputData => new PackageLegInputData(
                propertyId: isset($leg['property_id']) ? (int) $leg['property_id'] : null,
                arrivalDate: CarbonImmutable::parse($leg['arrival_date']),
                departureDate: CarbonImmutable::parse($leg['departure_date']),
                lines: isset($leg['property_id']) ? $this->lines((int) $leg['property_id'], $legIndex, (int) $leg['room_type_id'], $rooms) : [],
                activities: $legIndex === $activityLeg ? $this->activities() : [],
                hotelName: isset($leg['property_id']) ? null : ($leg['hotel_name'] ?? null),
                confirmationNumber: $leg['confirmation_number'] ?? null,
                notes: $leg['notes'] ?? null,
                ratePlanId: isset($leg['property_id']) && ! empty($leg['rate_plan_id']) ? (int) $leg['rate_plan_id'] : null,
                overrideTotal: isset($leg['override_total']) && $leg['override_total'] !== '' ? (string) $leg['override_total'] : null,
                overrideReason: $leg['override_reason'] ?? null,
            ), $legs, array_keys($legs)),
            guests: [$this->filled('guest_id')
                ? new NewBookingGuestData(guestId: $this->integer('guest_id'), unitIndex: 0)
                : new NewBookingGuestData(profile: GuestProfileRules::attributes($this->validated('booker') ?? [], $this->property()->country_code ?? 'MY'), unitIndex: 0)],
            overrideTotal: $this->filled('override_total') ? (string) $this->validated('override_total') : null,
            overrideReason: $this->validated('override_reason'),
            remarks: $this->remarks(),
            notes: $this->validated('notes'),
            externalReference: $this->validated('external_reference'),
            companyId: $this->user()->can(PermissionEnum::CompanyView->value) && $this->filled('company_id') ? $this->integer('company_id') : null,
            creditOverrideReason: $this->user()->can(PermissionEnum::CompanyCreditOverride->value) ? $this->validated('credit_override_reason') : null,
            billingMode: BillingMode::tryFrom((string) $this->validated('billing_mode')) ?? BillingMode::MasterPays,
            collectedTaxesPayer: CollectedTaxesPayer::tryFrom((string) $this->validated('collected_taxes_payer')),
            salesPersonId: $this->filled('sales_person_id') ? $this->integer('sales_person_id') : null,
            marketSegmentId: $this->filled('market_segment_id') ? $this->integer('market_segment_id') : null,
            dayTrips: array_map(AddDayTripRequest::dayTrip(...), array_values($this->validated('day_trips') ?? [])),
        );
    }

    /**
     * The rooms at one lodge: a room for each party, or a bed for each guest when the room type is sold by the bed. Each
     * room takes its own room type for this stay (`room_types` keyed by the stay's position), else the stay's.
     *
     * @param  list<array{adults: int|string, child_ages?: list<int|string>, room_types?: array<int|string, int|string|null>}>  $rooms
     * @return list<PackageLineInputData>
     */
    private function lines(int $propertyId, int $legIndex, int $defaultRoomTypeId, array $rooms): array
    {
        $typeIds = array_map(fn (array $room): int => (int) ($room['room_types'][$legIndex] ?? 0) ?: $defaultRoomTypeId, $rooms);
        $roomTypes = RoomType::query()->where('property_id', $propertyId)->whereIn('id', $typeIds)->get()->keyBy('id');

        return array_merge(...array_map(
            fn (array $room, int $typeId): array => PackageLineInputData::forRoom($roomTypes->get($typeId), $typeId, (int) $room['adults'], array_map(intval(...), $room['child_ages'] ?? [])),
            $rooms,
            $typeIds,
        ));
    }

    /**
     * @return list<PackageActivityPickData>
     */
    private function activities(): array
    {
        return array_map(fn (array $pick): PackageActivityPickData => new PackageActivityPickData(
            facilityId: (int) $pick['facility_id'],
            bookingDate: (string) $pick['booking_date'],
            startsAt: (string) $pick['starts_at'],
            endsAt: (string) $pick['ends_at'],
            quantity: (int) $pick['quantity'],
        ), array_values($this->validated('activities') ?? []));
    }

    private function property(): Property
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property;
    }
}
