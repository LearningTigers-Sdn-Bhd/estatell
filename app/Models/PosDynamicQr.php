<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Enums\PosDynamicQrStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PosDynamicQrFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One exact-amount dynamic DuitNow QR code generated via Curlec for an open POS order. Updated to Paid when the
 * `qr_code.credited` webhook arrives so the register and customer display reflect settlement in real time.
 *
 * @property int $id
 * @property int $property_id
 * @property int $pos_outlet_id
 * @property int $pos_order_id
 * @property int|null $pos_register_id
 * @property PaymentMode $payment_mode
 * @property string $provider
 * @property string $provider_qr_id
 * @property string $amount
 * @property string $currency
 * @property string|null $qr_payload
 * @property string|null $qr_image_url
 * @property PosDynamicQrStatus $status
 * @property string|null $gateway_payment_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $paid_at
 * @property array<string, mixed>|null $raw_response
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PosDynamicQr extends Model
{
    /** @use HasFactory<PosDynamicQrFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_mode' => PaymentMode::class,
            'amount' => 'decimal:2',
            'status' => PosDynamicQrStatus::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    public function isExpired(): bool
    {
        return $this->status === PosDynamicQrStatus::Pending && $this->expires_at->isPast();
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
     * @return BelongsTo<PosRegister, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'pos_register_id');
    }
}
