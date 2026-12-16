<?php

namespace App\Models;

use Database\Factories\AiTestCaseTurnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One guest message of an AI test case. `judge_rule` is the "A good reply…" text. Both keep their date tokens.
 *
 * @property int $id
 * @property int $ai_test_case_id
 * @property int $position
 * @property string $message
 * @property string|null $judge_rule
 * @property-read AiTestCase $testCase
 * @property-read Collection<int, AiTestCaseCheck> $checks
 */
#[Fillable(['ai_test_case_id', 'position', 'message', 'judge_rule'])]
class AiTestCaseTurn extends Model
{
    /** @use HasFactory<AiTestCaseTurnFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /**
     * @return BelongsTo<AiTestCase, $this>
     */
    public function testCase(): BelongsTo
    {
        return $this->belongsTo(AiTestCase::class, 'ai_test_case_id');
    }

    /**
     * @return HasMany<AiTestCaseCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(AiTestCaseCheck::class)->orderBy('id');
    }
}
