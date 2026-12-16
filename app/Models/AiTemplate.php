<?php

namespace App\Models;

use App\Enums\AiTemplateStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AiTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A named set of AI rules, such as Default or Resort. Estatell admins edit it; each property copies its editable rules.
 * See docs/35-ai-assistant/07-ai-templates.md.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property AiTemplateStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, AiRuleVersion> $versions
 * @property-read Collection<int, AiTestCase> $testCases
 */
#[Fillable(['key', 'name', 'status'])]
class AiTemplate extends Model
{
    /** @use HasFactory<AiTemplateFactory> */
    use HasFactory;

    /**
     * The key of the Default template: new AI properties start on it, and a property with no lines uses its rules.
     */
    public const string DEFAULT_KEY = 'default';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AiTemplateStatus::class,
        ];
    }

    /**
     * @return HasMany<AiRuleVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(AiRuleVersion::class);
    }

    /**
     * @return HasMany<AiTestCase, $this>
     */
    public function testCases(): HasMany
    {
        return $this->hasMany(AiTestCase::class)->orderBy('position');
    }

    /**
     * The newest published version: the one guests get. Null until the first publish.
     *
     * @return HasOne<AiRuleVersion, $this>
     */
    public function liveVersion(): HasOne
    {
        return $this->hasOne(AiRuleVersion::class)->ofMany(['number' => 'max'], fn (Builder $query) => $query->whereNotNull('number'));
    }
}
