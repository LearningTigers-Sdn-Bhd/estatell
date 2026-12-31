<?php

namespace App\Actions\Facilities;

use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\NightAudit\ResolveFacilityBookingExceptions;
use App\Enums\FacilityBookingStatus;
use App\Enums\FolioStatus;
use App\Enums\TransactionKind;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Facilities\FacilityBookingCharge;
use App\Services\Folio\FolioPostability;
use App\Services\NightAudit\CurrentBusinessDate;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class PostFacilityBooking
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private FacilityBookingCharge $charge,
        private FolioPostability $folioPostability,
        private PostFolioCharge $postFolioCharge,
        private ResolveFacilityBookingExceptions $resolveExceptions,
    ) {}

    /**
     * Post one Confirmed booking to its folio on the business date: one charge line with its tax children, the key
     * `facility:{id}`, the facility's transaction code and the booking as the source. A tour's price parts post as their own charge lines after it (`facility:{id}:part:{part id}`). `service_date` is the booking date,
     * or the business date when Post now runs before the booking date (a line never serves after it posts); the
     * description then adds the booking date. Post now and the night audit both call it; a null actor is the night audit. The booking row is locked
     * first and the folio next, so two clicks post once, and a repeat returns the existing lines as replayed. Refuses a
     * Cancelled booking (`facility_booking_cancelled`), a Tentative one (`facility_booking_tentative`), one charged by
     * hand (`facility_charged_by_hand`), a folio that takes no charges (`folio_not_open`, `folio_settled_to_city_ledger`)
     * and a tax that cannot be worked out. A refusal writes nothing. Once posted, the booking's open `Facility` audit
     * exceptions are resolved. See docs/33-facilities/04-facility-bookings.md#posting.
     */
    public function __invoke(?User $actor, FacilityBooking $booking): PostingResult
    {
        return DB::transaction(function () use ($actor, $booking): PostingResult {
            $current = FacilityBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $key = 'facility:'.$current->id;
            $existing = FolioLine::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return PostingResult::replayed([$existing, ...$existing->children()->orderBy('id')->get()->all()]);
            }

            $refusal = match (true) {
                $current->status === FacilityBookingStatus::Cancelled => FacilityBookingResult::REFUSAL_BOOKING_CANCELLED,
                $current->status === FacilityBookingStatus::Tentative => FacilityBookingResult::REFUSAL_TENTATIVE,
                $current->unit_amount === null => FacilityBookingResult::REFUSAL_CHARGED_BY_HAND,
                default => null,
            };

            if ($refusal !== null) {
                return PostingResult::refused($refusal);
            }

            $property = Property::query()->with('settings')->findOrFail($current->property_id);
            $businessDate = $this->currentBusinessDate->date($property);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $folio = Folio::query()->lockForUpdate()->findOrFail($current->folio_id);

            if ($folio->status !== FolioStatus::Open) {
                return PostingResult::refused((string) $this->folioPostability->refusalFor($folio));
            }

            $current->load(FacilityBookingCharge::relations());
            $charge = $this->charge->for($property, $current);

            if ($charge === null || $charge['code']->kind !== TransactionKind::Charge) {
                return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
            }

            if (! $charge['tax']->isCalculated()) {
                return PostingResult::refused((string) $charge['tax']->refusalReason);
            }

            foreach ($charge['parts'] as $part) {
                if ($part['code']->kind !== TransactionKind::Charge) {
                    return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
                }

                if (! $part['tax']->isCalculated()) {
                    return PostingResult::refused((string) $part['tax']->refusalReason);
                }
            }

            $lines = $this->post($actor, $folio, $current, $charge, $key, $businessDate);
            ($this->resolveExceptions)($actor, $current);

            return PostingResult::posted($lines);
        });
    }

    /**
     * Post a tour again after `UpdatePriceParts` reversed its charge and changed its price parts, on the same folio under
     * `facility:{id}:fix:{n}`. No checks: the caller planned it with `PricePartsUpdatePlan`.
     */
    public function correct(User $actor, Property $property, FacilityBooking $booking, Folio $folio, CarbonImmutable $businessDate): void
    {
        DB::transaction(function () use ($actor, $property, $booking, $folio, $businessDate): void {
            $booking->load(FacilityBookingCharge::relations());
            $charge = $this->charge->for($property, $booking) ?? throw new LogicException('A charged tour has a price.');
            $prefix = 'facility:'.$booking->id.':fix:';
            $fixes = FolioLine::query()->where('idempotency_key', 'like', $prefix.'%')->pluck('idempotency_key')->map(fn (string $key): int => (int) Str::after($key, $prefix));

            $this->post($actor, $folio, $booking, $charge, $prefix.((int) $fixes->max() + 1), $businessDate);
        });
    }

    /**
     * The charge of a booking, then one for each price part under `{key}:part:{booked part id}`, with their taxes.
     *
     * @param  array{code: TransactionCode, description: string, quantity: int, unitAmount: Money, tax: TaxCalculationResult, parts: list<array{key: string, code: TransactionCode, description: string, amount: Money, tax: TaxCalculationResult}>}  $charge
     * @return list<FolioLine>
     */
    private function post(?User $actor, Folio $folio, FacilityBooking $booking, array $charge, string $key, CarbonImmutable $businessDate): array
    {
        $postsEarly = $booking->booking_date->isAfter($businessDate);
        $serviceDate = ($postsEarly ? $businessDate : $booking->booking_date)->toDateString();
        $lines = ($this->postFolioCharge)(
            $actor,
            $folio,
            $charge['code'],
            $charge['description'].($postsEarly ? ' · '.$booking->booking_date->format('j M') : ''),
            $charge['quantity'],
            $charge['unitAmount'],
            $charge['tax'],
            $key,
            $businessDate->toDateString(),
            $booking,
            serviceDate: $serviceDate,
        );

        foreach ($charge['parts'] as $part) {
            array_push($lines, ...($this->postFolioCharge)(
                $actor,
                $folio,
                $part['code'],
                $part['description'],
                1,
                $part['amount'],
                $part['tax'],
                $key.':part:'.Str::afterLast($part['key'], ':'),
                $businessDate->toDateString(),
                $booking,
                serviceDate: $serviceDate,
            ));
        }

        return $lines;
    }
}
