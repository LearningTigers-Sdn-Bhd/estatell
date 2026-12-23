<?php

namespace App\Data\Rates;

use App\Models\RatePlan;
use App\Models\RoomType;
use Spatie\LaravelData\Data;

/** A rate plan or room type that dynamic rates can count for. */
class DynamicRateChoiceData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
    ) {}

    public static function fromModel(RatePlan|RoomType $model): self
    {
        return new self($model->id, $model->name);
    }
}
