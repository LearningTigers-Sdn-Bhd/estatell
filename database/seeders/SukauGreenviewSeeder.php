<?php

namespace Database\Seeders;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\CreatePaymentMethod;
use App\Actions\Catalogues\SaveRoomRevenuePolicy;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Actions\Catalogues\UpdatePaymentMethod;
use App\Actions\Catalogues\UpdateTax;
use App\Actions\Facilities\CreateFacility;
use App\Actions\Facilities\SaveFacilitySession;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Platform\CreatePropertyGroup;
use App\Actions\Rates\ArchiveRatePlan;
use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\SavePackagePricing;
use App\Actions\Rates\SaveRatePlanActivities;
use App\Actions\Rates\SaveRatePlanChildPrices;
use App\Actions\Rates\SaveRatePlanInclusions;
use App\Actions\Rates\SaveRatePlanPackageLegs;
use App\Actions\Rates\UpdateRatePlan;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\GenerateBeds;
use App\Actions\Rooms\GenerateRooms;
use App\Actions\Staff\AssignOwnerRole;
use App\Actions\Staff\CreateStaffWithTemporaryPassword;
use App\Actions\Transportation\SaveTransportRoute;
use App\Data\Catalogues\TaxInputData;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Enums\BookingSourceType;
use App\Enums\ChargingUnit;
use App\Enums\DefaultRoleEnum;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityRateBasis;
use App\Enums\PaymentMethodType;
use App\Enums\PricingBasis;
use App\Enums\PropertyType;
use App\Enums\SellUnit;
use App\Enums\SurchargeType;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionCategory;
use App\Enums\TransportMode;
use App\Features\BedRoomTypes;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Models\BookingSource;
use App\Models\ChargeItem;
use App\Models\Facility;
use App\Models\MealPeriod;
use App\Models\PackageStay;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertyGroup;
use App\Models\RatePlan;
use App\Models\Role;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\TransportRoute;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Rates\RateQuote;
use App\Services\Staff\TemporaryPasswordGenerator;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * Sukau Greenview Lodge (Kinabatangan River, Sabah) from its 2027–2028 rate sheets, through the production Actions:
 *
 * - Four room types sold by the room (Deluxe Family Room, Deluxe King, Deluxe Twin/Double, Standard Room) and a
 *   Dormitory of 9 beds. Room counts are placeholders until Sukau gives them.
 * - Age groups Infant 0–3 (free) and Child 4–11 (60% of the adult price), the Estatell defaults.
 * - SST 8% included in the sheet prices (also on the meals); Tourism Tax RM10 a room a night, foreign guests, at check-in.
 * - Eight per-guest packages (SGL002–SGL008 and Big 5), each priced by room type and arrival period (March–June and
 *   September–February, July–August), the website's 2026 season for the four it publishes, the solo supplement as a
 *   percent (dorm too where the sheet says so), "1 adult with 1 child is 2 adults", the family room priced for 3, and
 *   Big 5's group minimum of 4 in July–August and maximum of 6. Meals and activities as each itinerary lists them.
 * - River cruises, walks, the gallery, Gomantong and Sepilok as activities; the shuttle pick-up and drop-off points as
 *   road routes; the extra cruise, baby cot, private transfers and card fees as charge items.
 * - Terms: cancellation 50% from 9 days before arrival and 100% after (low season), no-show 100%; card 2.5%, online 3%.
 * - Outside production only: ten package bookings checked against the sheets (and two the sheets refuse).
 *
 * Run: `php artisan db:seed --class=SukauGreenviewSeeder` (production: `--force`). It creates Sukau's Owner (Ree) and
 * Manager logins with generated temp passwords, printed once and changed at first sign-in. A second
 * run reuses what exists, updates the itineraries and books nothing more. Sukau has its own group, so the Demo group's
 * staff get no access. Room counts, activity seats, meal values and drive times are placeholders until Sukau confirms
 * them. See docs/estatell/sukau/2026-12-07-sukau-greenview-estatell-setup-plan.md (outside the repo).
 *
 * @phpstan-type Lookups array{roomTypes: Collection<string, RoomType>, ageGroups: Collection<string, PropertyAgeGroup>, facilities: Collection<string, Facility>, meals: Collection<string, ChargeItem>, mealPeriods: array<string, int>}
 */
class SukauGreenviewSeeder extends DemoGroupLodgesSeeder
{
    private const string GROUP = 'Greenview Travel & Tours';

    private const string LODGE = 'Sukau Greenview Lodge';

    private const string SLUG = 'sukaugreenview';

