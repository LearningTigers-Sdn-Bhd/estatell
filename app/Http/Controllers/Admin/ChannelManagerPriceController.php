<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Commissions\SetChannelManagerPrice;
use App\Actions\Platform\SetPropertyProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreChannelManagerPriceRequest;
use App\Http\Requests\Admin\UpdatePropertyProductRequest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Channel Manager only: what a property uses estatell for, and its price. Platform admins only.
 * See docs/01-platform/12-channel-manager-only.md and docs/30-commission-fees/07-channel-manager-only-price.md.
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

    public function product(UpdatePropertyProductRequest $request, Property $property, SetPropertyProduct $setProduct): RedirectResponse
    {
        $setProduct($request->user(), $property, $request->product());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product set to :product.', ['product' => $request->product()->label()])]);

        return back();
    }

    private function toast(bool $saved): void
    {
        Inertia::flash('toast', $saved
            ? ['type' => 'success', 'message' => __('Channel Manager only price saved.')]
            : ['type' => 'error', 'message' => __('There is already a price from that date.')]);
    }
}
