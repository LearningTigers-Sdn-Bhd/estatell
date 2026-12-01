<?php

namespace App\Actions\Pos;

use App\Enums\PermissionEnum;
use App\Features\Pos;
use App\Models\PosIngredient;
use App\Models\PosOutlet;
use App\Models\Property;
use App\Models\User;
use App\Notifications\PosLowStockAlert;
use App\Services\Notifications\MailActorResolver;
use App\Services\Pos\PosStockBalances;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;

/**
 * Checks an outlet's active ingredients against their `low_stock_threshold` and notifies property staff who hold
 * `pos.inventory` or `pos.manage` via email and database notification. Uses a 12-hour per-outlet cooldown for
 * scheduled runs unless `$force` is true (manual trigger from Inventory settings).
 */
class SendLowStockAlerts
{
    public const int COOLDOWN_HOURS = 12;

    public function __construct(private PosStockBalances $balances) {}

    public function __invoke(Property $property, PosOutlet $outlet, bool $force = false, ?User $actor = null): int
    {
        if (! Feature::for($property)->active(Pos::class) || $outlet->property_id !== $property->id || ! $outlet->pos_enabled || ! $outlet->active) {
            return 0;
        }

        $cacheKey = "pos:low-stock-alert:{$outlet->id}";

        if (! $force && Cache::has($cacheKey)) {
            return 0;
        }

        $ingredients = PosIngredient::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->whereNotNull('low_stock_threshold')
            ->orderBy('name')
            ->get();

        if ($ingredients->isEmpty()) {
            return 0;
        }

        $onHandMap = $this->balances->forOutlet($outlet->id);
        $low = [];

        foreach ($ingredients as $ingredient) {
            $onHand = BigDecimal::of($onHandMap[$ingredient->id] ?? '0');
            $threshold = BigDecimal::of((string) $ingredient->low_stock_threshold);

            if ($onHand->isLessThanOrEqualTo($threshold)) {
                $low[] = [
                    'name' => $ingredient->name,
                    'onHand' => rtrim(rtrim($onHand->__toString(), '0'), '.') ?: '0',
                    'threshold' => rtrim(rtrim($threshold->__toString(), '0'), '.') ?: '0',
                    'baseUnit' => $ingredient->base_unit,
                ];
            }
        }

        if ($low === []) {
            return 0;
        }

        $recipients = User::query()
            ->where('property_id', $property->id)
            ->whereNull('deactivated_at')
            ->get()
            ->filter(fn (User $user): bool => $user->checkPermissionTo(PermissionEnum::PosInventory->value) || $user->checkPermissionTo(PermissionEnum::PosManage->value))
            ->values();

        if ($recipients->isEmpty()) {
            return 0;
        }

        $notification = new PosLowStockAlert(
            propertyCode: $property->code,
            propertyName: $property->name,
            outletName: $outlet->name,
            outletId: $outlet->id,
            items: $low,
        );

        Context::scope(
            fn () => Notification::send($recipients, $notification),
            hidden: [MailActorResolver::PROPERTY_CONTEXT_KEY => $property->id],
        );

        Cache::put($cacheKey, now()->toIso8601String(), now()->addHours(self::COOLDOWN_HOURS));

        $log = activity()->performedOn($outlet)->event('pos.low_stock_alert_sent')
            ->withProperties([
                'property_id' => $property->id,
                'low_count' => count($low),
                'recipients' => $recipients->count(),
            ]);

        if ($actor !== null) {
            $log->causedBy($actor);
        }

        $log->log('POS low-stock alert sent');

        return count($low);
    }
}
