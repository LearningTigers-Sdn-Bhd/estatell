<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\OwnerStatements\SetOtaCommission;
use App\Actions\OwnerStatements\SetOwnerDefaultShare;
use App\Actions\OwnerStatements\SetOwnerRevenueBase;
use App\Actions\UnitOwners\ArchiveUnitOwner;
use App\Actions\UnitOwners\CreateUnitOwner;
use App\Actions\UnitOwners\SetUnitOwnerAmountsVisible;
use App\Actions\UnitOwners\UnitOwnerLoginResult;
use App\Actions\UnitOwners\UpdateUnitOwner;
use App\Data\OwnerStatements\CostCategoryRowData;
use App\Data\OwnerStatements\OtaCommissionRowData;
use App\Data\OwnerStatements\StatementExampleData;
use App\Data\OwnerStatements\StatementSettingsData;
use App\Data\Property\CurrencyData;
use App\Data\UnitOwners\UnitOwnerRoomOptionData;
use App\Data\UnitOwners\UnitOwnerRowData;
use App\Enums\BookingSourceType;
use App\Enums\Gender;
use App\Enums\OwnerRevenueBase;
use App\Enums\PropertyCostCategory;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitOwnerLoginOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\OtaCommissionRequest;
use App\Http\Requests\OwnerStatements\StatementSettingsRequest;
use App\Http\Requests\UnitOwners\UnitOwnerAmountsRequest;
use App\Http\Requests\UnitOwners\UnitOwnerRequest;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitOwnerController extends Controller
{
    public function index(Request $request, Property $property, CurrentBusinessDate $businessDate, UnitOwnerLoginCheck $check): Response
    {
        $today = $businessDate->date($property) ?? now($property->settings?->time_zone);
        $recentLinkId = $check->recentLinkId($request->session()->get('new_unit_owner_login'), $request->user());

        return Inertia::render('settings/unit-owners/index', [
            'owners' => fn () => UnitOwnerRowData::forProperty($property, $check, $recentLinkId),
            'rooms' => fn () => UnitOwnerRoomOptionData::forProperty($property, $today),
            'kinds' => UnitOwnerKind::options(),
            'genders' => Gender::options(),
            'defaultShare' => $property->settings->owner_default_share_percent ?? '70.00',
            'today' => $today->toDateString(),
        ]);
    }

    public function configuration(Property $property): Response
    {
        return Inertia::render('settings/unit-owners/configuration', [
            'showAmounts' => $property->settings->unit_owner_show_amounts ?? false,
            'settings' => fn () => $this->statementSettings($property),
            'revenueBases' => OwnerRevenueBase::options(),
            'costCategories' => fn () => CostCategoryRowData::forProperty($property),
            'builtInCostCategories' => fn () => PropertyCostCategory::builtInFor($property),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    private function statementSettings(Property $property): StatementSettingsData
    {
        $base = $property->settings->owner_revenue_base ?? OwnerRevenueBase::BeforeOta;
        $share = $property->settings->owner_default_share_percent ?? '70.00';
        $sources = array_values($property->bookingSources()->where('type', BookingSourceType::Ota)
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'ota_commission_percent'])
            ->map(fn (BookingSource $source): OtaCommissionRowData => new OtaCommissionRowData(
                $source->id, $source->name, $source->ota_commission_percent,
            ))->all());

        return new StatementSettingsData($base, $share, $sources, StatementExampleData::forSettings($base, $share, $sources));
    }

    public function store(UnitOwnerRequest $request, Property $property, CreateUnitOwner $create): RedirectResponse
    {
        try {
            $result = $create($request->user(), $property, $request->details(), $request->validated('login_email'));
        } catch (UniqueConstraintViolationException $exception) {
            $this->handleNameConflict($exception);
        }

        return $this->saved($request, $property, $result, __('Unit owner added.'));
    }

    public function update(UnitOwnerRequest $request, Property $property, UnitOwner $unitOwner, UpdateUnitOwner $update): RedirectResponse
    {
        try {
            $result = $update($request->user(), $unitOwner, $request->details(), $request->validated('login_email'));
        } catch (UniqueConstraintViolationException $exception) {
            $this->handleNameConflict($exception);
        }

        return $this->saved($request, $property, $result, __('Unit owner updated.'));
    }

    public function destroy(Request $request, Property $property, UnitOwner $unitOwner, ArchiveUnitOwner $archive): RedirectResponse
    {
        Inertia::flash('toast', $archive($request->user(), $unitOwner)
            ? ['type' => 'success', 'message' => __('Unit owner archived.')]
            : ['type' => 'error', 'message' => __('This unit owner could not be archived. End their ownerships first.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function statements(StatementSettingsRequest $request, Property $property, SetOwnerRevenueBase $setBase, SetOwnerDefaultShare $setShare): RedirectResponse
    {
        $base = $request->enum('revenue_base', OwnerRevenueBase::class);
        $share = $request->validated('default_share_percent');

        DB::transaction(function () use ($request, $property, $setBase, $setShare, $base, $share): void {
            if ($base !== null) {
                $setBase($request->user(), $property, $base);
            }

            if ($share !== null && ! $setShare($request->user(), $property, $share)) {
                throw ValidationException::withMessages(['default_share_percent' => __('Enter a share from 0 to 100 with up to two decimal places.')]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Owner statement settings saved.')]);

        return to_route('settings.unit-owners.configuration', ['property' => $property]);
    }

    public function otaCommission(OtaCommissionRequest $request, Property $property, BookingSource $bookingSource, SetOtaCommission $setCommission): RedirectResponse
    {
        if (! $setCommission($request->user(), $property, $bookingSource, $request->validated('percent'))) {
            $message = __('Only OTA booking sources can have a commission.');
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return to_route('settings.unit-owners.configuration', ['property' => $property])->withErrors(['percent' => $message]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('OTA commission saved.')]);

        return to_route('settings.unit-owners.configuration', ['property' => $property]);
    }

    public function amounts(UnitOwnerAmountsRequest $request, Property $property, SetUnitOwnerAmountsVisible $setVisibility): RedirectResponse
    {
        $setVisibility($request->user(), $property, $request->boolean('show_amounts'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room amounts visibility saved.')]);

        return to_route('settings.unit-owners.configuration', ['property' => $property]);
    }

    private function saved(UnitOwnerRequest $request, Property $property, UnitOwnerLoginResult $result, string $message): RedirectResponse
    {
        if ($result->refusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $result->refusal->message()]);

            return back()->withErrors(['login_email' => $result->refusal->message()])->withInput();
        }

        if ($result->outcome === UnitOwnerLoginOutcome::Created && $result->link !== null) {
            $request->session()->put('new_unit_owner_login', [
                'link_id' => $result->link->id,
                'staff_id' => $request->user()->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);
            $message = __('Unit owner saved. Copy the sign-in message to share the temporary password.');
        }

        if ($result->outcome === UnitOwnerLoginOutcome::Invited) {
            $message = __('Unit owner saved. Invitation sent.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    private function handleNameConflict(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->errorInfo[2] ?? '', '"unit_owners_active_name_unique"')) {
            throw ValidationException::withMessages(['name' => __('A unit owner with this name already exists.')]);
        }

        throw $exception;
    }
}
