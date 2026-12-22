<?php

namespace App\Http\Controllers\Api\Booking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\CalendarRequest;
use App\Http\Requests\Booking\PlacePartyRequest;
use App\Http\Requests\Booking\PriceBookingBasketRequest;
use App\Http\Requests\Booking\StayRequest;
use App\Http\Resources\Booking\V1\BookingCalendarDayResource;
use App\Http\Resources\Booking\V1\BookingOfferResource;
use App\Http\Resources\Booking\V1\BookingPlacementResource;
use App\Http\Resources\Booking\V1\BookingPricingResource;
use App\Http\Resources\Booking\V1\BookingSearchResultResource;
use App\Http\Responses\ApiError;
use App\Models\Property;
use App\Services\BookingEngine\BookingBasket;
use App\Services\BookingEngine\BookingCalendar;
use App\Services\BookingEngine\BookingOffers;
use App\Services\BookingEngine\BookingPlacement;
use App\Services\BookingEngine\BookingSearch;
use App\Services\BookingEngine\BookingWindow;
use Illuminate\Http\JsonResponse;

class StayController extends Controller
{
    /**
     * @return array<int, mixed>
     */
    public function calendar(CalendarRequest $request, BookingCalendar $calendar): array
    {
        return BookingCalendarDayResource::collection($calendar->forRange($request->attributes->get('booking_property'), $request->from(), $request->to()))->resolve($request);
    }

    /**
     * @return array<int, mixed>|JsonResponse
     */
    public function offers(StayRequest $request, BookingOffers $offers, BookingWindow $window): array|JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        if (! $window->contains($property, $request->arrival())) {
            return ApiError::response('outside_window', __('Choose an arrival from today to :months months ahead.', ['months' => BookingWindow::MONTHS_AHEAD]), 422);
        }

        return BookingOfferResource::collection($offers->forStay(
            $property,
            $request->arrival(),
            $request->departure(),
            $request->integer('adults'),
            $request->childAges(),
            $request->filled('nationality') ? $request->string('nationality')->toString() : null,
        ))->resolve($request);
    }

    /**
     * The price of the rooms a guest chose. With no nationality, the guest is priced as a local guest.
     */
    public function pricing(PriceBookingBasketRequest $request, BookingBasket $basket, BookingWindow $window): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        if (! $window->contains($property, $request->arrival())) {
            return ApiError::response('outside_window', __('Choose an arrival from today to :months months ahead.', ['months' => BookingWindow::MONTHS_AHEAD]), 422);
        }

        $price = $basket->price(
            $property,
            $request->arrival(),
            $request->departure(),
            $request->lines(),
            $request->filled('nationality') ? $request->string('nationality')->toString() : (string) $property->country_code,
        );

        if ($price->refusal !== null) {
            return ApiError::response($price->refusal, (string) $price->message, 422);
        }

        return response()->json((new BookingPricingResource($price))->resolve($request));
    }

    /**
     * Who sleeps in each room the guest chose, and what one more room costs. With no nationality, the guest is priced as a
     * local guest.
     */
    public function placement(PlacePartyRequest $request, BookingPlacement $placement, BookingWindow $window): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        if (! $window->contains($property, $request->arrival())) {
            return ApiError::response('outside_window', __('Choose an arrival from today to :months months ahead.', ['months' => BookingWindow::MONTHS_AHEAD]), 422);
        }

        $placed = $placement->place(
            $property,
            $request->arrival(),
            $request->departure(),
            $request->integer('adults'),
            $request->childAges(),
            $request->rooms(),
            $request->filled('nationality') ? $request->string('nationality')->toString() : (string) $property->country_code,
        );

        if ($placed->refusal !== null) {
            return ApiError::response($placed->refusal, (string) $placed->message, 422);
        }

        return response()->json((new BookingPlacementResource($placed))->resolve($request));
    }

    /**
     * @return array<int, mixed>
     */
    public function search(StayRequest $request, BookingSearch $search): array
    {
        return BookingSearchResultResource::collection($search->lowestPrices(
            $request->attributes->get('booking_client'),
            $request->arrival(),
            $request->departure(),
            $request->integer('adults'),
            $request->childAges(),
        ))->resolve($request);
    }
}
