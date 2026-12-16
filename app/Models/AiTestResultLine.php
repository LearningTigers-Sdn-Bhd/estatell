<?php

namespace App\Models;

use App\Enums\AiTestLineKind;
use Database\Factories\AiTestResultLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a test case's chat as it ran: a guest message, a tool, the reply or a check.
 *
 * @property int $id
 * @property int $ai_test_result_id
 * @property int $attempt 1, 2 or 3.
 * @property int $position
 * @property AiTestLineKind $kind
 * @property string $text A tool line holds the tool's code name.
 * @property bool|null $passed Only for a check.
 * @property-read AiTestResult $result
 */
#[Fillable(['ai_test_result_id', 'attempt', 'position', 'kind', 'text', 'passed'])]
class AiTestResultLine extends Model
{
    /** @use HasFactory<AiTestResultLineFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['attempt' => 'integer', 'position' => 'integer', 'kind' => AiTestLineKind::class, 'passed' => 'boolean'];
    }

    /**
     * @return BelongsTo<AiTestResult, $this>
     */
    public function result(): BelongsTo
    {
        return $this->belongsTo(AiTestResult::class, 'ai_test_result_id');
    }
}
