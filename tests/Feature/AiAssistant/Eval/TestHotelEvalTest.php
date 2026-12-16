<?php

use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Actions\AiAssistant\OpenAiThread;
use App\Actions\AiAssistant\ReplyInAiThread;
use App\Enums\AiPlace;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\Scopes\HideTestHotel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Vercel\Vercel;

require_once __DIR__.'/../../Support/AiEvalSetup.php';

/*
 * Opt-in live check of the hidden test hotel: one lobby turn on Estatell's eval key inside a transaction that is rolled
 * back, as each AI test case will run. Run with `php artisan test --group=ai-eval`. See
 * docs/35-ai-assistant/07-ai-templates.md#to-verify.
 */

test('a live turn on the test hotel leaves nothing behind and locks only the test hotel rows', function () {
    aiEvalSkipWithoutKey();
    $hotel = app(BuildAiTestHotel::class)(today());

    /** @var list<string> $writes Updates and row locks while the case is open: only rows the case made itself. */
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/^\s*(update|delete)\b|for update/i', $query->sql) === 1) {
            $writes[] = $query->sql;
        }
    });

    DB::beginTransaction();

    try {
        $reply = HideTestHotel::reveal(function () use ($hotel): string {
            $thread = app(OpenAiThread::class)($hotel->property, AiPlace::ConciergeLobby);
            $chat = Vercel::chat([['role' => 'user', 'parts' => [['type' => 'text', 'text' => 'What time is check-in?']]]]);
            $text = '';

            foreach (app(ReplyInAiThread::class)($thread, $chat) as $event) {
                if ($event instanceof TextDelta) {
                    $text .= $event->delta;
                }
            }

            return $text;
        });
        $turns = AiTurn::query()->count();
    } finally {
        DB::rollBack();
    }

    expect($reply)->toContain('3')
        ->and($turns)->toBe(1)
        ->and(array_values(array_unique($writes)))->each->toMatch('/^update "(agent_conversations|ai_threads|ai_turns)"/')
        ->and(HideTestHotel::reveal(fn () => AiThread::query()->where('property_id', $hotel->property->id)->count()))->toBe(0)
        ->and(AiTurn::query()->count())->toBe(0);
})->group('ai-eval');
