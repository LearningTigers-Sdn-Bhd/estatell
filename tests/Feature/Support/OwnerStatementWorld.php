<?php

use App\Enums\OwnerRevenueBase;
use App\Models\BookingSource;
use App\Models\OwnerStatement;
use App\Models\Property;
use App\Models\PropertyCost;
use App\Models\Room;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\MonthContext;
use App\Services\OwnerStatements\OwnerStatementCalculator;
use App\Services\OwnerStatements\OwnerStatementFigures;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;

require_once __DIR__.'/UnitOwnerWorld.php';

function statementProperty(): Property
{
    $property = unitOwnerProperty();
    $property->settings()->firstOrFail()->update([
        'currency' => 'MYR',
        'owner_revenue_base' => OwnerRevenueBase::BeforeOta,
    ]);

    return $property;
}

function setOwnerShare(Property $property, Room $room, string $percent): RoomOwnerContract
{
    $contract = $room->ownerContracts()->where('property_id', $property->id)->current(now())->sole();
    $contract->update(['owner_share_percent' => $percent]);

    return $contract;
}

function makeOtaSource(Property $property, string $percent): BookingSource
{
    return BookingSource::factory()->for($property)->ota()->create(['ota_commission_percent' => $percent]);
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  list<Room|int>  $rooms
 */
function makePropertyCost(Property $property, array $attributes = [], array $rooms = []): PropertyCost
{
    $factory = PropertyCost::factory()->for($property);
    $cost = ($rooms === [] ? $factory : $factory->chosenUnits())->create($attributes);
    $cost->rooms()->attach(array_map(fn (Room|int $room): int => $room instanceof Room ? $room->id : $room, $rooms), ['property_id' => $property->id]);

    return $cost;
}

/** @param array<string, mixed> $overrides */
function issueStatementFor(UnitOwner $owner, string $month, array $overrides = []): OwnerStatement
{
    return OwnerStatement::factory()->for($owner)->create([
        'month' => CarbonImmutable::parse($month)->startOfMonth()->toDateString(),
        ...$overrides,
    ]);
}

/** @param array<array-key, OwnerStatementFigures> $figures */
function fakeCalculator(array $figures): void
{
    app()->instance(OwnerStatementCalculator::class, new class($figures) extends OwnerStatementCalculator
    {
        /** @var array<string, OwnerStatementFigures> */
        private array $byMonth = [];

        /** @param array<array-key, OwnerStatementFigures> $figures */
        public function __construct(array $figures)
        {
            foreach ($figures as $figure) {
                $this->byMonth[$figure->month->format('Y-m')] = $figure;
            }
        }

        public function context(int $propertyId, CarbonImmutable $month, ?OwnerRevenueBase $base = null): MonthContext
        {
            return new MonthContext($month, $base ?? OwnerRevenueBase::BeforeOta, collect(), [], []);
        }

        public function statement(UnitOwnerScope $scope, CarbonImmutable $month, ?MonthContext $context = null, bool $withBookings = false): OwnerStatementFigures
        {
            return $this->byMonth[$month->format('Y-m')]
                ?? throw new LogicException('No statement figures configured for '.$month->format('Y-m').'.');
        }

        /** @return list<OwnerStatementFigures> */
        public function forecast(UnitOwnerScope $scope, CarbonImmutable $from, int $months): array
        {
            $firstMonth = $from->startOfMonth();
            $endMonth = $firstMonth->addMonths($months);
            $forecast = [];

            ksort($this->byMonth);

            foreach ($this->byMonth as $figure) {
                $month = $figure->month->startOfMonth();

                if ($month >= $firstMonth && $month < $endMonth) {
                    $forecast[] = $figure;
                }
            }

            return $forecast;
        }
    });
}
