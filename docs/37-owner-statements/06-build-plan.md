# Build plan

How the module is built by several agents at the same time. The specs are the other five files of this module. This file says who builds what, which files each stream owns, and the contracts all streams share. The method is the one of the [Unit owners build plan](../36-unit-owners/05-build-plan.md). Where this file is silent, that file's rules apply.

## Phases

| Phase         | Who                 | What                                                                                                                                                 | Waits for |
| ------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| 0 Docs        | Lead                | These docs, the glossary, routing and checklist entries. They ship inside the foundation commit, not on their own                                    |           |
| 1 Foundation  | Lead                | Schema, enums, models, permissions, route files, controller stubs, Data class shapes, calculator stub, test helper. One commit on `feat/unit-owners` | Phase 0   |
| 2 Streams     | Agents, in parallel | Five streams below, each in its own git worktree off `feat/unit-owners`                                                                              | Phase 1   |
| 3 Integration | Lead                | Merge the stream branches, regenerate `generated.d.ts`, add the end-to-end tests, run the full checks, a security review, browser QA                 | Phase 2   |

The streams do not wait for each other. They can, because the foundation fixes every name, route, prop and class signature they share.

## Foundation (phase 1)

Built by the lead before any stream starts. After it, every route resolves, every page name and Data class exists, and the cross-stream services exist as stubs with their final signatures.

