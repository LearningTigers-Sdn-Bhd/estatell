<?php

namespace App\Services\Reservations;

use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The one money source of the reservation list, the reports that list reservation units and the group reservation
 * panel. Five figures per reservation, as decimal strings with two places:
 *
 * - `room_total`: `unit_nights.amount` and `unit_day_uses.amount` of the units that hold inventory (the booked rooms,
 *   before tax and extras).
 * - `charged`: the Charge, Tax and Adjustment lines of the folios that are not Voided (what has been posted).
 * - `paid`: the Payment lines shown positive, net of refunds, except the DIRECT_BILL lines (real money only).
 * - `billed`: the DIRECT_BILL lines shown positive (settled to the city ledger, billed to a company).
 * - `balance`: every line of those folios. `charged - paid - billed = balance`.
 *
 * A list joins the sub-queries once (`join()`, `columns()`), so it can sort and filter by a figure. A report looks the
 * figures up by reservation id (`forReservations()`). Both read the same sub-queries.
 */
class ReservationMoney
{
    /**
     * Join the `totals` and `ledger` sub-queries of the properties to a reservations query. Select `columns()` to read them.
     *
     * @param  Builder<Reservation>  $query
     * @param  list<int>  $propertyIds
     * @return Builder<Reservation>
     */
    public function join(Builder $query, array $propertyIds): Builder
    {
        return $query
            ->leftJoinSub($this->totals('property_id', $propertyIds), 'totals', 'totals.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($this->ledger('property_id', $propertyIds), 'ledger', 'ledger.reservation_id', '=', 'reservations.id');
    }

    /**
     * The figures as columns of a query that went through `join()`: `stay_total` (the room total), `charged`, `paid`,
     * `billed` and `balance`.
     *
     * @return list<Expression>
     */
    public function columns(): array
    {
        return [
            DB::raw('coalesce(totals.total, 0)::numeric(14, 2) as stay_total'),
            DB::raw('coalesce(ledger.charged, 0)::numeric(14, 2) as charged'),
            DB::raw('coalesce(ledger.paid, 0)::numeric(14, 2) as paid'),
            DB::raw('coalesce(ledger.billed, 0)::numeric(14, 2) as billed'),
            DB::raw('coalesce(ledger.balance, 0)::numeric(14, 2) as balance'),
        ];
    }

    /**
     * The figures of each reservation, in one query. A reservation with no unit night or folio reads 0.00.
     *
     * @param  list<int>  $reservationIds
     * @return array<int, array{room_total: string, charged: string, paid: string, billed: string, balance: string}> By reservation id
     */
    public function forReservations(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $rows = Reservation::query()
            ->whereIn('reservations.id', $reservationIds)
            ->leftJoinSub($this->totals('reservation_id', $reservationIds), 'totals', 'totals.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($this->ledger('reservation_id', $reservationIds), 'ledger', 'ledger.reservation_id', '=', 'reservations.id')
            ->toBase()
            ->select(['reservations.id', ...$this->columns()])
            ->get()
            ->keyBy('id');

        $figures = [];

        foreach ($reservationIds as $id) {
            $row = $rows->get($id);
            $figures[$id] = [
                'room_total' => (string) ($row->stay_total ?? '0.00'),
                'charged' => (string) ($row->charged ?? '0.00'),
                'paid' => (string) ($row->paid ?? '0.00'),
                'billed' => (string) ($row->billed ?? '0.00'),
                'balance' => (string) ($row->balance ?? '0.00'),
            ];
        }

        return $figures;
    }

    /**
     * The room total by reservation: the night and day use amounts of the units that hold inventory.
     *
     * @param  'property_id'|'reservation_id'  $column
     * @param  list<int>  $ids
     */
    private function totals(string $column, array $ids): QueryBuilder
    {
        $holding = array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory());
        $nightAmounts = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->whereIn('reservation_units.'.$column, $ids)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_nights.amount');
        $dayUseAmounts = DB::table('unit_day_uses')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->whereIn('reservation_units.'.$column, $ids)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_day_uses.amount');

        return DB::query()
            ->fromSub($nightAmounts->unionAll($dayUseAmounts), 'amounts')
            ->groupBy('amounts.reservation_id')
            ->selectRaw('amounts.reservation_id, sum(amounts.amount) as total');
    }

    /**
     * The charged, paid, billed and balance by reservation, over the folios that are not Voided.
     *
     * @param  'property_id'|'reservation_id'  $column
     * @param  list<int>  $ids
     */
    private function ledger(string $column, array $ids): QueryBuilder
    {
        return DB::table('folios')
            ->leftJoin('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->leftJoin('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->whereIn('folios.'.$column, $ids)
            ->where('folios.status', '!=', FolioStatus::Voided->value)
            ->groupBy('folios.reservation_id')
            ->selectRaw('folios.reservation_id,
                coalesce(sum(folio_lines.amount) filter (where folio_lines.kind <> ?), 0)::numeric(14, 2) as charged,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key is distinct from ?), 0))::numeric(14, 2) as paid,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key = ?), 0))::numeric(14, 2) as billed,
                coalesce(sum(folio_lines.amount), 0)::numeric(14, 2) as balance', [
                TransactionKind::Payment->value,
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
            ]);
    }
}
