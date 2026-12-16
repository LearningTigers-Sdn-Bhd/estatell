<?php

namespace App\Models;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use Database\Factories\AiRuleBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One box on the canvas. `name` is for admins only; the AI reads `wording`. `x` and `y` are the canvas position.
 *
 * @property int $id
 * @property int $ai_rule_id
 * @property AiRuleBlockKind $kind
 * @property string $name
 * @property string|null $wording
 * @property AiTool|null $tool
 * @property int $x
 * @property int $y
 * @property-read AiRule $rule
 * @property-read Collection<int, AiRuleBlockNeed> $needs
 */
#[Fillable(['ai_rule_id', 'kind', 'name', 'wording', 'tool', 'x', 'y'])]
class AiRuleBlock extends Model
{
    /** @use HasFactory<AiRuleBlockFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AiRuleBlockKind::class,
            'tool' => AiTool::class,
            'x' => 'integer',
            'y' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AiRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AiRule::class, 'ai_rule_id');
    }

    /**
     * @return HasMany<AiRuleBlockNeed, $this>
     */
    public function needs(): HasMany
    {
        return $this->hasMany(AiRuleBlockNeed::class)->orderBy('position')->orderBy('id');
    }
}
