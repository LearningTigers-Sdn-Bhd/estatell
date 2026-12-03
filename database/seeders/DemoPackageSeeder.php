<?php

namespace Database\Seeders;

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\SavePackagePricing;
use App\Actions\Rates\SaveRatePlanActivities;
use App\Actions\Rates\SaveRatePlanPackageLegs;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\PackageActivityPickData;
use App\Enums\BookingSourceType;
use App\Models\BookingSource;
use App\Models\Facility;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A cross-property package on the Demo group, through the production Actions, for testing by hand:
 *
 * - Boreno Hotel (the partner lodge, like Tanini Sepilok) gets a complimentary **Package stay** plan.
 * - Kopi Lane Hostel (the selling lodge, like Tanini Kinabatangan) gets the package **5D4N City, Hills & Rainforest**
 *   (4 nights at 650.00 a guest in the Private Double, 420.00 a bed in the 4-Bed Dorm), its itinerary (1 night at
 *   a third-party city hotel, 1 night at Boreno, 2 nights at Kopi Lane) and two suggested activities (the Kinabalu Park
 *   day trip on day 2, ticked; the Night market food walk on day 1, not ticked).
 * - Two package bookings by Melissa Tan, who manages both lodges: one starting 3 days after Kopi Lane's business date,
 *   one 10 days after, with the day trip booked In package.
 *
 * Run it after the other demo seeders: `php artisan db:seed --class=DemoPackageSeeder`. It refuses production. A second
 * run reuses the plans and books nothing more once Kopi Lane has package bookings.
 * See docs/09-packages/04-cross-property-packages.md.
 */
class DemoPackageSeeder extends Seeder
{
    private const string PACKAGE = '5D4N City, Hills & Rainforest';

