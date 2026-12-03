<?php

namespace App\Models;

use App\Enums\ConfirmationLetterTitle;
use Carbon\CarbonImmutable;
use Database\Factories\ConfirmationLetterSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The confirmation letter's own settings. Its blocks are rows of `ConfirmationLetterBlockSetting`.
 * See docs/12-reservations/17-confirmation-letter.md#data-model.
 *
 * @property int $id
 * @property int $property_id
 * @property ConfirmationLetterTitle $title
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title'])]
class ConfirmationLetterSetting extends Model
{
    /** @use HasFactory<ConfirmationLetterSettingFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'title' => ConfirmationLetterTitle::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
