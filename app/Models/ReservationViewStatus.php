<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One status a saved reservations list view keeps.
 *
 * @property int $id
 * @property int $reservation_view_id
 * @property ReservationStatus $status
 */
#[Fillable(['status'])]
class ReservationViewStatus extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ReservationView, $this>
     */
    public function reservationView(): BelongsTo
    {
        return $this->belongsTo(ReservationView::class);
    }
}
