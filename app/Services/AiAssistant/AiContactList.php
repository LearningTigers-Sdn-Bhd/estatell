<?php

namespace App\Services\AiAssistant;

use App\Enums\AiChannel;
use App\Models\AiContact;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The Contacts tab: the property's chat API contacts, last message first, 25 a page. The phone is encrypted, so a phone
 * search reads the property's phones and compares their digits here. The 90-day purge keeps that set small.
 * See docs/35-ai-assistant/06-contacts.md#contacts-tab.
 */
class AiContactList
{
    public const int PER_PAGE = 25;

    private const int MIN_PHONE_DIGITS = 3;

    public function __construct(private readonly AiThreadList $threads) {}

    /**
     * @param  array{channel?: string, from?: string, to?: string, search?: string}  $filters
     * @return LengthAwarePaginator<int, AiContact>
     */
    public function paginate(Property $property, array $filters): LengthAwarePaginator
    {
        $search = trim($filters['search'] ?? '');

        return $this->withRowDetails($this->query($property, $filters))
            ->when($search !== '', function (Builder $query) use ($property, $filters, $search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $phoneMatches = $this->phoneMatches($property, $filters, $search);

                $query->where(fn (Builder $match) => $match
                    ->where(fn (Builder $unlinked) => $unlinked->whereNull('guest_id')->whereLike('name', $like))
                    ->orWhereHas('guest', fn (Builder $guest) => $guest->whereLike('full_name', $like))
                    ->orWhereIn('id', $phoneMatches));
            })
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * One contact of the property with its guest and counts, or null when it is not this property's.
     */
    public function find(Property $property, int $contactId): ?AiContact
    {
        return $this->withRowDetails($this->query($property, []))->find($contactId);
    }

    /**
     * @param  Builder<AiContact>  $query
     * @return Builder<AiContact>
     */
    private function withRowDetails(Builder $query): Builder
    {
        return $query
            ->with('guest:id,full_name,anonymized_at')
            ->withCount(['threads', 'threads as handovers_count' => fn (Builder $threads) => $threads->whereNotNull('escalated_at')]);
    }

    /**
     * @param  array{channel?: string, from?: string, to?: string, search?: string}  $filters
     * @return Builder<AiContact>
     */
    private function query(Property $property, array $filters): Builder
    {
        $channel = AiChannel::tryFrom($filters['channel'] ?? '');
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';

        return AiContact::query()
            ->where('property_id', $property->id)
            ->when($channel !== null, fn (Builder $query) => $query->where('channel', $channel))
            ->when($from !== '', fn (Builder $query) => $query->where('last_seen_at', '>=', $this->threads->dayStart($property, $from)))
            ->when($to !== '', fn (Builder $query) => $query->where('last_seen_at', '<', $this->threads->dayStart($property, $to)->addDay()));
    }

    /**
     * The contacts whose phone holds the searched digits. Leading zeros are dropped, so `012-345 6789` finds
     * `+60123456789`. Text that is not a phone number, or under 3 digits, matches none.
     *
     * @param  array{channel?: string, from?: string, to?: string, search?: string}  $filters
     * @return list<int>
     */
    private function phoneMatches(Property $property, array $filters, string $search): array
    {
        $digits = ltrim((string) preg_replace('/\D/', '', $search), '0');

        if (preg_match('/^[\d\s+().-]+$/', $search) !== 1 || strlen($digits) < self::MIN_PHONE_DIGITS) {
            return [];
        }

        return array_values($this->query($property, $filters)
            ->whereNotNull('phone')
            ->get(['id', 'phone'])
            ->filter(fn (AiContact $contact): bool => str_contains((string) $contact->phone, $digits))
            ->map(fn (AiContact $contact): int => $contact->id)
            ->all());
    }
}
