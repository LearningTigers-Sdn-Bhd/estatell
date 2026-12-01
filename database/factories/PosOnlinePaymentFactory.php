<?php

namespace Database\Factories;

use App\Enums\PaymentMode;
use App\Enums\PosOnlinePaymentStatus;
use App\Models\PosOnlinePayment;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PosOnlinePayment>
 */
class PosOnlinePaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'pos_outlet_id' => PosOutlet::factory(),
            'pos_order_id' => PosOrder::factory(),
            'pos_qr_session_id' => null,
            'payment_mode' => PaymentMode::Live,
            'provider' => 'curlec',
            'gateway_order_id' => 'order_'.Str::lower(Str::random(14)),
            'gateway_payment_id' => null,
            'amount' => '45.00',
            'tip_amount' => '0.00',
            'currency' => 'MYR',
            'status' => PosOnlinePaymentStatus::Pending,
            'paid_at' => null,
            'raw_payload' => null,
        ];
    }
}
