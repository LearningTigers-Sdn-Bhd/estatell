# Owner portal

The read-only pages a unit owner login sees, at `/owner`. Modeled on the [company portal](../23-company-portal/01-company-portal.md). Rules and data are in the [Data model](02-data-model.md).

## Access

- **Sign-in:** a unit owner login signs in like any user. `HomeRedirectController` and `LoginResponse` send it to `owner.index`.
- **One login, many properties:** one login can link to a unit owner at several properties. `/owner` lists them. With exactly one Active link and no Pending invitation, `/owner` redirects to that property.
- **Invitations:** a Pending link shows on `/owner` with **Accept** and **Decline**. Accepting makes the link Active and sets `accepted_at`. Declining revokes it. Both are throttled (`throttle:20,1`).
- **`unit-owner` middleware** (`EnsureUnitOwnerAccess`) guards `/owner/{property:code}`. It answers 404 unless all of these hold:
    - the user `is_unit_owner` and is not deactivated;
    - the user has an **Active** `unit_owner_users` link at that property, and its unit owner is not archived;
    - the property is Live and the `UnitOwners` feature is on for it.

    It sets the `property` URL default and the request attribute `unitOwnerLink`. It queries the link on every request, so a revoked link or an archived owner loses access at once.

- **Both directions are closed.** A unit owner login has no `property_id`, so staff routes (`EnsurePropertyAccess`) refuse it. A staff, partner, admin or company login gets 404 on `/owner`.

## Isolation

This is the security boundary. The rules:

1. **One scope.** `UnitOwnerScope::forLink($link)` is the only code that decides which rows an owner sees. Every owner page reads through it. It joins `room_owner_contracts` on `unit_owner_id` and the window rule, and filters by `property_id` and unit status.
2. **No model binding of domain rows.** Owner routes never bind `Room`, `Reservation`, `Guest` or `Folio`. A `room` filter in the URL is checked against `UnitOwnerScope::roomIds()` and a miss answers 404.
3. **No guest models.** Owner services read `unit_nights`, `reservation_units`, `room_blocks`, `rooms`, `room_types` and booking source names with explicit columns. They never select a guest, a reservation code, a folio, a payment or a note. What is not selected cannot leak.
4. **One unit, one owner per night.** The exclusion constraint guarantees a night has at most one owner, so the scope join never doubles a row.
5. **No sibling data.** A booking with units in several rooms gives each owner only the nights of their own rooms. A stay moved from room A to room B gives owner A the nights in A and owner B the nights in B.
6. **No staff props.** For a unit owner login, `HandleInertiaRequests` shares owner navigation and nothing else about staff, properties or permissions.
7. **Responses carry only the owner's property** (name, code, logo). Never a list of other properties of the operator.

## Pages

Layout `resources/js/layouts/owner-layout.tsx` (copy `portal-layout.tsx`). Sidebar by `OwnerNavigation`: outside a property: **Dashboard**. Inside a property: **Dashboard**, **Calendar**, **Bookings**, **Summary**, plus the property switcher.

| Page component   | URL                      | Purpose                                                                        |
| ---------------- | ------------------------ | ------------------------------------------------------------------------------ |
| `owner/index`    | `/owner`                 | Pending invitations and the linked properties as cards                         |
| `owner/show`     | `/owner/{code}`          | The owner's units, four figures for this month and the next five stays         |
| `owner/calendar` | `/owner/{code}/calendar` | A month grid: one row per unit, one cell per day                               |
| `owner/bookings` | `/owner/{code}/bookings` | The stays in the owner's units, paged on the server                            |
| `owner/summary`  | `/owner/{code}/summary`  | A year, month by month: nights booked, occupancy and (if allowed) room revenue |

All pages follow [DESIGN.md](../../DESIGN.md) and the design-system parts. Server sends data, browser derives views. Empty states say what the owner will see when there is data. There are no write controls on any page.

On phones, units and stays appear in lists. The calendar shows one selectable unit in a seven-column month view. The annual summary lets owners expand individual months to see their figures.

### Dashboard `owner/show`

A bar chart shows the number of owned units booked each night of the current business month. The heading includes monthly occupancy. Owners can open the annual summary from this panel.