    /** Room types sold by the room: code, description, room numbers, base occupancy, max adults, max children, family (priced for 3). */
    private const array ROOMS = [
        'Deluxe Family Room' => ['DLX-FAM', '1 king and 2 single beds. Air conditioning, premium linens, towels, hair dryer, dental kit and body wash.', ['F1', 'F2'], 3, 4, 2],
        'Deluxe King' => ['DLX-KNG', 'King bed. Multi-style minimalism with hotel comfort in a forest setting; premium linens, air conditioning, towels, hair dryer, dental kit and body wash.', ['K1', 'K2', 'K3', 'K4'], 2, 2, 1],
        'Deluxe Twin/Double' => ['DLX-TWN', 'Twin or queen beds. Premium linens, air conditioning, towels, hair dryer, dental kit and body wash.', ['T1', 'T2', 'T3', 'T4'], 2, 2, 1],
        'Standard Room' => ['STD', 'Cosy cabin room with twin, queen or triple beds, fresh linens, air conditioning, wooden bedside shelf, towels and body soap.', ['S1', 'S2', 'S3', 'S4', 'S5', 'S6'], 2, 3, 1],
    ];

    private const string DORM = 'Dormitory';

    /**
     * Sukau's own logins: the Owner, then the Manager (name, email).
     */
    private const array OWNER = ['Ree', 'ree@sukaugreenviewtravel.com'];

    private const array MANAGER = ['Sukau Greenview Travel', 'sukau_greenviewtravel@yahoo.com'];

    /** Order of the price lists below. */
    private const array ORDER = ['Deluxe Family Room', 'Deluxe King', 'Deluxe Twin/Double', 'Standard Room', self::DORM];

    /**
     * The packages: title, nights, lunch (none, one = from the day after arrival, every), solo percent, dorm solo percent
     * (null: none), adult prices for March–June and September–February 2027–28, for July–August 2027, for the website's
     * 2026 season (1 Mar 2026 – 28 Feb 2027; null: not published; a null price: not sold), activities by day.
     */
    private const array PACKAGES = [
        'SGL002' => ['2D1N Kinabatangan River', 1, 'none', '30', null,
            [730, 670, 605, 530, 475], [800, 740, 670, 580, 520], [559, 559, 519, 479, 439],
            [0 => ['Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise']]],
        'SGL003' => ['3D2N Kinabatangan River', 2, 'one', '30', null,
            [1200, 1080, 950, 800, 690], [1320, 1190, 1050, 880, 760], null,
            [0 => ['Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Afternoon River Cruise', 'Night Walk']]],
        'SGL004' => ['3D2N Kinabatangan River & Gomantong Cave', 2, 'one', '30', '30',
            [1460, 1340, 1210, 1060, 950], [1600, 1470, 1330, 1170, 1050], [1199, 1139, 989, 929, null],
            [0 => ['Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Gomantong Cave', 'Night Walk']]],
        'SGL005' => ['3D2N Sepilok, Kinabatangan River & Gomantong Cave', 2, 'every', '30', '40',
            [1920, 1800, 1670, 1520, 1410], [2110, 1980, 1840, 1670, 1550], null,
            [0 => ['Sepilok Orangutan & Sun Bear', 'Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Gomantong Cave', 'Night Walk']]],
        'SGL006' => ['3D2N Sepilok & Kinabatangan River', 2, 'every', '30', '30',
            [1660, 1540, 1410, 1260, 1150], [1830, 1700, 1550, 1390, 1270], [1399, 1339, 1189, 1129, 1129],
            [0 => ['Sepilok Orangutan & Sun Bear', 'Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Afternoon River Cruise', 'Night Walk']]],
        'SGL007' => ['4D3N Kinabatangan River', 3, 'one', '30', null,
            [1930, 1750, 1555, 1330, 1165], [2120, 1930, 1720, 1460, 1280], null,
            [0 => ['Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Afternoon River Cruise', 'Night Walk'], 2 => ['Morning River Cruise', 'Afternoon River Cruise@15:30', 'Night River Cruise']]],
        'SGL008' => ['4D3N Kinabatangan River & Gomantong Cave', 3, 'one', '30', '30',
            [2010, 1830, 1635, 1410, 1245], [2210, 2010, 1800, 1550, 1370], null,
            [0 => ['Afternoon River Cruise', 'Night River Cruise'], 1 => ['Morning River Cruise', 'Jungle Walk', 'Orang Sungai Gallery', 'Afternoon River Cruise', 'Night Walk'], 2 => ['Morning River Cruise', 'Gomantong Cave']]],
        'SGLB5' => ['4D3N BIG 5 of Borneo – Kinabatangan River', 3, 'one', '70', '70',
            [3620, 3440, 3245, 3020, 2855], [3980, 3780, 3570, 3320, 3140], [3129, 3129, 3039, 2859, 2679],
            [0 => ['Afternoon River Cruise'], 1 => ['Big 5 Morning Cruise', 'Big 5 Jungle Exploration', 'Big 5 Afternoon Cruise', 'Big 5 Night Cruise'], 2 => ['Big 5 Morning Cruise', 'Big 5 Afternoon Cruise@15:30']]],
    ];

    /** Optional activities a guest may add on the day (not ticked by default). */
    private const array OPTIONAL = [
        'SGLB5' => [2 => ['Orang Sungai Gallery@09:30', 'Gomantong Cave', 'Big 5 Night Cruise', 'Night Walk']],
    ];

