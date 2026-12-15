<?php

namespace App\Models;

use Database\Factories\AiRuleConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One arrow inside a rule. `exit` names the exit of the from block (next, yes, else, found, none, or a chat channel),
 * so it is a plain string; the publish checks say which exits a block has. The start arrow, from the rule's trigger exit
 * to its first block, has no from block and the exit `start`.
 *
 * @property int $id
 * @property int $ai_rule_id
 * @property int|null $from_block_id
 * @property string $exit
 * @property int $to_block_id
 * @property-read AiRule $rule
 * @property-read AiRuleBlock|null $fromBlock
 * @property-read AiRuleBlock $toBlock
 */
#[Fillable(['ai_rule_id', 'from_block_id', 'exit', 'to_block_id'])]
class AiRuleConnection extends Model
{
    /** @use HasFactory<AiRuleConnectionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<AiRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AiRule::class, 'ai_rule_id');
    }

    /**
     * @return BelongsTo<AiRuleBlock, $this>
     */
    public function fromBlock(): BelongsTo
    {
        return $this->belongsTo(AiRuleBlock::class, 'from_block_id');
    }

    /**
     * @return BelongsTo<AiRuleBlock, $this>
     */
    public function toBlock(): BelongsTo
    {
        return $this->belongsTo(AiRuleBlock::class, 'to_block_id');
    }
}
