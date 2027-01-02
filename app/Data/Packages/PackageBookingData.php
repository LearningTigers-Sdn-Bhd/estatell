<?php

namespace App\Data\Packages;

use App\Data\Reservations\NewBookingGuestData;
use App\Enums\BillingMode;
use App\Enums\CollectedTaxesPayer;
use App\Models\BookingSource;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * What the New trip page saves. `ratePlanId` is the package the trip started from (a package with an itinerary, of
 * this lodge or a group lodge), or null for a trip built by hand; `legs` are in date order. The trip lodge is the
 * lodge the page is on.
 * `guests` are guest tabs of the selling lodge (the first is the booker; `unitIndex` counts the selling lodge's units).
 * `overrideTotal` replaces the package price, with a required `overrideReason`. The company (an agent), its credit
 * override, the billing mode, who pays the taxes collected at check-in, the sales person and the market segment go to
 * the selling reservation only: partner stays are 0.00. `dayTrips` are tours at a lodge where the guest does not stay. See
 * docs/09-packages/04-cross-property-packages.md#booking.
 */
class PackageBookingData extends Data
{
    /**
     * @param  list<PackageLegInputData>  $legs
     * @param  list<NewBookingGuestData>  $guests
     * @param  list<DayTripInputData>  $dayTrips
     * @param  array<string, string>  $remarks  The remark of each `RemarkKind` value that has one.
     */
    public function __construct(
        public ?int $ratePlanId,
        #[LiteralTypeScriptType('{ id: number, name: string }')]
        public BookingSource $bookingSource,
        public array $legs,
        public array $guests,
        public ?string $overrideTotal = null,
        public ?string $overrideReason = null,
        public array $remarks = [],
        public ?string $notes = null,
        public ?string $externalReference = null,
        public ?int $companyId = null,
        public ?string $creditOverrideReason = null,
        public BillingMode $billingMode = BillingMode::MasterPays,
        public ?CollectedTaxesPayer $collectedTaxesPayer = null,
        public ?int $salesPersonId = null,
        public ?int $marketSegmentId = null,
        public array $dayTrips = [],
    ) {}
}
