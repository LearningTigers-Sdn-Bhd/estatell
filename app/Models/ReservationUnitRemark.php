<?php

namespace App\Models;

use App\Enums\RemarkKind;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationUnitRemarkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One typed remark of one unit of a booking. See docs/12-reservations/16-remarks.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property RemarkKind $kind
 * @property string $body
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['kind', 'body'])]
class ReservationUnitRemark extends Model
{
    /** @use HasFactory<ReservationUnitRemarkFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => RemarkKind::class,
        ];
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class, 'reservation_unit_id');
    }
}
