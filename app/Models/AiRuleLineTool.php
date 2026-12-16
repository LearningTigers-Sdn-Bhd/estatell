<?php

namespace App\Models;

use App\Enums\AiTool;
use Database\Factories\AiRuleLineToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tool a rule line calls. A chat without the tool leaves the line out.
 *
 * @property int $id
 * @property int $ai_rule_line_id
 * @property AiTool $tool
 * @property-read AiRuleLine $line
 */
#[Fillable(['ai_rule_line_id', 'tool'])]
class AiRuleLineTool extends Model
{
    /** @use HasFactory<AiRuleLineToolFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tool' => AiTool::class,
        ];
    }

    /**
     * @return BelongsTo<AiRuleLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(AiRuleLine::class, 'ai_rule_line_id');
    }
}
