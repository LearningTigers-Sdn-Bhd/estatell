<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Enums\PosOnlinePaymentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PosOnlinePaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Curlec checkout session created for a guest paying their Table QR or Room QR check online.
 *
 * @property int $id
 * @property int $property_id
 * @property int $pos_outlet_id
 * @property int $pos_order_id
 * @property int|null $pos_qr_session_id
 * @property PaymentMode $payment_mode
 * @property string $provider
 * @property string $gateway_order_id
 * @property string|null $gateway_payment_id
 * @property string $amount
 * @property string $tip_amount
 * @property string $currency
 * @property PosOnlinePaymentStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property array<string, mixed>|null $raw_payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PosOnlinePayment extends Model
{
    /** @use HasFactory<PosOnlinePaymentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_mode' => PaymentMode::class,
            'amount' => 'decimal:2',
            'tip_amount' => 'decimal:2',
            'status' => PosOnlinePaymentStatus::class,
            'paid_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<PosOutlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(PosOutlet::class, 'pos_outlet_id');
    }

    /**
     * @return BelongsTo<PosOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PosOrder::class, 'pos_order_id');
    }

    /**
     * @return BelongsTo<PosQrSession, $this>
     */
    public function qrSession(): BelongsTo
    {
        return $this->belongsTo(PosQrSession::class, 'pos_qr_session_id');
    }
}
