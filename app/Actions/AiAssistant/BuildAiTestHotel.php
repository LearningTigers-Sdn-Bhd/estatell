<?php

namespace App\Actions\AiAssistant;

use App\Actions\Kiosk\IssueBookingPreCheckInToken;
use App\Enums\AiKeyStatus;
use App\Enums\AiScope;
use App\Enums\AmenityType;
use App\Enums\BillingMode;
use App\Enums\BookingSourceIcon;
use App\Enums\BookingSourceType;
use App\Enums\BusinessDateStatus;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\NearbyPlaceStatus;
use App\Enums\PricingBasis;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\SwatchColor;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Features\AiAssistant;
use App\Features\Concierge;
use App\Models\Amenity;
use App\Models\BookingPreCheckInToken;
use App\Models\BookingSource;
use App\Models\BusinessDate;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\GuestRequest;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertyAiScope;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Scopes\HideTestHotel;
use App\Models\TransactionCode;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Services\BookingEngine\MapsPlace;
use App\Services\Guests\GuestName;
use App\Services\Reservations\ReservationShortCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Builds the hidden AI test hotel, Teluk Biru Resort, once, and refreshes it on every call: rates at offsets from
 * `$today`, the in-house stay (checked in 2 days ago, leaving today), the business date, Estatell's eval key and the two
 * hotel changes a test case may ask for. It writes the rows directly with fixed values, the same rows the Pest eval's
 * factories make, because Faker is not installed in production. It never creates a global amenity: it links the
 * catalogue's own, and its nearby places stay Pending under the test hotel. Everything runs inside
 * `HideTestHotel::reveal`. See docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 *
 * Rates, at offsets from today (the Pest eval's frozen 2026-10-14 gives its 2 Nov, 12 Nov and 5 Dec):
 *
 * - Garden Room, up to 2 adults: RM 85 / RM 110, free in 19 to 21 days and in 29 to 32 days
 * - Sea View Room, up to 3 adults: RM 100 / RM 130, free on the same nights, plus a Staff rate of RM 80 in 19 to 21 days
 * - Family Suite, up to 4 adults: RM 180 / RM 230, free in 19 to 21 days only
 * - Garden Room and Sea View Room are also free in 52 to 56 days
 */
class BuildAiTestHotel
{
    public const string NAME = 'Teluk Biru Resort';

    /** Issued codes never start with a zero (the counter starts at 1101), so this code is never taken. */
    public const string CODE = 'ZZ00001';

    /** The time zone of the hotel, which a new property gets. Its today is this zone's today. */
    public const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /** Nights a test case can book: 19 and 20 days out (the eval's 2 and 3 November). */
    private const array EARLY_NIGHTS = [19, 20];

    /** 29 to 31 days out (the eval's 12 to 14 November). */
    private const array LATER_NIGHTS = [29, 30, 31];

    /** 52 to 55 days out (the eval's 5 to 8 December), for the replay of a real WhatsApp chat. */
    private const array DECEMBER_NIGHTS = [52, 53, 54, 55];

    public function __construct(
        private readonly IssueBookingPreCheckInToken $issueToken,
        private readonly GuestName $guestName,
        private readonly ReservationShortCode $shortCode,
    ) {}

    public function __invoke(CarbonImmutable $today, bool $teenAgeGroup = false, ?int $maxQuoteRooms = null): AiTestHotel
    {
        return HideTestHotel::reveal(fn (): AiTestHotel => Cache::lock('ai-test-hotel', 60)->block(30, fn (): AiTestHotel => DB::transaction(function () use ($today, $teenAgeGroup, $maxQuoteRooms): AiTestHotel {
            $property = Property::query()->where('is_test_hotel', true)->lockForUpdate()->first() ?? $this->create();

            $this->refreshSettings($property, $teenAgeGroup, $maxQuoteRooms);
            $this->refreshRates($property, $today);
            $stay = $this->refreshStay($property, $today);

            BookingPreCheckInToken::query()->where('reservation_unit_id', $stay->id)->delete();
            $token = basename(($this->issueToken)($stay));

            return new AiTestHotel($property->refresh(), $stay, $token);
        })));
    }

    private function create(): Property
    {
        $property = (new Property)->forceFill([
            'code' => self::CODE,
            'name' => self::NAME,
            'type' => PropertyType::Hotel,
            'status' => PropertyStatus::Live,
            'country_code' => 'MY',
            'is_test_hotel' => true,
            'onboarding_started_at' => now(),
            'went_live_at' => now(),
        ]);
        $property->save();

        PropertySetting::query()->forceCreate(['property_id' => $property->id, 'auto_assign_rooms' => true]);
        BusinessDate::query()->forceCreate(['property_id' => $property->id, 'date' => today(), 'status' => BusinessDateStatus::Open, 'opened_at' => now()]);
        Feature::for($property)->activate([Concierge::class, AiAssistant::class]);

        foreach ([AiScope::Concierge, AiScope::RoomQuotes, AiScope::StayDetails, AiScope::GuestRequests] as $scope) {
            PropertyAiScope::query()->forceCreate(['property_id' => $property->id, 'scope' => $scope, 'allowed' => true, 'enabled' => true]);
        }
        PropertyAiScope::query()->forceCreate(['property_id' => $property->id, 'scope' => AiScope::Api, 'allowed' => true, 'enabled' => false]);

        BookingSource::query()->forceCreate([
            'property_id' => $property->id, 'name' => 'Walk-in', 'type' => BookingSourceType::WalkIn, 'is_system' => true, 'is_active' => true,
            'sort_order' => 1001, 'badge_icon' => BookingSourceIcon::Footprints, 'badge_color' => SwatchColor::Teal,
        ]);
        $roomRevenue = SystemTransactionCode::RoomRevenue;
        TransactionCode::query()->forceCreate([
            'property_id' => $property->id, 'system_key' => $roomRevenue->value, 'code' => $roomRevenue->code(), 'name' => $roomRevenue->label(),
            'kind' => $roomRevenue->kind(), 'category' => $roomRevenue->category(), 'is_system' => true, 'active' => true,
        ]);

        PropertyAgeGroup::query()->forceCreate(['property_id' => $property->id, 'label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
        PropertyAgeGroup::query()->forceCreate(['property_id' => $property->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 11]);

        $this->createRooms($property);
        $this->createGuide($property);
        $this->createStay($property);

        return $property;
    }

    private function createRooms(Property $property): void
    {
        $plans = [
            'Staff rate' => false,
            'Room only' => true,
            'With breakfast' => true,
        ];

        foreach ($plans as $name => $online) {
            RatePlan::query()->forceCreate(['property_id' => $property->id, 'name' => $name, 'pricing_basis' => PricingBasis::PerRoom, 'bookable_online' => $online]);
        }

        $types = [
            ['Garden Room', 2, 1, '102', 'Queen bed or two single beds, 24 m², on the ground floor with a patio onto the tropical garden.', ['Room only', 'With breakfast']],
            ['Sea View Room', 3, 2, '101', 'Queen bed and a sofa bed, 28 m², with a private balcony facing the sea. Second and third floors.', ['Staff rate', 'Room only', 'With breakfast']],
            ['Family Suite', 4, 3, '103', 'One king bed and two single beds in two rooms, 45 m², with a sea view from the living room.', ['Room only', 'With breakfast']],
        ];

        foreach ($types as [$name, $maxAdults, $position, $roomNumber, $description, $planNames]) {
            $type = RoomType::query()->forceCreate([
                'property_id' => $property->id, 'name' => $name, 'sell_unit' => SellUnit::Room, 'max_adults' => $maxAdults, 'max_children' => 2,
                'base_occupancy' => 2, 'position' => $position, 'description' => $description, 'smoking_allowed' => false, 'pets_allowed' => false,
            ]);
            Room::query()->forceCreate(['property_id' => $property->id, 'room_type_id' => $type->id, 'number' => $roomNumber]);
            $type->ratePlans()->attach(RatePlan::query()->where('property_id', $property->id)->whereIn('name', $planNames)->pluck('id'));
        }
    }

    /**
     * The in-house stay in room 101, with its guest, nights and folio. `refreshStay` moves its dates on every build.
     */
    private function createStay(Property $property): void
    {
        $type = $this->roomType($property, 'Sea View Room');
        $guest = Guest::query()->forceCreate([
            'property_id' => $property->id, 'full_name' => 'Aisha Rahman', 'name_key' => $this->guestName->key('Aisha Rahman'),
            'email' => 'aisha.rahman@example.com', 'phone' => '+60123456789', 'country_code' => 'MY',
        ]);
        $reservation = Reservation::query()->forceCreate([
            'property_id' => $property->id, 'reference' => 'R-100', 'short_code' => $this->shortCode->generate($property),
            'status' => ReservationStatus::InHouse, 'booker_guest_id' => $guest->id, 'billing_mode' => BillingMode::MasterPays,
            'booking_source_id' => BookingSource::query()->where('property_id', $property->id)->value('id'),
        ]);
        $unit = ReservationUnit::query()->forceCreate([
            'reservation_id' => $reservation->id, 'property_id' => $property->id, 'room_type_id' => $type->id,
            'rate_plan_id' => $this->ratePlan($property, 'Room only')->id, 'arrival_date' => today()->subDay(), 'departure_date' => today(),
            'arrival_time' => '15:00', 'departure_time' => '11:00', 'adults' => 1, 'children' => 0,
            'status' => UnitStatus::CheckedIn, 'stay_type' => StayType::Overnight, 'checked_in_at' => now(),
        ]);
        UnitGuest::query()->forceCreate(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id, 'is_primary' => true]);
        Folio::query()->forceCreate([
            'property_id' => $property->id, 'reservation_id' => $reservation->id, 'reservation_unit_id' => $unit->id,
            'number' => 'F-100', 'type' => FolioType::Unit, 'status' => FolioStatus::Open,
        ]);
    }

    private function refreshSettings(Property $property, bool $teenAgeGroup, ?int $maxQuoteRooms): void
    {
        $property->settings->forceFill([
            'ai_openai_key' => (string) config('ai.eval_key'),
            'ai_key_status' => AiKeyStatus::Working,
            'ai_key_checked_at' => now(),
            'ai_max_quote_rooms' => $maxQuoteRooms ?? 4,
        ])->save();

        $teen = PropertyAgeGroup::query()->where('property_id', $property->id)->where('label', 'Teen');

        if (! $teenAgeGroup) {
            $teen->delete();
        } elseif (! $teen->exists()) {
            PropertyAgeGroup::query()->forceCreate(['property_id' => $property->id, 'label' => 'Teen', 'min_age' => 12, 'max_age' => 17]);
        }
    }

    private function refreshRates(Property $property, CarbonImmutable $today): void
    {
        $garden = $this->roomType($property, 'Garden Room');
        $seaView = $this->roomType($property, 'Sea View Room');
        $suite = $this->roomType($property, 'Family Suite');

        Rate::query()->whereIn('room_type_id', [$garden->id, $seaView->id, $suite->id])->delete();

        $openNights = [...self::EARLY_NIGHTS, ...self::LATER_NIGHTS, ...self::DECEMBER_NIGHTS];
        $this->addRates($property, $seaView, 'Staff rate', self::EARLY_NIGHTS, '80.00', $today);
        $this->addRates($property, $seaView, 'Room only', $openNights, '100.00', $today);
        $this->addRates($property, $seaView, 'With breakfast', $openNights, '130.00', $today);
        $this->addRates($property, $garden, 'Room only', $openNights, '85.00', $today);
        $this->addRates($property, $garden, 'With breakfast', $openNights, '110.00', $today);
        $this->addRates($property, $suite, 'Room only', self::EARLY_NIGHTS, '180.00', $today);
        $this->addRates($property, $suite, 'With breakfast', self::EARLY_NIGHTS, '230.00', $today);
    }

    /**
     * @param  list<int>  $offsets  days from today
     */
    private function addRates(Property $property, RoomType $type, string $planName, array $offsets, string $amount, CarbonImmutable $today): void
    {
        $planId = $this->ratePlan($property, $planName)->id;

        foreach ($offsets as $offset) {
            Rate::query()->forceCreate(['rate_plan_id' => $planId, 'room_type_id' => $type->id, 'date' => $today->addDays($offset)->toDateString(), 'amount' => $amount]);
        }
    }

    /**
     * Moves the stay to 2 days ago until today, keeps it checked in to room 101, clears its guest requests, and opens the
     * business date on today.
     */
    private function refreshStay(Property $property, CarbonImmutable $today): ReservationUnit
    {
        BusinessDate::query()->where('property_id', $property->id)->update(['date' => $today->toDateString(), 'status' => BusinessDateStatus::Open]);

        $unit = ReservationUnit::query()->where('property_id', $property->id)->firstOrFail();
        $unit->forceFill([
            'arrival_date' => $today->subDays(2)->toDateString(),
            'departure_date' => $today->toDateString(),
            'status' => UnitStatus::CheckedIn,
            'checked_in_at' => $today->subDays(2)->setTime(15, 0),
        ])->save();

        // A stay may have 5 open requests, so requests from earlier tests would refuse new ones.
        GuestRequest::query()->where('property_id', $property->id)->delete();
        UnitNight::query()->where('reservation_unit_id', $unit->id)->delete();
        $roomId = Room::query()->where('property_id', $property->id)->where('number', '101')->value('id');

        foreach ([2, 1] as $daysAgo) {
            UnitNight::query()->forceCreate([
                'reservation_unit_id' => $unit->id, 'date' => $today->subDays($daysAgo)->toDateString(), 'room_id' => $roomId,
                'rate_plan_id' => $unit->rate_plan_id, 'base_amount' => '100.00', 'extra_amount' => '0.00', 'supplement_amount' => '0.00',
                'discount_amount' => '0.00', 'amount' => '100.00',
            ]);
        }

        return $unit->refresh();
    }

    private function roomType(Property $property, string $name): RoomType
    {
        return RoomType::query()->where('property_id', $property->id)->where('name', $name)->firstOrFail();
    }

    private function ratePlan(Property $property, string $name): RatePlan
    {
        return RatePlan::query()->where('property_id', $property->id)->where('name', $name)->firstOrFail();
    }

    /**
     * The guide the assistant reads: a seaside resort in Semporna with times, rules, getting here, amenity details,
     * topics, FAQs, contacts, Wi-Fi and nearby places. One topic and one FAQ are hidden, and the Wi-Fi password is on
     * file, so a test can check the assistant never repeats them. Word for word the Pest eval's guide.
     */
    private function createGuide(Property $property): void
    {
        $property->forceFill([
            'address_line1' => 'Jalan Pantai Bakau',
            'postal_code' => '91300',
            'city' => 'Semporna',
            'latitude' => '4.4795000',
            'longitude' => '118.6125000',
            'contact_phone' => '+60 89-781 234',
            'contact_email' => 'hello@telukbiru.test',
            'about' => "Teluk Biru Resort is a seaside stay in Semporna, surrounded by tropical gardens and looking out over the bay. Choose a garden room, a sea view room with a balcony, a family suite, or a villa on the jetty with its own private deck.\n\nSpend your day by the pool, relax at the spa, or join a game of badminton. Our front desk is open 24 hours.",
        ])->save();

        $property->settings->forceFill([
            'concierge_walk_in_enabled' => false,
            'security_deposit_amount' => '0.00',
            'card_required_for_check_in' => false,
            'check_in_time' => '15:00',
            'check_out_time' => '12:00',
            'arrival_instructions' => "Check-in is from 3 pm at the main lobby, next to the car park. Bring the ID or passport of every adult. A refundable deposit of RM 100 per room is taken at check-in by card or cash.\n\nArriving early? Leave your bags at the front desk and use the pool until your room is ready.",
            'departure_instructions' => "Check-out is by 12 noon. Leave your key card at the front desk. Late check-out until 2 pm is free when the room is not booked that night; ask the front desk the day before.\n\nOn island trip days, store your bags at the front desk after check-out.",
            'front_desk_open_24h' => true,
            'front_desk_phone' => '+60 89-781 234',
            'front_desk_email' => 'frontdesk@telukbiru.test',
            'front_desk_extension' => '0',
            'front_desk_whatsapp' => '+60 12-345 6789',
            'duty_manager_phone' => '+60 13-888 2211',
            'emergency_phone' => '+60 13-888 2211',
            'emergency_services_number' => '999',
            'emergency_instructions' => 'In an emergency call 999, then call the duty manager. The nearest hospital is Hospital Semporna, about 5 minutes by car. A first aid kit is at the front desk and at the jetty.',
            'house_rules' => "Quiet hours are 10 pm to 7 am.\nVisitors may stay until 10 pm and must register at the front desk.\nNo durian or strong-smelling food in the rooms.\nPool towels only at the pool; please do not take room towels to the beach.\nLife jackets must be worn on the jetty for children under 12.",
            'room_policy' => "Children under 6 stay free when they use the existing beds.\nAn extra bed costs RM 60 a night, breakfast included, and fits in sea view rooms, family suites and villas only.\nBaby cots are free on request.\nRooms are cleaned daily between 9 am and 3 pm. Hang the Do Not Disturb sign to skip a clean.",
            'payment_policy' => "We accept cash (MYR), Visa, Mastercard, DuitNow QR and Touch 'n Go eWallet.\nA refundable deposit of RM 100 per room is taken at check-in and returned at check-out.\nThe Sabah tourism tax of RM 10 per room per night applies to non-Malaysian guests and is paid at the hotel.",
            'other_policies' => 'Drones may be flown only with written approval from the front desk. Marine park fees for island trips are paid on the day at the jetty.',
        ])->save();

        $property->transportDetail()->create([
            'directions' => 'From Tawau Airport, take the main road to Semporna (about 1 hour 30 minutes). In Semporna town, follow Jalan Pantai Bakau past the fish market; the resort is on the left after the mosque.',
            'airport_distance_km' => 105,
            'airport_travel_minutes' => 90,
            'city_centre_distance_km' => 2,
            'city_centre_travel_minutes' => 5,
            'nearest_transit_stop' => 'Semporna bus terminal, 2 km',
            'airport_transfer_offered' => true,
            'airport_transfer_price' => '180.00',
            'airport_transfer_lead_hours' => 24,
            'pickup_point' => 'Tawau Airport arrival hall, driver holds a Teluk Biru Resort sign',
            'shuttle_schedule' => 'Free town shuttle every 2 hours from 9 am to 9 pm',
            'parking_availability' => 'on_site',
            'parking_type' => 'self',
            'parking_price_unit' => 'free',
            'parking_spaces' => 30,
            'parking_notes' => 'Open-air car park next to the lobby.',
            'transport_notes' => 'Island trips leave from our own jetty. Grab works in Semporna town but cars are few after 10 pm.',
        ]);

        $this->linkAmenities($property);

        foreach ($this->topics() as $position => [$title, $body, $active]) {
            $property->infoTopics()->create(['title' => $title, 'body' => $body, 'active' => $active, 'position' => $position + 1]);
        }

        foreach ($this->faqs() as $position => [$topic, $question, $answer, $active]) {
            $property->faqs()->create(['topic' => $topic, 'question' => $question, 'answer' => $answer, 'active' => $active, 'position' => $position + 1]);
        }

        $property->wifiNetworks()->create(['name' => 'TelukBiru_Guest', 'password' => 'sunset2026', 'note' => 'Lobby, pool and all rooms', 'active' => true, 'primary_network' => true, 'position' => 1]);

        $this->linkNearbyPlaces($property);
    }

    /**
     * Links the catalogue's own amenities by name, with the hotel's details. An amenity missing from the catalogue is
     * skipped: a global amenity made here would show in every hotel's list.
     */
    private function linkAmenities(Property $property): void
    {
        $empty = ['location' => null, 'opening_hours' => null, 'fee_information' => null, 'reservation_required' => false, 'reservation_instructions' => null, 'guest_notes' => null];

        foreach ($this->amenities() as $name => $detail) {
            $amenityId = Amenity::query()->where('type', AmenityType::Property)->where('name', $name)->value('id');

            if ($amenityId !== null) {
                $property->amenities()->attach($amenityId, [...$empty, ...$detail]);
            }
        }
    }

    /**
     * Links nearby places, reusing one with the same fingerprint. A new one stays Pending under the test hotel, so no
     * other hotel's suggestions show it and the admin list leaves it out.
     */
    private function linkNearbyPlaces(Property $property): void
    {
        $places = [
            ['Tawau Airport', '4.3201', '118.1279', 'Domestic flights from Kota Kinabalu and Kuala Lumpur.'],
            ['Semporna Jetty', '4.4813', '118.6177', 'Public jetty for island boats and dive operators.'],
            ['Semporna Seafood Market', '4.4822', '118.6160', 'Fresh seafood; restaurants cook what you buy.'],
            ['Hospital Semporna', '4.4730', '118.6050', 'Government hospital with a 24-hour emergency unit.'],
            ['Masjid Semporna', '4.4820', '118.6140', 'Town mosque.'],
        ];

        foreach ($places as $position => [$name, $latitude, $longitude, $description]) {
            $place = NearbyPlace::query()->firstOrCreate(
                ['fingerprint' => MapsPlace::fingerprintFor($name, $latitude, $longitude)],
                [
                    'name' => $name, 'latitude' => $latitude, 'longitude' => $longitude,
                    'google_maps_url' => "https://www.google.com/maps?q={$latitude},{$longitude}",
                    'status' => NearbyPlaceStatus::Pending, 'created_by_property_id' => $property->id,
                ],
            );
            $property->nearbyPlaces()->attach($place->id, ['description' => $description, 'position' => $position + 1, 'active' => true]);
        }
    }

    /**
     * @return array<string, array<string, string|bool>>
     */
    private function amenities(): array
    {
        return [
            '24-hour front desk' => ['location' => 'Main lobby', 'opening_hours' => 'Open 24 hours'],
            'Air conditioning' => ['guest_notes' => 'In every room. The remote is in the bedside drawer.'],
            'ATM on site' => ['location' => 'Main lobby, next to the gift shop', 'guest_notes' => 'Maybank ATM. It sometimes runs out of cash on weekends; the town has more ATMs.'],
            'Facial treatments' => ['location' => 'Spa, garden wing', 'opening_hours' => '10 am to 9 pm', 'fee_information' => 'From RM 120 for 60 minutes', 'reservation_required' => true, 'reservation_instructions' => 'Book at the front desk or the spa at least 2 hours ahead.'],
            'Sauna' => ['location' => 'Spa, garden wing', 'opening_hours' => '2 pm to 9 pm', 'fee_information' => 'Free for hotel guests'],
            'Badminton' => ['location' => 'Sports hall behind the garden rooms', 'opening_hours' => '8 am to 10 pm', 'fee_information' => 'Free. Rackets and shuttlecocks at the front desk.'],
            'Billiards' => ['location' => 'Games room, first floor of the main building', 'opening_hours' => '10 am to 11 pm', 'fee_information' => 'Free'],
            'Snorkelling' => ['location' => 'Jetty and house reef', 'opening_hours' => '8 am to 5 pm', 'fee_information' => 'Mask and fins RM 20 a day', 'guest_notes' => 'The house reef is right off the jetty. Life jackets are free.'],
            'Diving' => ['location' => 'Partner dive centre at the jetty', 'fee_information' => 'From RM 250 for 2 dives at Mabul', 'reservation_required' => true, 'reservation_instructions' => 'Book a day ahead at the front desk. Sipadan needs a permit; ask at least 2 weeks before.'],
            'Outdoor swimming pool' => ['location' => 'Between the lobby and the beach', 'opening_hours' => '7 am to 9 pm', 'fee_information' => 'Free for hotel guests', 'guest_notes' => 'No lifeguard. Children under 12 must be with an adult. Pool towels at the pool hut.'],
            'Pool bar' => ['location' => 'At the pool', 'opening_hours' => '11 am to 7 pm', 'guest_notes' => 'Non-alcoholic drinks, juices and snacks only.'],
            'Beach access' => ['location' => 'Through the garden gate behind the pool', 'guest_notes' => 'Low tide is muddy in the afternoon; swim in the morning.'],
            'Restaurant' => ['location' => 'Sea Breeze restaurant, by the beach', 'opening_hours' => 'Breakfast 6 am to 10 am, lunch 12 pm to 3 pm, dinner 6 pm to 10 pm', 'guest_notes' => 'Malaysian and western food. Fresh seafood dinner on Saturday nights.'],
            'Halal-certified restaurant' => ['location' => 'Sea Breeze restaurant', 'guest_notes' => 'The kitchen is halal certified by JAKIM.'],
            'Self-service laundry' => ['location' => 'Ground floor, garden wing', 'opening_hours' => '7 am to 10 pm', 'fee_information' => 'RM 5 a wash, RM 5 a dry. Tokens at the front desk.'],
            'Airport shuttle (paid)' => ['fee_information' => 'RM 180 one way from Tawau Airport, up to 4 people', 'reservation_required' => true, 'reservation_instructions' => 'Book at least 24 hours ahead by WhatsApp or email with your flight number.'],
            'Free parking' => ['location' => 'Next to the lobby'],
        ];
    }

    /**
     * @return list<array{string, string, bool}>
     */
    private function topics(): array
    {
        return [
            ['Laundry', 'Self-service laundry is on the ground floor of the garden wing, 7 am to 10 pm. Washing and drying cost RM 5 each; buy tokens at the front desk. A laundry service is also available: drop your bag at the front desk by 10 am and get it back the same evening, from RM 3 a piece.', true],
            ['Island trips', 'Day trips to Mabul, Kapalai, Bohey Dulang and Mantabuan leave from our jetty at 8 am and return by 4 pm. A day trip costs from RM 220 per adult and RM 160 per child (4 to 11), including lunch, snorkel gear and a guide. Marine park fees are paid on the day. Book at the front desk by 8 pm the day before. Trips are weather dependent.', true],
            ['Breakfast', 'Breakfast is served at the Sea Breeze restaurant from 6 am to 10 am. It is included when your package says so; otherwise it costs RM 35 per adult and RM 18 per child. Early island trip guests can ask for a breakfast box the night before.', true],
            ['Luggage storage', 'You can leave your bags at the front desk before check-in and after check-out, free of charge.', true],
            ['Staff party', 'Staff dinner on the last Friday of the month in the restaurant from 10 pm.', false],
        ];
    }

    /**
     * @return list<array{string, string, string, bool}>
     */
    private function faqs(): array
    {
        return [
            ['Meal Plan', 'Is breakfast included?', 'Only when your package includes it. Breakfast is served from 6 am to 10 am.', true],
            ['Island trips', 'Can I go to Sipadan?', 'Yes, but only with a Sipadan permit. Permits are limited each day, so ask the front desk at least 2 weeks before your stay. Our partner dive centre arranges the permit and the dives.', true],
            ['Island trips', 'What should I bring on an island trip?', 'Bring sunscreen, a hat, swimwear, a towel, a dry bag and cash for the marine park fee. Snorkel gear and life jackets are included.', true],
            ['Getting here', 'Do you pick up from Tawau Airport?', 'Yes. The transfer costs RM 180 one way for up to 4 people. Book at least 24 hours ahead by WhatsApp with your flight number.', true],
            ['Rooms', 'Can I get an extra bed?', 'Yes, in sea view rooms, family suites and villas. An extra bed costs RM 60 a night, breakfast included.', true],
            ['Rooms', 'Do children stay free?', 'Children under 6 stay free when they use the existing beds.', true],
            ['Meal Plan', 'Is the food halal?', 'Yes. The Sea Breeze restaurant is halal certified by JAKIM.', true],
            ['Payments', 'Is there a deposit at check-in?', 'Yes, a refundable deposit of RM 100 per room, by card or cash. It is returned at check-out.', true],
            ['Payments', 'Do foreign guests pay tourism tax?', 'Yes. Non-Malaysian guests pay RM 10 per room per night, at the hotel.', true],
            ['Check-in', 'Can I check in early?', 'Check-in is from 3 pm. If your room is ready earlier we let you in at no charge. You can leave your bags at the front desk and use the pool while you wait.', true],
            ['Rooms', 'Is there a kettle and fridge in the room?', 'Yes, every room has a kettle, a mini fridge, and free coffee, tea and 2 bottles of water a day.', true],
            ['Staff', 'What is the staff discount?', 'Staff get 50% off rooms on weekdays.', false],
        ];
    }
}
