<?php

namespace App\Services\Channels\Reviews;

use App\Data\Channels\Reviews\ChannelReviewData;
use App\Data\Channels\Reviews\ChannelReviewScoreData;
use App\Data\Channels\Reviews\ChannelReviewSummaryData;
use App\Enums\ChannelReviewCategory;
use App\Models\ChannelReview;
use App\Models\Property;
use App\Services\Channels\Dashboard\ChannelNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * Reads a property's OTA reviews for the Channel Manager Reviews tab. The scores are averaged here from the saved
 * reviews. See docs/21-channels/11-reviews.md.
 */
class ChannelReviewList
{
    public const int PER_PAGE = 20;

    public function __construct(private ChannelNames $names) {}

    /**
     * The reviews, newest first. `unanswered` lists the ones that can still take a reply.
     *
     * @return PaginatedDataCollection<int, ChannelReviewData>
     */
    public function paginate(Property $property, bool $unanswered, bool $canReply, bool $withLinks): PaginatedDataCollection
    {
        $names = $this->names->byCode();

        $rows = ChannelReview::query()
            ->whereBelongsTo($property)
            ->when($unanswered, fn (Builder $query) => $this->unanswered($query))
            ->with(['repliedBy', 'reservation'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (ChannelReview $review): ChannelReviewData => $this->row($property, $review, $names, $canReply, $withLinks));

        return ChannelReviewData::collect($rows, PaginatedDataCollection::class);
    }

    public function summary(Property $property): ChannelReviewSummaryData
    {
        $totals = ChannelReview::query()->whereBelongsTo($property)->selectRaw('count(*) as reviews, avg(overall_score) as average')->first();
        $categories = DB::table('channel_reviews')
            ->crossJoin(DB::raw("jsonb_array_elements(case when jsonb_typeof(payload->'scores') = 'array' then payload->'scores' else '[]'::jsonb end) as score"))
            ->where('property_id', $property->id)
            ->groupByRaw("score->>'category'")
            ->selectRaw("score->>'category' as category, avg((score->>'score')::numeric) as average")
            ->orderByRaw("score->>'category'")
            ->get();

        return new ChannelReviewSummaryData(
            count: (int) $totals?->getAttribute('reviews'),
            average: $totals?->getAttribute('average') === null ? null : number_format((float) $totals->getAttribute('average'), 1, '.', ''),
            unanswered: $this->unanswered(ChannelReview::query()->whereBelongsTo($property))->count(),
            categories: $categories
                ->filter(fn (object $row): bool => is_string($row->category) && $row->average !== null)
                ->map(fn (object $row): ChannelReviewScoreData => new ChannelReviewScoreData($row->category, ChannelReviewCategory::labelFor($row->category), number_format((float) $row->average, 1, '.', '')))
                ->values()
                ->all(),
        );
    }

    public function find(Property $property, int $reviewId): ?ChannelReview
    {
        return ChannelReview::query()->whereBelongsTo($property)->find($reviewId);
    }

    /**
     * @template TQuery of Builder<ChannelReview>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    private function unanswered(Builder $query): Builder
    {
        return $query->whereNull('reply')->where(fn (Builder $open) => $open->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * @param  array<string, string>  $names
     */
    private function row(Property $property, ChannelReview $review, array $names, bool $canReply, bool $withLinks): ChannelReviewData
    {
        $scores = is_array($review->payload['scores'] ?? null) ? $review->payload['scores'] : [];

        return new ChannelReviewData(
            id: $review->id,
            channel: $names[$review->ota] ?? $review->ota,
            guestName: $review->guest_name,
            overallScore: $review->overall_score,
            content: $review->content,
            scores: array_values(array_map(
                fn (array $score): ChannelReviewScoreData => new ChannelReviewScoreData((string) $score['category'], ChannelReviewCategory::labelFor((string) $score['category']), number_format((float) $score['score'], 1, '.', '')),
                array_filter($scores, fn (mixed $score): bool => is_array($score) && is_string($score['category'] ?? null) && is_numeric($score['score'] ?? null)),
            )),
            reply: $review->reply,
            repliedAt: $review->replied_at?->toIso8601String(),
            repliedBy: $review->repliedBy?->name,
            replyError: $review->reply_error,
            receivedAt: $review->received_at->toIso8601String(),
            expiresAt: $review->expires_at?->toIso8601String(),
            canReply: $canReply && $review->reply === null && ($review->expires_at === null || $review->expires_at->isFuture()),
            reservationReference: $review->reservation?->reference,
            reservationUrl: $withLinks && $review->reservation !== null ? route('reservations.show', [$property, $review->reservation], absolute: false) : null,
        );
    }
}
