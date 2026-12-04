<?php

namespace App\Navigation;

use App\Data\Navigation\NavItemData;
use App\Data\UnitOwners\OwnerSwitcherData;
use App\Models\UnitOwnerUser;
use App\Models\User;
use App\Services\UnitOwners\OwnerProperties;
use Illuminate\Http\Request;

class OwnerNavigation
{
    public function __construct(private OwnerProperties $properties) {}

    /** @return list<NavItemData> */
    public function items(Request $request): array
    {
        $link = $request->attributes->get('unitOwnerLink');

        if (! $link instanceof UnitOwnerUser) {
            return [
                new NavItemData(title: __('Dashboard'), href: route('owner.index', absolute: false), icon: 'layout-grid', active: $request->routeIs('owner.index')),
            ];
        }

        $code = ['property' => $link->property->code];

        return [
            new NavItemData(title: __('Dashboard'), href: route('owner.show', $code, absolute: false), icon: 'layout-grid', active: $request->routeIs('owner.show')),
            new NavItemData(title: __('Calendar'), href: route('owner.calendar', $code, absolute: false), icon: 'calendar-range', active: $request->routeIs('owner.calendar')),
            new NavItemData(title: __('Bookings'), href: route('owner.bookings', $code, absolute: false), icon: 'book-open', active: $request->routeIs('owner.bookings')),
            new NavItemData(title: __('Summary'), href: route('owner.summary', $code, absolute: false), icon: 'chart-column', active: $request->routeIs('owner.summary')),
            new NavItemData(title: __('Statements'), href: route('owner.statements', $code, absolute: false), icon: 'file-text', active: $request->routeIs('owner.statements', 'owner.statement', 'owner.statement.*')),
            new NavItemData(title: __('Bank details'), href: route('owner.bank', $code, absolute: false), icon: 'landmark', active: $request->routeIs('owner.bank')),
        ];
    }

    public function property(Request $request): ?OwnerSwitcherData
    {
        $link = $request->attributes->get('unitOwnerLink');

        return $link instanceof UnitOwnerUser
            ? OwnerSwitcherData::fromProperty($link->property->loadMissing('media'))
            : null;
    }

    /** @return list<OwnerSwitcherData>|null */
    public function switcher(Request $request, User $user): ?array
    {
        $link = $request->attributes->get('unitOwnerLink');

        return $link instanceof UnitOwnerUser
            ? array_values($this->properties->activeLinks($user, exceptPropertyId: $link->property_id)
                ->map(fn (UnitOwnerUser $other): OwnerSwitcherData => OwnerSwitcherData::fromProperty($other->property))
                ->all())
            : null;
    }
}
