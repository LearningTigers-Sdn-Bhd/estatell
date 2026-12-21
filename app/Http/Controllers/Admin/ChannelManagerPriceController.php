<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Commissions\SetChannelManagerPrice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreChannelManagerPriceRequest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * The Channel Manager only price: the platform default, or one property's own. Platform admins only.
 * See docs/30-commission-fees/07-channel-manager-only-price.md.
 */
class ChannelManagerPriceController extends Controller
{
    /**
     * The platform default price from a start date.
     */
    public function store(StoreChannelManagerPriceRequest $request, SetChannelManagerPrice $setPrice): RedirectResponse
    {
        $this->toast($setPrice($request->user(), null, $request->price(), $request->effectiveFrom()) !== null);

        return to_route('admin.settings.commissions');
    }

    /**
     * One property's own price from a start date.
     */
    public function storeForProperty(StoreChannelManagerPriceRequest $request, Property $property, SetChannelManagerPrice $setPrice): RedirectResponse
    {
        $this->toast($setPrice($request->user(), $property, $request->price(), $request->effectiveFrom()) !== null);

        return to_route('admin.properties.commissions', $property->code);
    }

    private function toast(bool $saved): void
    {
        Inertia::flash('toast', $saved
            ? ['type' => 'success', 'message' => __('Channel Manager only price saved.')]
            : ['type' => 'error', 'message' => __('There is already a price from that date.')]);
    }
}
