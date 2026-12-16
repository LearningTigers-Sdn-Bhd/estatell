<?php

namespace App\Models;

use App\Enums\AiTestRunStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AiTestRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One press of a Run button: some or all test cases of a template, run on the version the admin saw. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#running.
 *
 * @property int $id
 * @property int $ai_rule_version_id
 * @property AiTestRunStatus $status
 * @property int $cost_micros Millionths of a US dollar: the replies and the judge.
 * @property int|null $started_by_user_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $updated_at Moves each time a case starts or ends.
 * @property-read AiRuleVersion $version
 * @property-read Collection<int, AiTestResult> $results
 *
 * @method static Builder<static> active()
 */
#[Fillable(['ai_rule_version_id', 'status', 'cost_micros', 'started_by_user_id', 'started_at', 'finished_at'])]
class AiTestRun extends Model
{
    /** @use HasFactory<AiTestRunFactory> */
    use HasFactory;

    /** A run where nothing moved for this long has lost its worker. It no longer blocks a new run. */
    public const int STUCK_MINUTES = 15;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AiTestRunStatus::class,
            'cost_micros' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /**
     * The same rule as the `active` scope.
     */
    public function isActive(): bool
    {
        return $this->status === AiTestRunStatus::Running && $this->updated_at?->greaterThan(now()->subMinutes(self::STUCK_MINUTES)) === true;
    }

    /**
     * Runs that are still going, without the stuck ones.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', AiTestRunStatus::Running)->where('updated_at', '>', now()->subMinutes(self::STUCK_MINUTES));
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeOfTemplate(Builder $query, AiTemplate $template): void
    {
        $query->whereIn('ai_rule_version_id', AiRuleVersion::query()->where('ai_template_id', $template->id)->select('id'));
    }

    /**
     * @return BelongsTo<AiRuleVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(AiRuleVersion::class, 'ai_rule_version_id');
    }

    /**
     * @return HasMany<AiTestResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(AiTestResult::class);
    }
}
