# Group mode

## Purpose

A manager of more than one property of a group (Tanini: Sepilok and Kinabatangan) sees them together, without signing in again: one dashboard with today at every property, then a group timeline and consolidated reports. Plan items 1.2 and 7.4. It builds on [Property groups and multi-property access](04-property-groups.md).

**Status:** built 2026-11-22: group mode, the group dashboard, the group timeline and group reports. Extended 2026-11-24: Reservations, Forecast, Property reports, and the dashboard's alerts, next six months and quick links.

## What an owner needs across properties

Analysis of 2026-11-24 (Tanini asked for more to see, manage and export from both lodges without switching). The owner's questions, and where group mode answers them:

| The owner asks                                     | Group mode                                                                                                       | Status |
| -------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ------ |
| How is every lodge doing today? Is anything stuck? | Dashboard: today's figures per property and summed, night audit alerts                                           | Built  |
| How do the next months look, against last year?    | Forecast (3–24 months) and the dashboard's next six months                                                       | Built  |
| Where is this guest booked? What do they owe?      | Reservations: one list and search, with room total and balance                                                   | Built  |
| Who is arriving, leaving or in house everywhere?   | Property reports: Arrivals, Departures, In house, Checked out                                                    | Built  |
| Money: revenue, payments, tax, what is owed        | Group reports, Property reports (Revenue, Payments, Tax, Outstanding balance, Deposit liability, Agent payments) | Built  |
| Which rooms are free across the lodges?            | Timeline View, read only                                                                                         | Built  |
| Export anything for the accountant or the bank     | CSV on Forecast, Reports, Property reports and Reservations                                                      | Built  |
| Change rates and availability for both at once     | Not yet: each property's Rates page                                                                              | Next   |
| Give a staff member access to both, in one place   | Not yet: each property's Staff › Access                                                                          | Next   |
| Group transfers and boats for the day              | Not yet: each property's run sheet and Boat Trips                                                                | Next   |
| Channel health of every property                   | Not yet: each property's Channels page                                                                           | Next   |

Changes still happen inside a property: group mode reads and exports, and every row links to the property page where the change is made. Rates, staff access and settings are per property by design (each lodge has its own licence, tax setup, channel connection and invoices), so a bulk edit across properties is a separate decision.

## Who sees it

- A staff user with an active membership at **two or more Live properties of one group**. Anyone else gets a 404 on `/g/{group}`, and the property menu offers no group.
- What they see of each property follows **their role there** (`GroupProperties::permissionsFor()`, one query for all properties). A property where the role shows none of a page's figures says so instead.
- A support session (view as staff) opens group mode only when the support user may view every property of the group as staff (an admin always may; a partner only for their own properties). The menu offers the staff member's other properties and groups the same way; opening another property goes through the view-as switch.
- Opening group mode stores the group in `users.last_property_group_id`; sign-in lands back on the group dashboard while the user may still open two or more of its properties. Opening a property clears it. Only page visits count: a hover prefetch or the property logo image does not.
- Single-property staff see no change anywhere.

## Navigation

