<?php

namespace Database\Seeders;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Actions\Catalogues\UpdateTax;
use App\Actions\CityLedger\CreateCompany;
use App\Actions\CityLedger\EnableCityLedger;
use App\Actions\Facilities\CreateFacility;
use App\Actions\Facilities\DeleteFacilitySession;
use App\Actions\Facilities\SaveFacilityBoat;
use App\Actions\Facilities\SaveFacilityGuide;
use App\Actions\Facilities\SaveFacilitySession;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Property\SaveAgeGroups;
use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\SavePackagePricing;
use App\Actions\Rates\SaveRatePlanActivities;
use App\Actions\Rates\SaveRatePlanChildPrices;
use App\Actions\Rates\SaveRatePlanInclusions;
use App\Actions\Rates\SaveRatePlanPackageLegs;
use App\Actions\Rates\SaveRates;
use App\Actions\Rates\SetRatePlanCompanyAccess;
use App\Actions\Rates\UpdateRatePlan;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\GenerateBeds;
use App\Actions\Rooms\GenerateRooms;
use App\Actions\Transportation\SaveTransportRoute;
use App\Data\Catalogues\TaxInputData;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Enums\BookingSourceType;
use App\Enums\ChargingUnit;
use App\Enums\CompanyAccess;
use App\Enums\CompanyMarket;
use App\Enums\CompanyType;
use App\Enums\DefaultRoleEnum;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityRateBasis;
use App\Enums\PropertyType;
use App\Enums\SellUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportMode;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Models\BookingSource;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\Facility;
use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\FacilitySession;
use App\Models\MealPeriod;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertyGroup;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\TransportRoute;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * Tanini's two lodges and their 2027–2028 package price sheets, through the production Actions, so the packages can be
 * booked and run end to end:
 *
 * - **Tanini Kinabatangan** (the selling lodge): a Dormitory of 8 beds and the Orang Utan, Bangkatan, Buaya and Gajah
 *   chalets. Age groups Infant 0–3 and Child 4–12.
 * - **Tanini Sepilok** (the partner lodge): Garden chalets and a complimentary **Package stay** plan.
 * - Packages (per guest, with 2 / 3–5 / 6–8 pax tiers and their own child and infant prices, meals and a single
 *   supplement), published and agent: TK01 (2D1N), TK02 (3D2N) at Kinabatangan; TK03 (3D2N: a Selingan night, then
 *   a Kinabatangan night); TK09 Gems of Sandakan (5D4N: Selingan, a Sepilok night, 2 Kinabatangan nights; the night
 *   split is assumed). The room upgrade (Bangkatan +30, Buaya +60, Gajah +90 a guest a night at Kinabatangan) is built
 *   into each chalet's adult and child price; an infant stays at the flat infant price. TK04–TK08 are day tours and
 *   TK05's only night is at Selingan, so none of them is a package here.
 * - Civet 2D1N and 3D2N, published and agent: a price per room type for adults and children, single supplement.
 * - Meals as each sheet lists them, SST on Breakfast, Lunch and Dinner, and the meals at Sepilok at 0.00 on its
 *   Package stay plan so the kitchen counts them.
 * - Nightly plans: Additional night (per guest, by room type, single supplement 100; dorm bed 130) and Licensed TG.
 *   They are the Extra nights plans of Civet 3D2N, TK02 and TK03 only, as the add-on sheet says.
 * - Agents: two travel agent companies on the city ledger; the Agent packages are open to every company.
 * - Operations: river cruises, night and jungle walks as Civet package activities, private boats and the elephant
 *   search, transfer routes from the pick-up points, the add-on sheet's tours and the unscheduled transfers as
 *   charge items with SST.
 * - Package bookings by Melissa Tan, each checked against the sheet total.
 *
 * Prices run from Kinabatangan's business date to 31 Dec 2028 (the sheet starts 1 Jan 2027; the early start lets the
 * demo check guests in today). Run it after the other demo seeders: `php artisan db:seed --class=DemoTaniniSeeder`.
 * It refuses production; a second run reuses what exists and books nothing more. See the Tanini package pricing build plan (outside the repo).
 */
class DemoTaniniSeeder extends DemoGroupLodgesSeeder
{
    private const string GROUP = 'Demo group';

    private const string KINABATANGAN = 'Tanini Kinabatangan';

    private const string SEPILOK = 'Tanini Sepilok';

    private const string BOOKER = 'kopilane.manager@demo.estatell.com';

    /** Chalets at Kinabatangan: name, numbers, adults, children, Room Only price, the package upgrade a guest a night. */
    private const array CHALETS = [
        'Orang Utan Chalet' => [['OU1', 'OU2', 'OU3', 'OU4', 'OU5', 'OU6', 'OU7', 'OU8'], 2, 1, '232.00', 0],
        'Bangkatan Chalet' => [['BK1', 'BK2', 'BK3', 'BK4'], 3, 2, '262.00', 30],
        'Buaya Chalet' => [['BY1', 'BY2', 'BY3', 'BY4'], 3, 2, '292.00', 60],
        'Gajah Chalet' => [['GJ1', 'GJ2', 'GJ3'], 3, 2, '322.00', 90],
    ];

    /** TK packages: nights, nights at Kinabatangan, single supplement, then per tier [max pax, adult, child, infant|null for FOC], published then agent. */
    private const array TK = [
        'TK01 Sandakan Nature Experience' => [1, 1, '370.00', [
            'Published' => [[2, 1183, 947, null], [5, 1068, 855, null], [8, 957, 766, null]],
            'Agent' => [[2, 926, 741, null], [5, 836, 669, null], [8, 749, 599, null]],
        ]],
        'TK02 Sandakan Nature Safari' => [2, 2, '560.00', [
            'Published' => [[2, 1461, 1169, null], [5, 1362, 1090, null], [8, 1262, 1010, null]],
            'Agent' => [[2, 1143, 914, null], [5, 1066, 853, null], [8, 987, 790, null]],
        ]],
        'TK03 Selingan + Kinabatangan Experience' => [2, 1, '1235.00', [
            'Published' => [[2, 2860, 2288, 1430], [5, 2749, 2199, 1375], [8, 2637, 2110, 1319]],
            'Agent' => [[2, 2238, 1790, 1119], [5, 2151, 1721, 1076], [8, 2064, 1651, 1032]],
        ]],
        'TK09 Gems of Sandakan' => [4, 2, '1455.00', [
            'Published' => [[2, 3589, 2871, 1795], [5, 3539, 2831, 1770], [8, 3487, 2790, 1744]],
            'Agent' => [[2, 2809, 2247, 1405], [5, 2769, 2215, 1385], [8, 2729, 2183, 1365]],
        ]],
    ];

