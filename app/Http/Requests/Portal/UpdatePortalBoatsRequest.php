<?php

namespace App\Http\Requests\Portal;

use App\Data\Transportation\TransportLegData;
use App\Http\Requests\Reservations\TransportLegsRequest;

/**
 * The boats of a portal booking, the same shape as staff send. The portal route has the booking's id, not the model:
 * the controller finds it through the company, so another company's booking is a 404. Only the boat legs are read; an
 * agent does not set land transfers here.
 */
class UpdatePortalBoatsRequest extends TransportLegsRequest
{
    protected function reservationId(): int
    {
        return (int) $this->route('reservation');
    }

    /**
     * @return array<int, array<string, TransportLegData|null>>
     */
    public function changes(): array
    {
        return array_map(
            fn (array $change): array => array_filter($change, fn (string $key): bool => str_starts_with($key, 'boat.'), ARRAY_FILTER_USE_KEY),
            parent::changes(),
        );
    }
}
