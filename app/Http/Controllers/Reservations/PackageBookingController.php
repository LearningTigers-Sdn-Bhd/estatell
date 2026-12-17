<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Packages\AddTripStay;
use App\Actions\Packages\CancelLinkedPackageStay;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Packages\PayTrip;
use App\Actions\Packages\PayTripResult;
use App\Data\Packages\PackageBookingOptionData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Packages\PackageQuoteData;
use App\Data\Property\CurrencyData;
use App\Enums\BillingMode;
use App\Enums\CollectedTaxesPayer;
use App\Enums\PermissionEnum;
use App\Enums\PricingBasis;
use App\Enums\RemarkKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\AddTripStayRequest;
use App\Http\Requests\Reservations\CancelLinkedPackageStayRequest;
use App\Http\Requests\Reservations\PayTripRequest;
use App\Http\Requests\Reservations\QuotePackageBookingRequest;
use App\Http\Requests\Reservations\StorePackageBookingRequest;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\CityLedger\CompanyOptions;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Guests\CountryOptions;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Packages\PackageActivityOptions;
use App\Services\Packages\PackageBedSharing;
use App\Services\Packages\PackageBookingOptions;
use App\Services\Packages\PackageBookingRefusals;
use App\Services\Packages\PackagePriceQuote;
use App\Services\Packages\TripLodges;
use App\Services\Payments\PaymentRefusals;
use App\Services\Property\PropertyToday;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\SalesPeople;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The New trip page: stays at this lodge, other lodges of the group and third-party hotels, each on its own rate plan,
 * or pre-filled from a package's itinerary, and confirmed in one save. See docs/09-packages/04-cross-property-packages.md#booking.
 */
