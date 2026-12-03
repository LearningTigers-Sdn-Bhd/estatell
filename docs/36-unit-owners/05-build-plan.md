# Build plan

How the module is built by several agents at the same time. The specs are the other four files of this module. This file says who builds what, which files each stream owns, and the contracts all streams share.

## Phases

| Phase         | Who                 | What                                                                                                                                                       | Waits for |
| ------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| 0 Docs        | Lead                | These docs, the glossary, routing and checklist entries                                                                                                    |           |
| 1 Foundation  | Lead                | Schema, models, enums, flag, middleware, `UnitOwnerScope`, route files, controller stubs, Data class shapes, test helper. One commit on `feat/unit-owners` | Phase 0   |
| 2 Streams     | Agents, in parallel | Five streams below, each in its own git worktree off `feat/unit-owners`                                                                                    | Phase 1   |
| 3 Integration | Lead                | Merge the stream branches, regenerate `generated.d.ts`, run the full checks, one review pass                                                               | Phase 2   |

The streams do not wait for each other. They can, because the foundation fixes every name, route, prop and class signature they share.

## Foundation (phase 1)

Built by the lead before any stream starts. After it, every route resolves, every page name and Data class exists, and the cross-stream services exist as stubs with their final signatures.

- Migrations for the [Data model](02-data-model.md): users kind, `unit_owners`, `unit_owner_users`, `room_owner_contracts`, `property_settings.unit_owner_show_amounts`.
- Models, factories, enums, `UserFactory::unitOwner()`, `Room::ownerContracts()`, `User::unitOwnerLinks()`.
- `App\Features\UnitOwners`, `PlatformFeature::UnitOwners`, middleware `unit-owners` (staff) and `unit-owner` (owner portal, `EnsureUnitOwnerAccess`), aliases in `bootstrap/app.php`.
- `UnitOwnerScope`, finished and tested (windows, statuses, `nights()`, `blocks()`, `roomIds()`, `ownsRoom()`).
- `routes/unit-owners.php` and `routes/owner.php` with every route of docs 03 and 04, required from `web.php`. Controllers exist as stubs that answer 501, with the final method names.
- Every Data class of docs 03 and 04, with final constructor shapes and no factories. `resources/js/types/generated.d.ts` regenerated once.
- Stubs with final signatures: `OwnerStays::upcoming()`, `OwnerDashboardStats::for()`.
- `tests/Feature/Support/UnitOwnerWorld.php`, the shared test helper.

## Streams (phase 2)

Five streams. A file belongs to one stream. A stream never edits another stream's file. If a stream needs a change in a file it does not own, it says so in its report and works around it.