    /** Civet packages: nights, single supplement, then per room type [adult, child], published then agent. */
    private const array CIVET = [
        'Civet 2D1N Kinabatangan Experience' => [1, '100.00', [
            'Published' => ['Dormitory' => [653, 523], 'Orang Utan Chalet' => [801, 641], 'Bangkatan Chalet' => [831, 671], 'Buaya Chalet' => [861, 701], 'Gajah Chalet' => [891, 731]],
            'Agent' => ['Dormitory' => [511, 409], 'Orang Utan Chalet' => [627, 502], 'Bangkatan Chalet' => [657, 532], 'Buaya Chalet' => [687, 562], 'Gajah Chalet' => [717, 592]],
        ]],
        'Civet 3D2N Kinabatangan Safari' => [2, '200.00', [
            'Published' => ['Dormitory' => [804, 643], 'Orang Utan Chalet' => [1072, 858], 'Bangkatan Chalet' => [1132, 918], 'Buaya Chalet' => [1192, 978], 'Gajah Chalet' => [1252, 1038]],
            'Agent' => ['Dormitory' => [629, 503], 'Orang Utan Chalet' => [839, 671], 'Bangkatan Chalet' => [899, 731], 'Buaya Chalet' => [959, 791], 'Gajah Chalet' => [1019, 851]],
        ]],
    ];

    /**
     * Day tours (day packages, 0 nights): single supplement, facility, third-party stays, then per tier [max pax, adult,
     * child, infant|null for FOC], published then agent. TK05's only night is at Selingan.
     */
    private const array TOURS = [
        'TK04 Sandakan Sightseeing' => ['190.00', 'Sightseeing van', [], [
            'Published' => [[2, 409, 327, null], [5, 367, 294, null], [8, 322, 258, null]],
            'Agent' => [[2, 320, 256, null], [5, 288, 230, null], [8, 252, 202, null]],
        ]],
        'TK05 Selingan + Sandakan Sightseeing' => ['1335.00', 'Sightseeing van', [self::SELINGAN], [
            'Published' => [[2, 2263, 1810, 1132], [5, 2162, 1730, 1081], [8, 2062, 1650, 1031]],
            'Agent' => [[2, 1771, 1417, 886], [5, 1692, 1354, 846], [8, 1614, 1291, 807]],
        ]],
        'TK06 Sandakan Sightseeing (full day)' => ['190.00', 'Sightseeing van', [], [
            'Published' => [[2, 566, 453, null], [5, 518, 414, null], [8, 468, 374, null]],
            'Agent' => [[2, 443, 354, null], [5, 405, 324, null], [8, 366, 293, null]],
        ]],
        'TK07 Kinabatangan River Day Trip' => ['288.00', 'Day trip boat', [], [
            'Published' => [[2, 398, 318, null], [5, 344, 275, null], [8, 290, 232, null]],
            'Agent' => [[2, 311, 249, null], [5, 269, 215, null], [8, 227, 182, null]],
        ]],
        'TK08 Full-day Sandakan Wildlife Adventure' => ['451.00', 'Sightseeing van', [], [
            'Published' => [[2, 622, 498, null], [5, 566, 453, null], [8, 511, 409, null]],
            'Agent' => [[2, 487, 390, null], [5, 443, 355, null], [8, 400, 320, null]],
        ]],
    ];

    /** The overnight stay of TK03, TK05 and TK09 that is not a Tanini lodge. */
    private const string SELINGAN = 'Selingan Island (Turtle Islands Park)';

    /** Lunches each package includes at Kinabatangan: none, one (the middle day), or every day (arrival to the last night). */
    private const array LUNCH = [
        'Civet 2D1N Kinabatangan Experience' => 'none',
        'Civet 3D2N Kinabatangan Safari' => 'one',
    ];

    /** Packages whose stay can be extended on the Additional night plans (the add-on sheet). */
    private const array EXTENDABLE = ['Civet 3D2N Kinabatangan Safari', 'TK02 Sandakan Nature Safari', 'TK03 Selingan + Kinabatangan Experience'];

    /** Package activities by package: facility, day of the stay (0 = arrival), ticked by default. */
    private const array ACTIVITIES = [
        'Civet 2D1N Kinabatangan Experience' => [['Afternoon River Cruise', 0], ['Night Walk', 0], ['Morning River Cruise', 1]],
        'Civet 3D2N Kinabatangan Safari' => [['Afternoon River Cruise', 0], ['Night Walk', 0], ['Morning River Cruise', 1], ['Jungle Walk', 1], ['Afternoon River Cruise', 1], ['Night Walk', 1], ['Morning River Cruise', 2]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoTaniniSeeder writes demo data and never runs in production.');
        }

        $group = PropertyGroup::query()->where('name', self::GROUP)->first()
            ?? throw new RuntimeException('Create the "'.self::GROUP.'" property group first.');

        $this->lodge($group, self::SEPILOK, 'taninisepilok', 'Jalan Sepilok, Batu 14', 'Sandakan', '90000', '+6089533011',
            ['Lucas Tan', 'Aisyah Rahman', 'Dennis Front Desk', 'Mary Housekeeping'],
            [['name' => 'Garden Chalet', 'description' => 'Queen bed and a veranda over the rainforest garden.', 'numbers' => ['S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8'], 'group' => 'Garden', 'base' => 2, 'adults' => 3, 'children' => 2, 'weekday' => '220.00', 'weekend' => '240.00']]);
        $kinabatangan = $this->lodge($group, self::KINABATANGAN, 'taninikinabatangan', 'Kampung Bilit', 'Kinabatangan', '90200', '+6089565022',
            ['Edwin Tan', 'Rosie Majalap', 'Jimmy Front Desk', 'Siti Housekeeping'],
            array_map(fn (string $name, array $chalet): array => ['name' => $name, 'description' => "{$name} with an attached bathroom and air conditioning.", 'numbers' => $chalet[0], 'group' => 'Riverside', 'base' => 2, 'adults' => $chalet[1], 'children' => $chalet[2], 'weekday' => $chalet[3], 'weekend' => $chalet[3]], array_keys(self::CHALETS), self::CHALETS));
        $sepilok = Property::query()->where('name', self::SEPILOK)->firstOrFail();
        $owner = User::query()->where('email', DemoSeeder::loginEmail('taninikinabatangan', DefaultRoleEnum::Owner))->firstOrFail();
        $booker = User::query()->where('email', self::BOOKER)->firstOrFail();
        setPermissionsTeamId($kinabatangan->id);

        $this->dormitory($kinabatangan, $owner);
        $ages = PropertyAgeGroup::query()->where('property_id', $kinabatangan->id)->orderBy('min_age')->get();
        $this->check(app(SaveAgeGroups::class)($kinabatangan, $owner, [
            ['id' => $ages->firstWhere('label', 'Infant')?->id, 'label' => 'Infant', 'max_age' => 3],
            ['id' => $ages->firstWhere('label', 'Child')?->id, 'label' => 'Child', 'max_age' => 12],
        ]), 'the age groups');
        $this->taxes($kinabatangan, $owner);
        $this->taxes($sepilok, User::query()->where('email', DemoSeeder::loginEmail('taninisepilok', DefaultRoleEnum::Owner))->firstOrFail());
        $partnerPlan = $this->partnerPlan($sepilok);
        $from = (app(CurrentBusinessDate::class)->date($kinabatangan) ?? CarbonImmutable::today())->toDateString();
        $extra = $this->nightlyPlans($kinabatangan, $owner, $from);
        $this->facilities($kinabatangan, $owner);
        $plans = [];

        foreach (self::TK as $name => [$nights, $atLodge, $single, $sheets]) {
            foreach ($sheets as $rate => $tiers) {
                $plans["{$name} {$rate}"] = $this->existing($kinabatangan, "{$name} ({$rate})") ?? $this->tkPackage($kinabatangan, $owner, $name, $rate, $nights, $atLodge, $single, $tiers, $from);
                $this->check(app(SaveRatePlanPackageLegs::class)($booker, $plans["{$name} {$rate}"], $this->tkLegs($kinabatangan, $sepilok, $partnerPlan, $nights, $atLodge)), "the itinerary of {$name}");
            }
        }

        foreach (self::CIVET as $name => [$nights, $single, $sheets]) {
            foreach ($sheets as $rate => $prices) {
                $plans["{$name} {$rate}"] = $this->existing($kinabatangan, "{$name} ({$rate})") ?? $this->civetPackage($kinabatangan, $owner, $booker, "{$name} ({$rate})", $nights, $single, $prices, $from);
            }
        }

        foreach ($plans as $key => $plan) {
            $this->configurePackage($kinabatangan, $owner, $plan, $key, $extra);
        }

        $this->tours($kinabatangan, $owner, $booker, $from);
        $this->sepilokMeals($sepilok, $partnerPlan);
        $agents = $this->agents($kinabatangan, $owner);
        $this->transfers($kinabatangan, $sepilok, $owner);
        $this->addOns($kinabatangan, $sepilok, $owner);
        $this->book($kinabatangan, $sepilok, $booker, $plans, CarbonImmutable::parse($from), $partnerPlan, $agents);
    }

