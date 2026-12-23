<?php

use App\Actions\OwnerStatements\IssueAllOwnerStatements;
use App\Actions\OwnerStatements\IssueOwnerStatement;
use App\Actions\OwnerStatements\IssueOwnerStatementResult;
use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementStatus;
use App\Enums\PermissionEnum;
use App\Enums\PropertyCostCategory;
use App\Models\BusinessDate;
use App\Models\OwnerStatement;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatementFigures;
use App\Services\OwnerStatements\OwnerStatementLineFigures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = statementProperty();
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-03']);
    $this->owner = makeUnitOwner($this->property, ['name' => 'Maple Suites']);
    $this->room = makeOwnedRoom($this->property, $this->owner, 'A-1', '2026-09-02');
    $this->actor = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();
    $this->month = CarbonImmutable::parse('2026-09-01');
    $this->url = route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $this->owner, 'month' => '2026-09']);
    $this->actingAs($this->actor);
});

test('it issues the calculator figures without including staff fields in the snapshot', function () {
    $line = new OwnerStatementLineFigures(
        $this->room, $this->month->addDay(), $this->month->endOfMonth(), 20, '4000.00',
        [['name' => 'Utilities', 'category' => PropertyCostCategory::Utilities->value, 'amount' => '230.00']],
        '230.00', '3770.00', '70.00', '2639.00', $this->room->ownerContracts()->sole()->id,
    );
    fakeCalculator([new OwnerStatementFigures($this->month, OwnerRevenueBase::AfterOta, [$line], '4000.00', '230.00', '3770.00', '2639.00', '1131.00')]);

    $this->from($this->url)->post($this->url, ['revision' => 0])
        ->assertRedirect($this->url)->assertInertiaFlash('toast.type', 'success');

    $statement = OwnerStatement::query()->where('property_id', $this->property->id)->sole();
    expect($statement->status)->toBe(OwnerStatementStatus::Issued)
        ->and($statement->revision)->toBe(1)
        ->and($statement->issued_at->toDateString())->toBe('2026-10-03')
        ->and($statement->issued_by)->toBe($this->actor->id)
        ->and($statement->operator_amount)->toBe('1131.00')
        ->and($statement->snapshot)->toEqual([
            'version' => 1,
            'property' => ['name' => $this->property->name, 'code' => $this->property->code],
            'owner' => ['name' => 'Maple Suites', 'kind' => $this->owner->kind->value],
            'month' => '2026-09-01',
            'currency' => 'MYR',
            'revenue_base' => 'after_ota',
            'lines' => [[
                'room_number' => 'A-1',
                'room_type' => '2BR Suite',
                'owned_from' => '2026-09-02',
                'owned_to' => '2026-09-30',
                'nights' => 20,
                'revenue' => '4000.00',
                'costs' => [['name' => 'Utilities', 'category' => 'utilities', 'amount' => '230.00']],
                'costs_total' => '230.00',
                'net' => '3770.00',
                'share_percent' => '70.00',
                'owner_amount' => '2639.00',
                'bookings' => [],
            ]],
            'totals' => ['revenue' => '4000.00', 'costs' => '230.00', 'net' => '3770.00', 'owner_amount' => '2639.00'],
        ]);
    $activity = Activity::forSubject($statement)->sole();
    expect($activity->event)->toBe('owner-statement.issued')
        ->and($activity->getProperty('property_id'))->toBe($this->property->id);
});

