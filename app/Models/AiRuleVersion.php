<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AiRuleVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a template's or a property's rules. A draft has no `number`; a published version is never edited.
 * A property's version holds only its Property copy and Property only rules, and `based_on_version_id` is the template version it last took.
 *
 * @property int $id
 * @property int|null $ai_template_id
 * @property int|null $property_id
 * @property int|null $number
 * @property int|null $based_on_version_id
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by_user_id
 * @property CarbonImmutable|null $build_failed_at The last build of a property's live lines failed; cleared by a build that works.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AiTemplate|null $template
 * @property-read Property|null $property
 * @property-read AiRuleVersion|null $basedOn
 * @property-read User|null $publishedBy
 * @property-read Collection<int, AiRule> $rules
 */
#[Fillable(['ai_template_id', 'property_id', 'number', 'based_on_version_id', 'published_at', 'published_by_user_id', 'build_failed_at'])]
class AiRuleVersion extends Model
{
    /** @use HasFactory<AiRuleVersionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'published_at' => 'immutable_datetime',
            'build_failed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AiTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AiTemplate::class, 'ai_template_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<AiRuleVersion, $this>
     */
    public function basedOn(): BelongsTo
    {
        return $this->belongsTo(AiRuleVersion::class, 'based_on_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_user_id');
    }

    /**
     * @return HasMany<AiRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(AiRule::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<AiRuleVersion>  $query
     */
    public function scopeDraft(Builder $query): void
    {
        $query->whereNull('number');
    }

    /**
     * @param  Builder<AiRuleVersion>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('number');
    }
}
