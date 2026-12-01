<?php

namespace Database\Factories;

use App\Enums\PosPurchaseOrderStatus;
use App\Models\PosOutlet;
use App\Models\PosPurchaseOrder;
use App\Models\PosSupplier;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PosPurchaseOrder>
 */
class PosPurchaseOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'pos_outlet_id' => PosOutlet::factory(),
            'pos_supplier_id' => PosSupplier::factory(),
            'po_number' => 'PO-'.Str::upper(Str::random(6)),
            'status' => PosPurchaseOrderStatus::Draft,
            'expected_date' => now()->addDays(2)->toDateString(),
            'note' => null,
            'created_by_user_id' => User::factory(),
            'received_by_user_id' => null,
            'received_at' => null,
        ];
    }
}
