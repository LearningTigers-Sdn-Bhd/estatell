<?php

namespace App\Actions\Pos;

use App\Data\Pos\PosOrderLineInputData;
use App\Enums\PosAvailability;
use App\Enums\PosDiningKind;
use App\Enums\PosOperationMode;
use App\Enums\PosOrderSource;
use App\Enums\PosOrderStatus;
use App\Enums\PosPricingType;
use App\Enums\PosQrSessionKind;
use App\Enums\PosShiftStatus;
use App\Enums\UnitStatus;
use App\Models\PosDiningOption;
use App\Models\PosItemVariant;
use App\Models\PosModifierOption;
use App\Models\PosOrder;
use App\Models\PosOrderLine;
use App\Models\PosOutlet;
use App\Models\PosOutletItem;
use App\Models\PosQrSession;
use App\Models\PosShift;
use App\Models\ReservationUnit;
use App\Services\Pos\QrSessionState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A guest's QR order. A table order joins the table's open check, or opens one on the outlet's open shift. A room order joins
 * the unit's open room check at a room-service or poolside outlet, and only while the unit is checked in and can post.
 * Lines are added through `AddOrderLine` (with any chosen modifiers or combo selections) as Draft so the cashier approves
 * them with Fire, or fired immediately to the kitchen when `pos_outlets.qr_auto_accept` is enabled. Pay-first table orders
 * stay Draft until settlement. A refusal writes nothing.
 * See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
class PlaceQrOrder
{
    public function __construct(
        private AddOrderLine $addOrderLine,
        private FireOrderLines $fireOrderLines,
        private QrSessionState $state,
    ) {}

    /**
     * @param  list<array{variant_id: int, quantity: int, note: ?string, modifier_option_ids?: list<int>, combo_selections?: array<int, list<int>>}>  $lines
     */
    public function __invoke(PosQrSession $session, ?PosOutlet $outlet, array $lines, bool $allowNote = false): PosActionResult
    {
        try {
            return DB::transaction(fn (): PosActionResult => $this->place($session, $outlet, $lines, $allowNote));
        } catch (PosRefusedException $refused) {
            return PosActionResult::refused($refused->refusal);
        }
    }

    /**
     * @param  list<array{variant_id: int, quantity: int, note: ?string, modifier_option_ids?: list<int>, combo_selections?: array<int, list<int>>}>  $lines
     */
    private function place(PosQrSession $session, ?PosOutlet $outlet, array $lines, bool $allowNote): PosActionResult
    {
        $session = PosQrSession::query()->whereKey($session->id)->lockForUpdate()->first();

        if ($session === null) {
            return PosActionResult::refused('qr_invalid');
        }

        $state = ($this->state)($session);

        if ($state !== QrSessionState::ACTIVE) {
            return PosActionResult::refused('qr_'.$state);
        }

        if ($lines === []) {
            return PosActionResult::refused('order_empty');
        }

        $isTable = $session->kind === PosQrSessionKind::Table;
        $outlet = $isTable ? $session->outlet : $outlet;

        if ($outlet === null || $outlet->property_id !== $session->property_id || ! $outlet->pos_enabled || ! $outlet->active) {
            return PosActionResult::refused('outlet_invalid');
        }

        $shift = PosShift::query()->where('pos_outlet_id', $outlet->id)->where('status', PosShiftStatus::Open->value)->first();

        if ($shift === null) {
            return PosActionResult::refused('outlet_closed');
        }

        $unit = null;

        if ($isTable) {
            if ($session->table === null || ! $session->table->active) {
                return PosActionResult::refused('table_invalid');
            }

            $diningOption = PosDiningOption::query()->where('pos_outlet_id', $outlet->id)->where('kind', PosDiningKind::DineIn->value)->where('active', true)->first();
        } else {
            $unit = ReservationUnit::query()->where('property_id', $session->property_id)->find($session->reservation_unit_id);

            if ($unit === null || $unit->status !== UnitStatus::CheckedIn || $unit->no_post) {
                return PosActionResult::refused('unit_not_postable');
            }

            $diningOption = PosDiningOption::query()->where('pos_outlet_id', $outlet->id)->whereIn('kind', [PosDiningKind::RoomService->value, PosDiningKind::Poolside->value])->where('active', true)
                ->orderByRaw("case when kind = 'room_service' then 0 else 1 end")->first();
        }

        if ($diningOption === null) {
            return PosActionResult::refused('dining_option_invalid');
        }

        $property = $session->property()->firstOrFail();
        $payFirst = $isTable && $outlet->operation_mode === PosOperationMode::PayFirst;
        $order = $this->openCheck($session, $outlet, $shift, $diningOption, $unit, $payFirst);
        $addedParentIds = [];

        foreach ($lines as $line) {
            $modifierIds = array_map(intval(...), $line['modifier_option_ids'] ?? []);
            $comboSelections = $line['combo_selections'] ?? [];

            $qrRefusal = $this->checkQrEligibility($outlet, $line['variant_id'], $modifierIds, $comboSelections);

            if ($qrRefusal !== null) {
                throw new PosRefusedException($qrRefusal);
            }

            $result = ($this->addOrderLine)(null, $property, $order, new PosOrderLineInputData(
                variantId: $line['variant_id'],
                quantity: $line['quantity'],
                modifierOptionIds: $modifierIds,
                note: $allowNote ? ($line['note'] ?? null) : null,
                comboSelections: $comboSelections,
            ));

            if ($result->isRefused()) {
                throw new PosRefusedException((string) $result->refusal);
            }

            if ($result->model instanceof PosOrderLine) {
                $addedParentIds[] = $result->model->id;
            }
        }

        if (! $payFirst && $outlet->qr_auto_accept && $addedParentIds !== []) {
            $fireIds = array_values(array_map(
                intval(...),
                PosOrderLine::query()
                    ->where('pos_order_id', $order->id)
                    ->where(fn ($query) => $query->whereIn('id', $addedParentIds)->orWhereIn('parent_combo_line_id', $addedParentIds))
                    ->pluck('id')
                    ->all(),
            ));

            $fired = ($this->fireOrderLines)(null, $property, $order, $fireIds);

            if ($fired->isRefused()) {
                throw new PosRefusedException((string) $fired->refusal);
            }
        }

        return PosActionResult::saved($order->refresh());
    }