- Migrations for the [Data model](03-data-model.md): the four new columns, `property_costs`, `property_cost_rooms`, `owner_statements`.
- Enums, models, factories (`PropertyCostFactory`, `OwnerStatementFactory`), the `owner_share_percent` default on `RoomOwnerContractFactory`.
- `PermissionEnum` cases `OwnerStatementsView` and `OwnerStatementsManage`, role seeds, permission labels.
- `routes/owner-statements.php` with every route of [Staff pages](04-staff-pages.md#routes), the three settings routes in `routes/unit-owners.php`, the three owner routes in `routes/owner.php`. Controllers exist as stubs that answer 501, with the final method names.
- Two items in `FinanceNavigation` (Owner statements, Property costs) and the Statements item in `OwnerNavigation`. After this, no stream edits either file.
- Every Data class of docs 04 and 05 with final constructor shapes and no factories. `UnitOwnerUnitData` gains `sharePercent`. `resources/js/types/generated.d.ts` regenerated once.
- Stubs with final signatures:
    - `OwnerStatementCalculator::statement(UnitOwnerScope $scope, CarbonImmutable $month): OwnerStatementFigures`
    - `OwnerStatementCalculator::forecast(UnitOwnerScope $scope, CarbonImmutable $from, int $months): list<OwnerStatementFigures>`
    - `OwnerStatementPdf::render(OwnerStatement $statement): string`
    - `OwnerStatements::forScope(UnitOwnerScope $scope)` with `list()` and `find(CarbonImmutable $month)`
- The value objects `OwnerStatementFigures` (month, base, lines, totals, operator amount) and `OwnerStatementLineFigures` (room, window, nights, revenue, cost lines, net, share, owner amount, ownership id). They hold `string` money in 2 decimals.
- `tests/Feature/Support/OwnerStatementWorld.php`, the shared test helper.

The stubs return empty figures and a one-byte PDF, so every stream compiles on day one.

## Streams (phase 2)

Five streams. A file belongs to one stream. A stream never edits another stream's file. If a stream needs a change in a file it does not own, it says so in its report and works around it.

| Stream                     | Builds                                                                                                                       | Owns (create or edit)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **S1 Calculator**          | [Calculation](02-calculation.md): revenue by base, cost allocation, shares, rounding, forecast. Replaces the calculator stub | `app/Services/OwnerStatements/{OwnerStatementCalculator,CostAllocator}.php`, `app/Models/PropertyCost.php` (the `appliesToMonth` scope body only), `tests/Feature/OwnerStatements/Calculator*Test.php`, `tests/Unit/OwnerStatements/*`                                                                                                                                                                                                                                                                                                                                                                                                                |
| **S2 Property costs**      | Cost Actions, requests, controller, the Property costs page                                                                  | `app/Actions/OwnerStatements/{CreatePropertyCost,UpdatePropertyCost,ArchivePropertyCost,StopPropertyCost}.php`, `app/Http/Requests/OwnerStatements/{PropertyCostRequest,StopPropertyCostRequest}.php`, `app/Http/Controllers/OwnerStatements/PropertyCostController.php`, `resources/js/pages/finance/property-costs/*`, `resources/js/components/pms/property-costs/*`, `tests/Feature/OwnerStatements/PropertyCost*Test.php`                                                                                                                                                                                                                        |
| **S3 Staff statements**    | Issue, reissue, issue all, the Owner statements pages, the PDF service and view, the staff PDF controller                    | `app/Actions/OwnerStatements/{IssueOwnerStatement,IssueAllOwnerStatements}.php` (and their result classes), `app/Services/OwnerStatements/{OwnerStatementPdf,OwnerStatementRows}.php`, `app/Http/Requests/OwnerStatements/IssueOwnerStatementRequest.php`, `app/Http/Controllers/OwnerStatements/{OwnerStatementController,OwnerStatementPdfController}.php`, `resources/views/pdf/owner-statement.blade.php`, `resources/js/pages/finance/owner-statements/*`, `resources/js/components/pms/owner-statements/*`, `tests/Feature/OwnerStatements/{Issue,Staff,Pdf}*Test.php`                                                                          |
| **S4 Settings and shares** | Revenue base, default share, OTA commission, the ownership share (in Add unit and the tile menu)                             | `app/Actions/OwnerStatements/{SetOwnerRevenueBase,SetOwnerDefaultShare,SetOtaCommission}.php`, `app/Actions/UnitOwners/{SetOwnershipShare,AssignRoomOwner}.php`, `app/Http/Requests/OwnerStatements/{StatementSettingsRequest,OtaCommissionRequest,OwnershipShareRequest}.php`, `app/Http/Controllers/UnitOwners/{UnitOwnerController,RoomOwnershipController}.php` (the new methods and the unit props), `app/Data/UnitOwners/UnitOwnerUnitData.php`, `resources/js/pages/settings/unit-owners/index.tsx`, `resources/js/components/pms/unit-owners/*`, `tests/Feature/OwnerStatements/Settings*Test.php`, the existing unit-owner tests that change |
| **S5 Owner portal**        | `OwnerStatements` service, two owner pages, owner PDF route, the forecast                                                    | `app/Services/OwnerStatements/OwnerStatements.php`, `app/Http/Controllers/UnitOwners/{OwnerStatementController,OwnerStatementPdfController}.php`, `app/Data/OwnerStatements/Owner*Data.php` (factories only), `resources/js/pages/owner/{statements,statement}.tsx`, `resources/js/components/pms/owner/statement-*`, `tests/Feature/OwnerStatements/Owner*Test.php`                                                                                                                                                                                                                                                                                  |

Notes:

- S2 and S3 pages use the existing `AppLayout` like other finance pages. S5 pages use `OwnerLayout`.
- Until S1 lands, S3 and S5 tests bind a fake calculator that returns fixed `OwnerStatementFigures`. Real numbers are proved by S1's tests and by the lead's end-to-end tests in phase 3.
- Until S3 lands, S5 tests create statements with `OwnerStatementFactory` and a snapshot, and call the stub PDF service. S5 does not render a real PDF.
- `AssignRoomOwner` gets a required `share` argument, so S4 also fixes every caller and the existing unit-owner tests. That is the only change to Unit owners code that is not a new file.
- Data classes: a stream adds named factories (`fromModel()`, `forScope()`) but does not change a constructor shape. If a shape must change, the stream says so in its report and does not commit `generated.d.ts`.

## Rules for every stream

1. Read `AGENTS.md`, `.ai/rules/index.md` and every rule file that matches a file you edit. Read `DESIGN.md` before UI work.
2. The docs are the spec. Where they and the code disagree, stop that part and say so in the report. Do not guess.
3. Stay inside your owned files. Do not add a Composer or npm dependency. Do not create a top-level folder in `app/`, `resources/js/` or the project root. The new subfolders `OwnerStatements` under `app/Actions`, `app/Services`, `app/Data`, `app/Http` and `resources/js/pages/finance` are inside existing folders and are allowed.
4. Run `php artisan wayfinder:generate --with-form` after you change routes or controllers.
5. Do not commit `resources/js/types/generated.d.ts` unless the lead asked. Regenerate it with `php -d memory_limit=1G artisan typescript:transform` when you need the types.
6. Tests: Pest, using the [shared helper](#shared-test-helper). Tests must not depend on order.
7. One commit per logical step, subject `type(scope): summary`, 72 characters or fewer, no trailing period, scope `owner-statements`. Commit on your own branch. No docs-only commits: edit your own doc file in the same commit as the code.
8. Do not touch `docs/overview.md`, `docs/routing.md` or `docs/checklist.md`.
9. Money is arithmetic on whole cents. Never use floats for money.

## Worktree setup and database

As in the [Unit owners plan](../36-unit-owners/05-build-plan.md#worktree-setup): copy `.env`, `composer install`, `npm ci`, `wayfinder:generate`. Each stream uses its own test database:

```bash
export DB_DATABASE=db_estatell_test_os1   # os1 .. os5, one per stream
psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE $DB_DATABASE" || true
php artisan test --compact tests/Feature/OwnerStatements tests/Feature/UnitOwners
```

Do not run `--parallel`.

## Definition of done (per stream)

1. The stream's tests pass: `php artisan test --compact tests/Feature/OwnerStatements tests/Feature/UnitOwners`.
2. `vendor/bin/pint --format agent` on changed PHP files.
3. `vendor/bin/phpstan analyse --memory-limit=2G` clean for the stream's files.
4. `npx tsc --noEmit` and `npm run check` pass (backend-only streams skip the npm parts).
5. `npm run build` passes when the stream added pages or routes.
6. The stream's doc file is updated if anything changed.
7. A final report: what was built, the commands run and their results, what is open, and any file it needed but did not own.

## Shared test helper

`tests/Feature/Support/OwnerStatementWorld.php`, built in the foundation. It requires `UnitOwnerWorld.php`. Every test file that uses it adds `require_once __DIR__.'/../Support/OwnerStatementWorld.php';`.

| Function                                                                                       | Returns                                                                |
| ---------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `statementProperty(): Property`                                                                | A `unitOwnerProperty()` with currency MYR and revenue base Before OTA  |
| `setOwnerShare(Property $property, Room $room, string $percent): RoomOwnerContract`            | The room's current ownership with the share set                        |
| `makeOtaSource(Property $property, string $percent): BookingSource`                            | An OTA booking source with a commission                                |
| `makePropertyCost(Property $property, array $attributes = [], array $rooms = []): PropertyCost | A cost. Defaults: Once, May 2027, RM 300, all units, Equally           |
| `issueStatementFor(UnitOwner $owner, string $month, array $overrides = []): OwnerStatement     | An Issued statement with a valid snapshot                              |
| `fakeCalculator(array $figures): void`                                                         | Binds a fake `OwnerStatementCalculator` that returns the given figures |

Dates are relative to the frozen clock (2026-10-14 12:00 UTC). Tests that need a completed month use a month before it.

## Checklist items

The commit subjects, in build order.

1. `feat(owner-statements): add owner shares, property costs and statement tables`
2. `feat(owner-statements): calculate owner statements and the forecast`
3. `feat(owner-statements): record and share property costs`
4. `feat(owner-statements): issue owner statements and make a PDF`
5. `feat(owner-statements): set the revenue base and owner shares`
6. `feat(owner-statements): show statements and the forecast to owners`

## Integration (phase 3)

1. Merge the stream branches into `feat/unit-owners`, in the order S1, S4, S2, S3, S5. Resolve by the ownership table above.
2. `php -d memory_limit=1G artisan typescript:transform`, `php artisan wayfinder:generate --with-form`, then commit `generated.d.ts`.
3. End-to-end tests by the lead, with real numbers: the [worked example](02-calculation.md#worked-example) from booking to owner PDF, both revenue bases, a mid-month handover, a reissue after a cost edit.
4. Run the whole change: `vendor/bin/pint --format agent`, `composer types:check`, `php artisan test --compact tests/Feature/OwnerStatements tests/Feature/UnitOwners tests/Feature/Portal tests/Feature/CityLedger tests/Feature/Staff tests/Feature/Auth`, `npx tsc --noEmit`, `npx vp fmt`, `npm run check`, `npm run build`.
5. A security review of every owner query, every owner Data class and the PDF, focused on [isolation](05-owner-portal.md#isolation) and on the operator amount never leaving staff pages.
6. Browser QA as staff and as an owner, on a desktop and a phone width.
7. Tick the checklist, update `docs/routing.md` and `docs/overview.md`, and push to the open pull request.