    /**
     * Activities: capacity, sessions as [start, end]. The first session is the default; a package names another as
     * "Activity@HH:MM" (the 4D3N day-3 afternoon cruise and the Big 5 day-3 cruise leave at 15:30).
     */
    private const array ACTIVITIES = [
        'Morning River Cruise' => [20, [['06:00', '07:40']]],
        'Afternoon River Cruise' => [20, [['16:20', '18:20'], ['15:30', '17:30']]],
        'Night River Cruise' => [20, [['20:00', '21:00']]],
        'Jungle Walk' => [15, [['09:30', '11:00']]],
        'Night Walk' => [15, [['20:00', '21:00']]],
        'Orang Sungai Gallery' => [30, [['14:30', '15:30'], ['09:30', '10:30']]],
        'Gomantong Cave' => [15, [['15:30', '19:00']]],
        'Sepilok Orangutan & Sun Bear' => [15, [['09:00', '12:10']]],
        'Big 5 Morning Cruise' => [6, [['06:00', '09:00']]],
        'Big 5 Jungle Exploration' => [6, [['09:30', '12:30']]],
        'Big 5 Afternoon Cruise' => [6, [['16:00', '19:00'], ['15:30', '18:30']]],
        'Big 5 Night Cruise' => [6, [['20:00', '22:00']]],
    ];

    /** Shuttle points (both ways), drive minutes. */
    private const array ROUTES = [
        'Hotels in Sandakan / Sandakan town' => 150,
        'Sandakan Airport' => 150,
        'Sepilok area' => 120,
        'Sandakan bus terminal' => 150,
        'Mile 32 Junction' => 100,
        'Sukau Junction' => 30,
        'Sri Bulan Restaurant, Kinabatangan town' => 40,
    ];

    public function run(): void
    {
        $property = $this->property();
        $owner = User::query()->where('email', self::OWNER[1])->firstOrFail();
        setPermissionsTeamId($property->id);

        foreach ([BedRoomTypes::class, Facilities::class] as $feature) {
            Feature::for($property)->activate($feature);
        }

        Feature::for($property)->activate(Transportation::class, [TransportMode::Road->value]);

        $this->dormitory($property, $owner);
        $this->taxes($property, $owner);
        $items = $this->chargeItems($property, $owner);
        $this->paymentMethods($property, $owner, $items);
        $this->policies($property, $owner);
        $this->activities($property, $owner);
        $this->routes($property, $owner, $items['TR_PRIV_4']);
        $lookups = $this->lookups($property);
        $plans = [];

        foreach (self::PACKAGES as $code => $package) {
            $plans[$code] = $this->package($property, $owner, $code, $package, $lookups);
        }

        $this->roomOnly($property, $owner);

        if (app()->isProduction()) {
            $this->command?->info('Production: no test bookings made.');

            return;
        }

        $this->book($property, $owner, $plans, $lookups['roomTypes']);
    }

    /** The lodge in its own group, created once. */
    private function property(): Property
    {
        $existing = Property::query()->where('name', self::LODGE)->first();

        if ($existing !== null) {
            return $existing;
        }

        $group = PropertyGroup::query()->where('name', self::GROUP)->first()
            ?? app(CreatePropertyGroup::class)(User::query()->where('is_admin', true)->firstOrFail(), self::GROUP);

        DB::transaction(fn () => $this->seedLodge($group, self::LODGE, [
            'slug' => self::SLUG,
            'type' => PropertyType::Resort,
            'address' => 'Sukau, Kinabatangan River',
            'city' => 'Kinabatangan',
            'postal' => '90200',
            'phone' => '+60138696922',
            'staff' => [],
            'sst' => true,
            'items' => [
                ['Breakfast', 'BREAKFAST', TransactionCategory::FoodAndBeverage, '25.00', ChargingUnit::PerGuestNight],
                ['Lunch', 'LUNCH', TransactionCategory::FoodAndBeverage, '35.00', ChargingUnit::PerGuestNight],
                ['Dinner', 'DINNER', TransactionCategory::FoodAndBeverage, '38.00', ChargingUnit::PerGuestNight],
            ],
            'rooms' => array_map(fn (string $name, array $room): array => [
                'name' => $name, 'description' => $room[1], 'numbers' => $room[2], 'group' => $room[0],
                'base' => $room[3], 'adults' => $room[4], 'children' => $room[5], 'weekday' => '1.00', 'weekend' => '1.00',
            ], array_keys(self::ROOMS), self::ROOMS),
        ]));

        $property = Property::query()->where('name', self::LODGE)->firstOrFail();
        $property->forceFill(['contact_email' => 'sukau_greenview@yahoo.com'])->save();
        $this->command?->info(self::LODGE." created ({$property->code}) in ".self::GROUP.'.');

        return $property;
    }

    /**
     * Sukau has its own group, so the Demo group's staff cannot be given access here: Sukau's own logins only.
     */
    protected function openToGroupStaff(Property $property, User $owner): void {}

