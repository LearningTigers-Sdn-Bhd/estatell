<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What a guest types to find their booking: `reference` with `email_or_name`, or the older `short_code` with `email`, which
 * finds website bookings only. The token middleware has already checked the client.
 * See docs/29-booking-engine/02-api.md#find-a-booking.
 */
class FindOnlineBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required_without:short_code', 'prohibits:short_code,email', 'string', 'max:100'],
            'email_or_name' => ['required_with:reference', 'string', 'max:255'],
            'short_code' => ['required_without:reference', 'string', 'max:12'],
            'email' => ['required_with:short_code', 'string', 'email', 'max:255'],
        ];
    }

    public function usesReference(): bool
    {
        return $this->filled('reference');
    }

    /** The number the guest typed, from either pair of fields. */
    public function typedReference(): string
    {
        return $this->string($this->usesReference() ? 'reference' : 'short_code')->trim()->toString();
    }

    /**
     * The guest's address from the microsite or the owner's server. Without a valid one, the limit counts the caller's own
     * address, so every guest of that caller shares it.
     */
    public function guestIp(): string
    {
        $guestIp = $this->header('X-Guest-IP');

        return is_string($guestIp) && filter_var($guestIp, FILTER_VALIDATE_IP) !== false ? $guestIp : (string) $this->ip();
    }
}
