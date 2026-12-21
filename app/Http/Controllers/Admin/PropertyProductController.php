<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\SetPropertyProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePropertyProductRequest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * What a property uses estatell for: Full PMS or Channel Manager only. Platform admins only.
 * See docs/01-platform/12-channel-manager-only.md.
 */
class PropertyProductController extends Controller
{
    public function update(UpdatePropertyProductRequest $request, Property $property, SetPropertyProduct $setProduct): RedirectResponse
    {
        $setProduct($request->user(), $property, $request->product());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product set to :product.', ['product' => $request->product()->label()])]);

        return back();
    }
}
