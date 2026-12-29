<?php

namespace App\Services\Folio;

use App\Enums\PackageUnit;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Enums\TransactionKind;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Reads what the amount columns and the totals block of a proforma need: the property tax of each tax row, the taxes that apply to each charge,
 * and the guests of a package sold per guest, who are its quantity. Any tax works, whatever its name. It only reads.
 * See docs/12-reservations/08-booking-summary.md#tax-columns.
 */
class DocumentTaxRows
{
    /**
     * @param  EloquentCollection<int, ReservationUnit>  $units  With `ratePlan` loaded
     * @param  list<DocumentRow>  $rows
     * @param  list<string>  $leftOut  The taxes a note says are not included, so they never print as 0.00.
     * @return list<DocumentRow>
     */
    public function for(Property $property, Collection $units, array $rows, array $leftOut): array
    {
        $taxes = $property->taxes()->with('applicableTransactionCodes:id')->orderBy('id')->get();
        $byId = $taxes->keyBy('id');
        $byCode = $taxes->keyBy('transaction_code_id');
        $applying = $taxes->filter(fn (Tax $tax): bool => $tax->enabled && ! in_array($tax->name, $leftOut, true));
        $guests = $this->packageGuests($units);
        $roomCode = $guests === [] ? null : TransactionCode::query()
            ->where('property_id', $property->id)
            ->where('system_key', SystemTransactionCode::RoomRevenue->value)
            ->value('id');

        return array_map(function (DocumentRow $row) use ($byId, $byCode, $applying, $guests, $roomCode): DocumentRow {
            $source = $row->source;

            if ($source === null) {
                return $row;
            }

            if ($row->kind === TransactionKind::Tax) {
                $tax = $source->taxId !== null ? $byId->get($source->taxId) : $byCode->get($source->codeId);

                return $tax === null ? $row : $row->withTax(new DocumentRowTax($tax->id, $tax->code, $tax->rate_type === TaxRateType::Percent ? (string) $tax->rate : null));
            }

            if ($row->kind !== TransactionKind::Charge) {
                return $row;
            }

            return $row->withCharge(
                $applying->filter(fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $source->codeId))->pluck('name', 'id')->all(),
                $source->codeId === $roomCode ? ($guests[$source->nightId] ?? null) : null,
            );
        }, $rows);
    }

    /**
     * The guests of each night of a package sold per guest. A room with children has no single price per guest, so it
     * is left out and prints as one.
     *
     * @param  EloquentCollection<int, ReservationUnit>  $units
     * @return array<int, int> By unit night id.
     */
    private function packageGuests(Collection $units): array
    {
        $packages = $units
            ->filter(fn (ReservationUnit $unit): bool => $unit->ratePlan?->package_unit === PackageUnit::PerGuest && $unit->children === 0 && $unit->adults > 0)
            ->keyBy('id');

        if ($packages->isEmpty()) {
            return [];
        }

        return UnitNight::query()
            ->whereIn('reservation_unit_id', $packages->keys())
            ->get(['id', 'reservation_unit_id', 'rate_plan_id'])
            ->filter(fn (UnitNight $night): bool => $night->rate_plan_id === $packages[$night->reservation_unit_id]->rate_plan_id)
            ->mapWithKeys(fn (UnitNight $night): array => [$night->id => $packages[$night->reservation_unit_id]->adults])
            ->all();
    }
}