    /**
     * Sukau's two logins in place of the demo's four, each with a generated temp password that works for
     * CreateStaffWithTemporaryPassword::VALID_DAYS days and must be changed at first sign-in, the way staff added in the
     * app start. The temp passwords are printed once; the Owner also sees the Manager's on the Staff page.
     *
     * @param  list<string>  $names  Unused: the names are in OWNER and MANAGER.
     */
    protected function createStaff(Property $property, string $slug, array $names): User
    {
        foreach ([self::OWNER[1], self::MANAGER[1]] as $email) {
            if (User::query()->where('email', $email)->exists()) {
                throw new RuntimeException("{$email} already has an Estatell account.");
            }
        }

        [$name, $email] = self::OWNER;
        $password = app(TemporaryPasswordGenerator::class)->generate();
        $owner = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $owner->forceFill([
            'property_id' => $property->id,
            'email_verified_at' => now(),
            'temporary_password' => $password,
            'temporary_password_expires_at' => now()->addDays(CreateStaffWithTemporaryPassword::VALID_DAYS),
            'must_change_password' => true,
        ])->save();
        $owner->memberships()->create(['property_id' => $property->id]);
        app(AssignOwnerRole::class)($property, $owner);

        $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();
        $manager = app(CreateStaffWithTemporaryPassword::class)($property, $owner, self::MANAGER[0], self::MANAGER[1], $role);

        foreach ([$owner, $manager] as $user) {
            $this->command?->warn("{$user->email}: temp password {$user->temporary_password} (change at first sign-in, valid ".CreateStaffWithTemporaryPassword::VALID_DAYS.' days)');
        }

        return $owner;
    }

    private function dormitory(Property $property, User $owner): RoomType
    {
        $existing = RoomType::query()->where('property_id', $property->id)->where('name', self::DORM)->first();

        if ($existing !== null) {
            return $existing;
        }

        $roomType = app(CreateRoomType::class)($property, $owner, [
            'name' => self::DORM,
            'description' => 'Dormitory with 9 single beds, a large mirror, desk and air conditioning. Towel and body soap.',
            'sell_unit' => SellUnit::Bed->value,
            'max_adults' => 1,
            'max_children' => 1,
            'base_occupancy' => 1,
            'smoking_allowed' => false,
            'pets_allowed' => false,
        ]);
        $result = app(GenerateRooms::class)($property, $owner, $roomType, null, [['number' => 'D1', 'group' => 'DORM']]);

        if ($result['conflicts'] !== [] || app(GenerateBeds::class)($property, $owner, array_values(array_map(intval(...), $roomType->rooms()->pluck('id')->all())), 9) !== 9) {
            throw new RuntimeException('Could not create the Dormitory.');
        }

        return $roomType;
    }

    /** SST included in the price (the sheets' prices are what the guest pays) and on the meals; not at check-in. */
    private function taxes(Property $property, User $owner): void
    {
        $sst = Tax::query()->where('property_id', $property->id)->where('code', 'SST')->firstOrFail();
        $data = TaxInputData::fromModel($sst, enabled: true);

        if (! $data->isInclusive || $data->collectAtCheckIn) {
            $data->isInclusive = true;
            $data->collectAtCheckIn = false;
            $this->check(app(UpdateTax::class)($owner, $sst, $data), 'SST included in the price');
        }

        foreach (ChargeItem::query()->where('property_id', $property->id)->whereIn('name', ['Breakfast', 'Lunch', 'Dinner'])->with('transactionCode.applicableTaxes')->get() as $item) {
            $taxIds = $item->transactionCode->applicableTaxes->pluck('id')->all();

            if (in_array($sst->id, $taxIds, true)) {
                continue;
            }

            $this->check(app(UpdateChargeItem::class)($owner, $item, [
                'name' => $item->name, 'code' => $item->transactionCode->code, 'category' => $item->transactionCode->category->value,
                'description' => $item->description, 'default_amount' => (string) $item->default_amount, 'charging_unit' => $item->charging_unit->value,
                'allow_override' => (bool) $item->allow_override, 'active' => (bool) $item->active, 'tax_ids' => [...$taxIds, $sst->id],
            ]), "SST on {$item->name}");
        }
    }

