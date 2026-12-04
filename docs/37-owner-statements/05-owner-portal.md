# Owner portal

What a unit owner sees of their money: issued statements, a statement page, a PDF and a forecast. These pages join the [Unit owners portal](../36-unit-owners/04-owner-portal.md) and follow its [access](../36-unit-owners/04-owner-portal.md#access) and [isolation](../36-unit-owners/04-owner-portal.md#isolation) rules. Read-only. No write controls.

## Pages

A new sidebar item **Statements** in `OwnerNavigation`, after Summary.

| Page component     | URL                                | Purpose                                                                        |
| ------------------ | ---------------------------------- | ------------------------------------------------------------------------------ |
| `owner/statements` | `/owner/{code}/statements`         | The owner's issued statements by month, and the forecast of the next 12 months |
| `owner/statement`  | `/owner/{code}/statements/{month}` | One statement: units, revenue, costs, share and the amount due                 |

All pages follow [DESIGN.md](../../DESIGN.md). Server sends data, browser derives views. Both pages use the owner portal header and breadcrumbs.

### Statements `owner/statements`

| Prop                           | Type                               | Notes                                                                                                               |
| ------------------------------ | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| `propertyName`, `propertyCode` | `string`                           |                                                                                                                     |
| `statements`                   | `OwnerStatementItemData[]`         | Latest issued revision of each month, newest first: `month`, `label`, `ownerAmount`, `units`, `issuedAt`, `revised` |
| `forecast`                     | `OwnerForecastMonthData[] \| null` | Next 12 months. `null` when **Show room amounts to unit owners** is off                                             |
| `currency`                     | `CurrencyData`                     | Existing class                                                                                                      |

Layout: two sections.

- **Statements**: the latest month highlights the amount due, units, and actions to view or download the statement. Earlier months appear in a list. A row opens the statement page. A negative amount shows "Due from owner" in the warning tone. Empty: "Your statements will appear here after your operator issues the first one."
- **Next 12 months**: a compact table, one row per month: nights booked, expected revenue, costs, **Your expected amount**. A heading note: "Based on bookings so far. Not a promise." When `forecast` is `null` the section is not drawn.

On phones, each forecast month opens to show its figures. The statement links directly to revenue, expenses and units. Each unit opens to show its supporting entries.

### Statement `owner/statement`

| Prop        | Type                 | Notes                                   |
| ----------- | -------------------- | --------------------------------------- |
| `statement` | `OwnerStatementData` | Built from the snapshot, field by field |
| `currency`  | `CurrencyData`       |                                         |

`OwnerStatementData`: `propertyName`, `ownerName`, `month`, `monthLabel`, `revenueBaseLabel`, `lines` (`OwnerStatementOwnerLineData[]`), `totals` (`revenue`, `costs`, `net`, `ownerAmount`), `issuedAt`, `revised` (true from revision 2), and nothing else.

`OwnerStatementOwnerLineData`: `roomNumber`, `roomTypeName`, `ownedFrom`, `ownedTo`, `nights`, `revenue`, `costs` (`name`, `category`, `amount`), `costsTotal`, `net`, `sharePercent`, `ownerAmount`.

Layout: a header (owner, month, base in words: "Revenue before OTA commission"), a dated statement with the balance and the owner’s share, followed by revenue, expenses, and unit activity. A **Download PDF** button. If the month was revised: "Revised on 12 Jun 2027."

The page explains the maths in one line under each unit: "Your share: 70% of revenue after costs." There is no "operator's share" line.

## Isolation

The statement tables hold money of every owner, so these rules are the boundary. They add to the Unit owners rules.

1. **Own rows only.** `OwnerStatements::forScope($scope)` is the only way owner pages read `owner_statements`. It filters on `property_id` and the scope's `unit_owner_id`, `status = issued`, and takes the latest revision of each month. It never selects `operator_amount`.
2. **No model binding.** The month in the URL is a string, validated by regex and a range check. A month with no issued statement answers 404. `OwnerStatement` is never bound from the URL.
3. **Whitelisted output.** Owner Data classes are built field by field from the snapshot. The snapshot is never passed through whole. Nothing outside the shape in [Data model](03-data-model.md#snapshot-shape) can reach the browser, even if a snapshot later gains a field.
4. **No pool data.** A cost line shows the amount for the owner's own unit. The cost's total, its number of units and its pool never leave the server. The forecast calculator uses pool counts and booked nights of the building only as aggregates inside the calculation, and returns none of them.
5. **Forecast through the scope.** The forecast calls `OwnerStatementCalculator::forecast($scope, ...)`. Revenue comes from `UnitOwnerScope`, so only the owner's rooms and dates count.
6. **Archived owner.** An archived owner has no Active link, so the `unit-owner` middleware answers 404 on every page, statements included.
7. **PDF.** The PDF route runs the same lookup. It renders the snapshot's owner fields only. A guessed month or another owner's data cannot be asked for, because the owner is never a URL input.

## Routes

Added to `routes/owner.php`, inside the `unit-owner` middleware group. Month: `where('month', '\d{4}-\d{2}')`.

| URL                                        | Name                  | Controller method                  |
| ------------------------------------------ | --------------------- | ---------------------------------- |
| `GET /owner/{code}/statements`             | `owner.statements`    | `OwnerStatementController@index`   |
| `GET /owner/{code}/statements/{month}`     | `owner.statement`     | `OwnerStatementController@show`    |
| `GET /owner/{code}/statements/{month}/pdf` | `owner.statement.pdf` | `OwnerStatementPdfController@show` |

The PDF route is throttled (`throttle:30,1`). Controllers are in `app/Http/Controllers/UnitOwners/`, beside the other owner controllers.

## PDF

One service, `App\Services\OwnerStatements\OwnerStatementPdf`, builds a PDF with dompdf (`barryvdh/laravel-dompdf`, already installed) from a snapshot. It renders through `PrintedPdf`, the layout the invoices use, so Chinese owner names print with Noto Sans SC and TC. Staff and owner controllers both call it, so the two PDFs match. The Blade view is `resources/views/pdf/owner-statement.blade.php` (use the folder existing PDF views use, if there is one). Content: property name, owner name, month, the unit blocks, the totals and the issue date. Filename `owner-statement-2027-05.pdf`. The view receives the snapshot and the issue date from the immutable `issued_at` column. A test renders a snapshot and checks that the response is a PDF and that another owner's name appears nowhere in it.

## Services

| Class                      | Does                                                                                                     |
| -------------------------- | -------------------------------------------------------------------------------------------------------- |
| `OwnerStatements`          | `forScope($scope)`, `list()`, `find(month)`. The only reader of `owner_statements` for owner pages       |
| `OwnerStatementPdf`        | Snapshot to PDF bytes                                                                                    |
| `OwnerStatementCalculator` | The [calculation](02-calculation.md). `statement($scope, $month)` and `forecast($scope, $from, $months)` |

## Tests

Pest, in `tests/Feature/OwnerStatements/`.

- The list shows only the latest revision per month, newest first, and only the logged-in owner's. A second owner at the same property sees none of the first owner's.
- The statement page equals the snapshot. After a reissue the page shows revision 2 and "Revised".
- Another owner's statement month answers 404, a month with no issue answers 404, a bad month string answers 404.
- A Pending, revoked or archived link answers 404 on all three routes.
- No response, prop or PDF contains `operator_amount`, the other owners' names, guest names, reservation codes or another unit's cost.
- Forecast: `null` when amounts are off, present when on, only the owner's units, a monthly cost continues, a one-off does not.
- A staff, partner or company login gets 404 on the three routes.