| Prop                           | Type                      | Notes                                            |
| ------------------------------ | ------------------------- | ------------------------------------------------ |
| `propertyName`, `propertyCode` | `string`                  |                                                  |
| `ownerName`                    | `string`                  | The unit owner's name                            |
| `units`                        | `OwnerUnitData[]`         | One per ownership, current first                 |
| `stats`                        | `OwnerDashboardStatsData` | This month                                       |
| `nightlyBookings`              | `{ date, booked }[]`      | Owned units booked per business-month date       |
| `upcoming`                     | `OwnerStayRowData[]`      | Next five stays by first owned night, from today |
| `showAmounts`                  | `boolean`                 | The property setting                             |
| `currency`                     | `CurrencyData`            | Existing class                                   |

### Calendar `owner/calendar`

Query `?month=YYYY-MM` (default the current month, range checked: 24 months back, 12 ahead, else 404).

| Prop    | Type                     | Notes                                                    |
| ------- | ------------------------ | -------------------------------------------------------- |
| `month` | `string`                 | `YYYY-MM`                                                |
| `days`  | `string[]`               | `Y-m-d` for each day of the month                        |
| `rows`  | `OwnerCalendarRowData[]` | One per owned room (any ownership overlapping the month) |
| `today` | `string`                 |                                                          |

Cell state, first match wins: `NotOwned` (the date is outside every ownership window of that room), `Booked` (a qualifying unit night exists), `OwnerStay` (a block with reason `owner_use`), `Blocked` (any other block), `Free`. A note under the grid reads: "Free means no booking is assigned to this unit yet." The owner cannot open a booking from the calendar. There is no booking detail page in this release.

### Bookings `owner/bookings`

Query `?from=YYYY-MM-DD&to=YYYY-MM-DD&room={roomId}&page=n`. Default `from` = today minus 30 days, `to` = today plus 90 days. A range over 366 days answers 422. A stay is listed when it has an owned night inside the range. 25 per page, server paginated, filters in the URL, sorted by first owned night, newest first.

A **stay** is one `reservation_units` row in one room: its owned nights in that room, first to last. A unit moved to another room shows once per room. A unit that spans a handover shows each owner only their nights.

| Row field (`OwnerStayRowData`) | Notes                                                                                                       |
| ------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| `roomNumber`, `roomTypeName`   |                                                                                                             |
| `firstNight`, `lastNight`      | `Y-m-d`, the first and last owned night of the stay in that room                                            |
| `nights`                       | The count of owned nights                                                                                   |
| `guests`                       | Text such as "2 adults, 1 child". Counts only                                                               |
| `status`                       | `BadgeData` of the unit status (Confirmed, Checked in, Checked out)                                         |
| `source`                       | The booking source name, or null                                                                            |
| `amount`                       | `?string`, the sum of `unit_nights.amount` of the owned nights. Null unless `unit_owner_show_amounts` is on |

Shortcut: a unit that returns to the same room after another room shows as one row with a gap. Split it by contiguous nights when this matters.

### Summary `owner/summary`

Query `?year=YYYY` (default the current year, 2 years back to 1 ahead, else 404).

| `OwnerMonthSummaryData` field | Notes                                                                                                  |
| ----------------------------- | ------------------------------------------------------------------------------------------------------ |
| `month`                       | `YYYY-MM`                                                                                              |
| `nightsOwned`                 | Owned nights in the month: for each room, days inside its ownership windows                            |
| `nightsBlocked`               | Owned nights in the month that have a block (any reason), not booked                                   |
| `nightsBooked`                | Qualifying unit nights                                                                                 |
| `occupancyPercent`            | `nightsBooked / (nightsOwned - nightsBlocked)`, rounded to a whole percent. Null when the divisor is 0 |
| `amount`                      | `?string`, `unit_nights.amount` summed. Null unless amounts are on                                     |

A bar chart shows booked nights across the selected year above the monthly table. A future month shows what is booked so far. The page says "Booked so far" for months after the current one.

### Dashboard stats `OwnerDashboardStatsData`

`nightsBookedThisMonth: int`, `occupancyPercentThisMonth: ?int`, `arrivalsNext7Days: int` (stays with a first owned night from today through today plus 6), `amountThisMonth: ?string`. "Today" and "this month" use the property's current business date (`CurrentBusinessDate`).

## Other Data classes

| Data class              | Fields                                                                                                          |
| ----------------------- | --------------------------------------------------------------------------------------------------------------- |
| `OwnerPropertyData`     | `code: string`, `name: string`, `logoUrl: ?string`, `unitCount: int`, `nightsBookedThisMonth: int`              |
| `OwnerInvitationData`   | `linkId: int`, `propertyName: string`, `unitOwnerName: string`                                                  |
| `OwnerSwitcherData`     | `code: string`, `name: string`, `logoUrl: ?string`                                                              |
| `OwnerUnitData`         | `roomId: int`, `roomNumber: string`, `roomTypeName: string`, `since: string`, `until: ?string`, `current: bool` |
| `OwnerCalendarRowData`  | `roomId: int`, `roomNumber: string`, `roomTypeName: string`, `cells: OwnerCalendarCellData[]`                   |
| `OwnerCalendarCellData` | `date: string`, `state: OwnerNightState`                                                                        |

