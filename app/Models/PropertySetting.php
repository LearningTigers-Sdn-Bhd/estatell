<?php

namespace App\Models;

use App\Enums\AiKeyStatus;
use App\Enums\KioskKeyMode;
use App\Enums\Locale;
use App\Enums\MissedArrivalPolicy;
use App\Enums\OverdueDeparturePolicy;
use App\Enums\OwnerRevenueBase;
use App\Enums\RegistrationCardHeader;
use App\Enums\RegistrationCardScope;
use App\Enums\WeekendNights;
use App\Models\Casts\AsCurrency;
use Brick\Money\Currency;
use Carbon\CarbonImmutable;
use Database\Factories\PropertySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property Currency $currency
 * @property string $time_zone
 * @property Locale $default_locale
 * @property string $check_in_time
 * @property string $check_out_time
 * @property int $arrival_grace_minutes
 * @property bool $auto_assign_rooms
 * @property bool $unit_owner_show_amounts Unit owners see room amounts in the owner portal. See docs/36-unit-owners/01-overview.md.
 * @property OwnerRevenueBase $owner_revenue_base
 * @property string $owner_default_share_percent
 * @property string $audit_time
 * @property bool $auto_audit_enabled
 * @property bool $auto_clean_on_check_out A room goes Clean, not Dirty, when its last guest checks out.
 * @property MissedArrivalPolicy $missed_arrival_policy
 * @property OverdueDeparturePolicy $overdue_departure_policy
 * @property RegistrationCardScope $registration_card_scope
 * @property RegistrationCardHeader $registration_card_header
 * @property bool $card_required_for_check_in
 * @property int|null $id_document_retention_days
 * @property string $security_deposit_amount
 * @property bool $allow_support_access
 * @property bool $allow_support_money_corrections
 * @property WeekendNights $weekend_nights
 * @property int $migration_window_days
 * @property int $agent_deposit_percent The share of the booking total an agent pays first.
 * @property int $agent_deposit_hours Hours after booking the deposit is due.
 * @property int $agent_full_payment_days Days before arrival the whole booking is due.
 * @property KioskKeyMode $kiosk_key_mode
 * @property bool $kiosk_walk_in_enabled
 * @property bool $concierge_walk_in_enabled
 * @property string|null $house_rules
 * @property bool $concierge_name_check_in_enabled A guest may open an arriving stay by the name on the booking; every guest must then upload an ID photo.
 * @property bool $concierge_refund_requests_enabled
 * @property int $kiosk_idle_timeout_seconds
 * @property string|null $arrival_instructions
 * @property string|null $departure_instructions
 * @property bool $front_desk_open_24h
 * @property string|null $front_desk_opens_at
 * @property string|null $front_desk_closes_at
 * @property string|null $front_desk_whatsapp
 * @property string|null $after_hours_message
 * @property string|null $duty_manager_phone
 * @property string|null $emergency_phone
 * @property string|null $emergency_services_number
 * @property string|null $emergency_instructions
 * @property string|null $room_policy
 * @property string|null $payment_policy
 * @property string|null $other_policies
 * @property string|null $front_desk_phone
 * @property string|null $front_desk_email
 * @property string|null $front_desk_extension
 * @property bool $concierge_location_check_enabled Guests must be at the property to check in on the Concierge page.
 * @property bool $concierge_test_payments_enabled Concierge stay payments use Curlec's test system, so no real money moves.
 * @property string|null $ai_handover_message What the AI assistant tells a guest when it hands over. Empty uses the built-in text.
 * @property int $ai_max_quote_rooms The most rooms one AI chat quote may hold, 1 to 10. A larger party is handed over as a group booking.
 * @property int|null $ai_monthly_cap_micros The AI assistant's monthly spend limit in millionths of a US dollar, set by the hotel. Empty is no cap.
 * @property string|null $ai_openai_key The hotel's own OpenAI key for the AI assistant, encrypted. Never sent to the browser in full.
 * @property AiKeyStatus|null $ai_key_status Whether the key works. Null is not tested yet.
 * @property CarbonImmutable|null $ai_key_checked_at
 * @property CarbonImmutable|null $ai_cap_warned_at When staff were last told the AI assistant reached 80% of its monthly cap.
 */
