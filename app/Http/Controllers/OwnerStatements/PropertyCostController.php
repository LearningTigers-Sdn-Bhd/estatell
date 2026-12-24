<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Actions\OwnerStatements\ArchivePropertyCost;
use App\Actions\OwnerStatements\CreatePropertyCost;
use App\Actions\OwnerStatements\StopPropertyCost;
use App\Actions\OwnerStatements\UpdatePropertyCost;
use App\Data\OwnerStatements\OwnerStatementRoomOptionData;
use App\Data\OwnerStatements\PropertyCostRowData;
use App\Data\Property\CurrencyData;
use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PermissionEnum;
use App\Enums\PropertyCostCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\PropertyCostRequest;
use App\Http\Requests\OwnerStatements\StopPropertyCostRequest;
use App\Models\Property;
use App\Models\PropertyCost;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\OwnerStatements\PropertyCostSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyCostController extends Controller
{
    public function index(Request $request, Property $property, CurrentBusinessDate $businessDate, PropertyCostSummary $summary): Response
    {
        $month = $request->query('month');
        abort_unless($month === null || (is_string($month) && preg_match('/\A(?!0000)\d{4}-(0[1-9]|1[0-2])\z/', $month)), 404);

        $currentMonth = ($businessDate->date($property) ?? now($property->settings?->time_zone))->startOfMonth();
        $selectedMonth = $month === null ? null : CarbonImmutable::parse($month.'-01');
        $canManage = $request->user()->can(PermissionEnum::OwnerStatementsManage->value);

        return Inertia::render('finance/property-costs/index', [
            'costs' => fn () => $this->costs($property, $selectedMonth),
            'summary' => fn () => $summary($property, $selectedMonth ?? $currentMonth),
            'rooms' => fn () => OwnerStatementRoomOptionData::forProperty($property),
            'categories' => fn () => PropertyCostCategory::optionsFor($property),
            'recurrences' => CostRecurrence::options(),
            'scopes' => CostScope::options(),
            'allocations' => CostAllocation::options(),
            'currency' => CurrencyData::forProperty($property),
            'canManage' => $canManage,
            'canManageCategories' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'month' => $month,
            'months' => fn () => $this->months($property, $currentMonth, $selectedMonth),
            'currentMonth' => $currentMonth->format('Y-m'),
        ]);
    }

    public function store(PropertyCostRequest $request, Property $property, CreatePropertyCost $create): RedirectResponse
    {
        return $this->result($property, $create($request->user(), $property, $request->details(), $request->roomIds()), __('Property cost added.'));
    }

    public function update(PropertyCostRequest $request, Property $property, PropertyCost $propertyCost, UpdatePropertyCost $update): RedirectResponse
    {
        return $this->result($property, $update($request->user(), $property, $propertyCost, $request->details(), $request->roomIds()), __('Property cost updated.'));
    }

    public function stop(StopPropertyCostRequest $request, Property $property, PropertyCost $propertyCost, StopPropertyCost $stop): RedirectResponse
    {
        return $this->result($property, $stop($request->user(), $property, $propertyCost, $request->month()), __('Property cost stopped.'));
    }

    public function destroy(Request $request, Property $property, PropertyCost $propertyCost, ArchivePropertyCost $archive): RedirectResponse
    {
        $refusal = $archive($request->user(), $property, $propertyCost) ? null : __('This cost has already been archived.');

        return $this->result($property, $refusal, __('Property cost archived.'));
    }

    /** @return list<PropertyCostRowData> */
    private function costs(Property $property, ?CarbonImmutable $month): array
    {
        return array_values($property->propertyCosts()
            ->when($month !== null, fn ($costs) => $costs->appliesToMonth($month))
            ->with(['rooms' => fn ($rooms) => $rooms
                ->where('rooms.property_id', $property->id)
                ->where('property_cost_rooms.property_id', $property->id)
                ->ordered()])
            ->orderByDesc('starts_on')->orderBy('name')->orderBy('id')
            ->get()->map(PropertyCostRowData::fromModel(...))->all());
    }

    /** @return list<array{value: string, label: string}> */
    private function months(Property $property, CarbonImmutable $currentMonth, ?CarbonImmutable $selectedMonth): array
    {
        $bounds = $property->propertyCosts()->toBase()
            ->selectRaw('min(starts_on) as earliest, greatest(max(starts_on), max(ends_on)) as latest')
            ->first();
        $first = min($currentMonth, CarbonImmutable::parse($bounds->earliest ?? $currentMonth)->startOfMonth());
        $last = max($currentMonth, CarbonImmutable::parse($bounds->latest ?? $currentMonth)->startOfMonth());
        $months = [];

        if ($selectedMonth !== null && ($selectedMonth < $first || $selectedMonth > $last)) {
            $months[] = ['value' => $selectedMonth->format('Y-m'), 'label' => $selectedMonth->translatedFormat('M Y')];
        }

        for ($month = $last; $month >= $first; $month = $month->subMonth()) {
            $months[] = ['value' => $month->format('Y-m'), 'label' => $month->translatedFormat('M Y')];
        }

        return $months;
    }

    private function result(Property $property, ?string $refusal, string $success): RedirectResponse
    {
        $redirect = back(fallback: route('finance.property-costs.index', ['property' => $property]));

        if ($refusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $refusal]);

            return $redirect->withErrors(['form' => $refusal]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $success]);

        return $redirect;
    }
}
