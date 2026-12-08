<?php

namespace App\Http\Requests\Reservations;

use App\Enums\ReportKey;
use App\Http\Requests\Reports\PreviewReportLayoutRequest;

/**
 * The preview PDF of unsaved fields: the dates, filters and sort of the list on screen, read like an export, and the
 * draft fields. The `settings.manage` route middleware authorizes it.
 */
class PreviewReservationFieldsRequest extends PreviewReportLayoutRequest
{
    public function reportKey(): ReportKey
    {
        return ReportKey::Reservations;
    }
}