class PackageBookingController extends Controller
{
    public function create(Request $request, Property $property, PackageBookingOptions $packages, BookingSourceOptions $sources, CurrentBusinessDate $businessDate, PropertyToday $today): Response
    {
        $companies = $request->user()->can(PermissionEnum::CompanyView->value) ? app(CompanyOptions::class)->active($property) : [];

        $packageOptions = $packages->forUser($request->user(), $property);
        // Each package's suggested activities come from the lodge that sells it.
        $packageLodges = Property::query()->whereIn('id', array_unique([$property->id, ...array_map(fn (PackageBookingOptionData $option): int => $option->lodgeId, $packageOptions)]))->get();

        return Inertia::render('reservations/package', [
            'packages' => $packageOptions,
            'lodges' => app(TripLodges::class)->options($request->user(), $property),
            'activities' => array_merge(...$packageLodges->map(fn (Property $lodge): array => app(PackageActivityOptions::class)->forProperty($lodge))->all()),
            'sources' => $sources->forBooking($property, false, canUseCompany: $companies !== []),
            'companies' => $companies,
            'canOverrideCredit' => $request->user()->can(PermissionEnum::CompanyCreditOverride->value),
            'billingModes' => BillingMode::options(),
            'collectedTaxesPayers' => CollectedTaxesPayer::options(),
            'collectedTaxNames' => $companies === [] ? [] : app(CollectedTaxPayer::class)->taxNames($property->id),
            'salesPeople' => app(SalesPeople::class)->options($property),
            'marketSegments' => app(MarketSegments::class)->options($property),
            'today' => ($businessDate->date($property) ?? $today->date($property))->toDateString(),
            'countries' => app(CountryOptions::class)->options(),
            'defaultNationalityCode' => $property->country_code ?? 'MY',
            'remarkKinds' => RemarkKind::options(),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    /**
     * The fixed package price for the selling lodge's rooms (each in its own room type, else `room_type_id`), or why it
     * cannot be priced.
     */
    public function quote(QuotePackageBookingRequest $request, Property $property, PackagePriceQuote $priceQuote, PackageBedSharing $bedSharing): JsonResponse
    {
        $plan = RatePlan::query()->where('property_id', $property->id)->where('pricing_basis', PricingBasis::Package->value)->whereNull('archived_at')->find($request->integer('rate_plan_id'));

        if ($plan === null) {
            return response()->json(PackageQuoteData::refused(__('Pick a package of this lodge.')));
        }

        $rooms = array_values($request->validated('rooms'));
        $typeIds = array_map(fn (array $room): int => (int) ($room['room_type_id'] ?? 0) ?: $request->integer('room_type_id'), $rooms);
        $roomTypes = RoomType::query()->where('property_id', $property->id)->whereIn('id', $typeIds)->get()->keyBy('id');
        $breakdown = $priceQuote->breakdown($plan, CarbonImmutable::parse($request->string('start_date')->toString()), $bedSharing->lines($plan, array_merge(...array_map(
            fn (array $room, int $typeId): array => PackageLineInputData::forRoom($roomTypes->get($typeId), $typeId, (int) $room['adults'], array_values(array_map(intval(...), $room['child_ages'] ?? []))),
            $rooms,
            $typeIds,
        ))));

        return response()->json($breakdown ?? PackageQuoteData::refused(__('This package has no price for these dates or rooms.')));
    }

    /**
     * The Package card's Cancel on a linked partner stay.
     */
    public function cancelLinked(CancelLinkedPackageStayRequest $request, Property $property, Reservation $reservation, CancelLinkedPackageStay $cancelLinked): RedirectResponse
    {
        $refusal = $cancelLinked($request->user(), $reservation, $request->integer('linked_reservation_id'), $request->validated('reason'));

        Inertia::flash('toast', $refusal === null
            ? ['type' => 'success', 'message' => __('Linked stay cancelled.')]
            : ['type' => 'error', 'message' => match ($refusal) {
                CancelLinkedPackageStay::REFUSAL_ACCESS_DENIED => __('You cannot cancel at that lodge. Ask its owner for access with Manage reservations.'),
                CancelLinkedPackageStay::REFUSAL_NOTHING_TO_CANCEL => __('That stay has no confirmed room left to cancel.'),
                CancelLinkedPackageStay::REFUSAL_NOT_PARTNER => __('Cancel the selling stay in its own Cancel reservation dialog.'),
                UnitStayResult::REFUSAL_POLICY_NOT_FOUND => __('That lodge has no cancellation policy. Set one in its Settings first.'),
                default => __('That stay could not be cancelled. Open it and cancel it there.'),
            }]);

        return back();
    }

    /**
     * Add stay to trip, from the reservation page. A refusal comes back as a `form` error for the dialog.
     */
    public function addStay(AddTripStayRequest $request, Property $property, Reservation $reservation, AddTripStay $addTripStay, PackageBookingRefusals $refusals): RedirectResponse
    {
        $result = $addTripStay($request->user(), $property, $reservation, $request->toData());

        if ($result->isRefused()) {
            return back()->withErrors(['form' => current($refusals->errors($result))]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Stay added to the trip: :reference.', ['reference' => $result->stays[0]->reference])]);

        return back();
    }

    /**
     * Pay the trip, from the Trip card. A refusal comes back as a `form` error naming the lodge.
     */
    public function payTrip(PayTripRequest $request, Property $property, Reservation $reservation, PayTrip $payTrip, PaymentRefusals $paymentRefusals): RedirectResponse
    {
        $result = $payTrip($request->user(), $property, $reservation, $request->toData());

        if ($result->isRefused()) {
            $message = match ($result->refusal) {
                PayTripResult::REFUSAL_NOT_IN_TRIP => __('This booking is not part of a trip.'),
                PayTripResult::REFUSAL_METHOD_MISSING => __(':lodge has no active payment method like this one. Add it there, or pick another method.', ['lodge' => $result->lodgeName]),
                PayTripResult::REFUSAL_ACCESS_DENIED => __('You cannot record payments at :lodge. Ask its owner for access with Record payment.', ['lodge' => $result->lodgeName]),
                default => __(':lodge: :message', ['lodge' => $result->lodgeName, 'message' => current($paymentRefusals->errors((string) $result->refusal)) ?: __('The payment could not be recorded.')]),
            };

            return back()->withErrors(['form' => $message]);
        }

        $receipts = array_filter(array_map(fn ($payment): ?string => $payment->receipt_number, $result->payments));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Trip paid at :count lodge stay.|Trip paid across :count stays.', count($result->payments), ['count' => count($result->payments)]).($receipts === [] ? '' : ' '.__('Receipts: :numbers.', ['numbers' => implode(', ', $receipts)]))]);

        return back();
    }

    public function store(StorePackageBookingRequest $request, Property $property, CreatePackageBooking $createPackageBooking, PackageBookingRefusals $refusals): RedirectResponse
    {
        $result = $createPackageBooking($request->user(), $property, $request->toData());

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors($result))->withInput();
        }

        $others = count($result->partners) + count($result->stays) + ($result->seller !== null && $result->seller->isNot($result->lead) ? 1 : 0);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Trip booked: :reference and :count linked stay.|Trip booked: :reference and :count linked stays.', $others, ['reference' => $result->lead->reference, 'count' => $others])]);

        return to_route('reservations.show', ['property' => $property, 'reservation' => $result->lead]);
    }
}
