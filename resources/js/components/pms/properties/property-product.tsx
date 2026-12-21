import { router } from '@inertiajs/react';
import { Cable, Hotel } from 'lucide-react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { update } from '@/routes/admin/properties/product';

type Option = { value: string; label: string; description: string };

/**
 * What the property uses estatell for, above its features. Channel Manager only also turns the Channel Manager on and
 * closes every other property page. See docs/01-platform/12-channel-manager-only.md.
 */
export function PropertyProduct({
    code,
    product,
    products,
}: {
    code: string;
    product: string;
    products: Option[];
}) {
    return (
        <ChoiceCards
            id="product"
            legend="Product"
            value={product}
            onValueChange={(next) =>
                router.put(
                    update.url(code),
                    { product: next },
                    { preserveScroll: true },
                )
            }
            choices={products.map((option) => ({
                ...option,
                icon: option.value === 'channel_manager_only' ? Cable : Hotel,
            }))}
        />
    );
}
