<?php

namespace App\Http\Controllers\Reports;

use App\Data\Property\CurrencyData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityBookingsTab;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Facility;
use App\Models\Property;
use App\Services\Reports\ReportLayoutResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class FacilityBookingsReportController extends Controller
{
    /**
     * The Facility bookings page: the bookings from `?from` to `?to`, unpaged, in sections of one facility, date and
     * time. `facilities` and `statuses` are the picked filters; empty statuses mean Tentative and Confirmed. `?tab`
     * (All, Activities, Facilities) keeps one kind; the tab links show only when the property has both kinds. See
     * docs/33-facilities/05-timeline-and-report.md#facility-bookings-report and
     * docs/33-facilities/07-activities.md#facility-bookings-report.
     */
    public function __invoke(ReportFiltersRequest $request, Property $property, ReportLayoutResolver $layoutResolver): Response
    {
        $key = ReportKey::FacilityBookings;
        $filters = $request->filters();
        $tab = FacilityBookingsTab::tryFrom($request->string('tab')->toString()) ?? FacilityBookingsTab::All;
        $facilities = Facility::query()->where('property_id', $property->id)->ordered()->get(['id', 'name', 'kind']);
        $allRows = $key->report()->rows($property, $filters);
        $rows = new LengthAwarePaginator($allRows, count($allRows), max(1, count($allRows)), 1, ['path' => $request->url()]);

        return Inertia::render('reports/facility-bookings', [
            'rows' => FacilityBookingRow::collect($rows->withQueryString(), PaginatedDataCollection::class),
            'sections' => $key->sections($allRows, $filters),
            'sort' => $key->defaultSort(),
            'layout' => $layoutResolver->resolve($property, $key),
            'orientationOptions' => PageOrientation::options(),
            'canEditLayout' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'from' => $filters->from,
            'to' => $filters->to,
            'maxRangeDays' => $key->maxRangeDays(),
            'presets' => $key->datePresets(),
            'currency' => CurrencyData::forProperty($property),
            'tab' => $tab->value,
            'tabs' => $this->tabs($property, $facilities, $filters),
            'facilities' => array_map(strval(...), $filters->facilityIds),
            'facilityOptions' => $this->facilityOptions($facilities, $filters->facilityKind),
            'statuses' => $filters->facilityStatuses === [] ? [FacilityBookingStatus::Tentative->value, FacilityBookingStatus::Confirmed->value] : $filters->facilityStatuses,
            'statusOptions' => FacilityBookingStatus::options(),
        ]);
    }

    /**
     * The All, Activities and Facilities tab links, keeping the dates and statuses. The facility picks are dropped, as
     * they may be of the other kind. Empty when the property has only one kind.
     *
     * @param  Collection<int, Facility>  $facilities
     * @return list<array{value: string, label: string, href: string}>
     */
    private function tabs(Property $property, Collection $facilities, ReportFilters $filters): array
    {
        if ($facilities->pluck('kind')->unique()->count() < 2) {
            return [];
        }

        return array_map(fn (FacilityBookingsTab $tab): array => [
            'value' => $tab->value,
            'label' => $tab->label(),
            'href' => route('reports.facility-bookings', array_filter([
                'property' => $property->code,
                'tab' => $tab === FacilityBookingsTab::All ? null : $tab->value,
                'from' => $filters->from,
                'to' => $filters->to,
                'statuses' => implode(',', $filters->facilityStatuses),
            ]), absolute: false),
        ], FacilityBookingsTab::cases());
    }

    /**
     * The Facility filter's options: the open tab's kind, or every facility on All with Activities first and the kind
     * under each name.
     *
     * @param  Collection<int, Facility>  $facilities
     * @return list<array{value: string, label: string, description?: string}>
     */
    private function facilityOptions(Collection $facilities, ?FacilityKind $kind): array
    {
        if ($kind !== null) {
            return $facilities->where('kind', $kind)
                ->map(fn (Facility $facility): array => ['value' => (string) $facility->id, 'label' => $facility->name])->values()->all();
        }

        return $facilities->sortBy(fn (Facility $facility): int => $facility->kind === FacilityKind::Activity ? 0 : 1)
            ->map(fn (Facility $facility): array => ['value' => (string) $facility->id, 'label' => $facility->name, 'description' => $facility->kind->label()])->values()->all();
    }
}
