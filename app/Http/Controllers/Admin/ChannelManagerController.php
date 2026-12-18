<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ChannelDashboardPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ChannelActivityRequest;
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
 * The Channel Manager for the estatell team: all properties, or the one in `?property=`.
 * See docs/21-channels/08-channel-manager-pages.md.
 */
class ChannelManagerController extends Controller
{
    public function overview(Request $request, ChannelOverview $overview): Response
    {
        $period = ChannelDashboardPeriod::tryFrom($request->string('period')->toString()) ?? ChannelDashboardPeriod::Last30Days;

        return $this->page('overview', $property = $this->property($request), [
            'overview' => $overview->forAdmin($property, $period, $request->boolean('compare')),
            'periods' => ChannelDashboardPeriod::options(),
        ]);
    }

    /**
     * The grid needs one property, so without one the page asks for it.
     */
    public function inventory(ChannelInventoryRequest $request, ChannelInventory $inventory, PropertyToday $propertyToday): Response
    {
        $property = $this->property($request);

        if ($property === null) {
            return $this->page('inventory', null, ['grid' => null]);
        }

        $from = $inventory->firstDate($property, $request->validated('from'));

        return $this->page('inventory', $property, [
            'grid' => $inventory->grid($property, $from),
            'check' => Inertia::defer(fn () => $inventory->check($property, $from, withValues: true)),
            'today' => $propertyToday->date($property)->toDateString(),
            'weekendDays' => $property->settings->weekend_nights->isoWeekdays(),
        ]);
    }

    public function bookings(Request $request, ChannelBookingList $bookings): Response
    {
        $property = $this->property($request);
        $filters = $this->bookingFilters($request);

        return $this->page('bookings', $property, [
            'bookings' => $bookings->paginate($property, forHotel: false, withLinks: false, filters: $filters),
            'channels' => $bookings->channels($property),
            'filters' => $filters,
        ]);
    }

    public function channels(Request $request, ChannelDashboardChannels $channels): Response
    {
        return $this->page('channels', $property = $this->property($request), ['channels' => $channels->forAdmin($property)]);
    }

    public function activity(ChannelActivityRequest $request, ChannelActivity $activity): Response
    {
        $property = $this->property($request);
        $filters = $request->filters();

        return $this->page('activity', $property, [
            'updates' => $activity->updates($property, forHotel: false, status: $filters['status'], search: $filters['search'], from: $filters['from'], to: $filters['to']),
            'alerts' => $activity->alerts($property, $filters['search'], $filters['from'], $filters['to']),
            'status' => $filters['status'],
            'filters' => $filters,
        ]);
    }

    /**
     * The property picked with `?property=`. An unknown code is a 404.
     */
    private function property(Request $request): ?Property
    {
        $code = $request->string('property')->toString();

        return $code === '' ? null : Property::query()->where('code', $code)->whereHas('channelProperty')->with(['settings', 'channelProperty'])->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(string $page, ?Property $property, array $props): Response
    {
        return Inertia::render("admin/channel-manager/{$page}", [
            'selected' => $property === null ? '' : $property->code,
            'properties' => Property::query()->whereHas('channelProperty')->orderBy('name')->get(['code', 'name'])->map(fn (Property $property): array => ['value' => $property->code, 'label' => $property->name]),
            ...$props,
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