    /**
     * Create a lodge with `DemoGroupLodgesSeeder::seedLodge()` unless it exists, with Breakfast, Lunch and Dinner items.
     *
     * @param  list<string>  $staff
     * @param  list<array{name: string, description: string, numbers: list<string>, group: string, base: int, adults: int, children: int, weekday: string, weekend: string}>  $rooms
     */
    private function lodge(PropertyGroup $group, string $name, string $slug, string $address, string $city, string $postal, string $phone, array $staff, array $rooms): Property
    {
        $existing = Property::query()->where('name', $name)->first();

        if ($existing !== null) {
            return $existing;
        }

        DB::transaction(fn () => $this->seedLodge($group, $name, [
            'slug' => $slug,
            'type' => PropertyType::Resort,
            'address' => $address,
            'city' => $city,
            'postal' => $postal,
            'phone' => $phone,
            'staff' => $staff,
            'sst' => true,
            'items' => [
                ['Breakfast', 'BREAKFAST', TransactionCategory::FoodAndBeverage, '25.00', ChargingUnit::PerGuestNight],
                ['Lunch', 'LUNCH', TransactionCategory::FoodAndBeverage, '35.00', ChargingUnit::PerGuestNight],
                ['Dinner', 'DINNER', TransactionCategory::FoodAndBeverage, '38.00', ChargingUnit::PerGuestNight],
            ],
            'rooms' => $rooms,
        ]));
        $this->command?->info("{$name} created in {$group->name}.");

        return Property::query()->where('name', $name)->firstOrFail();
    }

    private function dormitory(Property $property, User $owner): RoomType
    {
        $existing = RoomType::query()->where('property_id', $property->id)->where('name', 'Dormitory')->first();

        if ($existing !== null) {
            return $existing;
        }

        $roomType = app(CreateRoomType::class)($property, $owner, [
            'name' => 'Dormitory',
            'description' => '8 beds to a room, shared bathroom, air conditioning.',
            'sell_unit' => SellUnit::Bed->value,
            'max_adults' => 1,
            'max_children' => 1,
            'base_occupancy' => 1,
            'smoking_allowed' => false,
            'pets_allowed' => false,
        ]);
        $result = app(GenerateRooms::class)($property, $owner, $roomType, null, [['number' => 'D1', 'group' => 'Longhouse']]);

        if ($result['conflicts'] !== [] || app(GenerateBeds::class)($property, $owner, array_values(array_map(intval(...), $roomType->rooms()->pluck('id')->all())), 8) !== 8) {
            throw new RuntimeException('Could not create the Dormitory.');
        }

        return $roomType;
    }

    /**
     * The Breakfast, Lunch and Dinner inclusions of a package, matched to the meal periods: breakfast every morning after
     * arrival, dinner every night, and lunch as the sheet says (`$lunch`: none, one on the middle day, or every day from
     * arrival to the last night). Rows the plan already has keep their ids, so a second run changes nothing.
     *
     * @return list<array{id: int|null, charge_item_id: int, meal_period_id: int|null, charging_unit: string, quantity: int, allocated_amount: string, starts_on: string, ends_on: string}>
     */
    private function meals(Property $property, ?RatePlan $plan, string $lunch = 'every', bool $free = false): array
    {
        $rows = [];
        $existing = $plan?->inclusions()->get()->keyBy('charge_item_id');

        foreach ([['Breakfast', 'day_after_arrival', 'departure_day'], ['Lunch', $lunch === 'one' ? 'day_after_arrival' : 'arrival_day', 'night_before_departure'], ['Dinner', 'arrival_day', 'night_before_departure']] as [$period, $start, $end]) {
            if ($period === 'Lunch' && $lunch === 'none') {
                continue;
            }

            $item = ChargeItem::query()->where('property_id', $property->id)->where('name', $period)->firstOrFail();
            $rows[] = [
                'id' => $existing?->get($item->id)?->id,
                'charge_item_id' => $item->id,
                'meal_period_id' => MealPeriod::query()->where('property_id', $property->id)->where('name', $period)->value('id'),
                'charging_unit' => ChargingUnit::PerGuestNight->value,
                'quantity' => 1,
                'allocated_amount' => $free ? '0' : (string) $item->default_amount,
                'starts_on' => $start,
                'ends_on' => $end,
            ];
        }

        return $rows;
    }

