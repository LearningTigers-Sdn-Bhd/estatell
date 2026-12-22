<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A Malaysian state a market date counts for, by the name `properties.state_code` stores (`MalaysianStates`).
 *
 * @property int $id
 * @property int $market_date_id
 * @property string $state
 */
#[Fillable(['state'])]
class MarketDateState extends Model
{
    public $timestamps = false;
}
