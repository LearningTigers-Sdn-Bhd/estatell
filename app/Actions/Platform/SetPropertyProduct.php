<?php

namespace App\Actions\Platform;

use App\Enums\PlatformFeature;
use App\Enums\PropertyProduct;
use App\Models\Property;
use App\Models\User;

/**
 * Sets what a property uses estatell for, and logs the change. Channel Manager only also turns the Channel Manager on,
 * since it is the product. Other features keep their value; their pages stay closed while the product does not allow
 * them. Does nothing when the product is unchanged. See docs/01-platform/12-channel-manager-only.md.
 */
class SetPropertyProduct
{
    public function __construct(private SetPropertyFeature $setPropertyFeature) {}

    public function __invoke(User $admin, Property $property, PropertyProduct $product): void
    {
        $previous = $property->product;

        if ($previous === $product) {
            return;
        }

        $property->update(['product' => $product]);

        if ($product === PropertyProduct::ChannelManagerOnly) {
            ($this->setPropertyFeature)($admin, $property, PlatformFeature::ChannelManager, true);
        }

        activity()
            ->performedOn($property)
            ->causedBy($admin)
            ->event('property.product_changed')
            ->withProperties(['from' => $previous->value, 'to' => $product->value])
            ->log("Product changed to {$product->label()}");
    }
}
