<?php

namespace App\Http\Controllers\UnitOwners;

use App\Data\Property\CurrencyData;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\OwnerSummary;
use App\Services\UnitOwners\UnitOwnerScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerSummaryController extends Controller
{
    public function show(Request $request, Property $property, CurrentBusinessDate $businessDate, OwnerSummary $summary): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        $today = $businessDate->date($property);

        abort_unless($link instanceof UnitOwnerUser && $today !== null, 404);

        $requestedYear = $request->query->has('year') ? $request->query('year') : (string) $today->year;
        abort_unless(is_string($requestedYear) && preg_match('/^[0-9]{4}$/D', $requestedYear) === 1, 404);

        $year = (int) $requestedYear;
        $firstYear = $today->year - 2;
        $lastYear = $today->year + 1;
        abort_unless($year >= $firstYear && $year <= $lastYear, 404);

        $property->loadMissing('settings:id,property_id,unit_owner_show_amounts,currency');
        $showAmounts = $property->settings->unit_owner_show_amounts ?? false;

        return Inertia::render('owner/summary', [
            'propertyCode' => $property->code,
            'propertyName' => $property->name,
            'year' => $year,
            'years' => range($firstYear, $lastYear),
            'currentMonth' => $today->format('Y-m'),
            'months' => $summary->year(UnitOwnerScope::forLink($link), $year, $showAmounts),
            'showAmounts' => $showAmounts,
            'currency' => $showAmounts ? CurrencyData::forProperty($property) : null,
            'revenueNote' => $showAmounts ? __('Room revenue is shown before tax, OTA commission and the operator’s share. These figures do not represent a payout.') : null,
            'bookedSoFarLabel' => __('Booked so far'),
        ]);
    }
}
