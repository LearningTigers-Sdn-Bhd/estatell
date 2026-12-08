<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\CreateReservationView;
use App\Actions\Reservations\DeleteReservationView;
use App\Actions\Reservations\HideReservationView;
use App\Actions\Reservations\MoveReservationView;
use App\Actions\Reservations\ResetReservationView;
use App\Actions\Reservations\ResetReservationViewFields;
use App\Actions\Reservations\ShowReservationView;
use App\Actions\Reservations\UpdateReservationView;
use App\Actions\Reservations\UpdateReservationViewFields;
use App\Enums\ReservationViewIcon;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\UpdateReportLayoutRequest;
use App\Http\Requests\Reservations\StoreReservationViewRequest;
use App\Http\Requests\Reservations\UpdateReservationViewRequest;
use App\Models\Property;
use App\Models\ReservationView;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViews;
use App\Services\Reservations\ReservationViewScreen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The saved views of the reservations list: save the screen as a new view or to one, rename, move, hide, show,
 * reset and delete. `{viewKey}` is a built-in key or a custom view id of the property. `open` is the key of the tab the
 * user is on: a change to another tab keeps that page. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class ReservationViewController extends Controller
{
    public function __construct(private ReservationViews $views) {}

    public function store(StoreReservationViewRequest $request, Property $property, ReservationDirectory $directory, CreateReservationView $createView): RedirectResponse
    {
        $from = $directory->openView($property, $request);
        $view = $createView($property, $request->user(), $request->string('name')->toString(), ReservationViewIcon::from($request->string('icon')->toString()), $directory->filters($property, $request, $from), $from->load('columns'));

        if ($view === null) {
            return $this->refused(__('Another view already uses this name.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $view->name])]);

        return $this->toView($property, $view);
    }

    public function update(UpdateReservationViewRequest $request, Property $property, string $viewKey, UpdateReservationView $updateView): RedirectResponse
    {
        $this->findOrFail($property, $viewKey);
        $view = $updateView($property, $request->user(), $viewKey, $request->viewAttributes());

        if ($view === null) {
            return $this->refused(__('The views changed. Reload the page and try again.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $view->name])]);

        return $this->isOtherTab($request, $viewKey) ? back() : $this->toView($property, $view);
    }

    /**
     * Save the filters, dates, sort and grouping on screen to the view. Its name, icon and rule stay. The search is not saved, so
     * the page keeps it.
     */
    public function saveScreen(Request $request, Property $property, string $viewKey, ReservationDirectory $directory, ReservationViewScreen $screen, UpdateReservationView $updateView): RedirectResponse
    {
        $current = $this->findOrFail($property, $viewKey);
        $filters = $directory->filters($property, $request, $current);
        $problem = $screen->problem($property, $filters, $current);

        if ($problem !== null) {
            return $this->refused($problem);
        }

        $view = $updateView($property, $request->user(), $viewKey, $screen->values($property, $filters));

        if ($view === null) {
            return $this->refused(__('The views changed. Reload the page and try again.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $view->name])]);

        return $this->toView($property, $view, $filters->search);
    }

    /**
     * Save the fields, their order and alignment, and the paper orientation of the view. On All they are the property's.
     */
    public function updateFields(UpdateReportLayoutRequest $request, Property $property, string $viewKey, UpdateReservationViewFields $updateFields): RedirectResponse
    {
        $this->findOrFail($property, $viewKey);
        $view = $updateFields($property, $request->user(), $viewKey, $request->orientation(), $request->layoutColumns());

        return $this->fieldsSaved($view, __('Fields saved.'));
    }

    public function resetFields(Request $request, Property $property, string $viewKey, ResetReservationViewFields $resetFields): RedirectResponse
    {
        $this->findOrFail($property, $viewKey);

        return $this->fieldsSaved($resetFields($property, $request->user(), $viewKey), __('Fields reset.'));
    }

    public function move(Request $request, Property $property, string $viewKey, MoveReservationView $moveView): RedirectResponse
    {
        $this->findOrFail($property, $viewKey);
        $direction = $request->validate(['direction' => ['required', 'in:left,right']])['direction'];

        if (! $moveView($property, $request->user(), $viewKey, $direction)) {
            return $this->refused(__('The views changed. Reload the page and try again.'));
        }

        return back();
    }

    public function hide(Request $request, Property $property, string $viewKey, HideReservationView $hideView): RedirectResponse
    {
        $view = $this->findOrFail($property, $viewKey);

        if (! $hideView($property, $request->user(), $viewKey)) {
            return $this->refused($view->is_hidden
                ? __('The views changed. Reload the page and try again.')
                : __('At least one view stays on the tab bar.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name hidden. Show it again from the ⋮ menu of any tab.', ['name' => $view->name])]);

        return $this->isOtherTab($request, $viewKey) ? back() : to_route('reservations.index', $property);
    }

    public function show(Request $request, Property $property, string $viewKey, ShowReservationView $showView): RedirectResponse
    {
        $view = $this->findOrFail($property, $viewKey);

        if (! $showView($property, $request->user(), $viewKey)) {
            return $this->refused(__('The views changed. Reload the page and try again.'));
        }

        return $this->toView($property, $view);
    }

    public function destroy(Request $request, Property $property, string $viewKey, DeleteReservationView $deleteView): RedirectResponse
    {
        $view = $this->findOrFail($property, $viewKey);

        if (! $deleteView($property, $request->user(), $viewKey)) {
            return $this->refused($view->builtin_key === null
                ? __('At least one view stays on the tab bar.')
                : __(':name is built in. Hide it instead.', ['name' => $view->name]));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $view->name])]);

        return $this->isOtherTab($request, $viewKey) ? back() : to_route('reservations.index', $property);
    }

    public function reset(Request $request, Property $property, string $viewKey, ResetReservationView $resetView): RedirectResponse
    {
        $current = $this->findOrFail($property, $viewKey);
        $view = $resetView($property, $request->user(), $viewKey);

        if ($view === null) {
            $name = $current->builtin_key?->label();

            return $this->refused($name !== null && $this->views->nameTaken($property, $name, $current)
                ? __('Another view is named :name. Rename it first.', ['name' => $name])
                : __('The views changed. Reload the page and try again.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name reset to its default.', ['name' => $view->name])]);

        return $this->isOtherTab($request, $viewKey) ? back() : $this->toView($property, $view);
    }

    /**
     * True when the user changed a tab they are not on, so they stay where they are.
     */
    private function isOtherTab(Request $request, string $viewKey): bool
    {
        $open = $request->input('open');

        return is_string($open) && $open !== '' && $open !== $viewKey;
    }

    private function findOrFail(Property $property, string $viewKey): ReservationView
    {
        return $this->views->find($property, $viewKey) ?? abort(404);
    }

    private function toView(Property $property, ReservationView $view, ?string $search = null): RedirectResponse
    {
        $key = $this->views->key($view);
        $filter = [...($key === 'all' ? [] : ['tab' => $key]), ...($search === null ? [] : ['search' => $search])];

        return to_route('reservations.index', ['property' => $property, ...($filter === [] ? [] : ['filter' => $filter])]);
    }

    private function fieldsSaved(?ReservationView $view, string $message): RedirectResponse
    {
        if ($view === null) {
            return $this->refused(__('The views changed. Reload the page and try again.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function refused(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
