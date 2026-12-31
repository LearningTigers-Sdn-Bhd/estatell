# Timeline and report

> **Planned.** See [Facilities and events](01-overview.md).

## Purpose

Show facility bookings next to the rooms, on one screen, like Bookinglayer's reservation calendar. Give staff a daily list of who booked what, which is also the participant list for activities.

## Facilities section on the Timeline View

> **Built** (items 7 and 7b).

The [Timeline View](../18-front-desk/03-stay-view.md#timeline-view-screen) gets a **Facilities** section after the room rows, above the sticky **Available** footer. There is no separate facilities board.

With Cell value **Bars** (the default; see [Cell values](../18-front-desk/03-stay-view.md#cell-values)) a day with bookings shows a bar that fills its day cell, and a day with none is empty (changed 2026-12-02; until then every cell showed "{booked}/{How many}").

```
├────────────────┼────────────┼────────────┼────────────┼────────────┤
│ Activities ⌄   │            │            │            │            │
│ Night Walk     │[▌12 👤    ]│[▌5 👤     ]│[▌20 👤 Full]│            │
│ 20 people      │            │            │            │            │
│ Facilities ⌄   │            │            │            │            │
│ Riverside Hall │            │[▒2 📦 ▒▒▒]│[▌1 📦 Full]│            │
│ 1 item         │            │            │            │            │
│ BBQ pit        │[▌2 📦     ]│            │            │            │
│ 3 items        │            │            │            │            │
├────────────────┼────────────┼────────────┼────────────┼────────────┤
│ Available      │  4/12      │  1/12      │  2/12      │  6/12      │
└────────────────┴────────────┴────────────┴────────────┴────────────┘
  ▌ Confirmed bar   ▒ Tentative (hatched)   👤 booked by person   📦 booked by item
```

| Cell value   | Cell                                                                                                                                                                                                                                                                                                                               |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Bars         | A bar on a day with bookings: the most Confirmed booked at one time, with a person icon (booked by person) or an item icon (booked by item), and "Full" in the warning tone when it reaches How many. No booking names (decided 2026-12-02). A day whose bookings are all Tentative counts its Tentative bookings on a hatched bar |
| Occupancy    | The most Confirmed bookings take at one time. Blank when no one is booked                                                                                                                                                                                                                                                          |
| Availability | How many − Occupancy. 0 in the warning tone                                                                                                                                                                                                                                                                                        |

- Each bar fills its own day cell, with a small inset. Bars never join across days, because a facility booking never runs past midnight.
- Activity and facility rows never fold, in any Cell value, and show no (n) after the name: the label is the name with How many under it, as before. Their headings show no total.
- Day columns, as for rooms. Hours are in the day Sheet, so the grid does not get wider.
- Only Confirmed bookings count towards the number, the same rule as the clash check. A day whose bookings are all Tentative has a hatched, muted bar that counts them; a mixed day says "{n} tentative" in the bar title. Cancelled bookings do not show.
- Facility rows sort by `position`. The section shows the available facilities, and any other facility with a live booking in the window. The section header collapses like a room group, and shows the facility count when folded.
- The Timeline **Settings** sheet has a **Show activities & facilities** switch, on by default (moved from the Filters sheet, 2026-12-02; see [Timeline settings](../18-front-desk/03-stay-view.md#timeline-settings)). It is remembered in the browser with the other Timeline choices (`showFacilities` in `estatell:stay-view:timeline`). The switch shows only when the feature is on.
- **Available** counts rooms only.
- The server sends `facilities` (`FacilityTimelineRowData` with `bookedBy` for the icon, null when the feature is off) and `facilityCells` (`FacilityDayCellData`, only for dates with a live booking; a date with none is 0 booked). Both come from `FacilityTimeline`, a Service in this module. The Timeline only draws them, so the stay view module does not read `facility_bookings`.
- Room View is not changed.
- Planned 2026-12-01: the section splits into **Activities** and **Facilities**. See [Activities and facilities](07-activities.md#timeline-view).

## Cell menu

> **Built** 2026-12-02. Replaced the facility day peek (a Popover that listed the day's bookings).

A click on an activity or facility cell, in any Cell value, opens a menu at the cell:

```
┌──────────────────────────┐
│ Night Walk · Thu 3 Dec   │
│ + New booking            │   facilities.book, and reservations.view or events.view
│ ☰ View sessions          │   on a day with bookings; reservations.view or events.view
└──────────────────────────┘
```

- **New booking** opens [Book from the Timeline](#book-from-the-timeline) with the facility and date.
- **View sessions** opens the [day Sheet](#day-sheet). It shows only with `reservations.view` or `events.view` (`canViewSessionGuests`).
- A cell with neither action takes no click.

## Day Sheet

> **Built** 2026-12-02.

A Sheet from the right (`sm:max-w-3xl`): who is booked on one activity or facility on one date.

```
┌ Night Walk · Thu 3 Dec ───────────────────────────────────────────── ✕ ┐
│ Who is booked on each session of the day.                              │
│ Booking        Type      Pax      Phone   Stay       Remarks   Status  │
│   06:00–08:00   No one booked yet. 20 places open.                     │  ← empty: no chevron, no rows
│ ⌄ 20:00–22:00   5 of 20 people booked, 2 from rooms and 3 non-room.    │  ← open at first
│   Tan …        Room 12   👤1 🧒1   …                                    │
│   Borneo …     Non-room  👤3 🧒0   …                                    │
│ › 22:00–23:00   2 of 20 people booked, all from rooms.   👤2 🧒0       │  ← folded: its pax
│ Total                    👤6 🧒1                                        │
│ [+ New booking]                                  [Open full report]    │
└────────────────────────────────────────────────────────────────────────┘
```

- **An activity** gets one table (changed 2026-12-02; it was one table per session) with a group row for each session of the day, in time order, including sessions no one has booked. The group row shows the session's times, then (set apart by space, no middle dot) the [Session Sheet](07-activities.md#session-sheet)'s sentence, in the warning tone when it is over How many.
- A session with bookings has a chevron and starts open; a click on its group row folds it, and the folded row shows its adults and children. A session with none has a muted group row with no chevron and no rows. Folding is not remembered.
- One **Total** row sums the adults and children of the whole day.
- **A facility** has no sessions, so it gets one plain table of the day's bookings by start time, under "{n} bookings, by start time."
- The table is the Session Sheet's table (`SessionBookingsTable`, shared; the groups come from `sessionGroups()`, unit tested): the same seven columns and the Total row. The rows are the [Facility bookings report](#facility-bookings-report)'s Tentative and Confirmed rows, so the Sheet, the Session Sheet and the report never differ.
- Read only. The guide and boat pickers stay on the Activity Calendar.
- **+ New booking** (`facilities.book`) closes the Sheet and opens the Book flow. Closing or saving it brings the Sheet back, and it loads the rows again. **Open full report** (`reports.view`) opens the report for the facility's tab and the date.
- The rows load when the Sheet opens from `GET front-desk/facilities/{facility}/days/{date}` (`front-desk.facilities.day`, a list of `FacilityDaySessionData`, from `FacilityDayBookings`), with skeleton rows after 200 ms and a Try again on failure. The page props carry no guest data.
- The route needs `front-desk.view`, `reservations.view` or `events.view` (the `viewSessionGuests` gate, as for the [Session Sheet](07-activities.md#session-sheet); decided 2026-12-02), and the `facilities` middleware. Another property's facility or a date that does not exist is 404.

### Book from the Timeline

Staff with `facilities.book` see **New booking** in the [cell menu](#cell-menu) and **+ New booking** in the [day Sheet](#day-sheet). It opens a Sheet on the **For** step.

```
┌ Book BBQ pit ──────────────────────────┐
│ Tue 20 Oct. Who is the booking for?    │
│ For   [● Reservation] [○ Event]        │
│ Reservation                            │
│ [ lee                              ⌄ ] │
│   Lee Wei · ES-2041                    │
│   Deluxe · 101 · 18–21 Oct             │
│                       [Cancel] [Next]  │
└────────────────────────────────────────┘
```

| For         | How staff pick                                                                                                                                                                               | Needs                            |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| Reservation | Search by booker name, reference or room (2 letters or more, up to 5). Only reservations with a Confirmed or In-house unit                                                                   | `reservations.view`              |
| Event       | A list of the Tentative and Confirmed events on the date. **+ New event** (`events.manage`) opens the [New event page](03-events-and-event-folios.md#new-event-page) with `?date=&facility=` | `events.view`                    |
| Walk-in     | Guest name and phone. Saving the booking makes a non-room reservation for them ([Walk-in](04-facility-bookings.md#walk-in), since 2026-12-17)                                                | `events.manage`, `guests.manage` |

A choice the user lacks the permission for does not show.

When a day tour runs on the facility, **What to book** shows above For: One activity or Day tour. Day tour opens the Book tour Sheet instead of the Book activity or facility Sheet ([day packages](../09-packages/05-day-packages.md#from-the-activity-calendar-and-the-timeline), since 2026-12-31).

The Activity Calendar's [Session Sheet](07-activities.md#session-sheet) opens the same flow with the session filled in too. Its header **+ Book** opens it with no facility: the Sheet is titled "Book activity" and staff pick the activity in the Book Sheet.

**Next** swaps the Sheet for the [Book activity or facility](04-facility-bookings.md#book-activity-or-facility-sheet) Sheet with the facility, date and owner filled in. A **For** row names the owner, and **Change** goes back to the For step. Book saves through `facility-bookings.store`, which checks again, and the Timeline reloads with the new cell.

**Decided:** **+ New third-party folio…** is not offered from the Timeline. The Sheet's Charge to options come from one request when the reservation is picked, and a new folio would need them again. Staff make a third-party folio on the reservation's Activities & facilities tab.

The For step reads `FacilityOwnerSearch` (a Service in this module) through `FacilityOwnerController`. See [Routes](04-facility-bookings.md#routes).

## Facility bookings report

**Built 2026-11-23.** A report under **Reports › Front desk**, named **Activities & facilities** in the sidebar, the page and the PDF since 2026-12-01 (the key and URL stay `facility-bookings`). Shown only while the `Facilities` feature is on. Columns follow the [column layouts](../22-reports/01-core-reports.md#column-layouts-per-property).

```
Activities & facilities   Date [ 14–15 Oct 2026 ▾ ]  Facility [ All facilities ▾ ]  Status [ Tentative, Confirmed ▾ ]  [Export]
───────────────────────────────────────────────────────────────────────────────────────────────────────────────
Night Walk · 15 Oct · 20:00–22:00
Date         Time          Facility     Guest / event          Room / no.      Qty   Status
15 Oct 2026  20:00–22:00   Night Walk   Tan Mei Ling           12               2    Confirmed
15 Oct 2026  20:00–22:00   Night Walk   Borneo Trails group    BSAA-26900012   15    Tentative
                                                                         17 / 20 people
```

| Key        | Label           | Default visible |
| ---------- | --------------- | --------------- |
| `date`     | Date            | ✓               |
| `time`     | Time            | ✓               |
| `facility` | Facility        | ✓               |
| `guide`    | Guide           | ✓               |
| `boatman`  | Boatman         | ✓               |
| `boat`     | Boat            | ✓               |
| `owner`    | Guest / event   | ✓               |
| `party`    | Guests          | ✓               |
| `ref`      | Room / no.      | ✓               |
| `quantity` | Qty             | ✓               |
| `status`   | Status          | ✓               |
| `dietary`  | Dietary remarks | ✓               |
| `phone`    | Phone           | ✓               |
| `folio`    | Charge to       |                 |
| `amount`   | Amount          |                 |
| `notes`    | Notes           |                 |

- **Date** is a column too, because the spreadsheet is flat (sections do not export).
- **Guide**, **Boatman** and **Boat** (added 2026-12-17, asked by Tanini): the crew picked for the booking's session on the [Activity Calendar](07-activities.md#session-sheet), blank when none is picked. The section heading still names them too, but the spreadsheet has no headings, so the columns carry them. Shown only when the property has an activity that needs a guide or a boat (`ReportColumn::activityCrew`). A saved layout gets them too.
- **Guests** (added 2026-11-26, for the guides): everyone named in the reservation's live rooms, primary guests first, with the nationality code and the age on the booking date, and the people not named yet: "Hannah Müller (DE, 34) · Mia Müller (DE, 7) · +1 not named" (`GuestParty`, shared with the Transfer manifest). An event has none. **Phone** is now shown by default too, so the guide can call the booker.
- **Dietary remarks** (added 2026-11-25) is the reservation's [dietary remark](../12-reservations/16-remarks.md), shown by default so the guide sees it on the list. An event has none.
- **Guest / event**: the event name, or the reservation's booker. **Room / no.**: the event number, or the first-night rooms of the reservation's live units ("12, 14"), or its reference when no room is set. **Phone**: the event payer's (guest, else company contact), or the booker's. **Amount**: the price before tax (unit price × rate basis quantity), blank when charged by hand.
- **Filters**: a date range (up to 31 days; Today, Tomorrow, Next 7 days, This week, Next week), facilities and statuses (both multi-select). Since 2026-12-01 the facilities are picked in the [activity and facility filter field](07-activities.md#facility-bookings-report) on its own row. In the URL they are comma lists: `?facilities=3,5&statuses=tentative,confirmed`. No statuses means Tentative and Confirmed; Cancelled shows only when picked. Unknown values are dropped.
- **Order**: date, facility (settings order), start time. The rows keep this order, so the headers do not sort.
- **Sections**: one for each facility, date and time (this covers sessions and facilities without sessions). The subtotal is the quantity of the Tentative and Confirmed bookings against the capacity ("17 / 20 people", "1 / 1 item"), in warning colour when over. A picked Cancelled booking shows but does not count.
- **Tabs** (added 2026-12-01): **All**, **Activities** and **Facilities** tab links, shown only when the property has both kinds. See [Activities and facilities](07-activities.md#facility-bookings-report).
- **Booked on** (added 2026-12-17): All, Room bookings or Non-room, on the filter row (`?owner=`). See [Booked on switch](07-activities.md#booked-on-switch).
- `ReportKey::FacilityBookings` (`facility-bookings`, Landscape, icon `tent`), `FacilityBookingsReport`, `FacilityBookingRow`, `reports.facility-bookings`. The PDF and the spreadsheet use the standard export routes.

## Report changes

**Built 2026-11-23.** Event folios have no reservation. The finance reports show the event in its place:

| Report                                 | For an event folio                                                                                           |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Payments, Folio ledger                 | The event number in the Reservation column, and the folio payer.                                             |
| Deposit liability, Outstanding balance | The event number, the folio payer, the event status, and `starts_on` and `ends_on` as Arrival and Departure. |
| Tax                                    | No change. It does not show the reservation.                                                                 |

- **Deposit liability** lists every folio in credit on the date, so an event deposit shows there until charges use it up, the same as a reservation deposit.