    /**
     * Service Tax on Breakfast, Lunch and Dinner, so the meal part of a package carries SST like the room part, and SST
     * no longer collected at check-in (it follows the room charge to an agent; tourism tax keeps it).
     */
    private function taxes(Property $property, User $owner): void
    {
        $sst = Tax::query()->where('property_id', $property->id)->where('code', 'SST')->first();

        if ($sst === null) {
            return;
        }

        foreach (ChargeItem::query()->where('property_id', $property->id)->whereIn('name', ['Breakfast', 'Lunch', 'Dinner'])->with('transactionCode')->get() as $item) {
            $taxIds = Tax::query()->where('property_id', $property->id)->whereHas('applicableTransactionCodes', fn ($codes) => $codes->whereKey($item->transaction_code_id))->pluck('id')->all();

            if (in_array($sst->id, $taxIds, true)) {
                continue;
            }

            $this->check(app(UpdateChargeItem::class)($owner, $item, [
                'name' => $item->name, 'code' => $item->transactionCode->code, 'category' => $item->transactionCode->category->value,
                'description' => $item->description, 'default_amount' => (string) $item->default_amount, 'charging_unit' => $item->charging_unit->value,
                'allow_override' => (bool) $item->allow_override, 'active' => (bool) $item->active, 'tax_ids' => [...$taxIds, $sst->id],
            ]), "SST on {$item->name}");
        }

        if ($sst->collect_at_check_in) {
            $data = TaxInputData::fromModel($sst);
            $data->collectAtCheckIn = false;
            $this->check(app(UpdateTax::class)($owner, $sst, $data), 'SST collect at check-in');
        }
    }

    /** The charge item of tours run by other companies, with no tax. */
    private function toursByOthers(Property $property, User $owner): ChargeItem
    {
        return ChargeItem::query()->where('property_id', $property->id)->where('name', 'Tours by others')->first()
            ?? app(CreateChargeItem::class)($property, $owner, [
                'name' => 'Tours by others', 'code' => 'TOUR_OTHERS', 'category' => TransactionCategory::Other->value, 'description' => null, 'default_amount' => null,
                'charging_unit' => ChargingUnit::PerItem->value, 'allow_override' => true, 'active' => true, 'tax_ids' => [],
            ]);
    }

    private function partnerPlan(Property $sepilok): RatePlan
    {
        $owner = User::query()->where('email', DemoSeeder::loginEmail('taninisepilok', DefaultRoleEnum::Owner))->firstOrFail();

        return RatePlan::query()->where('property_id', $sepilok->id)->where('name', 'Package stay')->first()
            ?? app(CreateRatePlan::class)($sepilok, $owner, [
                'name' => 'Package stay',
                'description' => 'Nights that are part of a package sold by Tanini Kinabatangan. Never sold on its own.',
                'pricing_basis' => 'per_room',
                'is_complimentary' => true,
            ], array_values(array_map(intval(...), RoomType::query()->where('property_id', $sepilok->id)->pluck('id')->all())))
            ?? throw new RuntimeException('The Package stay plan was refused.');
    }

    /**
     * A TK package on every chalet: one price row per pax tier (the first open below), each with its child and infant
     * prices, plus the chalet's upgrade for the nights at Kinabatangan. An infant FOC is Free on the plan.
     *
     * @param  list<array{0: int, 1: int, 2: int, 3: int|null}>  $tiers
     */
    private function tkPackage(Property $property, User $owner, string $code, string $rate, int $nights, int $atLodge, string $single, array $tiers, string $from): RatePlan
    {
        $name = "{$code} ({$rate})";
        $chalets = RoomType::query()->where('property_id', $property->id)->whereIn('name', array_keys(self::CHALETS))->get()->keyBy('name');
        $plan = $this->packagePlan($property, $owner, $name, $nights, $single, array_values(array_map(intval(...), $chalets->pluck('id')->all())));
        $groups = PropertyAgeGroup::query()->where('property_id', $property->id)->get()->keyBy('label');
        $foc = $tiers[0][3] === null;
        $this->check(app(SaveRatePlanChildPrices::class)($owner, $plan, [
            ['property_age_group_id' => $groups['Infant']->id, 'pricing' => $foc ? 'free' : 'fixed', 'value' => $foc ? null : (string) $tiers[0][3]],
            ['property_age_group_id' => $groups['Child']->id, 'pricing' => 'fixed', 'value' => (string) $tiers[0][2]],
        ]), "the child prices of {$name}");

        $rows = [];

        foreach ($chalets as $chaletName => $chalet) {
            $upgrade = self::CHALETS[$chaletName][4] * $atLodge;
            $min = null;

            foreach ($tiers as [$max, $adult, $child, $infant]) {
                $rows[] = [
                    'id' => null, 'room_type_id' => $chalet->id, 'arrival_from' => $from, 'arrival_to' => '2028-12-31',
                    'min_pax' => $min, 'max_pax' => $max, 'amount' => (string) ($adult + $upgrade),
                    'child_amounts' => array_filter([$groups['Child']->id => (string) ($child + $upgrade), $groups['Infant']->id => $infant === null ? null : (string) $infant]),
                ];
                $min = $max + 1;
            }
        }

        $parts = null;

        // Sample amounts, to show price parts: the real breakdown comes from Tanini's own sheets.
        if (str_starts_with($code, 'TK03')) {
            $parts = [['id' => null, 'name' => 'Selingan tour', 'charge_item_id' => $this->toursByOthers($property, $owner)->id, 'single_supplement_amount' => '900.00']];
            $rows = array_map(fn (array $row): array => [...$row, 'part_amounts' => [
                ['part' => 0, 'age_group_id' => null, 'amount' => '1200.00'],
                ['part' => 0, 'age_group_id' => $groups['Child']->id, 'amount' => '960.00'],
                ['part' => 0, 'age_group_id' => $groups['Infant']->id, 'amount' => '600.00'],
            ]], $rows);
        }

        $this->check(app(SavePackagePricing::class)($owner, $plan, $rows, [], parts: $parts), "the prices of {$name}");

        return $plan;
    }

    /**
     * A TK package's stays: all at Kinabatangan, or a Selingan night first, then Sepilok for the nights left, then
     * Kinabatangan.
     *
     * @return list<array{property_id: int|null, partner_rate_plan_id: int|null, default_nights: int, third_party_name: string|null}>
     */
    private function tkLegs(Property $kinabatangan, Property $sepilok, RatePlan $partnerPlan, int $nights, int $atLodge): array
    {
        if ($nights === $atLodge) {
            return [['property_id' => $kinabatangan->id, 'partner_rate_plan_id' => null, 'default_nights' => $nights, 'third_party_name' => null]];
        }

        $atSepilok = $nights - $atLodge - 1;

        return [
            ['property_id' => null, 'partner_rate_plan_id' => null, 'default_nights' => 1, 'third_party_name' => self::SELINGAN],
            ...($atSepilok > 0 ? [['property_id' => $sepilok->id, 'partner_rate_plan_id' => $partnerPlan->id, 'default_nights' => $atSepilok, 'third_party_name' => null]] : []),
            ['property_id' => $kinabatangan->id, 'partner_rate_plan_id' => null, 'default_nights' => $atLodge, 'third_party_name' => null],
        ];
    }

