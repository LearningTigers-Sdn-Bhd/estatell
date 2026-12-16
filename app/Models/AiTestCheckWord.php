<?php

namespace App\Models;

use Database\Factories\AiTestCheckWordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One word or phrase of a SaysOneOf or NeverSays check.
 *
 * @property int $id
 * @property int $ai_test_case_check_id
 * @property int $position
 * @property string $word
 * @property-read AiTestCaseCheck $check
 */
#[Fillable(['ai_test_case_check_id', 'position', 'word'])]
class AiTestCheckWord extends Model
{
    /** @use HasFactory<AiTestCheckWordFactory> */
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
     * @return BelongsTo<AiTestCaseCheck, $this>
     */
    public function check(): BelongsTo
    {
        return $this->belongsTo(AiTestCaseCheck::class, 'ai_test_case_check_id');
    }
}
