<?php

namespace App\Http\Controllers\UnitOwners;

use App\Data\OwnerStatements\OwnerForecastMonthData;
use App\Data\OwnerStatements\OwnerStatementData;
use App\Data\OwnerStatements\OwnerStatementItemData;
use App\Data\Property\CurrencyData;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\OwnerStatements\OwnerStatementCalculator;
use App\Services\OwnerStatements\OwnerStatements;
use App\Services\UnitOwners\UnitOwnerScope;
use Brick\Money\Currency;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerStatementController extends Controller
{
    public function index(Request $request, Property $property, CurrentBusinessDate $businessDate, OwnerStatementCalculator $calculator): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $scope = UnitOwnerScope::forLink($link);

        $property->loadMissing('settings:id,property_id,unit_owner_show_amounts,currency,time_zone');
        $forecast = null;

        if ($property->settings->unit_owner_show_amounts ?? false) {
            $month = ($businessDate->date($property) ?? now($property->settings?->time_zone))->startOfMonth();
            $forecast = array_map(OwnerForecastMonthData::fromFigures(...), $calculator->forecast($scope, $month, 12));
        }

        return Inertia::render('owner/statements', [
            'propertyName' => $property->name,
            'propertyCode' => $property->code,
            'statements' => OwnerStatements::forScope($scope)->list()->map(OwnerStatementItemData::fromModel(...))->all(),
            'forecast' => $forecast,
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function show(Request $request, Property $property, string $month): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $statement = OwnerStatements::forScope(UnitOwnerScope::forLink($link))->findForMonth($month);
        abort_if($statement === null, 404);

        return Inertia::render('owner/statement', [
            'statement' => OwnerStatementData::fromModel($statement),
            'currency' => CurrencyData::fromCurrency(Currency::of($statement->snapshot['currency'])),
        ]);
    }
}