    /**
     * The setup of a package that a second run brings up to date: its meals, its Extra nights plans (only the packages
     * the add-on sheet lets extend), its activities, and for an Agent package, every company.
     *
     * @param  array{room: RatePlan, bed: RatePlan}  $extra
     */
    private function configurePackage(Property $property, User $owner, RatePlan $plan, string $key, array $extra): void
    {
        $code = trim(str_replace([' Published', ' Agent'], '', $key));
        $this->check(app(SaveRatePlanInclusions::class)($owner, $plan, $this->meals($property, $plan, self::LUNCH[$code] ?? 'every')), "the meals of {$plan->name}");
        $extendable = in_array($code, self::EXTENDABLE, true);
        $this->check(app(UpdateRatePlan::class)($owner, $plan->refresh(), [
            'extra_night_rate_plan_id' => $extendable ? $extra['room']->id : null,
            'extra_bed_night_rate_plan_id' => $extendable ? $extra['bed']->id : null,
        ]), "the extra nights of {$plan->name}");

        if (str_ends_with($key, 'Agent') && $plan->company_access !== CompanyAccess::All) {
            $refusal = app(SetRatePlanCompanyAccess::class)($owner, $plan, CompanyAccess::All);

            if ($refusal !== null) {
                throw new RuntimeException("DemoTaniniSeeder: company access of {$plan->name} refused: {$refusal}.");
            }
        }

        if (isset(self::ACTIVITIES[$code]) && ! $plan->activities()->exists()) {
            $facilities = Facility::query()->where('property_id', $property->id)->with('sessions')->get()->keyBy('name');
            $this->check(app(SaveRatePlanActivities::class)($owner, $plan, array_map(fn (array $activity): array => [
                'id' => null,
                'facility_id' => $facilities[$activity[0]]->id,
                'facility_session_id' => $facilities[$activity[0]]->sessions->first()?->id,
                'day_offset' => $activity[1],
                'is_default_selected' => true,
            ], self::ACTIVITIES[$code])), "the activities of {$plan->name}");
        }
    }

    /**
     * A Civet package: one price row per room type, with the child price of that room type. Infants stay free.
     *
     * @param  array<string, array{0: int, 1: int}>  $prices
     */
    private function civetPackage(Property $property, User $owner, User $booker, string $name, int $nights, string $single, array $prices, string $from): RatePlan
    {
        $roomTypes = RoomType::query()->where('property_id', $property->id)->whereIn('name', array_keys($prices))->get()->keyBy('name');
        $plan = $this->packagePlan($property, $owner, $name, $nights, $single, array_values(array_map(intval(...), $roomTypes->pluck('id')->all())));
        $groups = PropertyAgeGroup::query()->where('property_id', $property->id)->get()->keyBy('label');
        $this->check(app(SaveRatePlanChildPrices::class)($owner, $plan, [
            ['property_age_group_id' => $groups['Infant']->id, 'pricing' => 'free', 'value' => null],
            ['property_age_group_id' => $groups['Child']->id, 'pricing' => 'fixed', 'value' => (string) $prices['Orang Utan Chalet'][1]],
        ]), "the child prices of {$name}");
        $this->check(app(SavePackagePricing::class)($owner, $plan, array_map(fn (string $roomType, array $price): array => [
            'id' => null, 'room_type_id' => $roomTypes[$roomType]->id, 'arrival_from' => $from, 'arrival_to' => '2028-12-31',
            'min_pax' => null, 'max_pax' => null, 'amount' => (string) $price[0],
            'child_amounts' => [$groups['Child']->id => (string) $price[1]],
        ], array_keys($prices), $prices), []), "the prices of {$name}");
        $this->check(app(SaveRatePlanPackageLegs::class)($booker, $plan, [
            ['property_id' => $property->id, 'partner_rate_plan_id' => null, 'default_nights' => $nights, 'third_party_name' => null],
        ]), "the itinerary of {$name}");

        return $plan;
    }

    /**
     * @param  list<int>  $roomTypeIds
     */
    private function packagePlan(Property $property, User $owner, string $name, int $nights, string $single, array $roomTypeIds): RatePlan
    {
        $plan = app(CreateRatePlan::class)($property, $owner, [
            'name' => $name,
            'description' => 'Tanini price sheet 2027–2028.',
            'pricing_basis' => 'package',
            'fixed_nights' => $nights,
            'package_unit' => 'per_guest',
        ], $roomTypeIds) ?? throw new RuntimeException("The plan {$name} was refused.");
        $this->check(app(UpdateRatePlan::class)($owner, $plan, ['name' => $name, 'fixed_nights' => $nights, 'single_supplement' => $single]), "the single supplement of {$name}");

        return $plan->refresh();
    }

    /**
     * Additional night (per guest, by room type, single supplement 100; a dorm bed 130) and the Licensed TG rate
     * (Dormitory and Orang Utan only), priced from the business date to the end of the sheet (31 Dec 2028).
     *
     * @return array{room: RatePlan, bed: RatePlan} The Additional night plans, the packages' Extra nights plans.
     */
    private function nightlyPlans(Property $property, User $owner, string $from): array
    {
        $roomTypes = RoomType::query()->where('property_id', $property->id)->get()->keyBy('name');

        foreach ([
            'Additional night' => ['per_guest', '100.00', ['Orang Utan Chalet' => '232.00', 'Bangkatan Chalet' => '262.00', 'Buaya Chalet' => '292.00', 'Gajah Chalet' => '322.00']],
            'Additional night (dorm bed)' => ['per_bed', null, ['Dormitory' => '130.00']],
            'Licensed TG' => ['per_guest', '0.00', ['Orang Utan Chalet' => '195.00']],
            'Licensed TG (dorm bed)' => ['per_bed', null, ['Dormitory' => '54.00']],
        ] as $name => [$basis, $single, $prices]) {
            $plan = $this->existing($property, $name);

            if ($plan !== null) {
                if (Rate::query()->where('rate_plan_id', $plan->id)->whereDate('date', '2028-12-31')->exists()) {
                    continue;
                }
            } else {
                $plan = app(CreateRatePlan::class)($property, $owner, ['name' => $name, 'description' => 'Tanini price sheet 2027–2028, a guest a night.', 'pricing_basis' => $basis], array_map(fn (string $roomType): int => $roomTypes[$roomType]->id, array_keys($prices)))
                    ?? throw new RuntimeException("The plan {$name} was refused.");

                if ($single !== null) {
                    $this->check(app(UpdateRatePlan::class)($owner, $plan, ['name' => $name, 'single_supplement' => $single]), "the single supplement of {$name}");
                }
            }

            $days = fn (string $amount): array => array_fill_keys(range(1, 7), ['amount' => $amount, 'occupancy' => []]);
            $saved = app(SaveRates::class)($owner, $plan->refresh(), $from, '2028-12-31', array_map(
                fn (string $roomType, string $amount): array => ['room_type_id' => $roomTypes[$roomType]->id, 'days' => $days($amount)],
                array_keys($prices),
                $prices,
            ));

            if ($saved === false) {
                throw new RuntimeException("The rates of {$name} were refused.");
            }
        }

        return ['room' => $this->existing($property, 'Additional night'), 'bed' => $this->existing($property, 'Additional night (dorm bed)')];
    }

