# Staff pages

Where staff record costs, set the split and issue statements. Needs the `UnitOwners` flag. Rules and data are in the [Calculation](02-calculation.md) and the [Data model](03-data-model.md).

## Pages

| Page               | URL                                                      | Component                            | Archetype        | Needs                                         |
| ------------------ | -------------------------------------------------------- | ------------------------------------ | ---------------- | --------------------------------------------- |
| Owner statements   | `/p/{code}/finance/owner-statements`                     | `finance/owner-statements/index`     | Index            | `owner_statements.view`                       |
| One owner's month  | `/p/{code}/finance/owner-statements/{unitOwner}/{month}` | `finance/owner-statements/show`      | Detail           | `owner_statements.view`                       |
| Property costs     | `/p/{code}/finance/property-costs`                       | `finance/property-costs/index`       | Index with Sheet | `owner_statements.view`, writes need `manage` |
| Statement settings | Owners › Configuration                                   | `settings/unit-owners/configuration` | Settings section | `settings.manage`                             |

Owner statements and Property costs join `UnitOwnersNavigation` as **Statements** and **Property costs**, shown when the flag is on and the user has `owner_statements.view`. All pages follow [DESIGN.md](../../DESIGN.md) and the design-system parts. Reuse `PageHeader`, `FormOverlay`, `EnumSelect`, `ToggleGroup`, `StatusBadge` and the money formatter.

### Owner statements `finance/owner-statements/index`

Query `?month=YYYY-MM`. Default: the last completed month. Allowed: from the month of the first ownership up to the current month. Else 404.

