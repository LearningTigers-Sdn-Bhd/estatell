<?php

namespace App\Actions\Pos;

use App\Enums\PosOrderStatus;
use App\Models\PosTable;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Take a table off the floor plan. The row is kept (soft delete) so past checks keep their table code, and its QR slips
 * stop working. A table with an open check is refused (`table_has_open_check`), a table of another property or one
 * already removed is refused (`table_invalid`). A refusal writes nothing.
 */
class RemovePosTable
{
    public function __construct(private RevokeTableQrSessions $revokeTableQrSessions) {}

    public function __invoke(User $actor, Property $property, PosTable $table): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $table): PosActionResult {
            $table = PosTable::query()->where('property_id', $property->id)->whereKey($table->id)->lockForUpdate()->first();

            if ($table === null) {
                return PosActionResult::refused('table_invalid');
            }

            if ($table->orders()->where('status', PosOrderStatus::Open->value)->exists()) {
                return PosActionResult::refused('table_has_open_check');
            }

            ($this->revokeTableQrSessions)($property->id, $table->id);
            $table->delete();

            activity()->performedOn($table)->causedBy($actor)->event('pos.table_removed')
                ->withProperties(['property_id' => $property->id, 'code' => $table->code])
                ->log('POS table removed');

            return PosActionResult::saved($table);
        });
    }
}
