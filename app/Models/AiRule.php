<?php

namespace App\Models;

use Database\Factories\AiRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One flow: an ALWAYS block, or a WHEN block and everything after it. It becomes one line of the prompt.
 * `key` stays the same across versions and from template to property, so Compare can match rules.
 *
 * @property int $id
 * @property int $ai_rule_version_id
 * @property string $key
 * @property int $position
 * @property bool $is_locked
 * @property-read AiRuleVersion $version
 * @property-read Collection<int, AiRuleBlock> $blocks
 * @property-read Collection<int, AiRuleConnection> $connections
 */
#[Fillable(['ai_rule_version_id', 'key', 'position', 'is_locked'])]
class AiRule extends Model
{
    /** @use HasFactory<AiRuleFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_locked' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AiRuleVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(AiRuleVersion::class, 'ai_rule_version_id');
    }

    /**
     * @return HasMany<AiRuleBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(AiRuleBlock::class);
    }

    /**
     * @return HasMany<AiRuleConnection, $this>
     */
    public function connections(): HasMany
    {
        return $this->hasMany(AiRuleConnection::class);
    }
}