| Part               | Behaviour                                                                                                                                                                                                |
| ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Month picker       | A Select of months, newest first. A badge "In progress" on the current month                                                                                                                             |
| Summary strip      | Four cells: **Revenue**, **Costs**, **Owner amount**, **Operator amount** for the month, as calculated now                                                                                               |
| Table              | One row per unit owner who held a unit in the month: **Owner**, **Units**, **Revenue**, **Costs**, **Owner amount**, **Status**, **Revision** ("Revision 2", or a dash when nothing is issued), row menu |
| Status             | **Not issued**, **Issued**, **Out of date** (issued, but today's numbers differ). The current month shows **In progress** and cannot be issued                                                           |
| Row menu           | **View** (opens the show page), **Issue** or **Reissue**, **Download PDF** (issued only)                                                                                                                 |
| **Issue all**      | A button above the table. A Dialog lists how many statements will be issued (Not issued) and how many reissued (Out of date). Up to date ones are skipped. Needs `manage`, month completed               |
| Costs not recorded | If the month has no property cost at all, a quiet note: "No property costs recorded for this month." with a link to Property costs. It does not block anything                                           |
| Unconfirmed nights | A note when a completed month has Confirmed nights: "N nights are still Confirmed. Check them in or mark them no-show first."                                                                            |
| Empty state        | No owners with units: "Add unit owners and assign their units first." with a link to Owners › Unit owners                                                                                                |

### One owner's month `finance/owner-statements/show`

The statement as the owner will see it, with staff extras.

| Part              | Behaviour                                                                                                                                                                                          |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header            | Owner name, month, status badge, revenue base ("Before OTA commission")                                                                                                                            |
| Lines             | One block per unit: nights, revenue, each cost line, distributable, share %, owner amount. A unit held part of the month shows the dates held                                                      |
| Totals            | Revenue, costs, distributable, **Owner amount**. A negative amount reads "Due from owner"                                                                                                          |
| Staff only        | **Operator amount** and its share (100 − share). Never sent to owner pages                                                                                                                         |
| Revisions         | A list of issued revisions with the date and who issued. Each opens its snapshot read-only                                                                                                         |
| Actions           | **Issue** (none yet), **Reissue** (Out of date or any time after a correction), **Download PDF**. Reissue asks "Replace revision 2? The owner will see the new one."                               |
| Draft vs snapshot | With no issue, the page shows today's calculation as a draft. With an issue, it shows the snapshot and, if out of date, a banner "Numbers have changed since this was issued" with the differences |

### Property costs `finance/property-costs/index`

| Part                 | Behaviour                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header               | **Add cost** button (needs `manage`)                                                                                                                                                                                                                                                                                                                                                                                    |
| Filter               | A month Select: the costs that apply to that month. "All" shows every cost including ended ones                                                                                                                                                                                                                                                                                                                         |
| Table                | **Name**, **Category**, **Amount**, **Repeats** ("Once, May 2027" or "Monthly from Jan 2027"), **Covers** ("All units" or "3 units"), **Allocation**, row menu                                                                                                                                                                                                                                                          |
| Row menu             | **Edit**, **Stop repeating** (monthly only: sets `ends_on` to the end of a chosen month), **Archive**                                                                                                                                                                                                                                                                                                                   |
| **Add cost** Sheet   | **Name**, **Category** (with **Add or edit categories**, which opens Configuration in a new tab, for users with `settings.manage`), **Amount**, **Repeats** (toggle Once or Monthly), **Month** (Once) or **From** and optional **Until** (Monthly), **Covers** (toggle All units or Chosen units, then a searchable list of rooms), **Allocation** (Equally or By nights booked, with a one-line help each), **Notes** |
| A note on the form   | "A cost applies to the whole month it falls in. It is shared in the same ratio as revenue: each owner carries their share."                                                                                                                                                                                                                                                                                             |
| Editing a past month | Allowed. It does not change issued statements. Statements for that month then show **Out of date**. The Sheet says so                                                                                                                                                                                                                                                                                                   |
| Empty state          | "No property costs yet. Record cleaning, utilities or repairs to share them across your units."                                                                                                                                                                                                                                                                                                                         |

### Statement settings, on Owners › Configuration

The Configuration page is a fixed-height `Workspace`: **Owner statements**, **Cost categories** and **Owner portal** in the main panel, a **How it splits** example in the 28rem rail. Every setting saves by itself, with one `AutoSaveStatus` (redesigned 2026-12-23).

**Cost categories** shows every category as a pill, in the order of the cost form, and **Add category**. The property's own are tinted, with a pencil (rename) and a bin (delete). A name must differ from the built-in ones and the others, ignoring case. A rename also updates the costs; issued statements keep the old name. Delete is refused while an active cost uses the category. A built-in pill has a switch that saves at once. One that is off leaves the cost form; costs that have it keep it, and statements still list the usual categories.

| Part                    | Behaviour                                                                                                                                                                                                                                                 |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Revenue base**        | Two `ChoiceCards`: **Before OTA commission**, **After OTA commission**. Each says who carries the commission. Saves at once. Help: "Applies to statements you issue from now on. Issued statements keep their numbers."                                   |
| **Default owner share** | A percent field, default 70. Help: "Fills the share when you add a unit. Each unit keeps its own share." Saves on blur                                                                                                                                    |
| **OTA commission**      | Shown only when the base is After OTA. One row per OTA booking source with a percent field (0 to 100, saves on blur). Empty state: "No OTA sources yet."                                                                                                  |
| **How it splits**       | A made-up booking of 1,000.00 with 100.00 of costs, split with the saved settings (`StatementExampleData`). After OTA uses the first OTA source with a commission                                                                                         |
| Add unit Dialog         | Gains **Owner share (%)**, prefilled from the default, required                                                                                                                                                                                           |
| Unit tile menu          | Gains **Edit share…** (shows the current share and a field). Refused once a statement exists for the owner in the ownership's dates, with the message "A statement already uses this share. End the ownership and add the unit again with the new share." |
| Unit tile line          | Shows the share: "Owned since 1 Jan 2027 · 70%"                                                                                                                                                                                                           |

## Props

Data classes in `app/Data/OwnerStatements/`. The foundation fixes the shapes. Streams add named factories only.

| Page / prop                              | Type                             | Notes                                                                                                                                                                                            |
| ---------------------------------------- | -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `index` `month`                          | `string` (`YYYY-MM`)             |                                                                                                                                                                                                  |
| `index` `months`                         | `MonthOptionData[]`              | `value`, `label`, `inProgress`                                                                                                                                                                   |
| `index` `rows`                           | `OwnerStatementRowData[]`        | `unitOwnerId`, `ownerName`, `kind`, `units` (room numbers), `revenue`, `costs`, `ownerAmount`, `operatorAmount`, `status` (`OwnerStatementRowStatus`), `revision`, `issuedAt`                    |
| `index` `totals`                         | `OwnerStatementTotalsData`       | Sums of the rows                                                                                                                                                                                 |
| `index` `canManage`                      | `boolean`                        | Hides Issue and Issue all                                                                                                                                                                        |
| `index` `unconfirmedNights`, `costCount` | `number`                         | For the two notes                                                                                                                                                                                |
| `show`                                   | `OwnerStatementDetailData`       | `owner`, `month`, `status`, `revenueBase`, `lines` (`OwnerStatementLineData[]`), `totals`, `operatorAmount`, `revisions` (`OwnerStatementRevisionData[]`), `isDraft`, `outOfDate`, `differences` |
| `show` `currency`                        | `CurrencyData`                   | Existing class                                                                                                                                                                                   |
| costs `costs`                            | `PropertyCostRowData[]`          | `id`, `name`, `category`, `amount`, `recurrence`, `startsOn`, `endsOn`, `scope`, `roomIds`, `roomNumbers`, `allocation`, `notes`, `archived`                                                     |
| costs `rooms`                            | `OwnerStatementRoomOptionData[]` | Rooms with a Room room type: `id`, `number`, `roomTypeName`                                                                                                                                      |
| costs enums                              | `EnumOption[]`                   | `categories`, `recurrences`, `scopes`, `allocations`                                                                                                                                             |
| settings                                 | `StatementSettingsData`          | `revenueBase`, `defaultSharePercent`, `otaSources` (`OtaCommissionRowData[]`: `id`, `name`, `percent`), `example` (`StatementExampleData`)                                                       |
| Settings page `revenueBases`             | `EnumOption[]`                   | `OwnerRevenueBase::options()`                                                                                                                                                                    |
| unit tiles                               | `UnitOwnerUnitData`              | Gains `sharePercent`                                                                                                                                                                             |

Owner pages' Data classes are in [Owner portal](05-owner-portal.md). The staff and owner classes are separate on purpose: the owner classes have no operator fields to leak.

## Actions

All in `app/Actions/OwnerStatements/` (the settings ones in `app/Actions/UnitOwners/`), one verb each, invokable. Expected refusals return a result. Each writes an `activity()` entry with `property_id`. Multi-table writes run in a transaction.

| Action                      | Does                                                                                                                                                       | Refuses when                                                                                                                                                  | Log event                                  |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| `CreatePropertyCost`        | Creates the cost and its room rows                                                                                                                         | Chosen units with no rooms, a room of another property, a bed room type, `ends_on` before `starts_on`                                                         | `property-cost.created`                    |
| `UpdatePropertyCost`        | Saves the cost, replaces its room rows                                                                                                                     | Archived cost, the same refusals                                                                                                                              | `property-cost.updated`                    |
| `ArchivePropertyCost`       | Sets `archived_at`                                                                                                                                         | Already archived                                                                                                                                              | `property-cost.archived`                   |
| `StopPropertyCost`          | Sets `ends_on` of a monthly cost to the last day of a month                                                                                                | Not monthly, month before `starts_on`                                                                                                                         | `property-cost.stopped`                    |
| `IssueOwnerStatement`       | Calculates the month, writes the snapshot and the row as the next revision, marks the previous Issued row Superseded. Takes the `revision` the page showed | The month is not completed, the owner held no unit, the owner of another property, the given revision is not the latest (a double submit or a parallel issue) | `owner-statement.issued`, `.reissued`      |
| `IssueAllOwnerStatements`   | Runs `IssueOwnerStatement` for every owner that is Not issued or Out of date. Skips up to date ones                                                        | The month is not completed. One owner's refusal does not stop the others, and the result lists them                                                           | `owner-statement.issued-all`               |
| `SetOwnerRevenueBase`       | Sets `property_settings.owner_revenue_base`                                                                                                                | Never                                                                                                                                                         | `owner-statement.base-set`                 |
| `SetOwnerDefaultShare`      | Sets `owner_default_share_percent`                                                                                                                         | Outside 0 to 100                                                                                                                                              | `owner-statement.default-share-set`        |
| `SetOtaCommission`          | Sets `booking_sources.ota_commission_percent`                                                                                                              | The source is not an OTA source or belongs to another property                                                                                                | `owner-statement.ota-commission-set`       |
| `CreateCostCategory`        | Adds a category of the property                                                                                                                            | The name is built in or already used, ignoring case                                                                                                           | `cost-category.created`                    |
| `RenameCostCategory`        | Renames it and every cost that has it                                                                                                                      | The name is built in or already used, ignoring case                                                                                                           | `cost-category.renamed`                    |
| `DeleteCostCategory`        | Deletes it                                                                                                                                                 | An active cost has it                                                                                                                                         | `cost-category.deleted`                    |
| `SetBuiltInCostCategory`    | Turns a built-in category on or off for the property                                                                                                       | Never                                                                                                                                                         | `cost-category.built-in-set`               |
| `SetOwnershipShare`         | Sets `room_owner_contracts.owner_share_percent`                                                                                                            | A statement (any revision) of the owner exists for a month inside the ownership's dates                                                                       | `owner-statement.ownership-share-set`      |
| `AssignRoomOwner` (changed) | Takes the share. Existing Action in `app/Actions/UnitOwners/`                                                                                              | As before                                                                                                                                                     | `unit-owner.room-assigned` (log the share) |

`IssueOwnerStatement` takes a row lock on the unit owner, so two staff issuing the same month cannot both win. The unique index on `(property_id, unit_owner_id, month) WHERE status = 'issued'` backs it up.

A statement is dated by the property's business date. "Completed" means the last day of the month is before today's business date.

## Routes

File `routes/owner-statements.php`, required inside the `live` group of `web.php`, next to the finance routes. Middleware `unit-owners` on the whole group and `scopeBindings()`. Unit owner ids use `whereNumber`, months use `where('month', '\d{4}-\d{2}')`.

| URL                                                              | Name                                 | Controller method                          | Needs                     |
| ---------------------------------------------------------------- | ------------------------------------ | ------------------------------------------ | ------------------------- |
| `GET /p/{code}/finance/owner-statements`                         | `finance.owner-statements.index`     | `OwnerStatementController@index`           | `owner_statements.view`   |
| `POST /p/{code}/finance/owner-statements/issue-all/{month}`      | `finance.owner-statements.issue-all` | `OwnerStatementController@issueAll`        | `owner_statements.manage` |
| `GET /p/{code}/finance/owner-statements/{unitOwner}/{month}`     | `finance.owner-statements.show`      | `OwnerStatementController@show`            | `owner_statements.view`   |
| `POST /p/{code}/finance/owner-statements/{unitOwner}/{month}`    | `finance.owner-statements.issue`     | `OwnerStatementController@issue`           | `owner_statements.manage` |
| `GET /p/{code}/finance/owner-statements/{unitOwner}/{month}/pdf` | `finance.owner-statements.pdf`       | `OwnerStatementPdfController@show`         | `owner_statements.view`   |
| `GET /p/{code}/finance/property-costs`                           | `finance.property-costs.index`       | `PropertyCostController@index`             | `owner_statements.view`   |
| `POST /p/{code}/finance/property-costs`                          | `finance.property-costs.store`       | `PropertyCostController@store`             | `owner_statements.manage` |
| `PUT /p/{code}/finance/property-costs/{propertyCost}`            | `finance.property-costs.update`      | `PropertyCostController@update`            | `owner_statements.manage` |
| `POST /p/{code}/finance/property-costs/{propertyCost}/stop`      | `finance.property-costs.stop`        | `PropertyCostController@stop`              | `owner_statements.manage` |
| `DELETE /p/{code}/finance/property-costs/{propertyCost}`         | `finance.property-costs.destroy`     | `PropertyCostController@destroy` (archive) | `owner_statements.manage` |

Added to `routes/unit-owners.php` (middleware `settings.manage`):

| URL                                                                          | Name                                            | Controller method                   |
| ---------------------------------------------------------------------------- | ----------------------------------------------- | ----------------------------------- |
| `PUT /p/{code}/settings/unit-owners/statements`                              | `settings.unit-owners.statements.update`        | `UnitOwnerController@statements`    |
| `PUT /p/{code}/settings/unit-owners/ota-commissions/{bookingSource}`         | `settings.unit-owners.ota-commission.update`    | `UnitOwnerController@otaCommission` |
| `POST /p/{code}/settings/unit-owners/cost-categories`                        | `settings.unit-owners.cost-categories.store`    | `CostCategoryController@store`      |
| `PUT /p/{code}/settings/unit-owners/cost-categories/built-in/{category}`     | `settings.unit-owners.cost-categories.built-in` | `CostCategoryController@builtIn`    |
| `PUT /p/{code}/settings/unit-owners/cost-categories/{customCostCategory}`    | `settings.unit-owners.cost-categories.update`   | `CostCategoryController@update`     |
| `DELETE /p/{code}/settings/unit-owners/cost-categories/{customCostCategory}` | `settings.unit-owners.cost-categories.destroy`  | `CostCategoryController@destroy`    |
| `PUT /p/{code}/settings/unit-owners/{unitOwner}/units/{contract}/share`      | `settings.unit-owners.units.share`              | `RoomOwnershipController@share`     |

`statements` and `ota-commissions` are declared before `{unitOwner}`. `{contract}` is bound inside the owner and the property with `scopeBindings()`, so an id from another owner answers 404. The settings endpoint accepts `revenue_base`, `default_share_percent`, or both. The commission field sends `percent`; the share dialogs send `share`. Percent values are strings with up to two decimal places. A statement month locks the share when it overlaps even one day of the ownership. The PDF controller streams the snapshot of the latest Issued revision and answers 404 for a month with no issue. Throttle the PDF route (`throttle:30,1`).

## Controllers and requests

Thin, as the HTTP rules ask: Form Request, one Action, one Inertia response or redirect with a toast. Controllers in `app/Http/Controllers/OwnerStatements/`. Form Requests in `app/Http/Requests/OwnerStatements/`: `PropertyCostRequest`, `StopPropertyCostRequest`, `IssueOwnerStatementRequest` (carries `revision`), `StatementSettingsRequest`, `OtaCommissionRequest`, `OwnershipShareRequest`. Every id in a request is checked against `property_id`.

## Permissions

Add to `PermissionEnum`, in the Finance group, with labels:

| Case                    | Value                     | Label                                            |
| ----------------------- | ------------------------- | ------------------------------------------------ |
| `OwnerStatementsView`   | `owner_statements.view`   | View owner statements and costs                  |
| `OwnerStatementsManage` | `owner_statements.manage` | Issue owner statements and manage property costs |

Default role grants follow the existing finance permissions (to verify in the foundation). Platform and property role seeds are updated in the same commit.

## Tests

Pest, in `tests/Feature/OwnerStatements/`, with the helpers of the [Build plan](06-build-plan.md#shared-test-helper).

- Costs: create, update, stop, archive. Refusals per the table. A cost with chosen units of another property returns 404 or a validation error and writes nothing.
- Issue: happy path, the snapshot equals the calculator, reissue makes revision 2 and supersedes revision 1, a stale `revision` is refused, a current month is refused, two issues racing leave one Issued row.
- Issue all: skips up to date rows, lists refusals, one failure does not stop the rest.
- Settings: base, default share, OTA commission (a non-OTA source is refused), ownership share (refused after a statement exists, allowed before).
- Permissions: a user with `view` only cannot issue, a user without either gets 403, a property with the flag off gets 404, another property's owner id gets 404.
- Out of date: a cost edit after issue turns the row Out of date, reissue clears it.