    /**
     * The sheets' extras.
     *
     * @return array<string, ChargeItem> By code
     */
    private function chargeItems(Property $property, User $owner): array
    {
        $existing = ChargeItem::query()->where('property_id', $property->id)->with('transactionCode')->get()->keyBy(fn (ChargeItem $item): string => $item->transactionCode->code);
        $sst = $this->sstIds($property);
        $items = [];

        foreach ([
            ['Extra morning cruise (last day, subject to availability)', 'ADD_AM_CRUISE', '65.00', ChargingUnit::PerGuest, TransactionCategory::Other, true],
            ['Baby cot', 'BABY_COT', '25.00', ChargingUnit::PerNight, TransactionCategory::Other, true],
            ['Private transfer Sandakan – Kinabatangan, up to 4 pax (one way)', 'TR_PRIV_4', '400.00', ChargingUnit::PerItem, TransactionCategory::Transport, true],
            ['Private transfer Sandakan – Kinabatangan, up to 7 pax (one way)', 'TR_PRIV_7', '550.00', ChargingUnit::PerItem, TransactionCategory::Transport, true],
            ['Gomantong Cave camera fee (DSLR, amount to confirm)', 'GOM_CAMERA', '1.00', ChargingUnit::PerItem, TransactionCategory::Other, false],
            ['Card fee 2.5%', 'CARD_FEE', '1.00', ChargingUnit::PerItem, TransactionCategory::Other, false],
            ['Online card fee 3%', 'ONLINE_CARD_FEE', '1.00', ChargingUnit::PerItem, TransactionCategory::Other, false],
        ] as [$name, $code, $amount, $unit, $category, $taxed]) {
            $items[$code] = $existing->get($code)
                ?? app(CreateChargeItem::class)($property, $owner, [
                    'name' => $name, 'code' => $code, 'category' => $category->value, 'description' => null, 'default_amount' => $amount,
                    'charging_unit' => $unit->value, 'allow_override' => true, 'active' => true,
                    'tax_ids' => $taxed ? $sst : [],
                ]);
        }

        return $items;
    }

    /**
     * Card 2.5% at the lodge; the online card link 3%.
     *
     * @param  array<string, ChargeItem>  $items
     */
    private function paymentMethods(Property $property, User $owner, array $items): void
    {
        $methods = PaymentMethod::query()->where('property_id', $property->id)->get()->keyBy(fn (PaymentMethod $method): string => $method->type->value);

        foreach ([PaymentMethodType::Card->value => ['2.50', 'CARD_FEE'], PaymentMethodType::Online->value => ['3.00', 'ONLINE_CARD_FEE']] as $type => [$percent, $code]) {
            $method = $methods->get($type);

            if ($method === null) {
                $this->check(app(CreatePaymentMethod::class)($property, $owner, [
                    'type' => $type, 'code' => strtoupper($type).'_PAY', 'name' => ucfirst($type), 'surcharge_type' => SurchargeType::Percent->value,
                    'surcharge_value' => $percent, 'surcharge_charge_item_id' => $items[$code]->id, 'requires_reference' => true, 'active' => true,
                ]) !== null, "the {$type} payment method");

                continue;
            }

            if ($method->surcharge_type === SurchargeType::Percent && (string) $method->surcharge_value === $percent) {
                continue;
            }

            $this->check(app(UpdatePaymentMethod::class)($owner, $method, [
                'name' => $method->name, 'type' => $method->type->value, 'surcharge_type' => SurchargeType::Percent->value, 'surcharge_value' => $percent,
                'surcharge_charge_item_id' => $items[$code]->id, 'requires_reference' => (bool) $method->requires_reference, 'active' => true,
            ]), "the {$type} surcharge");
        }
    }

    /**
     * Cancellation: 50% from 9 days before arrival, 100% after (the low-season rule; peak July–September needs 29 days,
     * which staff charge by hand). No-show: 100% of the stay.
     */
    private function policies(Property $property, User $owner): void
    {
        $text = 'A 50% deposit confirms the booking; the balance is paid on arrival by cash or card (2.5% fee). We recommend rescheduling (valid 1 year). '
            .'Cancelled at least 9 days before arrival (low season) or 29 days (July, August, September): 50% refundable. Closer to arrival: no refund, '
            .'unless a medical emergency with a Malaysian medical certificate or bills (50% refundable).';

        app(SaveRoomRevenuePolicy::class)($property, $owner, SystemTransactionCode::CancellationRevenue, [
            'charge_mode' => 'percentage', 'percent_basis' => 'booked_rate', 'applies_to' => 'whole_stay',
            'steps' => [['days_before' => 9, 'percent' => '50'], ['days_before' => 0, 'percent' => '100']],
            'text_en' => $text, 'text_ms' => $text,
        ]);
        app(SaveRoomRevenuePolicy::class)($property, $owner, SystemTransactionCode::NoShowRevenue, [
            'charge_mode' => 'percentage', 'percent' => '100', 'percent_basis' => 'booked_rate', 'applies_to' => 'whole_stay',
            'text_en' => 'A guest who does not arrive on schedule (including a delayed or cancelled flight) pays 100% of the total.',
            'text_ms' => 'A guest who does not arrive on schedule (including a delayed or cancelled flight) pays 100% of the total.',
        ]);
    }

    private function activities(Property $property, User $owner): void
    {
        $sst = $this->sstIds($property);
        $existing = Facility::query()->where('property_id', $property->id)->with('sessions')->get()->keyBy('name');

        foreach (self::ACTIVITIES as $name => [$capacity, $sessions]) {
            $facility = $existing->get($name)
                ?? app(CreateFacility::class)($property, $owner, [
                    'name' => $name, 'kind' => 'activity', 'booked_by' => FacilityBookedBy::Person->value, 'capacity' => $capacity, 'default_amount' => null,
                    'rate_basis' => FacilityRateBasis::Each->value, 'active' => true, 'tax_ids' => $sst,
                    // Every activity needs a guide; the cruises need a boat too.
                    'needs_guide' => true, 'needs_boat' => str_contains($name, 'Cruise'),
                ]);

            foreach ($sessions as [$starts, $ends]) {
                if (! $facility->sessions->contains(fn ($session): bool => substr((string) $session->starts_at, 0, 5) === $starts)) {
                    app(SaveFacilitySession::class)($owner, $facility, ['starts_at' => $starts, 'ends_at' => $ends]);
                }
            }
        }
    }

