<?php

namespace App\Models;

use Database\Factories\AiRuleLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One finished line of a property's prompt rules, written only on publish. It is the only rule table a guest chat reads.
 * A null `channel` means the line is the same on every chat channel.
 *
 * @property int $id
 * @property int $property_id
 * @property int $position
 * @property string|null $channel
 * @property string $text
 * @property-read Property $property
 * @property-read Collection<int, AiRuleLineTool> $tools
 */
#[Fillable(['property_id', 'position', 'channel', 'text'])]
class AiRuleLine extends Model
{
    /** @use HasFactory<AiRuleLineFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<AiRuleLineTool, $this>
     */
    public function tools(): HasMany
    {
        return $this->hasMany(AiRuleLineTool::class);
    }
}
