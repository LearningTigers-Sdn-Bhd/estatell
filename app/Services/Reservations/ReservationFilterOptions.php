<?php

namespace App\Services\Reservations;

use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The Company, Sales person and Segment filters of the reservations list: the values that a booking or a saved view of
 * the property uses, by name. Suspended companies, former staff and deleted segments stay while one uses them. See
 * docs/12-reservations/06-reservation-page.md#controls.
 */
class ReservationFilterOptions
{
    /**
     * @return array{companies: list<array{value: string, label: string}>, salesPeople: list<array{value: string, label: string}>, marketSegments: list<array{value: string, label: string}>}
     */
    public function all(Property $property): array
    {
        return [
            'companies' => $this->used($property, Company::query(), 'company_id', 'reservation_view_companies'),
            'salesPeople' => $this->used($property, User::query(), 'sales_person_id', 'reservation_view_sales_people'),
            'marketSegments' => $this->used($property, MarketSegment::withTrashed(), 'market_segment_id', 'reservation_view_market_segments'),
        ];
    }

    /**
     * The records that `$column` of a booking, or of the view table, points at.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<array{value: string, label: string}>
     */
    private function used(Property $property, Builder $query, string $column, string $viewTable): array
    {
        $bookings = Reservation::query()->where('property_id', $property->id)->select($column);
        $views = ReservationView::query()
            ->where('property_id', $property->id)
            ->join($viewTable, "{$viewTable}.reservation_view_id", '=', 'reservation_views.id')
            ->select("{$viewTable}.{$column}");

        return array_values($query
            ->where(fn (Builder $query) => $query->whereIn('id', $bookings)->orWhereIn('id', $views))
            ->orderBy('name')
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])
            ->all());
    }
}