    /** The shuttle points as road routes (both ways), in the package; the private drive is the up-to-4 transfer. */
    private function routes(Property $property, User $owner, ChargeItem $private): void
    {
        if (TransportRoute::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->exists()) {
            return;
        }

        foreach (self::ROUTES as $place => $minutes) {
            app(SaveTransportRoute::class)($owner, $property, [
                'mode' => TransportMode::Road->value, 'name' => "{$place} – Sukau Greenview", 'place' => $place, 'minutes' => $minutes, 'seats' => null,
                'per_person_charge_item_id' => null, 'private_charge_item_id' => $private->id, 'default_vehicle_id' => null, 'active' => true,
            ]);
        }
    }

    /** The starter Room Only plan: Sukau sells packages only (no room-only prices on the sheets), so it is archived once the packages sell every room type. */
    private function roomOnly(Property $property, User $owner): void
    {
        $plan = RatePlan::query()->where('property_id', $property->id)->where('name', 'Room Only')->whereNull('archived_at')->first();

        if ($plan !== null && ! app(ArchiveRatePlan::class)($owner, $plan)) {
            $this->command?->warn('Room Only could not be archived; left active.');
        }
    }

    /**
     * One package plan with its prices, rules, meals, activities and stay.
     *
     * @param  array{0: string, 1: int, 2: string, 3: string, 4: string|null, 5: list<int>, 6: list<int>, 7: list<int|null>|null, 8: array<int, list<string>>}  $package
     * @param  Lookups  $lookups
     */
    private function package(Property $property, User $owner, string $code, array $package, array $lookups): RatePlan
    {
        [$title, $nights, $lunch, $solo, $dormSolo, $regular, $july, $season2026, $days] = $package;
        $name = "{$code} {$title} (Published)";
        $roomTypes = $lookups['roomTypes'];
        $plan = RatePlan::query()->where('property_id', $property->id)->where('name', $name)->first()
            ?? app(CreateRatePlan::class)($property, $owner, [
                'name' => $name,
                'description' => "Sukau Greenview rate sheet March 2027 – February 2028, {$nights} ".($nights === 1 ? 'night' : 'nights').'. Includes the scheduled Sandakan – Sukau transfer (return), meals as listed, river cruises and walks as listed, and the in-house nature guide. Excludes tourism tax, flights, drinks, binoculars, rain jacket and travel insurance.',
                'pricing_basis' => PricingBasis::Package->value,
                'fixed_nights' => $nights,
                'package_unit' => 'per_guest',
            ], array_values(array_map(intval(...), $roomTypes->pluck('id')->all())))
            ?? throw new RuntimeException("The plan {$name} was refused.");

        $this->check(app(UpdateRatePlan::class)($owner, $plan, [
            'single_supplement' => '0.00',
            'single_supplement_percent' => $solo,
            'bed_single_supplement_percent' => $dormSolo,
            'child_with_one_adult_pays_adult' => true,
        ]), "the solo rules of {$name}");

        $groups = $lookups['ageGroups'];
        $this->check(app(SaveRatePlanChildPrices::class)($owner, $plan, [
            ['property_age_group_id' => $groups['Infant']->id, 'pricing' => 'free', 'value' => null],
            ['property_age_group_id' => $groups['Child']->id, 'pricing' => 'percent', 'value' => '60'],
        ]), "the child prices of {$name}");

        if (! $plan->packagePrices()->exists()) {
            $this->check(app(SavePackagePricing::class)($owner, $plan, $this->rows($code, $roomTypes->all(), $regular, $july, $season2026), []), "the prices of {$name}");
        }

        $this->check(app(SaveRatePlanInclusions::class)($owner, $plan, $this->meals($plan, $lunch, $lookups['meals'], $lookups['mealPeriods'])), "the meals of {$name}");
        $this->check(app(SaveRatePlanPackageLegs::class)($owner, $plan, [
            ['property_id' => $property->id, 'partner_rate_plan_id' => null, 'default_nights' => $nights, 'third_party_name' => null],
        ]), "the stay of {$name}");

        // Saved on every run (existing rows kept by facility and day), so an itinerary change here reaches the plan.
        $facilities = $lookups['facilities'];
        $existing = $plan->activities()->get();
        $activities = [];

        foreach ([[$days, true], [self::OPTIONAL[$code] ?? [], false]] as [$byDay, $ticked]) {
            foreach ($byDay as $day => $names) {
                foreach ($names as $activity) {
                    [$facilityName, $starts] = array_pad(explode('@', $activity, 2), 2, null);
                    $facility = $facilities[$facilityName];
                    $session = $starts === null ? $facility->sessions->sortBy('id')->first() : $facility->sessions->first(fn ($session): bool => substr((string) $session->starts_at, 0, 5) === $starts);
                    $row = $existing->first(fn ($row): bool => $row->facility_id === $facility->id && $row->day_offset === $day);
                    $existing = $existing->reject(fn ($kept): bool => $kept->id === $row?->id);
                    $activities[] = ['id' => $row?->id, 'facility_id' => $facility->id, 'facility_session_id' => $session?->id, 'day_offset' => $day, 'is_default_selected' => $ticked];
                }
            }
        }

        $this->check(app(SaveRatePlanActivities::class)($owner, $plan, $activities), "the activities of {$name}");

        return $plan->refresh();
    }

