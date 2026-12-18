import { Link, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { ReviewReplyDialog } from '@/components/pms/channels/review-reply-dialog';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { reviews as reviewsRoute } from '@/routes/channel-manager';

type Review = App.Data.Channels.Reviews.ChannelReviewData;
type Status = 'all' | 'unanswered';

type Props = {
    status: Status;
    reviews: Illuminate.LengthAwarePaginator<number, Review>;
    summary: App.Data.Channels.Reviews.ChannelReviewSummaryData;
};

/** The day of an ISO time, as "12 Oct 2026". */
function day(at: string): string {
    return formatDate(at.slice(0, 10));
}

function Score({ score }: { score: string | null }) {
    return (
        <span className="inline-flex min-w-10 items-center justify-center rounded-md bg-primary px-2 py-1 text-sm font-semibold text-primary-foreground tabular-nums">
            {score ?? '–'}
        </span>
    );
}

function Summary({ summary }: { summary: Props['summary'] }) {
    return (
        <Card>
            <CardContent className="flex flex-wrap gap-8">
                <div className="flex flex-col gap-1">
                    <span className="text-sm text-muted-foreground">
                        Average score
                    </span>
                    <span className="text-3xl font-semibold tabular-nums">
                        {summary.average ?? '–'}
                        <span className="text-base text-muted-foreground">
                            {' '}
                            / 10
                        </span>
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {summary.count}{' '}
                        {summary.count === 1 ? 'review' : 'reviews'}
                        {summary.unanswered > 0 &&
                            ` · ${summary.unanswered} waiting for a reply`}
                    </span>
                </div>
                {summary.categories.length > 0 && (
                    <dl className="grid flex-1 grid-cols-2 gap-x-8 gap-y-2 text-sm sm:grid-cols-3">
                        {summary.categories.map((category) => (
                            <div
                                key={category.category}
                                className="flex flex-col gap-1"
                            >
                                <dt className="flex justify-between gap-2">
                                    <span>{category.label}</span>
                                    <span className="font-medium tabular-nums">
                                        {category.score}
                                    </span>
                                </dt>
                                <dd className="h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-primary"
                                        style={{
                                            width: `${Number(category.score) * 10}%`,
                                        }}
                                    />
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
            </CardContent>
        </Card>
    );
}

function ReviewCard({ review }: { review: Review }) {
    return (
        <Card>
            <CardContent className="flex flex-col gap-3">
                <div className="flex flex-wrap items-start gap-3">
                    <Score score={review.overallScore} />
                    <div className="flex min-w-0 flex-1 flex-col">
                        <span className="font-medium">
                            {review.guestName ?? 'Guest'}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {review.channel} · {day(review.receivedAt)}
                            {review.reservationReference &&
                                (review.reservationUrl ? (
                                    <>
                                        {' · '}
                                        <Link
                                            href={review.reservationUrl}
                                            className="underline underline-offset-4"
                                        >
                                            {review.reservationReference}
                                        </Link>
                                    </>
                                ) : (
                                    ` · ${review.reservationReference}`
                                ))}
                        </span>
                    </div>
                    {review.reply ? (
                        <Badge variant="secondary">Replied</Badge>
                    ) : review.canReply ? (
                        <ReviewReplyDialog review={review} />
                    ) : review.expiresAt &&
                      new Date(review.expiresAt) < new Date() ? (
                        <Badge variant="outline">Reply window closed</Badge>
                    ) : null}
                </div>

                {review.content && (
                    <p className="text-sm whitespace-pre-wrap">
                        {review.content}
                    </p>
                )}

                {review.scores.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {review.scores.map((score) => (
                            <Badge
                                key={score.category}
                                variant="outline"
                                className="tabular-nums"
                            >
                                {score.label} {score.score}
                            </Badge>
                        ))}
                    </div>
                )}

                {review.reply && (
                    <div className="flex flex-col gap-1 rounded-md bg-muted p-3 text-sm">
                        <span className="text-muted-foreground">
                            Your reply
                            {review.repliedBy && ` by ${review.repliedBy}`}
                            {review.repliedAt && ` · ${day(review.repliedAt)}`}
                        </span>
                        <p className="whitespace-pre-wrap">{review.reply}</p>
                    </div>
                )}

                {review.replyError && (
                    <p className="text-sm text-destructive">
                        The OTA did not show the reply: {review.replyError}
                    </p>
                )}

                {!review.reply && review.canReply && review.expiresAt && (
                    <span className="text-xs text-muted-foreground">
                        Reply by {day(review.expiresAt)}
                    </span>
                )}
            </CardContent>
        </Card>
    );
}

/** The hotel's OTA reviews from Booking.com and Expedia, their scores, and the hotel's replies. */
export default function ChannelManagerReviews({
    status,
    reviews,
    summary,
}: Props) {
    return (
        <HotelManagerShell tab="reviews">
            <Summary summary={summary} />

            <ToggleGroup
                value={[status]}
                onValueChange={(value) => {
                    const picked = value[0] as Status | undefined;

                    if (picked && picked !== status) {
                        router.get(
                            reviewsRoute.url(undefined, {
                                query:
                                    picked === 'unanswered'
                                        ? { status: picked }
                                        : {},
                            }),
                            {},
                            { preserveScroll: true, replace: true },
                        );
                    }
                }}
                variant="outline"
                aria-label="Show"
            >
                <ToggleGroupItem value="all">All</ToggleGroupItem>
                <ToggleGroupItem value="unanswered">
                    Waiting for a reply
                </ToggleGroupItem>
            </ToggleGroup>

            {reviews.data.length === 0 ? (
                <EmptyState
                    icon={Star}
                    title={
                        status === 'unanswered'
                            ? 'No review waits for a reply'
                            : 'No reviews yet'
                    }
                    description="Reviews guests write on Booking.com and Expedia show here."
                />
            ) : (
                <div className="flex flex-col gap-3">
                    {reviews.data.map((review) => (
                        <ReviewCard key={review.id} review={review} />
                    ))}
                </div>
            )}

            <PaginationFooter pagination={toPaginationData(reviews.meta)} />
        </HotelManagerShell>
    );
}

ChannelManagerReviews.layout = hotelManagerLayout('reviews');
