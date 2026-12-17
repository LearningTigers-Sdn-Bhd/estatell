<?php

namespace App\Http\Requests\Transfers;

use App\Data\Reports\ReportFilters;
use App\Enums\ReportKey;
use App\Enums\SpreadsheetFormat;
use App\Http\Requests\Reports\ExportReportRequest;
use App\Services\Transfers\TransferRunSheet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The input of a run sheet export: the `date`, an optional last date `to` (the List tab's range, at most 31 days), the
 * transfer ids as `rowKeys` in the order the page shows them and, for the spreadsheet, a `format`. It is the shared
 * export request with the report fixed to the Transfer manifest. The `transfers` and `reservations.view` route
 * middleware authorize it.
 */
class ExportTransferManifestRequest extends ExportReportRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'to' => ['nullable', 'date_format:Y-m-d'],
            'format' => [Rule::requiredIf(fn (): bool => $this->routeIs('transfers.spreadsheet')), Rule::enum(SpreadsheetFormat::class)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filters()->days() > TransferRunSheet::MAX_DAYS) {
                $validator->errors()->add('to', __('Pick at most :days days.', ['days' => TransferRunSheet::MAX_DAYS]));
            }
        }];
    }

    /**
     * The shared filters with `to` as the last date, or the single date when `to` is not given.
     */
    public function filters(): ReportFilters
    {
        $filters = parent::filters();
        $to = $this->input('to');

        if (is_string($to) && $to !== '') {
            $filters->to = $to;
        }

        return $filters;
    }

    public function reportKey(): ReportKey
    {
        return ReportKey::TransferManifest;
    }
}
