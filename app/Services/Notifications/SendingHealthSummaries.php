<?php

namespace App\Services\Notifications;

use App\Data\Platform\AdminEmailHealthData;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Bounce % and Content columns of Admin › Properties: the same 7-day figures and warning lines as
 * `SendingHealth`, for a page of properties in two grouped queries. See
 * docs/38-guest-emails/08-deliverability.md#for-platform-admins.
 */
class SendingHealthSummaries
{
    /**
     * One summary per property code. A property with no guest email in the last 7 days is left out.
     *
     * @param  array<int, string>  $codesById  Property codes keyed by property id.
     * @return array<string, AdminEmailHealthData>
     */
    public function forProperties(array $codesById): array
    {
        if ($codesById === []) {
            return [];
        }

        $ids = array_keys($codesById);

        $sent = $this->sent($ids)
            ->selectRaw('property_id, count(*) as total, avg(content_score) as average_score')
            ->groupBy('property_id')
            ->toBase()
            ->get()
            ->keyBy('property_id');

        $bounced = $this->sent($ids)
            ->whereHas('mailEvent', fn (Builder $event): Builder => $event
                ->where('status', MailStatus::Bounced)
                ->where('bounce_type', MailBounceType::Permanent))
            ->selectRaw('property_id, count(*) as total')
            ->groupBy('property_id')
            ->toBase()
            ->pluck('total', 'property_id');

        $summaries = [];

        foreach ($sent as $propertyId => $row) {
            $total = (int) $row->total;
            $bouncedPercent = BigDecimal::of((int) ($bounced[$propertyId] ?? 0))->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp);
            $score = $total >= SendingHealth::MIN_SENDS_FOR_SCORE && $row->average_score !== null
                ? BigDecimal::of((string) $row->average_score)->toScale(1, RoundingMode::HalfUp)
                : null;

            $summaries[$codesById[$propertyId]] = new AdminEmailHealthData(
                sent: $total,
                bouncedPercent: (string) $bouncedPercent,
                bouncedWarning: $total >= SendingHealth::MIN_SENDS_FOR_BOUNCES && $bouncedPercent->isGreaterThanOrEqualTo(SendingHealth::BOUNCE_WARNING_PERCENT),
                contentScore: $score === null ? null : (string) $score,
                contentWarning: $score !== null && $score->isLessThan(SendingHealth::CONTENT_WARNING_BELOW),
            );
        }

        return $summaries;
    }

    /**
     * @param  list<int>  $propertyIds
     * @return Builder<GuestEmailSend>
     */
    private function sent(array $propertyIds): Builder
    {
        return GuestEmailSend::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', GuestEmailSendStatus::Sent)
            ->where('sent_at', '>=', now()->subDays(SendingHealth::DAYS));
    }
}
