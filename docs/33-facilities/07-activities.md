# Activities and facilities

> **Planned** 2026-12-01. The Activity Calendar and Needs guide / Needs boat were added the same day, replacing the Front desk › Activities run sheet. Build items are in [checklist.md](../checklist.md#33-facilities).

## Purpose

Settings › Facilities mixes two kinds of things. Halls, a BBQ pit, an onsen and kayaks are places and equipment. A River Safari and a Night Walk are tours that guests join, with a guide and often a boat. Bookinglayer, which our clients know, keeps them apart too: **Activities** for tours, **Items** for things to rent.

This change gives activities their own Settings page and keeps the booking engine shared. The run sheet becomes the **Activity Calendar**, a week board of sessions like Bookinglayer's Activities Calendar.

## Decided

| #   | Decision                                                                                                                                                                                                                                          |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | One table. `facilities` gets a `kind` column (Activity or Facility). Bookings, sessions, the clash check, posting, events, the Timeline and the report keep using `facility_id`. No `activities` table.                                           |
| 2   | `kind` does not come from Booked by. A Public onsen is booked by Person but is a facility. A private boat tour can be booked by Item but is an activity. Staff set the kind by the page they add it on.                                           |
| 3   | The word stays **Facility** for halls and equipment. We do not use Bookinglayer's "Items", because Charge items and Booked by Item already use that word.                                                                                         |
| 4   | Guides and boats stay (Tanini 4.4) and move to Settings › Activities. Facilities never show them. This replaces decision 1 of [Guides and boats](06-guides-and-boats.md#decided) on where they live; they stay apart from Transportation's lists. |
| 5   | The `Facilities` feature turns on both pages. No new feature flag.                                                                                                                                                                                |
| 6   | The Activity Calendar shows only when the property has an activity (available or not). A property with none, like Sand Bay today, never sees an empty page.                                                                                       |
| 7   | The reservation's **Activity** tab (the audit log) becomes **Activity logs**, so it is not confused with booked activities (decided by the owner on 2026-12-01).                                                                                  |
| 8   | Each activity says whether it needs a guide and whether it needs a boat. The guide and boat picks, and the missing-crew warnings, follow these settings, not whether the property has guides or boats (decided by the owner on 2026-12-01).       |
| 9   | Front desk › Activities becomes the **Activity Calendar** in the Overview group, after Room View. It keeps its URL and route name. Week is the default view; Day keeps the run sheet table for printing and morning crew picks.                   |

## Data model

```
facilities   + kind (FacilityKind) not null
             + needs_guide boolean not null default false
             + needs_boat  boolean not null default false
```

- `FacilityKind`: Activity ("Activity"), Facility ("Facility"). `label()`, `options()`.
- The migration fills `kind` from `booked_by`: Person → Activity, Item → Facility. Staff then move the few that are wrong (see [Move between pages](#move-between-pages)). For Sand Bay that is Public onsen and Public sauna.
- A facility created without a kind gets one by the same rule (`FacilityKind::forBookedBy`). The Activities and Facilities settings pages always send the kind.
- `needs_guide` and `needs_boat` only mean something on an activity. The migration sets each to true on an activity that has ever had a guide (or a boat) in `facility_slot_crews`. Every other row starts false.
- Model scopes `activities()` and `facilities()`. The name stays unique per property across both kinds, because each one owns a charge item with that name.

## Settings sidebar

```
Property
  …
  Transportation
  Facilities        ← halls, rooms and equipment
  Activities        ← tours, with Guides and Boats tabs
  AI assistant
```

Both need `settings.manage` and the `Facilities` feature. Activities uses icon `map` (to verify in the icon set before building).

## Settings › Facilities

```
Facilities                                              [+ Add facility]
Halls, rooms and equipment guests can book.

 Available  Name           Booked by  How many   Rate (MYR)
 [●  ]      BBQ pit        Item       10 items    10.00 per hour      ↑ ↓ Edit
 [●  ]      Meeting Room   Item        5 items    60.00 per hour      ↑ ↓ Edit
 [●  ]      Public onsen   Person     25 people   60.00 per person    ↑ ↓ Edit
 [●  ]      Hall           Item        2 items  1,500.00 per day      ↑ ↓ Edit
```

- Lists `kind = facility` only. No Guides or Boats tabs.
- Add facility saves `kind = facility`. The Sheet is unchanged.
- The facility page (Details, Sessions) is unchanged.

## Settings › Activities

```
Activities                                              [+ Add activity]
Tours and trips guests join, with their guides and boats.

 [Activities]  [Guides]  [Boats]

 Available  Name           Booked by  How many   Rate (MYR)          Sessions
 [●  ]      River Safari   Person     12 people   180.00 per person  06:00, 16:00   ↑ ↓ Edit
 [●  ]      Night Walk     Person     20 people    80.00 per person  20:00          ↑ ↓ Edit
```

- Lists `kind = activity` only. A **Sessions** column lists the start times, or "Any time" when there are none. Past three times, the rest fold into a **+N** badge whose tooltip lists them, like the room type pills on Rate plans.
- **Add activity** is the Add facility Sheet with the title, button and placeholder changed (e.g. River Safari), Booked by set to Person, and `kind = activity`.
- The activity page is the facility page under `settings/activities/{facility}`, with Details and Sessions tabs. The Private price works as today.
- The activity Sheet and the Details tab get two switches after Booked by: **Needs a guide** ("Warn on the calendar when a booked session has no guide.") and **Needs a boat** (the same for a boat). The facility Sheet never shows them, and `CreateFacility` and `UpdateFacility` ignore them for a facility.
- ↑ ↓ orders activities among themselves. `position` stays one sequence per property, so `ReorderFacilities` takes the ids of one kind and keeps the other kind's order.
- Both pages share `FacilityController` and `FacilitySessionController` and the `settings/facilities/*` pages. Each route carries the page's kind as the `kind` route default; the pages pick their words and routes from `kind` (`facility-kind.ts`).
- A name must be free across both kinds, so the error reads "Another activity or facility already uses this name."
- The charge item page sends an activity's charge item to its activity page.
- The Guides and Boats tabs are the ones in [Guides and boats](06-guides-and-boats.md#settings), moved here unchanged.

## Move between pages

The facility page header gets a ⋯ menu with **Move to Activities** (on a facility) or **Move to Facilities** (on an activity).

- `ChangeFacilityKind` changes `kind`, puts the row at the end of its new list and logs `facility.kind_changed` (from, to). There is no confirm, because nothing is lost.
- Refused with `has_live_bookings` while the facility has a Tentative or Confirmed booking today or later: "Cancel or move its bookings first." Past bookings do not block.
- Moving an activity to Facilities keeps its `facility_slot_crews` rows and its Needs guide and Needs boat values. The calendar no longer shows them; moving it back brings them back.
- After the move, the page opens under its new Settings page, with the toast "{name} moved to Facilities."
- The live-bookings check is `FacilityUpcomingBookings`, shared with the Booked by guard of `UpdateFacility`.

## Activity Calendar

Front desk › Overview › **Activity Calendar** (`activities.index`, icon `calendar-range` from lucide, added to the icon map in `lib/navigation.ts`). It replaces the Front desk › Activities run sheet and moves from the Rooms group to Overview, after Room View. The nav item shows only when the property has an activity ([Decided 6](#decided)).

### Week view

```
Activity Calendar                         [Day | Week]   [‹] [30 Nov – 6 Dec] [›]
Activity sessions of the week. Click a session to see who is going.

        Mon 30               Tue 1                Wed 2        …   Sun 6
06:00 ┌──────────────────┐ ┌──────────────────┐ ┌──────────────────┐
      │River Safari      │ │River Safari      │ │River Safari      │
      │06:00–08:00       │ │06:00–08:00       │ │06:00–08:00       │
      │11 / 12 people    │ │0 / 12 people     │ │4 / 12 people     │
      │Jamil · Kingfisher│ │                  │ │⚠ No boat         │
      └──────────────────┘ └──────────────────┘ └──────────────────┘
09:00 ┌──────────────────┐ ┌──────────────────┐
      │Bilit Ox-Bow Lake │ │Bilit Ox-Bow Lake │
      │0 / 99 people     │ │0 / 99 people     │
      ├──────────────────┤ ├──────────────────┤
      │Night Walk        │ │Night Walk        │
      │4 / 20 people     │ │0 / 20 people     │
      │⚠ No guide        │ │                  │
      └──────────────────┘ └──────────────────┘
```

- **Days**: seven columns, Monday to Sunday. `?date=` is any day of the week; the page shows the week that holds it. ‹ and › move one week. The date picker picks any day. Today's column header is marked.
- **Rows**: one row per start time that has a session or an other-time booking in the week, in time order. Hours with nothing are left out, so a gap between 11:00 and 16:00 takes no space.
- **Cards**: sessions that start at the same time in one day **stack** in the cell, full width, in facility order. A card never shrinks to share the width, so names stay readable. The row is as tall as its fullest cell.
- **A card** shows the activity, the times, **booked / How many** with the unit, the guide and boat names when set, and the warnings below. The booked count is in `warning` when over How many; "Full" shows when it is exactly How many.
- **Other time**: a Tentative or Confirmed booking at a time that is no session gets its own card with the outline badge "Other time", as in the Day view.
- **Warnings** show only when the session has a Tentative or Confirmed booking: "⚠ No guide" when the activity needs a guide and none is set, "⚠ No boat" the same for a boat, and "Boat seats 10" when the boat has fewer seats than the people booked. An empty session never warns.
- **Unavailable activities** do not show their sessions. Their live bookings still show as cards, so nothing booked is hidden.
- Clicking a card opens the [Session Sheet](#session-sheet). The card is a button with an accessible name such as "River Safari, Mon 30 Nov 06:00, 11 of 12 people".
- Empty week: "No activity sessions this week. Add sessions in Settings › Activities, or book one for a guest."
- Mobile (below `md`): the week becomes a list of days, each with its cards, because seven columns do not fit.

### Day view

```
Activity Calendar                         [Day | Week]   [‹] [01 Dec 2026] [›]

 Time         Activity       Booked           Guide        Boat
 06:00–08:00  River Safari   11 / 12 people   [Jamil ▾]    [Kingfisher ▾]   ☰
 16:00–18:00  River Safari    0 / 12 people   [Not set ▾]  [Not set ▾]      ☰
 20:00–22:00  Night Walk      4 / 20 people   [Rosli ▾]    —                ☰
              Other time
 09:00–10:00  Bilit Ox-Bow    0 / 99 people   —            —                ☰
```

- The run sheet table from [Guides and boats](06-guides-and-boats.md#activities-run-sheet), by `kind = activity` in place of `booked_by = Person`. An Item activity (a private boat per boat) now shows too, with "items" in Booked.
- The **Guide** Select shows only on an activity that needs a guide; other rows show "—", or the guide's name when one was picked before Needs a guide was turned off. The same for **Boat**. A column hides when no session of the day needs it or has a pick.
- `AssignFacilitySlotCrew` refuses a facility as `no_slot`.
- Built 2026-12-01 (`feat(facilities): build the run sheet from activities`). Until the week view, the page keeps the title Activities in the Rooms group, and ☰ still opens the Facility bookings report.
- ☰ opens the [Session Sheet](#session-sheet) in place of the Facility bookings report.
- Empty state: "No activity sessions on this day. Add sessions in Settings › Activities, or book one for a guest."
- `?view=day` picks Day; no value is Week. Switching keeps the date.

### Session Sheet

A Sheet from the right, opened from a week card or the day ☰. It is the participant list of one session.

```
┌ River Safari · Mon 30 Nov · 06:00–08:00 ─────────────────── ✕ ┐
│ 11 / 12 people  ·  8 from rooms  ·  3 non-room                │
│ Guide [Jamil ▾]    Boat [Kingfisher · 10 seats ▾]             │
│                                                               │
│ Guest / event         Room / no.      Qty  Status     Dietary │
│ Tan Mei Ling          12               2   Confirmed  —       │
│ Lee Wei               7                6   Confirmed  No pork │
│ Borneo Trails group   BSAA-26900012    3   Tentative  —       │
│                                                               │
│ [+ Book]                         [Print]  [Open full report]  │
└───────────────────────────────────────────────────────────────┘
```

- **Rows** are the [Facility bookings report](05-timeline-and-report.md#facility-bookings-report) rows for this facility, date and times, Tentative and Confirmed, with the columns Guest / event, Room / no., Qty, Status, Dietary remarks and Phone. A row links to its reservation or event.
- **The split**: "from rooms" sums the quantities booked on a reservation; "non-room" sums those booked on an event (the "All non-room reservations" list). A part that is 0 is left out.
- **Guide** and **Boat** are the run sheet Selects, shown only when the activity needs them, saving with `AssignFacilitySlotCrew` as today.
- **+ Book** opens the [Book Sheet](#book-sheet) with the facility, date and times set; the guest is picked there.
- **Print** opens the report's PDF for this facility and date. **Open full report** opens the Facility bookings report filtered the same way.
- Empty: "No one has booked this session yet."
- The rows load with a partial reload of the optional prop `session` (`?session={facility}:{date}:{starts}`), like the Boat board's picks, so the week loads without any guest data.

### Server

- `ActivityRunSheet` takes a date range (one day or one week) and returns `ActivitySlotData` rows with `date`, `needsGuide` and `needsBoat` added. The week costs a constant number of queries, not one per day.
- `ActivitySessionBookings` (Services) returns the Session Sheet rows and the split. It reuses the Facility bookings report's row query, filtered to one slot.

## Book Sheet

The Book facility Sheet keeps one flow. Its title becomes **Book activity or facility**. The picker groups the options:

```
 Facility
 ┌────────────────────────────────┐
 │ Activities                     │
 │   River Safari                 │
 │   Night Walk                   │
 │ Facilities                     │
 │   BBQ pit                      │
 │   Meeting Room                 │
 └────────────────────────────────┘
```

A group with no options is left out. The same grouping applies to the facility lines on the New event page.

## Reservation and event tabs

One tab still holds every booking, because an activity and a hall are the same record on the same folios. Rows stay in date and time order, not grouped by kind.

```
Units  Guests  Add-ons  [Activities & facilities]  Transport  Folio  Activity logs

 Activities & facilities                                        [+ Book]
 Activity / facility   Date     Time         Qty       Charge to  Amount  Status
 River Safari          2 Dec    06:00–08:00  2 people  Master      360.00  Confirmed
 BBQ pit               1 Dec    19:00–21:00  1 item    Room 12      20.00  Confirmed
```

| Today                                                                                            | After                                                                            |
| ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------- |
| Tab **Facilities**                                                                               | **Activities & facilities**                                                      |
| Button **Book facility**                                                                         | **Book**                                                                         |
| Column **Facility**                                                                              | **Activity / facility**                                                          |
| Empty: "No facility bookings yet. Book the hall, a BBQ pit or an activity for this reservation." | "No bookings yet. Book an activity, the hall or a BBQ pit for this reservation." |
| Tab **Activity** (the audit log)                                                                 | **Activity logs**. The tab key and URL stay the same                             |

- The event page's **Bookings** tab keeps its name. Its column and button change the same way.
- The [reservation page](../12-reservations/06-reservation-page.md#activity-tab) doc and the docs that say "the Activity tab" change with the build commit.

## Timeline View

The Facilities section becomes two sections, **Activities** first, then **Facilities**. Each folds on its own and is left out when it has no rows. The cells and the peek are unchanged. The **Show facilities** filter still hides both.

## Facility bookings report

A **Kind** filter (Activities, Facilities) joins the Facilities and Statuses filters. Empty means both. In the URL: `?kinds=activity`. The Facility filter lists only the picked kind.

## Routes

| Route                                               | Name                                |
| --------------------------------------------------- | ----------------------------------- |
| `GET/POST /p/{code}/settings/activities`            | `settings.activities.index/store`   |
| `GET/PUT /p/{code}/settings/activities/{facility}`  | `settings.activities.show/update`   |
| `PUT /p/{code}/settings/activities/order`           | `settings.activities.reorder`       |
| `…/settings/activities/{facility}/sessions…`        | `settings.activities.sessions.*`    |
| `PUT /p/{code}/settings/activities/{facility}/kind` | `settings.activities.kind`          |
| `PUT /p/{code}/settings/facilities/{facility}/kind` | `settings.facilities.kind`          |
| `…/settings/activities/guides…`                     | `settings.activities.guides.*`      |
| `…/settings/activities/boats…`                      | `settings.activities.boats.*`       |
| `GET /p/{code}/activities?date=&view=day&session=`  | `activities.index` (unchanged name) |
| `PUT /p/{code}/activities/{facility}/crew`          | `activities.assign` (unchanged)     |

- `settings.facilities.*` routes 404 for an activity, and `settings.activities.*` routes 404 for a facility, so each page edits only its own kind.
- The old `settings.facilities.guides.*` and `settings.facilities.boats.*` routes go. They are settings pages, so no redirect.

## Not in this change

- Sharing boats and crew with Transportation › Vehicles and Crew.
- A guide's own schedule (one guide on two sessions at once is not refused).
- Bookinglayer's activity filter chips. Properties have a few activities; a filter can come later if one has many.
- Dragging a booking between sessions on the calendar.
- Selling activities on the booking engine or channels.
