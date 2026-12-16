<?php

namespace App\Models;

use App\Enums\AiTestCheckKind;
use App\Enums\AiTool;
use Database\Factories\AiTestCaseCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One check on the reply to a guest message. A tool kind sets `tool`; a word kind has `words`. A turn has one SaysOneOf
 * check per thing the reply must say.
 *
 * @property int $id
 * @property int $ai_test_case_turn_id
 * @property AiTestCheckKind $kind
 * @property AiTool|null $tool
 * @property-read AiTestCaseTurn $turn
 * @property-read Collection<int, AiTestCheckWord> $words
 */
#[Fillable(['ai_test_case_turn_id', 'kind', 'tool'])]
class AiTestCaseCheck extends Model
{
    /** @use HasFactory<AiTestCaseCheckFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AiTestCheckKind::class, 'tool' => AiTool::class];
    }

    /**
     * @return BelongsTo<AiTestCaseTurn, $this>
     */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(AiTestCaseTurn::class, 'ai_test_case_turn_id');
    }

    /**
     * @return HasMany<AiTestCheckWord, $this>
     */
    public function words(): HasMany
    {
        return $this->hasMany(AiTestCheckWord::class)->orderBy('position');
    }
}
