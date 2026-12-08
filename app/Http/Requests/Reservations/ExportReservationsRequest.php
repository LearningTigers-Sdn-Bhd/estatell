<?php

namespace App\Http\Requests\Reservations;

use App\Enums\ReportKey;
use App\Enums\SpreadsheetFormat;
use App\Http\Requests\Reports\ExportReportRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The input of a reservations list export: `from` and `to` (the stay range, at most 366 days), the list's tab, filters
 * and sort (`filter[...]`, `sort`), the selected reservation ids as `rowKeys` and, for the spreadsheet, a `format`. It is
 * the shared export request with the report fixed to Reservations. The `reservations.view` route middleware authorizes
 * it. See docs/12-reservations/18-list-views.md#phase-2-fields-and-export.
 */
class ExportReservationsRequest extends ExportReportRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => [Rule::requiredIf(fn (): bool => $this->routeIs('reservations.export.spreadsheet')), Rule::enum(SpreadsheetFormat::class)],
        ];
    }

    public function reportKey(): ReportKey
    {
        return ReportKey::Reservations;
    }
}
