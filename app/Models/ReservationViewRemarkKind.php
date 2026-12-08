<?php

namespace App\Models;

use App\Enums\RemarkKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One remark kind a saved reservations list view keeps.
 *
 * @property int $id
 * @property int $reservation_view_id
 * @property RemarkKind $kind
 */
#[Fillable(['kind'])]
class ReservationViewRemarkKind extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => RemarkKind::class,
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
