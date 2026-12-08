<?php

namespace App\Services\Reservations;

use App\Data\Reports\ReportLayoutData;
use App\Enums\BuiltinReservationView;
use App\Enums\ReportKey;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\ReservationViewColumn;
use App\Services\Reports\ReportLayoutResolver;

/**
 * The fields a saved view shows on the reservations list and in its export: its own, or the property's
 * (`ReportKey::Reservations`) while it has none. The All view always shows the property's. Reads only. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class ReservationViewFields
{
    public function __construct(private ReportLayoutResolver $resolver) {}

    public function layout(Property $property, ReservationView $view): ReportLayoutData
    {
        if (! $view->exists || $this->usesPropertyFields($view) || $view->orientation === null) {
            return $this->resolver->resolve($property, ReportKey::Reservations);
        }

        return $this->resolver->fromStored($property, ReportKey::Reservations, $view->orientation, array_values($view->loadMissing('columns')->columns
            ->map(fn (ReservationViewColumn $column): array => ['column_key' => $column->column_key, 'position' => $column->position, 'is_visible' => $column->is_visible, 'align' => $column->align])
            ->all()));
    }

    /**
     * True for the All view: changing its fields changes the property's, which every view with no own fields follows.
     */
    public function usesPropertyFields(ReservationView $view): bool
    {
        return $view->builtin_key === BuiltinReservationView::All;
    }
}
