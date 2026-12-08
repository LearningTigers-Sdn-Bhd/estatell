<?php

namespace App\Actions\Reservations;

use App\Actions\Reports\UpdateReportLayout;
use App\Data\Reports\ReportLayoutColumnData;
use App\Enums\PageOrientation;
use App\Enums\ReportKey;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\User;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reservations\ReservationViewFields;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateReservationViewFields
{
    public function __construct(
        private ReservationViews $views,
        private ReservationViewFields $fields,
        private ReportLayoutResolver $resolver,
        private UpdateReportLayout $updateReportLayout,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Give a view its own fields and orientation. On the All view it saves the property's fields, which every view with
     * no own fields follows. A built-in view gets its row now. An alignment equal to the code default is saved as null.
     *
     * Returns null when the view is gone. Nothing is written or logged then.
     *
     * @param  list<array{key: string, visible: bool, align?: string|null}>  $columns  In their new order.
     *
     * @throws ValidationException
     */
    public function __invoke(Property $property, User $actor, string $key, PageOrientation $orientation, array $columns): ?ReservationView
    {
        $layout = $this->resolver->fromDraft($property, ReportKey::Reservations, $orientation, $columns);

        return DB::transaction(function () use ($property, $actor, $key, $orientation, $columns, $layout): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null) {
                return null;
            }

            if ($this->fields->usesPropertyFields($view)) {
                ($this->updateReportLayout)($actor, $property, ReportKey::Reservations, $orientation, $columns);

                return $view;
            }

            $view->orientation = $layout->orientation;
            ($this->saveView)($view);
            $view->columns()->delete();
            $view->columns()->createMany(array_map(
                fn (ReportLayoutColumnData $column, int $position): array => ['column_key' => $column->key, 'position' => $position, 'is_visible' => $column->visible, 'align' => $column->align === $column->defaultAlign ? null : $column->align],
                $layout->columns,
                array_keys($layout->columns),
            ));

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.fields_updated')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Fields of reservation view {$view->name} updated");

            return $view;
        });
    }
}
