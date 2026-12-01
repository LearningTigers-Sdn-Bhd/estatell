<?php

namespace Database\Factories;

use App\Enums\PaymentMode;
use App\Enums\PosDynamicQrStatus;
use App\Models\PosDynamicQr;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PosDynamicQr>
 */
class PosDynamicQrFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'pos_outlet_id' => PosOutlet::factory(),
            'pos_order_id' => PosOrder::factory(),
            'pos_register_id' => null,
            'payment_mode' => PaymentMode::Live,
            'provider' => 'curlec',
            'provider_qr_id' => 'qr_'.Str::lower(Str::random(14)),
            'amount' => '25.00',
            'currency' => 'MYR',
            'qr_payload' => '00020101021226380016COM.DUITNOW.TEST',
            'qr_image_url' => null,
            'status' => PosDynamicQrStatus::Pending,
            'gateway_payment_id' => null,
            'expires_at' => now()->addMinutes(15),
            'paid_at' => null,
            'raw_response' => null,
        ];
    }

    public function paid(string $paymentId = 'pay_test_123'): static
    {
        return $this->state(fn (): array => [
            'status' => PosDynamicQrStatus::Paid,
            'gateway_payment_id' => $paymentId,
            'paid_at' => now(),
        ]);
    }
}
