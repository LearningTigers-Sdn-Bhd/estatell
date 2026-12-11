<?php

namespace App\Http\Controllers\Channels;

use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ChannelInventoryRequest;
use App\Models\Property;
use App\Services\Channels\Dashboard\ChannelActivity;
use App\Services\Channels\Dashboard\ChannelBookingList;
use App\Services\Channels\Dashboard\ChannelDashboardChannels;
use App\Services\Channels\Dashboard\ChannelInventory;
use App\Services\Channels\Dashboard\ChannelOverview;
use App\Services\Property\PropertyToday;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Channel Manager for a hotel: its own property, view only. See docs/21-channels/08-channel-manager-pages.md.
 */
class ChannelManagerController extends Controller
{
    public function overview(Property $property, ChannelOverview $overview): Response
    {
        return Inertia::render('channel-manager/overview', ['overview' => $overview->forHotel($property)]);
    }

    public function inventory(ChannelInventoryRequest $request, Property $property, ChannelInventory $inventory, PropertyToday $propertyToday): Response
    {
        $property->loadMissing(['settings', 'channelProperty']);
        $from = $inventory->firstDate($property, $request->validated('from'));

        return Inertia::render('channel-manager/inventory', [
            'grid' => $inventory->grid($property, $from),
            'check' => Inertia::defer(fn () => $inventory->check($property, $from, withValues: false)),
            'today' => $propertyToday->date($property)->toDateString(),
            'weekendDays' => $property->settings->weekend_nights->isoWeekdays(),
            'canOpenRates' => $request->user()->can(PermissionEnum::RatesView->value),
        ]);
    }

    public function bookings(Request $request, Property $property, ChannelBookingList $bookings): Response
    {
        $filters = $this->bookingFilters($request);

        return Inertia::render('channel-manager/bookings', [
            'bookings' => $bookings->paginate($property, forHotel: true, withLinks: $request->user()->can(PermissionEnum::ReservationsView->value), filters: $filters),
            'channels' => $bookings->channels($property),
            'filters' => $filters,
        ]);
    }

    public function channels(Property $property, ChannelDashboardChannels $channels): Response
    {
        return Inertia::render('channel-manager/channels', [
            'channels' => $property->channelProperty === null ? [] : $channels->forHotel($property->channelProperty),
        ]);
    }

    public function activity(Request $request, Property $property, ChannelActivity $activity): Response
    {
        $status = $request->string('status')->toString();

        return Inertia::render('channel-manager/activity', [
            'updates' => $activity->updates($property, forHotel: true, status: $status),
            'status' => $status,
        ]);
    }

    /**
     * @return array{search: string, status: string, channel: string}
     */
    private function bookingFilters(Request $request): array
    {
        return [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->toString(),
            'channel' => $request->string('channel')->toString(),
        ];
    }
}
