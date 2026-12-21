<?php

namespace App\Http\Controllers\Channels;

use App\Enums\PermissionEnum;
use App\Enums\PropertyProduct;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\Channels\Dashboard\ChannelBookingList;
use App\Services\Channels\Dashboard\ChannelDashboardChannels;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Channel Manager for a hotel: one view-only page with its OTAs and the bookings they sent. Reviews has its own
 * controller. See docs/21-channels/08-channel-manager-pages.md#hotel-page.
 */
class ChannelManagerController extends Controller
{
    public function overview(Request $request, Property $property, ChannelDashboardChannels $channels, ChannelBookingList $bookings): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->toString(),
            'channel' => $request->string('channel')->toString(),
        ];
        $withLinks = $property->product === PropertyProduct::FullPms && $request->user()->can(PermissionEnum::ReservationsView->value);

        return Inertia::render('channel-manager/overview', [
            'otas' => $channels->otas($property),
            'bookings' => $bookings->paginate($property, forHotel: true, withLinks: $withLinks, filters: $filters),
            'channels' => $bookings->channels($property),
            'filters' => $filters,
        ]);
    }
}