    /**
     * Price rows by room type: the 2026 season (website), March–June 2027, July–August 2027, September 2027 – February
     * 2028. The family room is priced for 3. Big 5: at most 6 in a booking, at least 4 in July–August.
     *
     * @param  array<string, RoomType>  $roomTypes
     * @param  list<int>  $regular
     * @param  list<int>  $july
     * @param  list<int|null>|null  $season2026
     * @return list<array{id: null, room_type_id: int, arrival_from: string, arrival_to: string, min_pax: int|null, max_pax: int|null, min_guests: int|null, amount: string}>
     */
    private function rows(string $code, array $roomTypes, array $regular, array $july, ?array $season2026): array
    {
        $big5 = $code === 'SGLB5';
        $periods = [
            ['2027-03-01', '2027-06-30', $regular, null],
            ['2027-07-01', '2027-08-31', $july, $big5 ? 4 : null],
            ['2027-09-01', '2028-02-29', $regular, null],
            ...($season2026 === null ? [] : [['2026-03-01', '2027-02-28', $season2026, null]]),
        ];
        $rows = [];

        foreach ($periods as [$from, $to, $prices, $minPax]) {
            foreach (self::ORDER as $index => $roomType) {
                if ($prices[$index] === null) {
                    continue;
                }

                $rows[] = [
                    'id' => null, 'room_type_id' => $roomTypes[$roomType]->id, 'arrival_from' => $from, 'arrival_to' => $to,
                    'min_pax' => $minPax, 'max_pax' => $big5 ? 6 : null, 'min_guests' => $roomType === 'Deluxe Family Room' ? 3 : null,
                    'amount' => number_format($prices[$index], 2, '.', ''),
                ];
            }
        }

        return $rows;
    }

    /**
     * Breakfast every morning after arrival, dinner every night, lunch as the sheet says (none; one = from the day after
     * arrival to the last night; every = from arrival).
     *
     * @param  Collection<string, ChargeItem>  $items  Breakfast, Lunch and Dinner by name
     * @param  array<string, int>  $periods  Meal period ids by name
     * @return list<array{id: int|null, charge_item_id: int, meal_period_id: int|null, charging_unit: string, quantity: int, allocated_amount: string, starts_on: string, ends_on: string}>
     */
    private function meals(RatePlan $plan, string $lunch, Collection $items, array $periods): array
    {
        $rows = [];
        $existing = $plan->inclusions()->get()->keyBy('charge_item_id');

        foreach ([['Breakfast', 'day_after_arrival', 'departure_day'], ['Lunch', $lunch === 'one' ? 'day_after_arrival' : 'arrival_day', 'night_before_departure'], ['Dinner', 'arrival_day', 'night_before_departure']] as [$period, $start, $end]) {
            if ($period === 'Lunch' && $lunch === 'none') {
                continue;
            }

            $item = $items[$period];
            $rows[] = [
                'id' => $existing->get($item->id)?->id,
                'charge_item_id' => $item->id,
                'meal_period_id' => $periods[$period] ?? null,
                'charging_unit' => ChargingUnit::PerGuestNight->value,
                'quantity' => 1,
                'allocated_amount' => (string) $item->default_amount,
                'starts_on' => $start,
                'ends_on' => $end,
            ];
        }

        return $rows;
    }

