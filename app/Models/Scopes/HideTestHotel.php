<?php

namespace App\Models\Scopes;

use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides the AI test hotel from every property query: lists, reports, search, scheduled jobs, route bindings and
 * relations. Only the AI test runner and test chat see it, inside `reveal()`. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 *
 * @implements Scope<Property>
 */
class HideTestHotel implements Scope
{
    private static int $revealed = 0;

    /**
     * Run `$callback` with the test hotel visible, then hide it again, even when the callback throws.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function reveal(callable $callback): mixed
    {
        self::$revealed++;

        try {
            return $callback();
        } finally {
            self::$revealed--;
        }
    }

    public static function isRevealed(): bool
    {
        return self::$revealed > 0;
    }

    public function apply(Builder $builder, Model $model): void
    {
        if (! self::isRevealed()) {
            $builder->where($model->qualifyColumn('is_test_hotel'), false);
        }
    }
}