    /**
     * Guests on QR cannot order POS-only, variable-price, or weighed items, nor POS-only modifiers or combo parts.
     *
     * @param  list<int>  $modifierIds
     * @param  array<int, list<int>>  $comboSelections
     */
    private function checkQrEligibility(PosOutlet $outlet, int $variantId, array $modifierIds, array $comboSelections): ?string
    {
        $variant = PosItemVariant::query()->where('property_id', $outlet->property_id)->with('item')->find($variantId);

        if ($variant === null || $variant->item === null || $variant->item->sold_by_weight || $variant->pricing_type === PosPricingType::Variable) {
            return 'item_unavailable';
        }

        $outletItem = PosOutletItem::query()->where('pos_outlet_id', $outlet->id)->where('pos_item_variant_id', $variant->id)->first();

        if ($outletItem !== null && $outletItem->availability !== PosAvailability::All) {
            return 'item_unavailable';
        }

        if ($modifierIds !== []) {
            $blockedModifier = PosModifierOption::query()
                ->where('property_id', $outlet->property_id)
                ->whereIn('id', array_unique($modifierIds))
                ->where('availability', '!=', PosAvailability::All->value)
                ->exists();

            if ($blockedModifier) {
                return 'modifier_invalid';
            }
        }

        $comboVariantIds = array_values(array_unique(array_merge(...array_values($comboSelections ?: [[]]))));

        if ($comboVariantIds !== []) {
            $blockedPart = PosOutletItem::query()
                ->where('pos_outlet_id', $outlet->id)
                ->whereIn('pos_item_variant_id', $comboVariantIds)
                ->where('availability', '!=', PosAvailability::All->value)
                ->exists();

            if ($blockedPart) {
                return 'item_unavailable';
            }
        }

        return null;
    }

    private function openCheck(PosQrSession $session, PosOutlet $outlet, PosShift $shift, PosDiningOption $diningOption, ?ReservationUnit $unit, bool $payFirst): PosOrder
    {
        $existing = PosOrder::query()
            ->where('property_id', $session->property_id)
            ->where('pos_outlet_id', $outlet->id)
            ->where('status', PosOrderStatus::Open->value)
            ->when($unit === null, fn ($query) => $query->where('pos_table_id', $session->pos_table_id), fn ($query) => $query->where('reservation_unit_id', $unit->id)->where('source', PosOrderSource::RoomQr->value))
            ->first();

        if ($existing !== null) {
            if ($payFirst || $existing->pay_first_qr_session_id !== null) {
                throw new PosRefusedException('qr_check_awaiting_payment');
            }

            return $existing;
        }

        // Same lock as `CreatePosOrder`, so closing cannot start between this read and the new check.
        if (PosShift::query()->whereKey($shift->id)->lockForUpdate()->value('status') !== PosShiftStatus::Open) {
            throw new PosRefusedException('outlet_closed');
        }

        $order = new PosOrder;
        $order->guest_count = 1;
        $order->source = $unit === null ? PosOrderSource::TableQr : PosOrderSource::RoomQr;
        $order->property_id = $session->property_id;
        $order->pos_outlet_id = $outlet->id;
        $order->pos_shift_id = $shift->id;
        $order->client_uuid = (string) Str::uuid();
        $order->pos_dining_option_id = $diningOption->id;
        $order->pos_table_id = $unit === null ? $session->pos_table_id : null;
        $order->pay_first_qr_session_id = $payFirst ? $session->id : null;
        $order->reservation_unit_id = $unit?->id;
        $order->status = PosOrderStatus::Open;
        $order->opened_at = now();
        $order->save();

        return $order;
    }
}