    /**
     * The day tours as day packages (0 nights, price rows with no room type), each on its van or boat, published and
     * agent (the agent plans open to every company). Session times are educated guesses: the sheet gives none.
     */
    private function tours(Property $property, User $owner, User $booker, string $from): void
    {
        $sst = Tax::query()->where('property_id', $property->id)->where('code', 'SST')->value('id');
        /** @var array<string, int> $facilities */
        $facilities = [];

        // Educated guesses (the sheet gives no times): TK04 morning or afternoon, TK06 and TK05 a full day, TK08 a full day
        // with the evening river cruise, TK07 the afternoon cruise with dinner.
        $times = [
            'Sightseeing van' => [12, [['08:30', '12:30'], ['13:00', '17:00'], ['08:00', '17:00'], ['08:00', '20:00']]],
            'Day trip boat' => [20, [['14:00', '20:00']]],
        ];

        foreach ($times as $name => [$capacity, $sessions]) {
            $facility = Facility::query()->where('property_id', $property->id)->where('name', $name)->first();

            if ($facility === null) {
                $facility = app(CreateFacility::class)($property, $owner, [
                    'name' => $name, 'booked_by' => FacilityBookedBy::Person->value, 'capacity' => $capacity, 'default_amount' => null,
                    'rate_basis' => FacilityRateBasis::Each->value, 'active' => true, 'tax_ids' => $sst === null ? [] : [$sst],
                    'needs_guide' => true, 'needs_boat' => $name === 'Day trip boat',
                ]);

            }

            $this->syncSessions($owner, $facility, $sessions);
            $facilities[$name] = $facility->id;
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $property->id)->get()->keyBy('label');

        foreach (self::TOURS as $code => [$single, $facility, $stays, $sheets]) {
            foreach ($sheets as $rate => $tiers) {
                $name = "{$code} ({$rate})";

                if ($this->existing($property, $name) !== null) {
                    continue;
                }

                $plan = $this->packagePlan($property, $owner, $name, 0, $single, []);
                $foc = $tiers[0][3] === null;
                $this->check(app(SaveRatePlanChildPrices::class)($owner, $plan, [
                    ['property_age_group_id' => $groups['Infant']->id, 'pricing' => $foc ? 'free' : 'fixed', 'value' => $foc ? null : (string) $tiers[0][3]],
                    ['property_age_group_id' => $groups['Child']->id, 'pricing' => 'fixed', 'value' => (string) $tiers[0][2]],
                ]), "the child prices of {$name}");
                $min = null;
                $rows = [];

                foreach ($tiers as [$max, $adult, $child, $infant]) {
                    $rows[] = [
                        'id' => null, 'room_type_id' => null, 'arrival_from' => $from, 'arrival_to' => '2028-12-31',
                        'min_pax' => $min, 'max_pax' => $max, 'amount' => (string) $adult,
                        'child_amounts' => array_filter([$groups['Child']->id => (string) $child, $groups['Infant']->id => $infant === null ? null : (string) $infant]),
                    ];
                    $min = $max + 1;
                }

                $this->check(app(SavePackagePricing::class)($owner, $plan, $rows, []), "the prices of {$name}");
                $this->check(app(UpdateRatePlan::class)($owner, $plan->refresh(), ['tour_facility_id' => $facilities[$facility] ?? null]), "the facility of {$name}");

                $legs = [];

                foreach ($stays as $stay) {
                    $legs[] = ['property_id' => null, 'partner_rate_plan_id' => null, 'default_nights' => 1, 'third_party_name' => (string) $stay];
                }

                if ($legs !== []) {
                    $this->check(app(SaveRatePlanPackageLegs::class)($booker, $plan, $legs), "the itinerary of {$name}");
                }

                if ($rate === 'Agent') {
                    $refusal = app(SetRatePlanCompanyAccess::class)($owner, $plan->refresh(), CompanyAccess::All);

                    if ($refusal !== null) {
                        throw new RuntimeException("DemoTaniniSeeder: company access of {$name} refused: {$refusal}.");
                    }
                }
            }
        }
    }

    /**
     * Make the facility's sessions the given ones: add the missing, remove the others.
     *
     * @param  list<array{0: string, 1: string}>  $sessions
     */
    private function syncSessions(User $owner, Facility $facility, array $sessions): void
    {
        $wanted = array_map(fn (array $session): string => $session[0].'-'.$session[1], $sessions);
        $existing = $facility->sessions()->get()->keyBy(fn (FacilitySession $session): string => substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5));

        foreach ($existing as $key => $session) {
            if (! in_array($key, $wanted, true)) {
                app(DeleteFacilitySession::class)($owner, $session);
            }
        }

