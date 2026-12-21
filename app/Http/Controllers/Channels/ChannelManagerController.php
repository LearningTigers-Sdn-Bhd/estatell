<?php

namespace App\Http\Controllers\Channels;

use App\Enums\ChannelBookingDate;
use App\Enums\PermissionEnum;
use App\Enums\PropertyProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ChannelBookingsRequest;
use App\Models\Property;
use App\Services\Channels\Dashboard\ChannelBookingList;
use App\Services\Channels\Dashboard\ChannelDashboardChannels;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Channel Manager for a hotel, view only: its OTAs, and the bookings they sent. Reviews has its own controller.
 * See docs/21-channels/08-channel-manager-pages.md#hotel-page.
 */
class ChannelManagerController extends Controller
{
    public function overview(Property $property, ChannelDashboardChannels $channels): Response
    {
        return Inertia::render('channel-manager/overview', ['otas' => $channels->otas($property)]);
    }

    public function bookings(ChannelBookingsRequest $request, Property $property, ChannelBookingList $bookings): Response
    {
        $filters = $request->filters();
        $withLinks = $property->product === PropertyProduct::FullPms && $request->user()->can(PermissionEnum::ReservationsView->value);

        return Inertia::render('channel-manager/bookings', [
            'bookings' => $bookings->paginate($property, forHotel: true, withLinks: $withLinks, filters: $filters),
            'channels' => $bookings->channels($property),
            'filters' => $filters,
            'dates' => ChannelBookingDate::options(),
        ]);
    }
}
