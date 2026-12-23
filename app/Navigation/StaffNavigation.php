<?php

namespace App\Navigation;

use App\Data\Navigation\NavContextData;
use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Data\Navigation\StaffNavigationData;
use App\Enums\NavigationContext;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Builds the staff sidebar from one navigation class per context.
 * Empty groups and contexts are dropped, so a context shows only when it has items.
 */
class StaffNavigation
{
    public function __construct(
        private FrontDeskNavigation $frontDesk,
        private PosNavigation $pos,
        private UnitOwnersNavigation $unitOwners,
        private FinanceNavigation $finance,
        private ProductsNavigation $products,
        private ReportsNavigation $reports,
        private ActivityLogNavigation $activityLog,
        private SettingsNavigation $settings,
    ) {}

    public function build(Property $property, User $user, ?string $routeName): StaffNavigationData
    {
        $contexts = [];

        foreach (NavigationContext::cases() as $context) {
            $groups = array_values(array_filter(
                array_map(fn (NavGroupData $group): NavGroupData => $this->forProduct($property, $group), $this->groupsFor($context, $property, $user)),
                fn (NavGroupData $group): bool => $group->items !== [],
            ));

            if ($groups === []) {
                continue;
            }

            $contexts[] = new NavContextData(
                key: $context,
                label: $context->label(),
                icon: $context->icon(),
                href: $this->landingHref($groups),
                groups: $groups,
            );
        }

        return new StaffNavigationData(active: NavigationContext::forRoute($routeName), contexts: $contexts);
    }

    /**
     * Leaves out the items whose page the property's product does not open (Channel Manager only). Each item's route is
     * found from its link, so the menu and `EnsureProductAllowsPage` follow the same list.
     */
    private function forProduct(Property $property, NavGroupData $group): NavGroupData
    {
        if ($property->product->allowedRoutes() === null) {
            return $group;
        }

        $routes = app('router')->getRoutes();
        $items = array_values(array_filter($group->items, function (NavItemData $item) use ($property, $routes): bool {
            try {
                return $property->product->allowsRoute($routes->match(Request::create($item->href))->getName());
            } catch (HttpExceptionInterface) {
                return false;
            }
        }));

        return new NavGroupData($group->label, $items);
    }

    /**
     * Prefer the first in-shell item so switching areas lands inside the sidebar; fall back to the first item when
     * every item opens in a dedicated fullscreen tab (such as a cashier with POS register access only).
     *
     * @param  non-empty-list<NavGroupData>  $groups
     */
    private function landingHref(array $groups): string
    {
        foreach ($groups as $group) {
            foreach ($group->items as $item) {
                if (! $item->external) {
                    return $item->href;
                }
            }
        }

        return $groups[0]->items[0]->href;
    }

    /**
     * Each context class leaves out the items the user has no permission for.
     *
     * @return list<NavGroupData>
     */
    private function groupsFor(NavigationContext $context, Property $property, User $user): array
    {
        return match ($context) {
            NavigationContext::FrontDesk => $this->frontDesk->groups($property, $user),
            NavigationContext::Pos => $this->pos->groups($property, $user),
            NavigationContext::Settings => $this->settings->groups($property, $user),
            NavigationContext::UnitOwners => $this->unitOwners->groups($property, $user),
            NavigationContext::Finance => $this->finance->groups($property, $user),
            NavigationContext::Products => $this->products->groups($property, $user),
            NavigationContext::Reports => $this->reports->groups($property, $user),
            NavigationContext::ActivityLog => $this->activityLog->groups($property, $user),
            NavigationContext::GroupFrontDesk, NavigationContext::GroupReports => [],
        };
    }
}
