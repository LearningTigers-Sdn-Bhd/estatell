<?php

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\BookTour;
use App\Data\Packages\PackageQuoteData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facilities\TourQuoteRequest;
use App\Http\Requests\Facilities\TourRequest;
use App\Models\Event;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Services\Facilities\FacilityBookingRefusals;
use App\Services\Packages\PackagePriceQuote;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Tours: day packages booked on a non-room reservation or a guest's reservation, from the Book tour Sheet. See
 * docs/09-packages/05-day-packages.md#book-a-tour.
 */
class TourController extends Controller
{
    /**
     * The tour's price for the party on its date, with its parts and pax tier, or why it has none.
     */
    public function quote(TourQuoteRequest $request, Property $property, PackagePriceQuote $priceQuote): JsonResponse
    {
        $plan = RatePlan::query()->where('property_id', $property->id)->dayPackages()->whereNull('archived_at')->find($request->integer('rate_plan_id'));
        $quote = $plan === null ? null : $priceQuote->dayTour($plan, CarbonImmutable::parse((string) $request->validated('tour_date')), $request->integer('adults'), array_values(array_map(intval(...), $request->validated('child_ages') ?? [])));

        return response()->json($quote ?? PackageQuoteData::refused(__('This tour has no price for this date or party.')));
    }

    public function store(TourRequest $request, Property $property, BookTour $bookTour, FacilityBookingRefusals $refusals): RedirectResponse
    {
        $result = $request->filled('reservation_id')
            ? $bookTour->forReservation($request->user(), Reservation::query()->where('property_id', $property->id)->findOrFail($request->integer('reservation_id')), $request->toInputData())
            : $bookTour->forEvent($request->user(), Event::query()->where('property_id', $property->id)->findOrFail($request->integer('event_id')), $request->toInputData());

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors($result));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':tour booked.', ['tour' => $result->booking?->tourRatePlan?->name])]);

        return back();
    }
}
