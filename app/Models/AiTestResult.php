<?php

namespace App\Models;

use App\Enums\AiTestResultStatus;
use Database\Factories\AiTestResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The latest result of one test case. A new run of the case replaces it.
 *
 * @property int $id
 * @property int $ai_test_run_id
 * @property int $ai_test_case_id
 * @property AiTestResultStatus $status
 * @property int $runs_passed
 * @property int $runs_total 1, or up to 3 when the first run failed.
 * @property string|null $reason The first check that failed, or why the case could not run.
 * @property-read AiTestRun $run
 * @property-read AiTestCase $testCase
 * @property-read Collection<int, AiTestResultLine> $lines
 */
#[Fillable(['ai_test_run_id', 'ai_test_case_id', 'status', 'runs_passed', 'runs_total', 'reason'])]
class AiTestResult extends Model
{
    /** @use HasFactory<AiTestResultFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => AiTestResultStatus::class, 'runs_passed' => 'integer', 'runs_total' => 'integer'];
    }

    /**
     * @return BelongsTo<AiTestRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AiTestRun::class, 'ai_test_run_id');
    }

    /**
     * @return BelongsTo<AiTestCase, $this>
     */
    public function testCase(): BelongsTo
    {
        return $this->belongsTo(AiTestCase::class, 'ai_test_case_id');
    }

    /**
     * @return HasMany<AiTestResultLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(AiTestResultLine::class)->orderBy('attempt')->orderBy('position');
    }
}