| Stream                       | Builds                                                                                                                                                                                                            | Owns (create or edit)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **S1 Staff pages**           | [Staff pages](03-staff-pages.md): all Actions, `UnitOwnerLoginCheck`, `UnitOwnerLinkInvitation`, Form Requests, three staff controllers, the page, the Settings sidebar item, Data factories of the staff classes | `app/Actions/UnitOwners/{CreateUnitOwner,UpdateUnitOwner,ArchiveUnitOwner,SetUnitOwnerLogin,UnitOwnerLoginResult,ResendUnitOwnerLinkInvitation,ResetUnitOwnerTemporaryPassword,AssignRoomOwner,RoomOwnerResult,EndRoomOwnerContract,SetUnitOwnerAmountsVisible}.php`, `app/Services/UnitOwners/UnitOwnerLoginCheck.php`, `app/Notifications/UnitOwnerLinkInvitation.php`, `app/Http/Requests/UnitOwners/*`, `app/Http/Controllers/UnitOwners/{UnitOwnerController,UnitOwnerLoginController,RoomOwnershipController}.php`, `app/Data/UnitOwners/{UnitOwnerRowData,UnitOwnerUnitData,UnitOwnerRoomOptionData}.php` (factories only), `app/Navigation/SettingsNavigation.php` (one item), `resources/js/pages/settings/unit-owners/*`, `resources/js/components/pms/unit-owners/*`, `tests/Feature/UnitOwners/Staff*Test.php` |
| **S2 Portal shell**          | [Owner portal](04-owner-portal.md): accept and decline, `owner.index`, `owner.show`, the layout, navigation, shared props, properties service, `OwnerUnitData` mapping                                            | `app/Actions/UnitOwners/{AcceptUnitOwnerLink,DeclineUnitOwnerLink}.php`, `app/Http/Controllers/UnitOwners/{OwnerController,OwnerLinkController}.php`, `app/Navigation/OwnerNavigation.php`, `app/Services/UnitOwners/OwnerProperties.php`, `app/Data/UnitOwners/{OwnerPropertyData,OwnerInvitationData,OwnerSwitcherData,OwnerUnitData}.php` (factories only), `app/Http/Middleware/HandleInertiaRequests.php` (owner props only), `resources/js/layouts/owner-layout.tsx`, `resources/js/pages/owner/index.tsx`, `resources/js/pages/owner/show.tsx`, `resources/js/components/pms/owner/*`, `tests/Feature/UnitOwners/Owner{Dashboard,Links,Navigation}Test.php`                                                                                                                                                         |
| **S3 Calendar and bookings** | The calendar page and the bookings page, `OwnerCalendar`, `OwnerStays` (all methods, replacing the stub)                                                                                                          | `app/Services/UnitOwners/{OwnerCalendar,OwnerStays}.php`, `app/Http/Controllers/UnitOwners/{OwnerCalendarController,OwnerBookingController}.php`, `app/Data/UnitOwners/{OwnerCalendarRowData,OwnerCalendarCellData,OwnerStayRowData}.php` (factories only), `resources/js/pages/owner/{calendar,bookings}.tsx`, `resources/js/components/pms/owner-calendar/*`, `tests/Feature/UnitOwners/Owner{Calendar,Bookings,Isolation}Test.php`                                                                                                                                                                                                                                                                                                                                                                                      |
| **S4 Summary and figures**   | The summary page, `OwnerSummary`, `OwnerDashboardStats` (replacing the stub)                                                                                                                                      | `app/Services/UnitOwners/{OwnerSummary,OwnerDashboardStats}.php`, `app/Http/Controllers/UnitOwners/OwnerSummaryController.php`, `app/Data/UnitOwners/{OwnerMonthSummaryData,OwnerDashboardStatsData}.php` (factories only), `resources/js/pages/owner/summary.tsx`, `tests/Feature/UnitOwners/Owner{Summary,Stats,Amounts}Test.php`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| **S5 Identity and safety**   | The fifth user kind everywhere it matters: sign-in landing, the touch points in [Data model](02-data-model.md#touch-points-of-the-fifth-user-kind), cross-kind refusals, no-leak tests                            | `app/Http/Controllers/HomeRedirectController.php`, `app/Http/Responses/LoginResponse.php`, `app/Providers/FortifyServiceProvider.php`, the four touch-point files named in the data model doc, the staff and partner invitation Actions, `tests/Feature/UnitOwners/Identity*Test.php`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |

Notes:

- S2 owns the owner shared props in `HandleInertiaRequests`. No other stream edits it.
- S3 and S4 pages use the `owner-layout` that S2 builds. Until S2 lands they build the page body against the layout's contract: a default export component that takes `children`, wrapped as `Page.layout = (page) => <OwnerLayout>{page}</OwnerLayout>` like the company portal pages. They do not copy the layout.
- The `OwnerStays` and `OwnerDashboardStats` stubs are replaced by S3 and S4. S2's pages call them through the final signatures.
- Data classes: a stream adds named factories (`fromModel()`, `forScope()`) but does not change a constructor shape. If a shape must change, the stream says so in its report and does not commit `generated.d.ts`.

## Rules for every stream

1. Read `AGENTS.md`, `.ai/rules/index.md` and every rule file that matches a file you edit. Read `DESIGN.md` before UI work.
2. The docs are the spec. Where they and the code disagree, stop that part and say so in the report. Do not guess.
3. Stay inside your owned files. Do not add a Composer or npm dependency. Do not create a top-level folder in `app/`, `resources/js/` or the project root (the paths in this plan are all inside existing folders).
4. Run `php artisan wayfinder:generate --with-form` after you change routes or controllers.
5. Do not commit `resources/js/types/generated.d.ts` unless the lead asked. Regenerate it locally with `php artisan typescript:transform` when you need the types.
6. Tests: Pest, in `tests/Feature/UnitOwners/`, using the [shared helper](#shared-test-helper). Tests must not depend on order.
7. One commit per logical step, subject `type(scope): summary`, 72 characters or fewer, no trailing period, scope `unit-owners`. Commit on your own branch.
8. Do not touch `docs/overview.md`, `docs/routing.md` or `docs/checklist.md`. Edit your own doc file in this folder when behavior or a decision changes.

## Worktree setup

Each stream runs in a fresh git worktree. It has no `vendor`, no `node_modules` and no `.env`.

```bash
cp ../estatell/.env .env              # the main checkout's .env (path varies)
composer install --no-interaction
npm ci
php artisan wayfinder:generate --with-form
```

Tests share one Postgres. Streams must not share a test database, or their runs corrupt each other. Each stream picks its own name and exports it for every test command:

```bash
export DB_DATABASE=db_estatell_test_s1   # s1 .. s5, one per stream
psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE $DB_DATABASE" || true
php artisan test --compact tests/Feature/UnitOwners
```

`phpunit.xml` does not force `DB_DATABASE`, so the exported variable wins. Do not run `--parallel` (it makes `…_N` databases that pile up locks on a default Postgres). Run only your own test files plus `tests/Feature/UnitOwners`.

## Definition of done (per stream)

1. The stream's tests pass: `php artisan test --compact tests/Feature/UnitOwners`.
2. `vendor/bin/pint --format agent` on changed PHP files.
3. `vendor/bin/phpstan analyse --memory-limit=2G` clean for the stream's files.
4. `npx tsc --noEmit` and `npm run check` pass (backend-only streams skip the npm parts).
5. `npm run build` passes when the stream added pages or routes.
6. The stream's doc file in this folder is updated if anything changed.
7. A final report: what was built, the commands run and their results, what is open, and any file it needed but did not own.

## Shared test helper

`tests/Feature/Support/UnitOwnerWorld.php`, built in the foundation. Every test file that uses it adds `require_once __DIR__.'/Support/UnitOwnerWorld.php';`.

| Function                                                                                                                             | Returns                                                                                                                                           |
| ------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `unitOwnerProperty(): Property`                                                                                                      | A Live property with the `UnitOwners` feature on and one Room room type                                                                           |
| `makeUnitOwner(Property $property, array $attributes = []): UnitOwner`                                                               | An active unit owner                                                                                                                              |
| `makeOwnedRoom(Property $property, UnitOwner $owner, string $number, string $startsOn = '2026-01-01', ?string $endsOn = null): Room` | A room of the property's Room room type with an ownership                                                                                         |
| `unitOwnerLogin(UnitOwner $owner, bool $active = true): User`                                                                        | A unit owner login with an Active (or Pending) link                                                                                               |
| `bookRoomNights(Room $room, string $from, string $to, array $options = []): ReservationUnit`                                         | A reservation unit with `unit_nights` in the room from `$from` up to `$to`. Options: `status`, `amount` per night, `adults`, `children`, `source` |

The frozen test clock is 2026-10-14 12:00 UTC. Use dates relative to it.

## Checklist items

The commit subjects, in build order. The foundation and streams commit under these.

1. `docs(unit-owners): plan unit owners and the owner portal`
2. `feat(unit-owners): add unit owners, ownership dates and the owner scope`
3. `feat(unit-owners): add the Settings Unit owners page`
4. `feat(unit-owners): add the owner portal shell and dashboard`
5. `feat(unit-owners): add the owner calendar and bookings`
6. `feat(unit-owners): add the owner summary`
7. `feat(unit-owners): open the owner portal at sign-in and refuse mixed accounts`

## Integration (phase 3)

1. Merge `feat/unit-owners-s1` to `-s5` into `feat/unit-owners`, in the order S5, S1, S2, S3, S4. Resolve by the ownership table above.
2. `php artisan typescript:transform`, `php artisan wayfinder:generate --with-form`, then commit `generated.d.ts`.
3. Run the whole change: `vendor/bin/pint --format agent`, `composer types:check`, `php artisan test --compact tests/Feature/UnitOwners tests/Feature/Portal tests/Feature/CityLedger tests/Feature/Staff tests/Feature/Auth`, `npx tsc --noEmit`, `npm run check`, `npm run build`.
4. One review pass focused on isolation: every owner query, every shared prop, every route middleware. Then fix findings.
5. Tick the checklist, update `docs/routing.md`, open one pull request.
