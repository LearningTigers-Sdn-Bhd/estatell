<?php

namespace App\Services\Pos;

use App\Enums\PosRoundingMode;
use App\Enums\PosTenderType;
use App\Models\PosDiningOption;
use App\Models\PosItem;
use App\Models\PosKitchenRoute;
use App\Models\PosKitchenStation;
use App\Models\PosOutlet;
use App\Models\PosOutletPaymentMethod;
use App\Models\PosRegister;
use App\Models\PosStaffPin;
use App\Models\PosTerminalDevice;
use App\Models\PosVoidReason;
use App\Models\Property;

/**
 * Checks whether a native POS outlet has everything configured before staff open their first shift: registers, cash
 * method, required accounting codes, menu items, void reasons, kitchen routing, staff PINs and registered terminals.
 * Reads only.
 */
class PosOutletReadiness
{
    /**
     * @return list<array{key: string, label: string, ready: bool, required: bool, hint: string, target: string}>
     */
    public function for(Property $property, PosOutlet $outlet): array
    {
        $hasRegister = PosRegister::query()
            ->where('pos_outlet_id', $outlet->id)
            ->where('active', true)
            ->exists();

        $hasCash = PosOutletPaymentMethod::query()
            ->where('pos_outlet_id', $outlet->id)
            ->where('tender_type', PosTenderType::Cash->value)
            ->where('active', true)
            ->exists();

        $diningOptions = PosDiningOption::query()
            ->where('pos_outlet_id', $outlet->id)
            ->where('active', true)
            ->get(['apply_service_charge', 'packaging_fee']);

        $needsServiceChargeCode = $diningOptions->contains(fn (PosDiningOption $opt): bool => $opt->apply_service_charge);
        $needsPackagingCode = $diningOptions->contains(fn (PosDiningOption $opt): bool => (float) $opt->packaging_fee > 0);
        $needsRoundingCode = $outlet->rounding_mode !== PosRoundingMode::None;

        $missingAccounts = [];

        if ($outlet->cash_variance_transaction_code_id === null) {
            $missingAccounts[] = __('Cash short or over');
        }

        if ($needsRoundingCode && $outlet->rounding_transaction_code_id === null) {
            $missingAccounts[] = __('Cash rounding');
        }

        if ($needsServiceChargeCode && $outlet->service_charge_transaction_code_id === null) {
            $missingAccounts[] = __('Service charge');
        }

        if ($needsPackagingCode && $outlet->packaging_transaction_code_id === null) {
            $missingAccounts[] = __('Packaging fee');
        }

        $hasMenu = PosItem::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->exists();

        $hasVoidReason = PosVoidReason::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->exists();

        $hasKitchenStation = PosKitchenStation::query()
            ->where('pos_outlet_id', $outlet->id)
            ->where('active', true)
            ->exists();

        $hasKitchenRoute = $hasKitchenStation && PosKitchenRoute::query()
            ->where('pos_outlet_id', $outlet->id)
            ->exists();

        $hasStaffPin = PosStaffPin::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->exists();

        $hasTerminal = PosTerminalDevice::query()
            ->where('property_id', $property->id)
            ->where('pos_outlet_id', $outlet->id)
            ->whereNull('revoked_at')
            ->exists();

        return [
            [
                'key' => 'register',
                'label' => __('At least one active register'),
                'ready' => $hasRegister,
                'required' => true,
                'hint' => __('Add a register to open shifts and take orders.'),
                'target' => 'tab:registers',
            ],
            [
                'key' => 'cash_method',
                'label' => __('Cash payment method'),
                'ready' => $hasCash,
                'required' => true,
                'hint' => __('Link an active Cash payment method so shifts can count the drawer.'),
                'target' => 'tab:registers',
            ],
            [
                'key' => 'accounts',
                'label' => __('Required accounting codes'),
                'ready' => $missingAccounts === [],
                'required' => true,
                'hint' => $missingAccounts === []
                    ? __('All required daily journal accounts are mapped.')
                    : __('Missing: :accounts.', ['accounts' => implode(', ', $missingAccounts)]),
                'target' => 'tab:accounting',
            ],
            [
                'key' => 'menu',
                'label' => __('Active menu items'),
                'ready' => $hasMenu,
                'required' => true,
                'hint' => __('Add categories and items so cashiers have products to ring up.'),
                'target' => 'route:menu',
            ],
            [
                'key' => 'void_reasons',
                'label' => __('Void reasons'),
                'ready' => $hasVoidReason,
                'required' => false,
                'hint' => __('Required whenever staff void a sent item or open check.'),
                'target' => 'route:void_reasons',
            ],
            [
                'key' => 'kitchen',
                'label' => __('Kitchen station and routing'),
                'ready' => $hasKitchenRoute,
                'required' => false,
                'hint' => $hasKitchenStation
                    ? __('Route menu categories or items to a kitchen station so tickets appear on KDS.')
                    : __('Add a kitchen station and route menu items if this outlet uses KDS.'),
                'target' => 'route:kitchen',
            ],
            [
                'key' => 'staff_terminal',
                'label' => __('Staff PINs & registered terminal'),
                'ready' => $hasStaffPin && $hasTerminal,
                'required' => false,
                'hint' => ! $hasStaffPin
                    ? __('Staff need a POS PIN for Terminal Mode and manager overrides.')
                    : __('Register a shared counter browser as a terminal for PIN sign-in and manager overrides.'),
                'target' => 'route:staff_pins',
            ],
        ];
    }

    /**
     * Missing required setup labels for one outlet, for concise warnings on the POS register launcher.
     *
     * @return list<string>
     */
    public function missingRequired(Property $property, PosOutlet $outlet): array
    {
        return array_values(array_map(
            fn (array $item): string => $item['label'],
            array_filter(
                $this->for($property, $outlet),
                fn (array $item): bool => $item['required'] && ! $item['ready'],
            ),
        ));
    }
}
