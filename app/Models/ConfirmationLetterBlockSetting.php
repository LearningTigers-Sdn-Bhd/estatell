<?php

namespace App\Models;

use App\Enums\ConfirmationLetterBlock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether one confirmation letter block shows for a property, and where. Every property has all 13.
 *
 * @property int $id
 * @property int $property_id
 * @property ConfirmationLetterBlock $block
 * @property bool $visible
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['block', 'visible', 'position'])]
class ConfirmationLetterBlockSetting extends Model
{
    protected $table = 'confirmation_letter_blocks';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'block' => ConfirmationLetterBlock::class,
            'visible' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