    private const string PARTNER_PLAN = 'Package stay';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoPackageSeeder writes demo data and never runs in production.');
        }

        $seller = Property::query()->where('code', 'ES1107')->firstOrFail();
        $partner = Property::query()->where('code', 'ES1101')->firstOrFail();
        $actor = User::query()->where('email', 'kopilane.manager@demo.estatell.com')->firstOrFail();
        setPermissionsTeamId($seller->id);

        $partnerPlan = $this->partnerPlan($partner, $actor);
        $package = $this->package($seller, $actor);
        $double = RoomType::query()->where('property_id', $seller->id)->where('name', 'Private Double')->firstOrFail();
        $standard = RoomType::query()->where('property_id', $partner->id)->where('name', 'Standard Room')->firstOrFail();

        $this->check(app(SaveRatePlanPackageLegs::class)($actor, $package, [
            ['property_id' => null, 'partner_rate_plan_id' => null, 'default_nights' => 1, 'third_party_name' => 'Hotel Sixty3, Kota Kinabalu'],
            ['property_id' => $partner->id, 'partner_rate_plan_id' => $partnerPlan->id, 'default_nights' => 1, 'third_party_name' => null],
            ['property_id' => $seller->id, 'partner_rate_plan_id' => null, 'default_nights' => 2, 'third_party_name' => null],
        ]), 'the itinerary');

        $dayTrip = Facility::query()->where('property_id', $seller->id)->where('name', 'Kinabalu Park day trip')->with('sessions')->firstOrFail();
        $foodWalk = Facility::query()->where('property_id', $seller->id)->where('name', 'Night market food walk')->with('sessions')->firstOrFail();
        $this->check(app(SaveRatePlanActivities::class)($actor, $package, [
            ['id' => $package->activities()->where('facility_id', $dayTrip->id)->value('id'), 'facility_id' => $dayTrip->id, 'facility_session_id' => $dayTrip->sessions->first()?->id, 'day_offset' => 1, 'is_default_selected' => true],
            ['id' => $package->activities()->where('facility_id', $foodWalk->id)->value('id'), 'facility_id' => $foodWalk->id, 'facility_session_id' => $foodWalk->sessions->first()?->id, 'day_offset' => 0, 'is_default_selected' => false],
        ]), 'the activities');

        if (PackageStay::query()->where('selling_property_id', $seller->id)->exists()) {
            $this->command?->info('Kopi Lane already has package bookings; none added.');

            return;
        }

        $start = (app(CurrentBusinessDate::class)->date($seller) ?? CarbonImmutable::today())->addDays(3);
        $session = $dayTrip->sessions->first();

        foreach ([[$start, 'Lena Fischer', 'DE', '+4915112345678', 2], [$start->addDays(7), 'James Carter', 'GB', '+447700900123', 1]] as [$first, $name, $nationality, $phone, $adults]) {
            $result = app(CreatePackageBooking::class)($actor, $seller, new PackageBookingData(
                ratePlanId: $package->id,
                bookingSource: BookingSource::query()->where('property_id', $seller->id)->where('type', BookingSourceType::Direct)->active()->ordered()->firstOrFail(),
                legs: [
                    new PackageLegInputData(propertyId: null, arrivalDate: $first, departureDate: $first->addDay(), hotelName: 'Hotel Sixty3, Kota Kinabalu', confirmationNumber: 'H63-'.random_int(1000, 9999)),
                    new PackageLegInputData(propertyId: $partner->id, arrivalDate: $first->addDay(), departureDate: $first->addDays(2), lines: [new PackageLineInputData(roomTypeId: $standard->id, adults: $adults)]),
                    new PackageLegInputData(
                        propertyId: $seller->id,
                        arrivalDate: $first->addDays(2),
                        departureDate: $first->addDays(4),
                        lines: [new PackageLineInputData(roomTypeId: $double->id, adults: $adults)],
                        activities: $session === null ? [] : [new PackageActivityPickData($dayTrip->id, $first->addDays(3)->toDateString(), substr($session->starts_at, 0, 5), substr($session->ends_at, 0, 5), $adults)],
                    ),
                ],
                guests: [new NewBookingGuestData(profile: ['full_name' => $name, 'nationality_code' => $nationality, 'phone' => $phone], unitIndex: 0)],
                remarks: ['dietary' => $adults > 1 ? 'One vegetarian' : 'No shellfish'],
            ));

            if ($result->isRefused()) {
                throw new RuntimeException("The package for {$name} was refused: {$result->refusal} (stay {$result->legIndex}).");
            }

            $this->command?->info("Package {$result->seller->reference} for {$name}, partner {$result->partners[0]->reference}.");
        }
    }

    private function partnerPlan(Property $partner, User $actor): RatePlan
    {
        return RatePlan::query()->where('property_id', $partner->id)->where('name', self::PARTNER_PLAN)->first()
            ?? app(CreateRatePlan::class)($partner, $actor, [
                'name' => self::PARTNER_PLAN,
                'description' => 'Nights that are part of a package sold by another lodge. Never sold on its own.',
                'pricing_basis' => 'per_room',
                'is_complimentary' => true,
            ], array_values(array_map(intval(...), RoomType::query()->where('property_id', $partner->id)->whereNull('archived_at')->pluck('id')->all())))
            ?? throw new RuntimeException('The Package stay plan was refused.');
    }

    private function package(Property $seller, User $actor): RatePlan
    {
        $double = RoomType::query()->where('property_id', $seller->id)->where('name', 'Private Double')->firstOrFail();
        $dorm = RoomType::query()->where('property_id', $seller->id)->where('name', '4-Bed Dorm')->firstOrFail();
        $plan = RatePlan::query()->where('property_id', $seller->id)->where('name', self::PACKAGE)->first()
            ?? app(CreateRatePlan::class)($seller, $actor, [
                'name' => self::PACKAGE,
                'description' => 'A city night, a night at Boreno Hotel and two nights at Kopi Lane, with the Kinabalu Park day trip.',
                'pricing_basis' => 'package',
                'fixed_nights' => 4,
                'package_unit' => 'per_guest',
            ], [$double->id, $dorm->id])
            ?? throw new RuntimeException('The package plan was refused.');

        if (! $plan->packagePrices()->exists()) {
            $this->check(app(SavePackagePricing::class)($actor, $plan, [
                ['id' => null, 'room_type_id' => $double->id, 'arrival_from' => '2026-11-01', 'arrival_to' => '2027-03-31', 'amount' => '650.00'],
                ['id' => null, 'room_type_id' => $dorm->id, 'arrival_from' => '2026-11-01', 'arrival_to' => '2027-03-31', 'amount' => '420.00'],
            ], []), 'the package prices');
        }

        return $plan;
    }

    private function check(bool $saved, string $what): void
    {
        if (! $saved) {
            throw new RuntimeException("DemoPackageSeeder: {$what} were refused.");
        }
    }
}