#[Fillable([
    'currency', 'time_zone', 'default_locale', 'check_in_time', 'check_out_time',
    'arrival_grace_minutes', 'auto_assign_rooms', 'unit_owner_show_amounts', 'audit_time', 'auto_audit_enabled', 'auto_clean_on_check_out',
    'missed_arrival_policy', 'overdue_departure_policy', 'owner_revenue_base', 'owner_default_share_percent',
    'registration_card_scope', 'registration_card_header', 'card_required_for_check_in', 'id_document_retention_days',
    'security_deposit_amount', 'allow_support_access', 'allow_support_money_corrections', 'weekend_nights',
    'migration_window_days', 'agent_deposit_percent', 'agent_deposit_hours', 'agent_full_payment_days',
    'kiosk_key_mode', 'kiosk_walk_in_enabled', 'kiosk_idle_timeout_seconds', 'concierge_walk_in_enabled', 'house_rules', 'concierge_refund_requests_enabled',
    'arrival_instructions', 'departure_instructions', 'front_desk_open_24h', 'front_desk_opens_at', 'front_desk_closes_at',
    'front_desk_whatsapp', 'after_hours_message', 'duty_manager_phone', 'emergency_phone', 'emergency_services_number', 'emergency_instructions',
    'room_policy', 'payment_policy', 'other_policies', 'front_desk_phone', 'front_desk_email', 'front_desk_extension',
    'concierge_location_check_enabled', 'concierge_name_check_in_enabled', 'concierge_test_payments_enabled', 'ai_handover_message', 'ai_monthly_cap_micros',
    'ai_openai_key', 'ai_key_status', 'ai_key_checked_at', 'ai_cap_warned_at', 'ai_max_quote_rooms',
])]
class PropertySetting extends Model
{
    /** @use HasFactory<PropertySettingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'currency' => AsCurrency::class,
            'default_locale' => Locale::class,
            'arrival_grace_minutes' => 'integer',
            'auto_assign_rooms' => 'boolean',
            'unit_owner_show_amounts' => 'boolean',
            'owner_revenue_base' => OwnerRevenueBase::class,
            'owner_default_share_percent' => 'decimal:2',
            'auto_audit_enabled' => 'boolean',
            'auto_clean_on_check_out' => 'boolean',
            'missed_arrival_policy' => MissedArrivalPolicy::class,
            'overdue_departure_policy' => OverdueDeparturePolicy::class,
            'registration_card_scope' => RegistrationCardScope::class,
            'registration_card_header' => RegistrationCardHeader::class,
            'card_required_for_check_in' => 'boolean',
            'id_document_retention_days' => 'integer',
            'security_deposit_amount' => 'decimal:2',
            'allow_support_access' => 'boolean',
            'allow_support_money_corrections' => 'boolean',
            'weekend_nights' => WeekendNights::class,
            'migration_window_days' => 'integer',
            'agent_deposit_percent' => 'integer',
            'agent_deposit_hours' => 'integer',
            'agent_full_payment_days' => 'integer',
            'kiosk_key_mode' => KioskKeyMode::class,
            'kiosk_walk_in_enabled' => 'boolean',
            'concierge_walk_in_enabled' => 'boolean',
            'concierge_refund_requests_enabled' => 'boolean',
            'concierge_name_check_in_enabled' => 'boolean',
            'concierge_location_check_enabled' => 'boolean',
            'concierge_test_payments_enabled' => 'boolean',
            'front_desk_open_24h' => 'boolean',
            'kiosk_idle_timeout_seconds' => 'integer',
            'ai_monthly_cap_micros' => 'integer',
            'ai_max_quote_rooms' => 'integer',
            'ai_openai_key' => 'encrypted',
            'ai_key_status' => AiKeyStatus::class,
            'ai_key_checked_at' => 'immutable_datetime',
            'ai_cap_warned_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
