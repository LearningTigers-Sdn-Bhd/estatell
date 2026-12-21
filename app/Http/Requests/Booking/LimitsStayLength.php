<?php

namespace App\Http\Requests\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/**
 * Stops a stay so long that working out its nights would use up the server. It is a safety limit: a hotel sets its own
 * longest stay with Max stay on its rates. For a Form Request with `arrival` and `departure`.
 */
trait LimitsStayLength
{
    public const int MAX_NIGHTS = 365;

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['arrival', 'departure'])) {
                return;
            }

            $arrival = CarbonImmutable::createFromFormat('!Y-m-d', $this->string('arrival')->toString());
            $departure = CarbonImmutable::createFromFormat('!Y-m-d', $this->string('departure')->toString());

            if ($arrival->diffInDays($departure) > self::MAX_NIGHTS) {
                $validator->errors()->add('departure', __('Choose a stay of at most :count nights.', ['count' => self::MAX_NIGHTS]));
            }
        }];
    }
}
