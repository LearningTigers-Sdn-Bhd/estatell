<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\NavigationContext;
use App\Enums\PermissionEnum;
use App\Features\AccountingIntegration;
use App\Features\EInvoicing;
use App\Features\Pos;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\User;
use App\Services\Commissions\PropertyPayouts;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Finance context. Items the user has no permission for are left out.
 * See docs/design-system/09-app-shell.md.
 */
class FinanceNavigation
{
    public function __construct(private PropertyPayouts $payouts) {}

    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        $cityLedger = array_values(array_filter([
            $user->can(PermissionEnum::CompanyView->value) ? new NavItemData(
                title: __('Companies'),
                href: route('finance.city-ledger.companies.index', ['property' => $property->code], absolute: false),
                icon: 'building',
                active: request()->routeIs('finance.city-ledger.companies.*'),
            ) : null,
            $user->can(PermissionEnum::CompanyView->value) ? new NavItemData(
                title: __('Invoices'),
                href: route('finance.city-ledger.invoices.index', ['property' => $property->code], absolute: false),
                icon: 'receipt',
                active: request()->routeIs('finance.city-ledger.invoices.*'),
            ) : null,
            $user->can(PermissionEnum::CompanyView->value) ? new NavItemData(
                title: __('Aging'),
                href: route('finance.city-ledger.aging', ['property' => $property->code], absolute: false),
                icon: 'chart-column',
                active: request()->routeIs('finance.city-ledger.aging*'),
            ) : null,
        ]));

        $eInvoices = Feature::for($property)->active(EInvoicing::class) && $user->can(PermissionEnum::EInvoiceView->value) ? [
            new NavItemData(
                title: __('E-invoices'),
                href: route('finance.e-invoices.index', ['property' => $property->code], absolute: false),
                icon: 'file-check',
                active: request()->routeIs('finance.e-invoices.*'),
            ),
        ] : [];

        $posActive = Feature::for($property)->active(Pos::class);
        $pos = array_values(array_filter([
            $posActive && $user->can(PermissionEnum::PosView->value) ? new NavItemData(
                title: __('POS receipts'),
                href: route('finance.pos-orders.index', ['property' => $property->code], absolute: false),
                icon: 'receipt',
                active: request()->routeIs('finance.pos-orders.*'),
            ) : null,
            $posActive && $user->can(PermissionEnum::PosReports->value) ? new NavItemData(
                title: __('POS shifts'),
                href: route('finance.pos-shifts.index', ['property' => $property->code], absolute: false),
                icon: 'banknote',
                active: request()->routeIs('finance.pos-shifts.*'),
            ) : null,
            $posActive && $user->can(PermissionEnum::PosView->value) ? new NavItemData(
                title: __('POS API postings'),
                href: route('finance.pos-postings.index', ['property' => $property->code], absolute: false),
                icon: 'receipt',
                active: request()->routeIs('finance.pos-postings.*'),
            ) : null,
        ]));

        $ownerStatements = Feature::for($property)->active(UnitOwners::class) && $user->can(PermissionEnum::OwnerStatementsView->value) ? [
            new NavItemData(
                title: __('Owner statements'),
                href: route('finance.owner-statements.index', ['property' => $property->code], absolute: false),
                icon: 'file-text',
                active: request()->routeIs('finance.owner-statements.*'),
            ),
            new NavItemData(
                title: __('Property costs'),
                href: route('finance.property-costs.index', ['property' => $property->code], absolute: false),
                icon: 'receipt',
                active: request()->routeIs('finance.property-costs.*'),
            ),
        ] : [];

        $managesSettings = $user->can(PermissionEnum::SettingsManage->value);
        $setup = array_values(array_filter([
            $managesSettings ? new NavItemData(
                title: __('Bank accounts'),
                href: route('settings.bank-accounts.index', ['property' => $property->code], absolute: false),
                icon: 'banknote',
                active: request()->routeIs('settings.bank-accounts.*'),
            ) : null,
            $managesSettings ? new NavItemData(
                title: __('Agent payments'),
                href: route('settings.agent-payments.edit', ['property' => $property->code], absolute: false),
                icon: 'credit-card',
                active: request()->routeIs('settings.agent-payments.*'),
            ) : null,
            $managesSettings && Feature::for($property)->active(EInvoicing::class) ? new NavItemData(
                title: __('E-Invoice settings'),
                href: route('settings.e-invoice.general', ['property' => $property->code], absolute: false),
                icon: 'file-text',
                active: request()->routeIs('settings.e-invoice.*'),
            ) : null,
            $managesSettings && Feature::for($property)->active(AccountingIntegration::class) ? new NavItemData(
                title: __('Accounting'),
                href: route('settings.accounting.edit', ['property' => $property->code], absolute: false),
                icon: 'calculator',
                active: request()->routeIs('settings.accounting.*'),
            ) : null,
        ]));

        return [
            new NavGroupData(label: __('City ledger'), items: $cityLedger),
            new NavGroupData(label: __('POS'), items: $pos),
            new NavGroupData(label: __('E-invoicing'), items: $eInvoices),
            new NavGroupData(label: __('Unit owners'), items: $ownerStatements),
            new NavGroupData(label: __('Estatell'), items: $this->showsPayouts($property, $user, [...$cityLedger, ...$eInvoices, ...$pos, ...$ownerStatements, ...$setup]) ? [
                new NavItemData(
                    title: __('Payouts'),
                    href: route('finance.payouts.index', ['property' => $property->code], absolute: false),
                    icon: 'banknote',
                    active: request()->routeIs('finance.payouts.*'),
                ),
            ] : []),
            new NavGroupData(label: __('Setup'), items: $setup),
        ];
    }

    /**
     * Whether the Payouts item is listed. Its visibility check runs queries, so it runs only on Finance pages, or when
     * Payouts alone decides whether the user has a Finance area at all. Elsewhere the Finance sidebar is not drawn.
     *
     * @param  list<NavItemData>  $otherItems  The Finance items listed before Payouts.
     */
    private function showsPayouts(Property $property, User $user, array $otherItems): bool
    {
        if (! $user->can(PermissionEnum::PayoutsView->value)) {
            return false;
        }

        if ($otherItems !== [] && NavigationContext::forRoute(request()->route()?->getName()) !== NavigationContext::Finance) {
            return false;
        }

        return $this->payouts->isShown($property);
    }
}
