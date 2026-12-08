<?php

namespace App\Models;

use App\Enums\ColumnAlign;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One field of a saved reservations list view that has its own fields: its key, place, visibility and alignment override.
 *
 * @property int $id
 * @property int $reservation_view_id
 * @property string $column_key
 * @property int $position
 * @property bool $is_visible
 * @property ColumnAlign|null $align Null means the code default.
 */
#[Fillable(['column_key', 'position', 'is_visible', 'align'])]
class ReservationViewColumn extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_visible' => 'boolean',
            'align' => ColumnAlign::class,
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
