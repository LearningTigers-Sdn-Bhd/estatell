<?php

namespace App\Data\Reports;

use App\Services\Platform\HotelFacingCauser;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\LaravelData\Data;

class ActivityLogRowData extends Data
{
    public function __construct(
        public int $id,
        public string $description,
        public ?string $event,
        public ?string $subject,
        public string $causerName,
        public string $createdAt,
    ) {}

    public static function fromModel(Activity $activity): self
    {
        return new self(
            id: $activity->id,
            description: __(str_replace('Channex', 'the Channel Manager', (string) $activity->description)),
            event: $activity->event,
            subject: $activity->subject_type === null || $activity->subject_id === null
                ? null
                : Str::headline(class_basename($activity->subject_type)).' #'.$activity->subject_id,
            causerName: app(HotelFacingCauser::class)->name($activity->causer)
                ?? ($activity->causer_id === null ? __('System') : __('Unknown user')),
            createdAt: $activity->created_at->toIso8601String(),
        );
    }
}
