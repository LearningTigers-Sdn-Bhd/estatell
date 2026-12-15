<?php

namespace App\Models;

use Database\Factories\AiRuleBlockNeedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One detail an admin added to a NEED block. The details a tool needs come from its schema and are not stored.
 *
 * @property int $id
 * @property int $ai_rule_block_id
 * @property int $position
 * @property string $wording
 * @property-read AiRuleBlock $block
 */
#[Fillable(['ai_rule_block_id', 'position', 'wording'])]
class AiRuleBlockNeed extends Model
{
    /** @use HasFactory<AiRuleBlockNeedFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AiRuleBlock, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(AiRuleBlock::class, 'ai_rule_block_id');
    }
}
