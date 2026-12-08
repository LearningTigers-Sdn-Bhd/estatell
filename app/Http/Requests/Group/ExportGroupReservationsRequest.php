<?php

namespace App\Http\Requests\Group;

use App\Enums\ReportKey;
use App\Enums\SpreadsheetFormat;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

/**
 * The input of a Group › Reservations export: `from` and `to` (the stay range, both needed, at most 366 days, so All
 * dates cannot export), the list's tab, filters, sort and `group_by` as on the page (`filter[...]`, read by
 * `GroupReservationList::screen()`) and, for the spreadsheet, a `format`.
 */
class ExportGroupReservationsRequest extends FormRequest
{
    /**
     * `EnsureGroupAccess` lets only the group's staff in; each property's bookings follow the role there.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => [Rule::requiredIf(fn (): bool => $this->routeIs('group.reservations.export.spreadsheet')), Rule::enum(SpreadsheetFormat::class)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $longest = (int) ReportKey::Reservations->maxRangeDays();

            if ($validator->errors()->isEmpty() && Date::parse($this->from())->diffInDays(Date::parse($this->to())) + 1 > $longest) {
                $validator->errors()->add('to', __('Pick at most :days days.', ['days' => $longest]));
            }
        }];
    }

    public function from(): string
    {
        return $this->string('from')->toString();
    }

    public function to(): string
    {
        return $this->string('to')->toString();
    }

    public function spreadsheetFormat(): SpreadsheetFormat
    {
        return SpreadsheetFormat::from($this->validated('format'));
    }
}