## Routes

File `routes/owner.php`, required from `web.php` next to `portal.php`. Name prefix `owner.`. Group middleware `auth`, `verified`.

| URL                                         | Name                  | Controller method              | Middleware      |
| ------------------------------------------- | --------------------- | ------------------------------ | --------------- |
| `GET /owner`                                | `owner.index`         | `OwnerController@index`        |                 |
| `POST /owner/links/{unitOwnerUser}/accept`  | `owner.links.accept`  | `OwnerLinkController@accept`   | `throttle:20,1` |
| `POST /owner/links/{unitOwnerUser}/decline` | `owner.links.decline` | `OwnerLinkController@decline`  | `throttle:20,1` |
| `GET /owner/{code}`                         | `owner.show`          | `OwnerController@show`         | `unit-owner`    |
| `GET /owner/{code}/logo`                    | `owner.logo`          | `PropertyLogoController@show`  | `unit-owner`    |
| `GET /owner/{code}/calendar`                | `owner.calendar`      | `OwnerCalendarController@show` | `unit-owner`    |
| `GET /owner/{code}/bookings`                | `owner.bookings`      | `OwnerBookingController@index` | `unit-owner`    |
| `GET /owner/{code}/summary`                 | `owner.summary`       | `OwnerSummaryController@show`  | `unit-owner`    |

`{code}` uses `where(['property' => '[A-Za-z]{2}[0-9]{4,}'])`. `accept` and `decline` check that the link belongs to the signed-in user and is Pending, else 404. Controllers live in `app/Http/Controllers/UnitOwners/`.

## Services

`app/Services/UnitOwners/`. All stateless, read-only, one query path through `UnitOwnerScope`.

| Class                 | Reads                                                                                                                                            |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `UnitOwnerScope`      | The one scope. `forLink()`, `owner()`, `propertyId()`, `contracts()`, `roomIds()`, `ownsRoom()`, `nights()`, `blocks()`. Built in the foundation |
| `OwnerProperties`     | The login's Active links as `OwnerPropertyData`, and Pending links as `OwnerInvitationData`; the switcher                                        |
| `OwnerStays`          | `forRange(scope, from, to, ?roomId, page, showAmounts)` for the bookings page; `upcoming(scope, today, limit, showAmounts)` for the dashboard    |
| `OwnerCalendar`       | `month(scope, month)` for the calendar rows                                                                                                      |
| `OwnerSummary`        | `year(scope, year)` for the summary                                                                                                              |
| `OwnerDashboardStats` | `for(scope, today, showAmounts)` for the dashboard figures                                                                                       |

`OwnerStays::upcoming()` and `OwnerDashboardStats::for()` exist as stubs from the foundation, so the dashboard page can be built before the streams that fill them in.

## Tests

In `tests/Feature/UnitOwners/`. Isolation tests are the most important:

- Owner A never sees owner B's unit on the dashboard, the calendar, the bookings list or the summary, in the same property.
- A `room` filter with a room of another owner, or of another property, answers 404.
- A booking with units in rooms of two owners: each owner sees only their own unit's nights and amount.
- A stay that moves from room A to room B: owner A gets the A nights, owner B the B nights.
- Before `starts_on` and after `ends_on` nothing shows. A handover day belongs to the new owner.
- The response never contains a guest name, phone, email, reservation code or note. Assert on the raw Inertia props.
- Amounts are null and absent from the props while the setting is off, and equal `unit_nights.amount` sums while on. Tax never appears.
- Cancelled and No-show units are not shown. Unassigned units are not shown. Bed room types are not shown.
- A revoked link, an archived owner, a Suspended or not Live property, a feature turned off: each answers 404 at once. A deactivated user is signed out and sent to the sign-in page by the global logout middleware, as for every other account kind.
- A staff user, a partner, an admin and a company user get 404 on `/owner`. A unit owner gets 404 on `/p/{code}/...` and `/portal`.
- A Pending link cannot open the property pages. Accept makes them work. Another user's link id answers 404.
- Query count of each page stays flat as units and bookings grow (lazy loading prevented).
