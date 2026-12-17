# Manifests

Two exports, one per mode. Neither is a page: staff export them from their board. Each has a key in the [core reports](../22-reports/01-core-reports.md) registry with no page and no Reports menu entry (`listedInReportsMenu()` false), so the shared column layout (`ReportLayoutResolver`), PDF (`ReportPdf`) and spreadsheet (`ReportSpreadsheet`) serve it, as `ReportKey::HousekeepingTasks` does for Housekeeping.

| Report            | `ReportKey`        | Exported from                                                   | Source                                     | Dates                                         | Orientation          |
| ----------------- | ------------------ | --------------------------------------------------------------- | ------------------------------------------ | --------------------------------------------- | -------------------- |
| Boat Manifest     | `BoatManifest`     | [Boat Trips board](08-boat-trips-board.md#export-boat-manifest) | `BoatManifest` over boat legs              | One date                                      | Always A4 landscape  |
| Transfer Manifest | `TransferManifest` | [Transfers page](09-transfers-page.md)                          | `TransferRunSheet::query()` over road legs | One date, or up to 31 from the Transfers page | Landscape by default |

The export routes return 404 while their mode is off (`ReportKey::transportMode()`, `EnsureReportIsAvailable`).

## Boat Manifest

One list per boat for the jetty and the boat crew: who travels on each sailing of a date, with head counts. The front desk also sees the charter and own-boat legs and the boat jobs of the day.

- There is no `reports.boat-manifest` page. Its old URL is a 404.
- The rows are not paged and keep their order: sailing time, then sailing id; then Charter, then Own, each by unit time; then jobs by time. Each Charter and Own row's time is the unit's `arrival_time` (In) or `departure_time` (Out).
- **Direction:** Boat in, Boat out, Both, from the board's tab. **Both** (`direction=both` or none, `ReportFilters::$bothDirections`) lists every sailing of the date in time order (08:00 out, 09:00 in, 14:30 out…), and each section title starts with "Boat out · " or "Boat in · ".

### Rows

One row per boat leg: Confirmed, CheckedIn and CheckedOut units whose leg is on the chosen date and direction. The row key is the leg id.

**Boat not set.** An overnight unit that arrives (Boat in, Confirmed) or leaves (Boat out, Confirmed or CheckedIn) on the date with no boat leg in that direction gets a row too, in a last section **Boat not set: follow up** (warning tone, printed by default), so the desk can call the guest or the agent. Its Departure reads "Not set · 15:00" (the unit's expected time). Its row key is negative (`BoatManifestRow::notSetKey()`), so it never meets a leg id.

| Column         | Key           | Default visible | Content                                                                                        |
| -------------- | ------------- | --------------- | ---------------------------------------------------------------------------------------------- |
| Departure      | `departure`   | Yes             | "09:00 Kuala Besut jetty → 09:45", or "Charter 10:30", "Own 11:30"                             |
| Room           | `unit`        | Yes             | Room number or bed (first night for Boat in, last night for Boat out), else the room type      |
| Lead guest     | `lead_guest`  | Yes             | The unit's lead guest (the same rule as Arrivals), else the reservation's booker               |
| Booking source | `agent`       | Yes             | The reservation's company, else "Direct booking" (direct and walk-in), else the source (Agoda) |
| Phone          | `phone`       | Yes             | The lead guest's phone                                                                         |
| Adults         | `adults`      | Yes             |                                                                                                |
| Children       | `children`    | Yes             |                                                                                                |
| Total          | `total`       | Yes             | Adults + children                                                                              |
| Boat           | `boat`        | Yes             | The sailing's boat, or "Own boat", "Charter"                                                   |
| Crew           | `crew`        | Yes             | The sailing's crew, the person in charge first: "Din (in charge), Razak"                       |
| Tick           | `tick`        | Yes             | The Arrived or Left tick ([Tick](#tick)); "Yes" in the spreadsheet                             |
| Reservation    | `reservation` | No              | Reservation number                                                                             |
| Note           | `note`        | No              | The leg note                                                                                   |

- **Lead guest only.** The Boat Manifest never lists every guest and never shows identity numbers.
- Each sailing has a subtotal row: "14 / 20 seats" (or "14" with no limit), with the sailing's seats ([Seats](07-runs.md#seats)). Over the limit uses the warning tone.
- The total row sums adults, children and total for the whole date and direction.

### Boats and crew

Each section is one [sailing](07-runs.md): one boat on one date. A departure that runs two boats on a date has two sections, each with its own boat, crew and rows.

- The section title reads "Boat in · 09:00 Kuala Besut jetty → 09:45 · MV Sand Bay 2 · Din (in charge), Razak". A changed time adds "(changed)". With no boat or crew set, the title ends after the times.
- A cancelled sailing is left out. A sailing with guests cannot be cancelled ([Cancel](07-runs.md#cancel)).
- The section labels come from `SailingLabels` (`app/Services/Boats/`), so the board, the PDF and the spreadsheet name them the same way.

### Boat jobs

[Jobs](07-runs.md#jobs) come in a group **Boat jobs**, after Own boat and before Boat not set. On the PDF they have their own columns: Time, Job, Boat, Crew, Note and Done. The spreadsheet adds one row per job after the guest rows: "Boat job · 16:00" in Departure, the job in Lead guest, then Boat, Crew, Note and Done ("Yes" in Tick). They add nothing to the totals. Boat in and Boat out exports, and exports of ticked rows, leave them out.

### Tick

Staff tick a row when its guests have arrived (Boat in) or left (Boat out). The tick is the leg's `ticked_at` and `ticked_by`.

- `boats.trips.set-tick` runs `SetBoatTripTick`. On the board it is a **Mark arrived** or **Mark left** button with a confirm, and **Undo** once ticked ([Layout](08-boat-trips-board.md#layout)).
- The tick records who and when, and logs `reservation.boat_trip_ticked` on the reservation. It does **not** check the guest in or out. A repeated click changes nothing and logs nothing.
- `SetTransportLeg` and `MoveBoatTrips` clear the tick when the leg moves to another departure, sailing or charge type. A note change keeps it.
- A row with no leg (Boat not set) has no tick. A printed empty departure has an empty box to tick by hand.

### PDF

`HasPrintView`: its own sheet (`pdf/boat-manifest.blade.php`), as Sand Bay's manifest. Always A4 landscape, whatever the saved layout says (`printOrientation()`). No letterhead.

- The header is "{PROPERTY} MANIFEST" and the date.
- One block per sailing, in time order, both directions by default. Red for Boat out, green for Boat in: the time ("0800"), the jetty, then No, Guest, Booking source, PAX, BOAT, Crew (the person in charge red, assistants blue) and Tick, and a "4 PAX" subtotal.
- A sailing that carries nobody prints with its boat and crew and a "-" row, so the crew still has a sheet.
- Charter, then Own boat, come next, with the first departure's jetty. When one has no legs that date, it still prints as one empty grey block (band "IN OR OUT", jetty "-"), so the sheet matches the board. Boat in and Boat out exports leave them out. Then a grey **Boat jobs** block. An amber **Boat not set** block comes last.
- A block never splits across pages (`page-break-inside: avoid`). There is no page break between departures, so a normal day fits on one page.
- Ticking rows on the board prints only the blocks of those rows.
- The saved column layout does not change the sheet. It changes Excel and CSV only.

## Transfer Manifest

The run sheet for the drivers, as a file. It uses the shared `pdf/report.blade.php` with the letterhead, and the saved columns change the PDF, Excel and CSV.

- **Rows** are the Transfers page's road legs: by date, then pick-up time, then id. The browser sends only the dates (`date`, and `to` for a range of at most 31 days; `transfers.pdf` and `transfers.spreadsheet` only) and row keys; the server reads the rows again. With row keys (the picked rows, or the shown rows while the page has a [filter or sort](09-transfers-page.md#filters-and-sort)), the rows keep the order of the keys.
- **Activity trips** ([Activity trips](12-activity-trips.md#manifest)): one row per booking, key `activity-{booking id}`, with Direction and Type "Activity" and the activity as Route. They sort with the legs by date and pick-up time.
- **Sections:** one per vehicle and driver, in the order of their first row, titled "Van 1 · SA 1234 B · Ali" ("Vehicle not set" or "Driver not set" for a missing half). Legs with neither come last in **Vehicle and driver not set** (warning tone). Each subtotal reads "2 transfers · 7 pax". Over more than one date, each date has its own sections and their titles start with the date ("Tue 24 Nov · Van 1 · SA 1234 B · Ali"). The PDF prints each section as its own table; the spreadsheet is flat.
- The total row sums adults, children, pax and bags.
- **Emergency phones:** the PDF prints "In an emergency, call: Duty manager +60 12 111 2222 · Emergency 999" under the title, from the duty manager and emergency phones in the hotel information settings (`HasNote`). Nothing prints when neither is set. No guest emergency contact is stored.
- **Guests:** Lead guest and Phone are the unit's primary guest, else its first guest, else the booker. **Guests** (`party`) is everyone named in the room, primary first, with the nationality code and the age on the date: "Hannah Müller (DE, 34) · Tom Lee (GB) · +1 not named" (`GuestParty`). All three are empty for a user without `guests.view`.

| Column          | Key           | Default visible | Content                                                                |
| --------------- | ------------- | --------------- | ---------------------------------------------------------------------- |
| Pick-up         | `pickup`      | Yes             | "10:30"                                                                |
| Direction       | `direction`   | Yes             | Transfer in, Transfer out                                              |
| Part            | `part`        | Yes             | "1 of 2" on a transfer in parts, else empty                            |
| Route           | `route`       | Yes             | The route name                                                         |
| Place           | `place`       | Yes             | Where the guest is picked up (In) or dropped (Out)                     |
| Handover        | `handover`    | Yes             | Where this part meets the one before                                   |
| Room            | `unit`        | Yes             | Room number or bed (first night for In, last night for Out), else type |
| Lead guest      | `lead_guest`  | Yes             | See Guests above                                                       |
| Phone           | `phone`       | Yes             | The lead guest's phone                                                 |
| Guests          | `party`       | Yes             | Everyone in the room, with nationality and age                         |
| Adults          | `adults`      | No              |                                                                        |
| Children        | `children`    | No              |                                                                        |
| Pax             | `total`       | Yes             | Adults + children                                                      |
| Bags            | `bags`        | Yes             | The bags set on the leg, empty when not set                            |
| Flight          | `flight`      | Yes             | The flight number                                                      |
| Type            | `mode`        | Yes             | Shared, Private vehicle, In package                                    |
| Vehicle         | `vehicle`     | Yes             | "Van 1 · SA 1234 B"                                                    |
| Driver          | `driver`      | Yes             | "Ah Seng (Kinabatangan Tours)" for a subcontractor                     |
| Reservation no. | `reservation` | Yes             | Reservation number                                                     |
| Note            | `note`        | Yes             | The leg note                                                           |

`TransferExportController` (`transfers.pdf`, `transfers.spreadsheet`) calls the shared services behind `transfers` and `reservations.view`, so front desk staff need no `reports.view`. The spreadsheet needs `format` (`csv` or `xlsx`). A leg id of another property in `rowKeys` is dropped. The shared `reports.transfer-manifest` export routes also work, behind `reports.view`.

## Permissions

Export needs `reservations.view` through each board's routes. Columns need `settings.manage`.