    /**
     * Package bookings checked against the sheets: each total, or the refusal the sheet's rule expects.
     *
     * @param  array<string, RatePlan>  $plans
     * @param  Collection<string, RoomType>  $roomTypes
     */
    private function book(Property $property, User $booker, array $plans, Collection $roomTypes): void
    {
        if (PackageStay::query()->where('selling_property_id', $property->id)->exists()) {
            return;
        }

        $source = BookingSource::query()->where('property_id', $property->id)->where('type', BookingSourceType::Direct)->active()->ordered()->firstOrFail();

        // [package, arrival, room type, rooms as [adults, child ages], guest, sheet total or the refusal]
        $bookings = [
            ['SGL002', '2027-04-10', 'Deluxe Twin/Double', [[2, []]], ['Hannah Weber', 'DE'], '1210.00'],
            ['SGL003', '2027-05-15', 'Deluxe King', [[2, [8]]], ['Lim Wei Ling', 'SG'], '2808.00'],
            ['SGL004', '2027-07-10', 'Standard Room', [[1, []]], ['Kenji Sato', 'JP'], '1521.00'],
            ['SGL005', '2027-10-12', self::DORM, [[3, []]], ['Tom Baker', 'GB'], '4230.00'],
            ['SGL006', '2028-01-05', 'Deluxe Family Room', [[3, [2]]], ['Mark Jansen', 'NL'], '4980.00'],
            ['SGLB5', '2027-08-03', 'Deluxe Twin/Double', [[2, []], [2, []]], ['Sarah Mitchell', 'AU'], '14280.00'],
            ['SGL007', '2027-03-20', 'Deluxe King', [[1, [6]]], ['Emma Clarke', 'GB'], '3500.00'],
            ['SGL008', '2027-11-08', 'Deluxe King', [[1, [1]]], ['Claire Dubois', 'FR'], '2379.00'],
            ['SGL004', '2027-06-06', self::DORM, [[1, []]], ['Lucas Silva', 'BR'], '1235.00'],
            ['SGL002', '2026-12-20', 'Deluxe King', [[2, []]], ['Tan Mei Ling', 'MY'], '1118.00'],
            ['SGL003', '2027-03-02', 'Deluxe Family Room', [[2, []]], ['Refused: family room for 2', 'MY'], RateQuote::REFUSAL_PACKAGE_MIN_GUESTS],
            ['SGLB5', '2027-07-15', 'Deluxe King', [[2, []]], ['Refused: Big 5 in July for 2', 'MY'], RateQuote::REFUSAL_PACKAGE_PRICE_MISSING],
        ];

        foreach ($bookings as [$code, $arrival, $roomTypeName, $rooms, [$guest, $nationality], $expected]) {
            $plan = $plans[$code];
            $start = CarbonImmutable::parse($arrival);
            $roomType = $roomTypes[$roomTypeName];
            $lines = array_merge(...array_map(fn (array $room): array => PackageLineInputData::forRoom($roomType, $roomType->id, $room[0], $room[1]), $rooms));
            $result = app(CreatePackageBooking::class)($booker, $property, new PackageBookingData(
                ratePlanId: $plan->id,
                bookingSource: $source,
                legs: [new PackageLegInputData(propertyId: $property->id, arrivalDate: $start, departureDate: $start->addDays((int) $plan->fixed_nights), lines: $lines)],
                guests: [new NewBookingGuestData(profile: ['full_name' => $guest, 'nationality_code' => $nationality], unitIndex: 0)],
            ));

            if (! str_contains($expected, '.')) {
                if (! $result->isRefused() || $result->refusal !== $expected) {
                    throw new RuntimeException("{$code} for {$guest} should be refused {$expected}, got ".($result->refusal ?? 'a booking').'.');
                }

                $this->command?->info("{$code} {$roomTypeName}, {$guest}: refused {$expected}, as the sheet says.");

                continue;
            }

            if ($result->isRefused()) {
                throw new RuntimeException("{$code} for {$guest} was refused: {$result->refusal} (stay {$result->legIndex}, line {$result->lineIndex}).");
            }

            $total = (string) BigDecimal::sum('0', ...UnitNight::query()->whereIn('reservation_unit_id', $result->seller->units()->select('id'))->pluck('amount')->all());

            if ($total !== $expected) {
                throw new RuntimeException("{$code} for {$guest} came to {$total}, the sheet says {$expected}.");
            }

            $this->command?->info("{$result->seller->reference} {$code} {$roomTypeName}, {$guest}: {$total} matches the sheet.");
        }
    }

    /**
     * What the packages and bookings look up, loaded once.
     *
     * @return Lookups
     */
    private function lookups(Property $property): array
    {
        return [
            'roomTypes' => RoomType::query()->where('property_id', $property->id)->whereIn('name', self::ORDER)->get()->keyBy('name'),
            'ageGroups' => PropertyAgeGroup::query()->where('property_id', $property->id)->get()->keyBy('label'),
            'facilities' => Facility::query()->where('property_id', $property->id)->with('sessions')->get()->keyBy('name'),
            'meals' => ChargeItem::query()->where('property_id', $property->id)->whereIn('name', ['Breakfast', 'Lunch', 'Dinner'])->get()->keyBy('name'),
            'mealPeriods' => MealPeriod::query()->where('property_id', $property->id)->pluck('id', 'name')->map(fn (mixed $id): int => (int) $id)->all(),
        ];
    }

    /** @return list<int> */
    private function sstIds(Property $property): array
    {
        return array_values(array_map(intval(...), Tax::query()->where('property_id', $property->id)->where('code', 'SST')->pluck('id')->all()));
    }

    private function check(bool $saved, string $what): void
    {
        if (! $saved) {
            throw new RuntimeException("SukauGreenviewSeeder: {$what} were refused.");
        }
    }
}