- **Property menu** (navbar): an **All properties** section lists the groups the user may open (`groupSwitcher`), above the properties. In group mode the identity shows the group name and "All properties", and the menu lists the group's properties to open one.
- **Back to the group in one click**: inside a property, **Properties** at the foot of the rail opens the group dashboard (one group) or a flyout listing the groups (several), from `groupSwitcher`. The property menu offers it too.
- **Group rail** (decided 2026-12-04, built 2026-12-06): two areas built by `GroupNavigation`, in the Estatell primary since a group has no theme package:
    - **Front desk** (`NavigationContext::GroupFrontDesk`): the Overview group with Dashboard, Reservations, Timeline View.
    - **Reports** (`NavigationContext::GroupReports`): the Group reports group with Forecast and Performance (By property, By date, Bookings), then the Property reports group with one item per report category that has a group report: Front desk, Revenue, Finance, Kitchen, Audit ([Property reports](#property-reports)).
    - **Properties** at the foot stays marked on every group page; staff go back to a property from the navbar property menu. No business date, no Night audit. The house icon opens the group dashboard.
      No folio, night audit or settings: those always belong to one property. Routes stay `group.*`.
- **No page header** on group pages (decided 2026-11-24): the breadcrumb names the page, so each page starts with its own controls and the Export menu on the right, to give the tables and charts the space.
- Group pages have no current property: no business date in the footer, no permission team. Every link into a property names it (`/p/{code}/...`).
- Routes: `routes/group.php` under `/g/{propertyGroup}` (`group.*`), behind `EnsureGroupAccess`, which puts the properties on the request (`groupProperties`) for the page and the switcher.

## Group dashboard

`GET /g/{group}/dashboard` (`group.dashboard`). Redesigned 2026-11-24 for an owner reading several lodges at a glance: headline figures first, then the trend, then the lodges side by side. Everything loads after the page (two deferred props: `dashboard` for today, `forecast` for the months).

| Part                | What it shows                                                                                                                                                                                                                                                                                                                      |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Needs attention     | A destructive Alert, only when a property's night audit alert is on (failed, waiting on a fix, or the business date behind), from the property dashboard's own `DashboardAlert`. Shown where the role shows reservations or reports.                                                                                               |
| Four headline cards | This month for the group, actual and on the books: Occupancy, ADR, RevPAR and Revenue (rooms and extras), each with its change against the same month last year (points for occupancy, percent for money)                                                                                                                          |
| Occupancy outlook   | A line per property for the next six months, and the group's last year as a dashed line. **Forecast** opens the full page                                                                                                                                                                                                          |
| Revenue this month  | A bar per property, rooms and extras stacked. Hidden when the properties use different currencies                                                                                                                                                                                                                                  |
| Today by property   | One row per property: business date, arrivals and departures left of the day's total, tonight's occupancy with a bar, the next seven nights as small bars with each night's occupancy written above its bar and the weekday below (no hover needed; 2026-11-26), new bookings today, revenue posted this month, and a link into it |

- The headline cards and both charts read `GroupForecast` for six months from this month (`lastYearAvailable` on each row gives last year's RevPAR). The browser only works out the change against last year.
- Today by property reads each property's `DashboardTiles`, as the property dashboard does; a property whose role shows neither reservations nor reports says so in its row.

Each property counts on its own business date, as its own dashboard does. Queries grow with the number of properties shown, never with bookings (tested).

## Group timeline

`GET /g/{group}/timeline` (`group.timeline`), Group › Timeline View. It takes the same `from` and `to` as a property's Timeline View (`StayViewTimelineRequest`: 31 at most). With no dates it opens on today and the next 13 days (since 2026-11-26; this whole month before) and shows those dates for every property whose role shows the front desk (`front-desk.view`), one card each, by name.

- **2 weeks / Month** (2 weeks is the default since 2026-11-26): 2 weeks is the 14 nights from today (from the month's first day when the month shown does not hold today), and its nights **stretch to the card's width** (`columnWidth` on the grid, at least 64px), so the guest names on the bars show in full. The grid measures its nights again when the width changes, so the date headings, cells and bars stay in line. Month shows the whole calendar month (up to 31 nights; earlier and later move a month) **compact** (`density="compact"`: 36pt rows, 44px nights, a narrower room column), where a night heads with the weekday's letter and the day only. The property's own Timeline View keeps its size.
- Each card is the property's own Timeline View grid (`StayViewQuery` without rates, grouped by room type), read only: no dragging, resizing, blocking or new bookings. **Open Timeline View** opens the property's own view for the same dates, where every change happens.
- Clicking a stay opens the [reservation panel](#reservation-panel) when the role there may view reservations; the panel links into the property.
- Earlier and later move the whole window. Queries grow with the number of properties, never with stays (tested).

## Group reports

`GET /g/{group}/reports` (`group.reports`), Group › Reports, with three tabs (`?tab=`). It covers the properties whose role shows reports (`reports.view`); the others are named under the dates ("Not included: …"). Dates take `from` and `to`, 366 days at most. With no dates, By property and By date open on this month, Bookings on today.

| Tab         | Rows                                                                                                                                                                                                                    | Built from                                                                                                  |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| By property | One row per property, then **All properties**: available, sold, complimentary, occupancy, ADR, RevPAR, pax, room charges, extra charges, tax, receipts. A property name opens its own History & forecast for the dates. | Each property's `HistoryForecastReport` for the dates, added up                                             |
| By date     | One row per date, the properties added together, then the total                                                                                                                                                         | The same rows, grouped by date. Each property counts a date as actual or forecast by its own business date. |
| Bookings    | Every change of every property in the dates, under one heading row per property (by name), then by time. A reservation opens in its property.                                                                           | Each property's `BookingChangesReport` (Rooms on books › Changes)                                           |

**Chart** (2026-11-26) above By property and By date: the group's Occupancy, ADR, RevPAR or Room charges (a switch in the card header) by date up to 62 days, by month beyond, with forecast bars lighter. Each point is History & forecast's own `totals()` over every property's rows of that date or month (`RoomStatsChart::forGroup()`), so rates come from the sums. Shown only when every property uses one currency. Bookings has no chart.

- Counts and money are summed; occupancy, ADR and RevPAR are worked out again from the sums, never averaged. Money is summed only when the properties use one currency (else "—").
- **Export CSV** (`group.reports.export`) gives the open tab's rows with the screen's headings, the total last.
- Queries grow with the number of properties, never with bookings (tested).

## Forecast

`GET /g/{group}/forecast` (`group.forecast`), Group › Forecast. Tanini asked for bookings 6 months ahead, perhaps a year (decided 2026-11-24: let the user pick).

- `from` is the first month (`Y-m`, this month when missing) and `months` the number of months: 3, 6, 12, 18 or 24, or **Custom…** to type any number from 1 to 24 (6 when missing). Earlier and later move one month.
- Each property's History & forecast for those months (`HistoryForecastReport`), added up by month (`GroupForecast`): closed dates are actual, later dates are the bookings on hand, each property by its own business date. The **Basis** badge says Actual, Actual + on the books, or On the books.
- **Last year** is the same month a year before, from closed dates only (`daily_statistics`). A month with no closed dates a year back (before go-live) shows "—". **Change** is occupancy minus last year's, in points.
- Columns: Available, Sold, Occupancy, Last year, Change, ADR, Pax, Room revenue, Total revenue (room + extra), Room revenue last year. A bar chart shows last year (lighter, left) beside occupancy on the books (darker, right) by month.
- The **All properties / one property** switch works on the loaded rows (no request). Money in the all-properties rows is shown only when every property uses one currency.
- Only properties whose role shows reports (`reports.view`) count; the others are named ("Not included: …").
- **Export CSV** (`group.forecast.export`): every row, each property month by month, then All properties.
- Queries grow with the number of properties, never with bookings or months (tested).
- **Speed** (2026-11-26). Each future night is priced exactly as the night audit will post it (`ChargeForecast`), which took about 2.5 s per property-year, so 24 months took 10 s. Now:
    - `ForecastMonthCache` keeps each property's rows month by month for 30 minutes under a data version (business date, stays, add-ons, night prices, folio lines, taxes; one short query). Only months not in the cache are worked out, in one call. Any change makes a new version.
    - Last year asks only for closed dates (it used to price a year of future nights and drop them).
    - The page prefetches the 24-month view in the background once it is up, so the next pick comes from the cache.
    - **Performance** (Group reports) reads its dates through the same cache (`ForecastMonthCache::between()`), so a range inside months already seen opens at once.
    - Measured on the demo group: 6 months cold 3.9 s (the dashboard's next six months warm the same months), then 12 months 1.9 s, 24 months 0.6 s, any range already seen 0.1–0.3 s.

A single property gets the same look-ahead in Reports › History & forecast: the quick dates now include **Next 3 months**, **Next 6 months** and **Next 12 months** (today to the end of the last whole month).

## Reservations

`GET /g/{group}/reservations` (`group.reservations`), Group › Reservations: every property's bookings in one list, so an owner finds a guest without knowing which lodge they booked. It is the [reservations list](../12-reservations/06-reservation-page.md#reservations-list-index-archetype) over several properties ([Phase 5](../12-reservations/18-list-views.md#phase-5-group-mode), 2026-12-08).

- Covers the properties whose role shows reservations (`reservations.view`); the others are named. With none, the list is empty. Guest names show only where the role shows guests (`guests.view`), and a name search looks only there; elsewhere the row shows the reference.
- The tabs are the built-in views (All, Arrivals, Departures, In house, Diet) with their counts. No saved views: no ⋮ in the tabs, no **+ New view**, no **Save view**, no **Fields**.
- The toolbar and filters are the property list's, in the URL the same way (`filter[...]`, `sort`). **Property** starts the filter row (`filter[property]`, a property code). Source, Company, Sales person and Segment show only once one property is picked: their values belong to one property.
- "Today" and a view's relative dates are each property's own business date; a picked day or date range is the same calendar dates everywhere. When the business dates differ, a line under the toolbar names them. On the All tab a search looks at every date.
- **Group** heads the list by **Property** by default, or by any field of the property list (`group_by`). A field whose values belong to a property (source, company, room type and the like) has its own groups at each property, named "Harimau Ridge Lodge · Deluxe King".
- Fields: the default fields with **Property** first. Money shows in each row's currency; the header names the currency when every property listed has the same one.
- Built by `GroupReservationList` and `ReservationDirectory` with a `ReservationListScope`. Queries do not grow with the bookings on a page (tested).
- **Export** (`group.reservations.export.pdf`, `group.reservations.export.spreadsheet`, POST): PDF, CSV or Excel of the rows on screen, with the list's tab, filters, sort and grouping (`GroupReservationExport`). The page and the export read the same screen (`GroupReservationList::screen()`).
    - Columns: the default fields with **Property** first. When the properties listed use more than one currency, a **Currency** column follows Property and the money headings name no currency.
    - The browser sends the stay dates (`from`, `to`). All dates cannot export; at most 366 days. An export of more than 5,000 rows is refused with a message (`GroupReservationExport` reads one row more to tell), never cut short. While the tab's dates are relative, each property keeps its own business date, and the PDF says so.
    - Grouped, the PDF prints a heading row per group and CSV and Excel have a Group column first. Where the role does not show guests, the booker is left empty.
- **A row or card opens the [reservation panel](#reservation-panel)** (2026-11-26), not the property: the owner reads the booking without leaving the group, and the panel links into the property. The reference and the card menu link into the property.

## Reservation panel

Added 2026-11-26 so owners and managers can read any lodge's booking from group pages without switching. A Sheet on the right (`components/pms/group/reservation-peek-sheet.tsx`), opened by a row of Reservations, a stay on the Timeline View and a booking row of the Front desk reports.

- Loaded when it opens: `GET /g/{group}/peek/{propertyCode}/{reservation}` (`group.peek`, JSON, `GroupReservationPeek`, `GroupPeekData`). A property outside the group, a role there without `reservations.view`, or another property's reservation is a 404.
- Shows: status and "Balance due", the booker's phone, email and company, the stay (booked on, arrival, departure, nights, source), each live room with its guests (`GuestParty`: names, nationality, age) and its road transfers, the remarks, and Room total, Paid, Billed to company (only above 0) and Balance, from `ReservationMoney` like the property's list (before 2026-12-08 the panel showed the posted total under the Room total label, and counted a city ledger settlement as paid).
- Guest name, phone, email, the party and the guest profile link need `guests.view` at that property; without it they are left out.
- **Open reservation** and **Guest profile** sit at the top and the bottom, and open the page inside the property, where changes are made.

## Property reports

`GET /g/{group}/property-reports` (`group.property-reports`), Group › Reports › a category (Front desk, Revenue, Finance, Kitchen, Audit): the category's reports as tabs, each run for every property at once, so an owner reads and exports both lodges without switching. `category` opens the category on its first report; `report` opens one report (and its category).

- `report` picks the report (Arrivals when missing). Offered (`ReportKey::runsInGroup()`): Arrivals, Departures, In house, Checked out, Occupancy, Revenue, Daily revenue, Payments, Tax, Outstanding balance, Deposit liability, Agent payments, Meal counts, Night audit history, Housekeeping tasks, Booking changes. Left out: reports that need a filter of one property (transaction code, staff member, boat or facility), the ones that show ID numbers (Police report, Non-national guests), and the ones group mode already adds up (History & forecast, Rooms on books).
- Dates follow the report: one `date` for a report of one date, else `from` and `to` no longer than the report allows (31 or 366 days). With none, today, or this month for a report that opens on the month. A report that groups its rows (Revenue, Tax, Payments) takes `group`.
- Rows are the report's own `rows()` for each property whose role shows reports, in property order, under one heading row per property (since 2026-11-26; it was a Property column on every row), and a property's total names it in the first column; columns are each property's default visible ones (tax columns of every property). Totals come from the report's own totals: one per property, then **All properties** when every property uses one currency.
- **Property** filter (2026-11-26, owners asked for a hotel picker): `property` is one property's code, or all when missing. It runs the report for that property only, and the exports follow it. A code outside the group counts as all.
- **Paging** (2026-11-26): the screen shows 50 rows a page (`page`, `GroupPropertyReportData::PER_PAGE`), so a month of a thousand arrivals stays quick to draw; the totals always cover every row. **Export CSV** (`group.property-reports.export`) and PDF have every row and the totals.
- **Charts** (2026-11-26): Occupancy shows the room chart (`RoomStatsChart::forGroup()`, the properties added up per date or month), and Revenue the codes ranked and the total per day or month (`RevenueChart` over every property's rows; codes with the same number add up). Both need one currency, and cover every row, not the page.
- **A booking row opens the [reservation panel](#reservation-panel)** on Arrivals, Departures, In house and Checked out (their row `key` is the unit; `GroupReportRowData.reservationId`, read in one query per property), where the role may view reservations. Other reports' rows do not open.
- A property without reports permission is named ("Not included: …"); one that does not use the report's feature is named too.

## Exports

Every group page with a table has one **Export** button with **Export PDF** and **Export CSV** (`GroupExportMenu`): Forecast, Performance and each report category. Routes: `group.forecast.pdf`, `group.reports.pdf`, `group.property-reports.pdf` beside the `….export` CSV routes. Reservations uses the property list's export menu (`ReportExportMenu`) with PDF, CSV and Excel; see [Reservations](#reservations).

- Both files come from the same headings and rows (`GroupTableExport`), so they always match. The PDF opens in a new tab.
- The PDF is **landscape A4** (decided 2026-11-24: the group tables run to 12–16 columns, which portrait cannot fit). It has no property letterhead: it names the group and "All properties", the page and its dates or filters, and the time printed. Totals and all-properties rows print bold, and a grouped list prints a heading row per group; numbers align right. More than 10 columns print a size smaller.

## Code

| Part                                                                                                  | Role                                                                                   |
| ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `GroupProperties`                                                                                     | The groups a user may open, a group's properties for them, their permissions at each   |
| `EnsureGroupAccess`                                                                                   | Lets in two or more Live properties; a support session only where it may view them all |
| `GroupNavigation`                                                                                     | The group rail                                                                         |
| `GroupDashboard`, `GroupDashboardController`, `group/dashboard`                                       | The dashboard                                                                          |
| `GroupForecast`, `GroupForecastController`, `group/forecast`                                          | The forecast and its CSV                                                               |
| `GroupReservationList`, `GroupReservationExport`, `GroupReservationsController`, `group/reservations` | Every property's bookings in one list, and its export                                  |
| `GroupPropertyReports`, `GroupPropertyReportController`, `group/property-reports`                     | A property report for every property, by category                                      |
| `GroupTableExport`, `pdf/group-table.blade.php`, `GroupExportMenu`                                    | The CSV and landscape PDF of every group table                                         |
| `components/pms/group/*`                                                                              | The dashboard's headline cards and charts, and the Export menu                         |
| `app-navbar.tsx`                                                                                      | The group entries and identity                                                         |

## Tests

`tests/Feature/Group/GroupDashboardTest.php`, `GroupTimelineTest.php` and `GroupReportsTest.php`:

- who may open group mode, and when suspending a property closes it
- the menu entries
- figures per role with the totals
- support sessions: admin allowed, partner of another property refused
- sign-in lands back in group mode, not after a prefetch or the logo
- the timeline's properties by role, and its date limit
- the reports' sums and rates, left-out properties, the date limit and the CSV
- a constant query count for the dashboard, the timeline and the reports

The shared setup is `tests/Feature/Support/GroupSetup.php`.
