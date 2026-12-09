# History & forecast

## Purpose

One row for each date, past and future, with rooms, pax and money: Tanini's eZee "Monthly statistics" (requirement 7.3). Past dates show what happened; today and later dates show what the bookings on hand will bring.

**Status: built** (2026-11-22).

## Report

`ReportKey::HistoryForecast` (`history-forecast`), Reports › Revenue, Landscape, up to 366 days. With no dates in the URL it opens on the whole month of the business date (`ReportKey::opensOnMonth()`). Quick dates: This month, Last month, Next 7 days, This week, Next week, Next 3 months, Next 6 months, Next 12 months (today to the end of the last whole month), This year. The group view by month is [Group › Forecast](../03-staff/05-group-mode.md#forecast).

A chart of the range sits above the table, with the forecast days lighter. See [Report charts](06-report-charts.md).

| Column                 | Key                 | Actual (closed date)                                       | Today and Forecast                                              |
| ---------------------- | ------------------- | ---------------------------------------------------------- | --------------------------------------------------------------- |
| Date                   | `date`              | The date                                                   | The date                                                        |
| Basis                  | `basis`             | Actual                                                     | Today (the open business date) or Forecast                      |
| Available              | `available`         | `daily_statistics` rooms + beds available                  | Active rooms and beds no open block takes (`RoomSupply`)        |
| Occupied               | `sold`              | `daily_statistics` rooms + beds sold                       | Overnight nights of the units that hold inventory               |
| Arrivals               | `arrivals`          | `daily_statistics.arrivals` (units checked in)             | Units that hold inventory and arrive on the date (day use too)  |
| Complimentary          | `complimentary`     | Nights on a complimentary plan of the units that stayed    | Nights on a complimentary plan of the units that hold inventory |
| House use              | `house_use`         | Rooms and beds in an Owner use block                       | Same, open blocks only                                          |
| Private room %         | `private_occupancy` | Private rooms sold ÷ private rooms available               | Same                                                            |
| Shared dorm %          | `dorm_occupancy`    | Dorm beds sold ÷ dorm beds available                       | Same                                                            |
| Occupancy %            | `occupancy`         | Occupied ÷ available                                       | Same                                                            |
| ADR                    | `adr`               | Room revenue ÷ (occupied − complimentary)                  | Same                                                            |
| RevPAR                 | `revpar`            | Room revenue ÷ available                                   | Same                                                            |
| Pax                    | `pax`               | `daily_statistics.in_house_guests`                         | Adults + children of the booked nights                          |
| Room revenue           | `room_charges`      | Room revenue posted on the date, net of its discounts      | Posted so far + `ChargeForecast` room                           |
| F&B revenue            | `food_revenue`      | Food and beverage codes posted, net of their discounts     | Posted so far + `ChargeForecast` food                           |
| Other revenue          | `other_revenue`     | Extra charges − F&B revenue (day use too)                  | Same                                                            |
| Extra charges (hidden) | `extra_charges`     | Every other charge and adjustment posted (day use too)     | Posted so far + inclusions, day use and scheduled add-ons       |
| Tax                    | `tax`               | Tax lines posted                                           | Posted so far + forecast tax                                    |
| Receipts (hidden)      | `receipts`          | Payment lines shown positive, refunds net, City ledger out | Today: posted so far. Forecast: "—"                             |
| Departures             | `departures`        | `daily_statistics.departures` (units checked out)          | Units that hold inventory and depart on the date (day use too)  |
| Day use                | `day_use`           | `daily_statistics.day_use_sold`                            | Day use units that hold inventory                               |
| No-show                | `no_shows`          | `daily_statistics.no_shows`                                | Today: marked so far. Forecast: "—"                             |
| Out of order           | `out_of_order`      | Rooms and beds in any other block                          | Same, open blocks only                                          |

- **Two sections** (client request, 2026-12-09). **Actual** holds the closed dates; **Today and forecast** holds the open date and later, because the open date can still change. Each has its total row, then the **Grand total**. A range with only one section has one Total. The rows keep date order, unpaged, and the headers do not sort.
- **Exports.** The PDF prints both sections in one table (`ReportKey::joinsSections()`), at most 7pt with wrapped headings when it has more than 14 columns, so a full month fits A4 landscape. The spreadsheet has the total under each section, an empty row between them and the grand total last.
- **House use and Out of order** (decided 2026-12-09). House use is a room block with the reason Owner use. Out of order is every other reason. Both are off sale, so they are not in Available, Occupancy or ADR. On today and later dates, Available + House use + Out of order is every active room and bed. On a closed date a block that ended early counts up to the night before the day it ended, and a room archived since is left out (`BlockedUnitCounts`).
- **Private room % and Shared dorm %** (client request, 2026-12-09). Private is a room type sold by room, dorm is one sold by bed. Occupancy % stays the two together, one unit for each room and each bed. The two columns show only when the property has both kinds of room type, archived ones included. A date with none on sale shows "—". The totals are worked out again from the sums.
- **Saved layouts.** The columns added on 2026-12-09 stay hidden in a layout saved before them (`ReportColumn::joinsSavedLayouts`).
- **F&B revenue is folio revenue.** A POS sale charged to a room counts. A POS sale paid at the till is not on a folio, so it is not in this report.
- **Complimentary.** A rate plan has `is_complimentary` (Settings › Rate plans › Details). Its nights count as sold for occupancy and stay out of ADR. Tanini's report had the column; estatell had no such concept before.
- **No Expense column.** estatell has no expense ledger. Add it if Tanini needs it.
- **Forecast charges** are quoted by `NightChargeQuote` and `DayUseChargeQuote`, the classes the night audit posts with and the folio shows as Scheduled rows, at today's prices and taxes. A night already on a folio (`night:{id}`) is never quoted again. A charge whose tax needs a nationality the guest lacks adds no tax.
- A closed date with no `daily_statistics` row (before go-live) is left out, as on Occupancy. Migrated lines and the Opening balance code are left out, as in every revenue figure (`DailyRevenueQuery::ledgerLinesBetween()`).
- **Totals.** Every count and amount is summed; occupancy, ADR and RevPAR are worked out again from the sums. A forecast date adds no receipts.
- **Queries.** A fixed number, whatever the range or the bookings (tested with lazy loading prevented).

## Code

| Part                                                          | Role                                                                                |
| ------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `HistoryForecastReport`                                       | Builds the actual rows and the forward rows, the sections and the totals.           |
| `BookedNightCounts`                                           | Sold, complimentary and pax of each date in one query, for the statuses given.      |
| `BookedMovementCounts`                                        | Arrivals, departures and day use the bookings on hand bring on each date.           |
| `BlockedUnitCounts`                                           | House use and out of order units on each date.                                      |
| `RoomSupply`                                                  | Rooms and beds on sale on each date (shared with Rooms on books).                   |
| `ChargeForecast`                                              | Room, extra, food and tax of the unposted nights, day use and add-ons of each date. |
| `DailyRevenueQuery::foodRevenueBetween()`                     | F&B revenue of each date.                                                           |
| `DailyRevenueQuery::receiptsBetween()`                        | Receipts of each date.                                                              |
| `ForecastBasis`                                               | Actual, Today, Forecast (badge).                                                    |
| `HistoryForecastReportController`, `reports/history-forecast` | The page, on `ReportScreen`.                                                        |

## Open

- A segment breakdown (revenue or occupancy by market segment over time) is kept in view until Tanini has segment data.