        foreach ($sessions as [$starts, $ends]) {
            if (! $existing->has($starts.'-'.$ends)) {
                app(SaveFacilitySession::class)($owner, $facility, ['starts_at' => $starts, 'ends_at' => $ends]);
            }
        }
    }

    /**
     * The meals Sepilok serves package guests, at 0.00 on its Package stay plan, so its kitchen counts them.
     */
    private function sepilokMeals(Property $sepilok, RatePlan $partnerPlan): void
    {
        $owner = User::query()->where('email', DemoSeeder::loginEmail('taninisepilok', DefaultRoleEnum::Owner))->firstOrFail();
        $this->check(app(SaveRatePlanInclusions::class)($owner, $partnerPlan, $this->meals($sepilok, $partnerPlan, free: true)), 'the meals of the Package stay plan');
    }

    /**
     * Two travel agents on the city ledger (Borneo Eco Trails, international; Sandakan Holidays, local, a smaller
     * credit limit).
     *
     * @return array{bet: Company, sh: Company}
     */
    private function agents(Property $property, User $owner): array
    {
        app(EnableCityLedger::class)($property, $owner);
        $company = fn (string $name, CompanyMarket $market, string $limit): Company => Company::query()->where('property_id', $property->id)->where('name', $name)->first()
            ?? app(CreateCompany::class)($owner, $property, ['name' => $name, 'type' => CompanyType::TravelAgent, 'market' => $market->value, 'contact_email' => 'ops@'.str($name)->slug().'.example', 'contact_phone' => null, 'credit_limit' => $limit, 'payment_terms_days' => 30, 'direct_bill_enabled' => true]);

        return ['bet' => $company('Borneo Eco Trails Sdn Bhd', CompanyMarket::International, '50000.00'), 'sh' => $company('Sandakan Holidays', CompanyMarket::Local, '5000.00')];
    }

    /**
     * The package activities and the private trips at Kinabatangan. Times are the demo's (the sheet gives none). An
     * included activity has no list price ("Charge by hand"); a private trip is one price for the boat.
     */
    private function facilities(Property $property, User $owner): void
    {
        foreach ([$property, Property::query()->where('name', self::SEPILOK)->firstOrFail()] as $lodge) {
            Feature::for($lodge)->activate(Facilities::class);
            Feature::for($lodge)->activate(Transportation::class, [TransportMode::Road->value]);
        }

        $sst = Tax::query()->where('property_id', $property->id)->where('code', 'SST')->value('id');

        // Every activity needs a guide; the river trips need a boat too.
        foreach ([
            ['Morning River Cruise', 20, null, ['06:30', '08:00'], true],
            ['Afternoon River Cruise', 20, null, ['16:00', '18:00'], true],
            ['Night Walk', 15, null, ['20:00', '21:00'], false],
            ['Jungle Walk', 15, null, ['08:30', '10:00'], false],
            ['Private Boat TK (2 hours)', 8, '750.00', null, true],
            ['Private River Cruise (Birding, 3 hours)', 8, '1200.00', null, true],
            ['Elephant Search (2 hours)', 8, '750.00', null, true],
        ] as [$name, $capacity, $private, $session, $needsBoat]) {
            if (Facility::query()->where('property_id', $property->id)->where('name', $name)->exists()) {
                continue;
            }

            $facility = app(CreateFacility::class)($property, $owner, [
                'name' => $name, 'booked_by' => FacilityBookedBy::Person->value, 'capacity' => $capacity, 'default_amount' => null,
                'rate_basis' => FacilityRateBasis::Each->value, 'active' => true, 'tax_ids' => $sst === null ? [] : [$sst], 'private_amount' => $private,
                'needs_guide' => true, 'needs_boat' => $needsBoat,
            ]);

            if ($session !== null) {
                app(SaveFacilitySession::class)($owner, $facility, ['starts_at' => $session[0], 'ends_at' => $session[1]]);
            }
        }

        $this->crew($property, $owner);
    }

    /**
     * Demo guides and boats at Kinabatangan, so the Activity Calendar's Session Sheet has people and boats to pick.
     * Added once: a lodge that has any guide or boat keeps its own lists.
     */
    private function crew(Property $property, User $owner): void
    {
        if (FacilityGuide::query()->where('property_id', $property->id)->withTrashed()->exists() || FacilityBoat::query()->where('property_id', $property->id)->withTrashed()->exists()) {
            return;
        }

        foreach (['Jamil', 'Rosli', 'Azlan', 'Siti'] as $name) {
            app(SaveFacilityGuide::class)($owner, $property, ['name' => $name, 'phone' => null, 'active' => true]);
        }

        foreach ([['Kingfisher', 10], ['Hornbill', 8]] as [$name, $seats]) {
            app(SaveFacilityBoat::class)($owner, $property, ['name' => $name, 'seats' => $seats, 'active' => true]);
        }
    }

    /**
     * The pick-up points (Medan Selera Kota Kinabatangan, Sandakan, Sepilok) as road routes to and from Kinabatangan
     * (each runs both ways), in the package (no charge). The private drive to Sandakan is the unscheduled transfer price.
     */
    private function transfers(Property $kinabatangan, Property $sepilok, User $owner): void
    {
        if (TransportRoute::query()->ofMode(TransportMode::Road)->where('property_id', $kinabatangan->id)->exists()) {
            return;
        }

        $sandakan = $this->item($kinabatangan, $owner, 'Transfer Tanini Kinabatangan – Sandakan', 'TR_TK_SANDAKAN', '550.00', ChargingUnit::PerItem, TransactionCategory::Transport);

        foreach ([['Medan Selera Kota Kinabatangan', 30, null], ['Sandakan (hotel or airport)', 150, $sandakan->id], ['Sepilok', 150, null]] as [$place, $minutes, $private]) {
            app(SaveTransportRoute::class)($owner, $kinabatangan, [
                'mode' => TransportMode::Road->value,
                'name' => "{$place} – Kinabatangan",
                'place' => $place, 'minutes' => $minutes, 'seats' => null, 'per_person_charge_item_id' => null,
                'private_charge_item_id' => $private, 'default_vehicle_id' => null, 'active' => true,
            ]);
        }
    }

    /**
     * The add-on sheet as charge items with SST: tours (per guest), private boats and guides, boots, the Mango meals at
     * Sepilok and the unscheduled transfers. The sheet's minimum pax, under-4-pax surcharge and tour-code limits are not
     * rules in estatell; staff apply them.
     */
    private function addOns(Property $kinabatangan, Property $sepilok, User $owner): void
    {
        $sepilokOwner = User::query()->where('email', DemoSeeder::loginEmail('taninisepilok', DefaultRoleEnum::Owner))->firstOrFail();

        foreach ([
            ['Sun Bear Conservation visit', 'ADD_SUNBEAR', '96.00', ChargingUnit::PerGuest],
            ['Labuk Bay visit', 'ADD_LABUKBAY', '250.00', ChargingUnit::PerGuest],
            ['Rainforest Discovery Centre', 'ADD_RDC', '150.00', ChargingUnit::PerGuest],
            ['Rainforest Discovery Centre night walk', 'ADD_RDC_NIGHT', '200.00', ChargingUnit::PerGuest],
            ['City tour', 'ADD_CITYTOUR', '285.00', ChargingUnit::PerGuest],
            ['Private Boat WPCP (return transfer)', 'ADD_BOAT_WPCP', '2000.00', ChargingUnit::PerItem],
            ['Private English-speaking guide (a day)', 'ADD_GUIDE_EN', '350.00', ChargingUnit::PerItem],
            ['Private guide in TK (a day)', 'ADD_GUIDE_TK', '80.00', ChargingUnit::PerItem],
            ['Rubber boots (a pair, whole stay)', 'ADD_BOOTS', '12.00', ChargingUnit::PerItem],
            ['Cooking class', 'ADD_COOKING', '150.00', ChargingUnit::PerGuest],
            ['Grass planting', 'ADD_GRASS', '200.00', ChargingUnit::PerGuest],
            ['Trekking to Oxbow Lake', 'ADD_OXBOW', '25.00', ChargingUnit::PerGuest],
            ['Village walk', 'ADD_VILLAGE', '35.00', ChargingUnit::PerGuest],
            ['Batik painting', 'ADD_BATIK', '65.00', ChargingUnit::PerGuest],
            ['Gomantong Cave exploration', 'ADD_GOMANTONG', '250.00', ChargingUnit::PerGuest],
        ] as [$name, $code, $amount, $unit]) {
            $this->item($kinabatangan, $owner, $name, $code, $amount, $unit, TransactionCategory::Other);
        }

        $this->item($kinabatangan, $owner, 'Transfer Tanini Kinabatangan – Hospital Kinabatangan (return)', 'TR_TK_HOSPITAL', '180.00', ChargingUnit::PerItem, TransactionCategory::Transport);
        $this->item($sepilok, $sepilokOwner, 'Lunch at The Mango', 'MANGO_LUNCH', '35.00', ChargingUnit::PerGuest, TransactionCategory::FoodAndBeverage);
        $this->item($sepilok, $sepilokOwner, 'Dinner at The Mango', 'MANGO_DINNER', '38.00', ChargingUnit::PerGuest, TransactionCategory::FoodAndBeverage);
        $this->item($sepilok, $sepilokOwner, 'Transfer Sandakan (hotel or airport) – Sepilok', 'TR_SDK_SEPILOK', '180.00', ChargingUnit::PerItem, TransactionCategory::Transport);
        $this->item($sepilok, $sepilokOwner, 'Transfer Sepilok area (return)', 'TR_SEPILOK_AREA', '65.00', ChargingUnit::PerItem, TransactionCategory::Transport);
    }

    /** A charge item with SST, unless one with the code exists. */
    private function item(Property $property, User $owner, string $name, string $code, string $amount, ChargingUnit $unit, TransactionCategory $category): ChargeItem
    {
        return ChargeItem::query()->where('property_id', $property->id)->whereHas('transactionCode', fn ($codes) => $codes->where('code', $code))->first()
            ?? app(CreateChargeItem::class)($property, $owner, [
                'name' => $name, 'code' => $code, 'category' => $category->value, 'description' => null, 'default_amount' => $amount,
                'charging_unit' => $unit->value, 'allow_override' => true, 'active' => true,
                'tax_ids' => Tax::query()->where('property_id', $property->id)->where('code', 'SST')->pluck('id')->all(),
            ]);
    }

    /**
     * Package bookings, each checked against the price sheet.
     *
     * @param  array<string, RatePlan>  $plans
     * @param  array{bet: Company, sh: Company}  $agents
     */
    private function book(Property $kinabatangan, Property $sepilok, User $booker, array $plans, CarbonImmutable $today, RatePlan $partnerPlan, array $agents): void
    {
        if (PackageStay::query()->where('selling_property_id', $kinabatangan->id)->exists()) {
            return;
        }

        $gardenType = RoomType::query()->where('property_id', $sepilok->id)->where('name', 'Garden Chalet')->firstOrFail();
        $source = BookingSource::query()->where('property_id', $kinabatangan->id)->where('type', BookingSourceType::Direct)->active()->ordered()->firstOrFail();

        // [plan, start in days, room type, rooms as [adults, child ages], guest, sheet total of the Kinabatangan stay]
        $bookings = [
            ['Civet 2D1N Kinabatangan Experience Published', 0, 'Gajah Chalet', [[2, []]], ['Hannah Weber', 'DE'], '1782.00'],
            ['Civet 2D1N Kinabatangan Experience Published', 0, 'Dormitory', [[1, [8]]], ['Tom Baker', 'GB'], '1176.00'],
            ['TK01 Sandakan Nature Experience Published', 2, 'Orang Utan Chalet', [[2, [1]]], ['Lim Wei Ling', 'SG'], '2366.00'],
            ['Civet 3D2N Kinabatangan Safari Agent', 3, 'Buaya Chalet', [[1, []]], ['Kenji Sato', 'JP'], '1159.00'],
            ['TK09 Gems of Sandakan Published', 6, 'Orang Utan Chalet', [[1, []]], ['Claire Dubois', 'FR'], '5044.00'],
            ['TK09 Gems of Sandakan Published', 8, 'Gajah Chalet', [[2, [8, 2]]], ['Mark Jansen', 'NL'], '12219.00'],
            ['TK09 Gems of Sandakan Published', 10, 'Orang Utan Chalet', [[2, []], [2, []]], ['Sarah Mitchell', 'AU'], '14156.00'],
            ['TK09 Gems of Sandakan Agent', 12, 'Orang Utan Chalet', [[2, []]], ['Wong Kah Mun', 'MY'], '5618.00'],
            ['TK02 Sandakan Nature Safari Published', 14, 'Bangkatan Chalet', [[1, [6]]], ['Emma Clarke', 'GB'], '2750.00'],
            ['TK03 Selingan + Kinabatangan Experience Agent', 16, 'Orang Utan Chalet', [[2, [2]]], ['Tan Mei Ling', 'MY'], '5378.00'],
        ];
        $agentSource = BookingSource::query()->where('property_id', $kinabatangan->id)->where('type', BookingSourceType::Company)->active()->first();

        foreach ($bookings as [$planKey, $offset, $roomType, $rooms, [$guest, $nationality], $expected]) {
            $plan = $plans[$planKey];
            $start = $today->addDays($offset);
            $lines = fn (?int $roomTypeId, ?RoomType $model): array => array_merge(...array_map(
                fn (array $room): array => PackageLineInputData::forRoom($model, (int) $roomTypeId, $room[0], $room[1]),
                $rooms,
            ));
            $sellerType = RoomType::query()->where('property_id', $kinabatangan->id)->where('name', $roomType)->firstOrFail();
            $legs = [];
            $day = $start;

            foreach ($plan->packageLegs()->orderBy('leg_order')->get() as $leg) {
                $until = $day->addDays($leg->default_nights);
                $legs[] = match (true) {
                    $leg->leg_property_id === null => new PackageLegInputData(propertyId: null, arrivalDate: $day, departureDate: $until, hotelName: (string) $leg->third_party_name, confirmationNumber: 'SEL-'.random_int(1000, 9999)),
                    $leg->partner_rate_plan_id !== null => new PackageLegInputData(propertyId: $sepilok->id, arrivalDate: $day, departureDate: $until, lines: $lines($gardenType->id, $gardenType)),
                    default => new PackageLegInputData(propertyId: $kinabatangan->id, arrivalDate: $day, departureDate: $until, lines: $lines($sellerType->id, $sellerType)),
                };
                $day = $until;
            }

            $agent = str_ends_with($planKey, 'Agent') && $agentSource !== null;
            $result = app(CreatePackageBooking::class)($booker, $kinabatangan, new PackageBookingData(
                ratePlanId: $plan->id,
                bookingSource: $agent ? $agentSource : $source,
                legs: $legs,
                guests: [new NewBookingGuestData(profile: ['full_name' => $guest, 'nationality_code' => $nationality], unitIndex: 0)],
                remarks: ['dietary' => 'No pork'],
                companyId: $agent ? $agents['bet']->id : null,
            ));

            if ($result->isRefused()) {
                throw new RuntimeException("{$planKey} for {$guest} was refused: {$result->refusal} (stay {$result->legIndex}, line {$result->lineIndex}).");
            }

            $total = (string) BigDecimal::sum('0', ...UnitNight::query()->whereIn('reservation_unit_id', $result->seller->units()->select('id'))->pluck('amount')->all());
            $mark = $total === $expected ? 'matches the sheet' : "DIFFERS from the sheet ({$expected})";
            $this->command?->info("{$result->seller->reference} {$planKey}, {$guest}: {$total} {$mark}.");

            if ($total !== $expected) {
                throw new RuntimeException("{$planKey} for {$guest} came to {$total}, the sheet says {$expected}.");
            }
        }
    }

    private function existing(Property $property, string $name): ?RatePlan
    {
        return RatePlan::query()->where('property_id', $property->id)->where('name', $name)->first();
    }

    private function check(bool $saved, string $what): void
    {
        if (! $saved) {
            throw new RuntimeException("DemoTaniniSeeder: {$what} were refused.");
        }
    }
}
