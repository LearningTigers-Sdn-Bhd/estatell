<?php

namespace App\Models;

use App\Enums\AiPlace;
use Carbon\CarbonImmutable;
use Database\Factories\AiTestCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A short guest chat with checks on the replies, to test a template's rules on the hidden test hotel. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 *
 * @property int $id
 * @property int $ai_template_id
 * @property int $position
 * @property string $group_name
 * @property string $name
 * @property AiPlace $place
 * @property bool $teen_age_group Adds a Teen 12 to 17 age group to the test hotel for this case.
 * @property int|null $max_quote_rooms The most rooms in one chat quote for this case, 1 to 10. Null: the hotel's 4.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AiTemplate $template
 * @property-read Collection<int, AiTestCaseTurn> $turns
 * @property-read AiTestResult|null $result
 */
#[Fillable(['ai_template_id', 'position', 'group_name', 'name', 'place', 'teen_age_group', 'max_quote_rooms'])]
class AiTestCase extends Model
{
    /** @use HasFactory<AiTestCaseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'place' => AiPlace::class,
            'teen_age_group' => 'boolean',
            'max_quote_rooms' => 'integer',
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
     * The result of the last run. Only the latest is kept.
     *
     * @return HasOne<AiTestResult, $this>
     */
    public function result(): HasOne
    {
        return $this->hasOne(AiTestResult::class);
    }

    /**
     * @return HasMany<AiTestCaseTurn, $this>
     */
    public function turns(): HasMany
    {
        return $this->hasMany(AiTestCaseTurn::class)->orderBy('position');
    }
}