test('two submissions based on the same revision leave one issued row', function () {
    $original = issueStatementFor($this->owner, '2026-09');
    fakeCalculator([new OwnerStatementFigures($this->month, OwnerRevenueBase::BeforeOta, [], '10.00', '0.00', '10.00', '7.00', '3.00')]);

    $lockedBeforeRevisionRead = false;
    DB::listen(function (QueryExecuted $query) use (&$lockedBeforeRevisionRead): void {
        if (str_starts_with($query->sql, 'select * from "owner_statements"') && ! $lockedBeforeRevisionRead) {
            $lockedBeforeRevisionRead = (bool) $query->connection->scalar(
                "select exists (select 1 from pg_locks where pid = pg_backend_pid() and relation = 'unit_owners'::regclass and mode = 'RowShareLock' and granted)",
            );
        }
    });

    $this->post($this->url, ['revision' => 1])->assertInertiaFlash('toast.type', 'success');
    expect($lockedBeforeRevisionRead)->toBeTrue();
    $this->post($this->url, ['revision' => 1])
        ->assertInertiaFlash('toast.message', 'This statement has changed. Refresh the page and try again.');

    $latest = OwnerStatement::query()->where('property_id', $this->property->id)->issued()->sole();
    expect($latest->revision)->toBe(2)
        ->and($latest->owner_amount)->toBe('7.00')
        ->and($original->refresh()->status)->toBe(OwnerStatementStatus::Superseded)
        ->and($original->superseded_at)->not->toBeNull()
        ->and($original->snapshot['totals']['owner_amount'])->toBe('2639.00')
        ->and(Activity::forSubject($latest)->sole()->event)->toBe('owner-statement.reissued')
        ->and(Activity::query()->where('event', 'owner-statement.reissued')->count())->toBe(1);
});

test('it rejects a current business month even when the calendar has moved on', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01'));

    $this->post(str_replace('2026-09', '2026-10', $this->url), ['revision' => 0])
        ->assertInertiaFlash('toast.message', 'Only completed months can be issued.');
    $all = route('finance.owner-statements.issue-all', ['property' => $this->property, 'month' => '2026-10']);
    $this->post($all)->assertInertiaFlash('toast.message', 'Only completed months can be issued.');

    expect(OwnerStatement::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'owner-statement.issued')->exists())->toBeFalse();
});

test('it requires the displayed revision and an ownership in the requested month', function () {
    $this->post($this->url)->assertSessionHasErrors('revision');
    $this->post(str_replace('2026-09', '2026-08', $this->url), ['revision' => 0])
        ->assertInertiaFlash('toast.message', 'This owner held no units in this month.');

    expect(OwnerStatement::query()->exists())->toBeFalse();
});

test('issue all skips up-to-date owners and continues after a refusal', function () {
    $this->owner->update(['name' => 'Last Owner']);
    $current = makeUnitOwner($this->property, ['name' => 'Current Owner']);
    $refused = makeUnitOwner($this->property, ['name' => 'First Owner']);
    $outdated = makeUnitOwner($this->property, ['name' => 'Outdated Owner']);
    makeOwnedRoom($this->property, $current, 'A-2');
    makeOwnedRoom($this->property, $refused, 'A-3');
    makeOwnedRoom($this->property, $outdated, 'A-4');
    $unchanged = issueStatementFor($current, '2026-09');
    $old = issueStatementFor($outdated, '2026-09', ['total_revenue' => '3900.00']);
    fakeCalculator([new OwnerStatementFigures($this->month, OwnerRevenueBase::BeforeOta, [], '4000.00', '230.00', '3770.00', '2639.00', '1131.00')]);

    $issue = app(IssueOwnerStatement::class);
    app()->instance(IssueOwnerStatement::class, new class($issue, $refused->id) extends IssueOwnerStatement
    {
        public function __construct(private readonly IssueOwnerStatement $real, private readonly int $refusedId) {}

        public function __invoke(User $actor, Property $property, UnitOwner $owner, CarbonImmutable $month, int $revision): IssueOwnerStatementResult
        {
            if ($owner->id === $this->refusedId) {
                return new IssueOwnerStatementResult(refusal: 'A second staff member issued this statement.');
            }

            return ($this->real)($actor, $property, $owner, $month, $revision);
        }
    });

    $result = app(IssueAllOwnerStatements::class)($this->actor, $this->property, $this->month);

    expect($result->issued)->toBe(2)
        ->and($result->skipped)->toBe(1)
        ->and($result->refusals)->toBe([
            $refused->id => ['ownerName' => 'First Owner', 'message' => 'A second staff member issued this statement.'],
        ])
        ->and($unchanged->refresh()->status)->toBe(OwnerStatementStatus::Issued)
        ->and($old->refresh()->status)->toBe(OwnerStatementStatus::Superseded)
        ->and(OwnerStatement::query()->where('property_id', $this->property->id)->issued()->count())->toBe(3)
        ->and(Activity::forSubject($this->property)->where('event', 'owner-statement.issued-all')->sole()->getProperty('issued'))->toBe(2);
});
