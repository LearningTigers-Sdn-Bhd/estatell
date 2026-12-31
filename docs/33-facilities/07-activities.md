# Activities and facilities

> **Planned** 2026-12-01. The Activity Calendar and Needs guide / Needs boat were added the same day, replacing the Front desk › Activities run sheet. Build items are in [checklist.md](../checklist.md#33-facilities).

## Purpose

Settings › Facilities mixes two kinds of things. Halls, a BBQ pit, an onsen and kayaks are places and equipment. A River Safari and a Night Walk are tours that guests join, with a guide and often a boat. Bookinglayer, which our clients know, keeps them apart too: **Activities** for tours, **Items** for things to rent.

This change gives activities their own Settings page and keeps the booking engine shared. The run sheet becomes the **Activity Calendar**, a week board of sessions like Bookinglayer's Activities Calendar.

## Decided

| #   | Decision                                                                                                                                                                                                                                                   |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | One table. `facilities` gets a `kind` column (Activity or Facility). Bookings, sessions, the clash check, posting, events, the Timeline and the report keep using `facility_id`. No `activities` table.                                                    |
| 2   | `kind` does not come from Booked by. A Public onsen is booked by Person but is a facility. A private boat tour can be booked by Item but is an activity. Staff set the kind by the page they add it on.                                                    |
| 3   | The word stays **Facility** for halls and equipment. We do not use Bookinglayer's "Items", because Charge items and Booked by Item already use that word.                                                                                                  |
| 4   | Guides and boats stay (Tanini 4.4) and move to Settings › Activities. Facilities never show them. This replaces decision 1 of [Guides and boats](06-guides-and-boats.md#decided) on where they live; they stay apart from Transportation's lists.          |
| 5   | The `Facilities` feature turns on both pages. No new feature flag.                                                                                                                                                                                         |
| 6   | The Activity Calendar shows only when the property has an activity (available or not). A property with none, like Sand Bay today, never sees an empty page.                                                                                                |
| 7   | The reservation's **Activity** tab (the audit log) becomes **Activity logs**, so it is not confused with booked activities (decided by the owner on 2026-12-01).                                                                                           |
| 8   | Each activity says whether it needs a guide and whether it needs a boat. The guide and boat picks, and the missing-crew warnings, follow these settings, not whether the property has guides or boats (decided by the owner on 2026-12-01).                |
| 9   | Front desk › Activities becomes the **Activity Calendar** in the Overview group, after Room View. It keeps its URL and route name. Week is the default view; Day keeps the run sheet table for printing and morning crew picks.                            |
| 10  | The Activity Calendar shows only **booked** sessions (a Tentative or Confirmed booking), in both views. A day with none stays blank. **+ Book** in the header books any activity, for a guest, an event or a walk-in (decided by the owner on 2026-12-17). |

## Data model

```
facilities   + kind (FacilityKind) not null
             + needs_guide boolean not null default false
             + needs_boat  boolean not null default false
             + needs_van   boolean not null default false
```

- `FacilityKind`: Activity ("Activity"), Facility ("Facility"). `label()`, `options()`.
- The migration fills `kind` from `booked_by`: Person → Activity, Item → Facility. Staff then move the few that are wrong (see [Move between pages](#move-between-pages)). For Sand Bay that is Public onsen and Public sauna.
- A facility created without a kind gets one by the same rule (`FacilityKind::forBookedBy`). The Activities and Facilities settings pages always send the kind.
- `needs_van` (added 2026-12-17) puts the activity's booked sessions on the Transfers page: see [Activity trips](../24-transportation/12-activity-trips.md).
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
- The activity Sheet and the Details tab get two switches after Booked by: **Needs a guide** ("Warn on the calendar when a booked session has no guide.") and **Needs a boat** (the same for a boat), and, while Land transfers is on (`hasLandTransfers`), **Needs a van** ("Show booked sessions on the Transfers page, to put on a van."). The Session Sheet of such an activity shows "Van Lodge van · Ali", or "Not set. Put it on a van on the Transfers page." The facility Sheet never shows them, and `CreateFacility` and `UpdateFacility` ignore them for a facility.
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

> **Built** 2026-12-01 (`feat(facilities): add the Activity Calendar week view`). Booked sessions only since 2026-12-17 ([Decided 10](#decided)).

- **Booked sessions only** (since 2026-12-17). The server still sends every slot of the week (sessions with no booking too), and the page keeps those with a Tentative or Confirmed booking (`bookedSlots` in `activity-week.ts`), so a `?session=` link and a new booking still find their slot. Empty sessions are no cards, no Day rows and no hour rows; a day with no booking stays blank.
- **+ Book** (since 2026-12-17) in the header, after the week controls, with `facilities.book` and `reservations.view`, `events.view` or the walk-in permissions. It opens the [Book flow](05-timeline-and-report.md#book-from-the-timeline) on the date in view with no activity picked, so it is the way to book a session that has no booking yet. The For step offers **Walk-in** ([Walk-in](04-facility-bookings.md#walk-in)). With a day tour set up, it also asks **What to book**: One activity or Day tour (since 2026-12-31).

- **One week of data.** The server always sends the Monday-to-Sunday week that holds `?date=` (props `from`, `to`, `slots`), whatever the view. Switching Day and Week, or moving to a day inside the week, is a client-side visit (`router.replace`) with no request; moving to another week asks the server.
- **Archetype**: a Board (a `PageHeader`, a toolbar and a grid of cards), not the Grid calendar's `pms/grid` engine, whose rows all have one fixed height. Stacked cards need rows that grow.
- The week starts on Monday. The property has no week-start setting.
- **Fixed height** (since 2026-12-01): the page uses the `fixed` layout variant, as the Timeline View does. The header, the week controls and the activity filter stay put; only the calendar box scrolls. In the Week grid (and its mobile day list) the day header and the time column stay in view; the Day table keeps its own look and scrolls in a plain box.
- **Colours**: the Week grid uses the Timeline and Rate Calendar `grid-*` tokens: `grid-header` for the header row and time column, `grid-surface` cells, `grid-line` lines, `grid-today` on today's header and `grid-today-soft` on its cells, and `grid-weekend` on the weekend nights of the property's setting (`weekendDays`, ISO weekdays, as on the Rate Calendar). Cards stay `card` white.

### Activity filter

```
Activities (2)
┌──────────────────────────────────────────────────┐ ┌───────┐ ┌──────────┐
│ [River Safari ✕] [Night Walk ✕] Search         ⌄ │ │ + Add │ │ Show all │
├──────────────────────────────────────────────────┤ └───────┘ └──────────┘
│ River Safari                                   ✓ │
│ Night Walk                                     ✓ │
└──────────────────────────────────────────────────┘
```

- Under the header, shown when the property has more than one available activity (`FacilityFilterField`, shared with the [report](#facility-bookings-report)). A multiselect like Bookinglayer's (`ui/combobox`, `multiple`): the label counts the **shown** activities, and the field holds them as chips, at most four, then a muted **+N** whose title lists the rest, and no visible search box while chips show (2026-12-01). With nothing hidden it has no chips and reads "All activities".
- **Clicking the field** opens a dropdown of the shown activities, each ticked. Typing filters it. **Unticking a row** or **✕ on a chip** hides that activity at once. The dropdown keeps the rows it opened with, so an unticked row stays (unticked) and can be ticked again until it closes. The full list lives behind **Add** (decided by the owner on 2026-12-01).
- The last shown activity cannot be hidden: its row is disabled and its chip has no ✕, so something always shows.
- On the same row as the field: outline buttons **+ Add** and **Show all**. **Show all** clears the filter and is disabled while nothing is hidden.
- **Add** opens the picker (`FacilityPickerSheet`), a Sheet from the right like Bookinglayer's Inventory panel, without its type, category, tag, location and sort filters (every row is an activity of one property):

```
┌ Activities ──────────────────────────────────────────────── ✕ ┐
│ [🔍 Search activities                                       ] │
│ ┌───┬───────────────────────────────────┬────────────────────┐│
│ │ ☑ │ Activity                          │ Sessions           ││
│ ├───┼───────────────────────────────────┼────────────────────┤│
│ │ ☑ │ River Safari                      │ 06:00  16:00       ││
│ │ ☐ │ Labuk Bay Proboscis [⊘ Unavailable]│ 11:00              ││
│ │ ☐ │ Public onsen                      │ 06:00 06:30 07:00 +29││
│ │ ☐ │ Private boat                      │ Any time           ││
│ └───┴───────────────────────────────────┴────────────────────┘│
│ 2 of 9 shown                                                  │
│ [Show all]                                           [Done]   │
└───────────────────────────────────────────────────────────────┘
```

- **Activity**: the name, and for an activity turned off an outline badge with the `CircleOff` icon and "Unavailable" (neutral, not a warning).
- **An unavailable activity cannot be ticked** (muted row, disabled tick). It has no sessions on the calendar, and its live bookings always show, so it is never hidden, never a chip and not counted in "2 of 9 shown" (decided by the owner on 2026-12-01). The field shows only when the property has more than one available activity.
- **Sessions**: the start times as outline badges, at most three, then a **+N** badge whose tooltip lists the rest, the same as the Sessions column on Settings › Activities. "Any time" when there are none. Start–end ranges were tried and dropped: too long (decided by the owner on 2026-12-01).
- A tick **applies at once** and the calendar updates behind the Sheet; **Done** only closes it. Clicking a row toggles it. The header tick shows or hides the rows that match the search. A change that would hide every activity is refused (the last ticked row is disabled: "At least one activity shows.").
- **Search** matches every word of the name, in any order, ignoring case.
- The list is the `activities` prop (`FacilityFilterOptionData`: id, name, kind, available, sessions): every activity in settings order, with or without sessions, in one eager-loaded query.
- It filters the loaded week, so it makes no request.
- **Remembered in this browser** (`localStorage` key `activity-calendar.hidden`, `useHiddenActivities`), like the reservation tabs' All / Grouped choice, so each desk or tablet keeps its own view (decided by the owner on 2026-12-01). It is not saved on the user account. It stores the **hidden** ids, so an activity added later shows. An id that is no longer an activity is ignored, and a stored list that would hide every activity hides none.
- The Session Sheet and a `?session=` link open whatever the filter hides.

### Week view

```
Activity Calendar                         [Day | Week]   [‹] [30 Nov – 6 Dec] [›]
Activity sessions of the week. Click a session to see who is going.

        Mon                  Tue                  Wed          …   Sun
       30 Nov               1 Dec                2 Dec               6 Dec
06:00 ┌──────────────────┐ ┌──────────────────┐ ┌──────────────────┐
      │River Safari      │ │River Safari      │ │River Safari      │
      │06:00–08:00 👥11/12│ │06:00–08:00  👥0/12│ │06:00–08:00  👥4/12│
      │👤Jamil ⛵Kingfisher│ │                  │ │⚠ No boat         │
      ├──────────────────┤ ├──────────────────┤ ├──────────────────┤
      │Public onsen      │ │Public onsen      │ │Public onsen      │
      │06:30–07:00  👥0/25│ │06:30–07:00  👥0/25│ │06:30–07:00  👥0/25│
      └──────────────────┘ └──────────────────┘ └──────────────────┘
08:00–09:00  No sessions
09:00 ┌──────────────────┐ ┌──────────────────┐
      │Bilit Ox-Bow Lake │ │Bilit Ox-Bow Lake │
      │09:00–12:00  👥0/99│ │09:00–12:00  👥0/99│
      ├──────────────────┤ ├──────────────────┤
      │Night Walk        │ │Night Walk        │
      │09:30–11:00  👥4/20│ │09:30–11:00  👥0/20│
      │⚠ No guide        │ │                  │
      └──────────────────┘ └──────────────────┘
```

- **No middle dots** on the page (decided by the owner on 2026-12-01): the summary under the title reads "3 sessions booked, 14 people." (until 2026-12-17 "1 of 224 sessions booked, 1 person."), a card's guide and boat names each after an icon with no separator (`UserRound` for the guide, `Sailboat` for the boat, as on the settings pages) and its full count "25 / 25 Full", and the Session Sheet and its PDF title "River Safari, Mon 30 Nov, 06:00–08:00".
- **Days**: seven columns, Monday to Sunday. `?date=` is any day of the week; the page shows the week that holds it. ‹ and › move one week, and the range ("30 Nov – 6 Dec 2026") shows between them. **Today** shows when the business date is in another week. Each day header has two lines, the weekday over the date ("Mon" over "30 Nov"), as on the Timeline. Today's header is `grid-today` green and its cells `grid-today-soft`; weekend nights are shaded `grid-weekend`. To pick any date, switch to Day and use its date picker.
- **Rows** (by hour since 2026-12-01, decided by the owner): one row per hour that a booked session or an other-time booking starts in, on any day of the week, in time order. A session sits in the row of the hour it starts in, however long it runs (06:30–07:00 is in the 06:00 row; a 2-hour River Safari is in its start hour only). Hours where nothing starts have no row. A card never spans rows, because rows grow to fit their cards.
- **Gap rows**: between two rows, a slim muted row "08:00–10:00 No sessions" marks time when no session runs on any day of the week, from the latest end time so far to the next row's hour. A gap under an hour gets no row, and time a long session still runs is no gap.
- **Cards**: sessions that start in the same hour of one day **stack** in the cell, full width, by start time and then in facility order. A card never shrinks to share the width, so names stay readable. The row is as tall as its fullest cell. Each stacked place is its own grid row, so when one card grows (a guide name, a warning), the cards at the same place on the other days stretch to match.
- **A card** shows the activity, then the times and **booked / How many** on one line (two lines in all when there is nothing else), after an icon for the unit (people for Booked by Person, a box for Item; the words stay in the accessible name), the guide and boat names when set, and the warnings below. The booked count is in `warning` when over How many; "Full" shows when it is exactly How many. Every card takes the Timeline stay bar colours (a flat 4px strip along the top, clipped by the rounded corners, a 1px border and a tint, `TONE_BAR_CLASSES` in `pms/tone-bar.ts`): `info` blue with places left, `warning` when full, `danger` when over. (Until 2026-12-17 empty sessions showed as plain white cards.)
- **Other time**: a Tentative or Confirmed booking at a time that is no session gets its own card with the outline badge "Other time", as in the Day view.
- **Warnings** (every shown session is booked): "⚠ No guide" when the activity needs a guide and none is set, "⚠ No boat" the same for a boat, and "Boat seats 10" when the boat has fewer seats than the people booked. An empty session never warns.
- **Unavailable activities** do not show their sessions. Their live bookings still show as cards, so nothing booked is hidden.
- Clicking a card opens the [Session Sheet](#session-sheet). The card is a button with an accessible name such as "River Safari, Mon 30 Nov 06:00, 11 of 12 people".
- Empty week: "No activities booked this week." with "Use + Book to book an activity for a guest or a walk-in." (or "Booked activity sessions show here." without the Book permissions).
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
- Built 2026-12-01 (`feat(facilities): build the run sheet from activities`); its table is `ActivityDayTable`. ‹ and › move one day, and the date picker picks any date.
- ☰ opens the [Session Sheet](#session-sheet) in place of the Facility bookings report, on every row.
- Rows are the booked sessions of the day only (since 2026-12-17). Empty state: "No activities booked on this day." with the same line as the Week view.
- `?view=day` picks Day; no value (or `week`) is Week. Switching keeps the date.

### Session Sheet

> **Built** 2026-12-01 (`feat(facilities): add the Session Sheet`).

A Sheet from the right (`sm:max-w-3xl`), opened from a week card or the Day view's list button. It is the participant list of one session, as a table with the same columns on every row (decided by the owner on 2026-12-01).

```
┌ River Safari, Mon 30 Nov, 06:00–08:00 ─────────────────────────────────────── ✕ ┐
│ 11 of 12 people booked, 8 from rooms and 3 non-room.                              │
│ Guide  [Jamil ▾]                                                                  │
│ Boatman [Rosli ▾]                                                                 │
│ Boat   [Kingfisher (10 seats) ▾]                                                  │
│ ┌────────────────────────────────────────────────────────────────────── ── ─      │
│ │ Booking         Type        Pax       Phone              Stay                 │
│ │ Tan Mei Ling    Room 12     👤2 🧒1   +60 12 345 6789    30 Nov – 2 Dec       │
│ │ BSAA-26100027                                            In house             │
│ │ [Private]                                                                     │
│ │ Borneo Trails   [Non-room]  👤3 🧒0   +60 13 222 1111    1 – 2 Dec            │
│ │ BSEV-26900012                                                                 │
│ │ Total                       👤5 🧒1                                           │
│ └────────────────────────────────────────────────────────────────────── ── ─      │
│                        ◀━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━▶     │
│ [+ Book]                                         [Print]  [Open full report]      │
└───────────────────────────────────────────────────────────────────────────────────┘
  …scrolled right:  Remarks (wraps at 16rem)        Status
                    Pick up at the jetty            [Confirmed]
                    Dietary: No pork
                    1 – 2 Dec         Event: Group leader pays        [Tentative]
```

- **Rows** are the [Facility bookings report](05-timeline-and-report.md#facility-bookings-report) rows for this activity and date, kept to the session's times, Tentative and Confirmed. Prices and folios are left out.
- **Columns**, the same on room and non-room (event) rows:

| Column  | Room booking                                                                                        | Non-room (event) booking                                |
| ------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| Booking | Booker (link), reservation reference, a **Private** badge                                           | Event name (link), event number, **Private**            |
| Type    | "Room 12" or "Rooms 12, 14"; "No room yet" when none is set                                         | **Non-room** badge                                      |
| Pax     | Adults and children with icons ([Adults and children](04-facility-bookings.md#adults-and-children)) | Same                                                    |
| Phone   | The booker's phone                                                                                  | The payer's phone                                       |
| Stay    | The live units' stay, and "In house" while a unit is checked in                                     | The event's dates                                       |
| Remarks | The booking's note, then "Dietary: …" (warning colour), "Package: …"                                | The booking's note, then "Event: …" (the event's notes) |
| Status  | The booking's status badge                                                                          | Same                                                    |

- Each column has a minimum width, and the table scrolls sideways instead of squeezing. Only Remarks breaks onto more lines, at 16rem. A **Total** row sums adults and children.
- There is no Party column (decided by the owner on 2026-12-01). The reservation's party line repeats the booker and describes the whole room, not who goes to the session, and an event's payer is money context. Booking and Pax say who and how many.
- Housekeeping and Payment remarks are left out: they are not for guides (decided by the owner on 2026-12-01).
- **The description** is one sentence with no middle dots: "11 of 12 people booked, 8 from rooms and 3 non-room.", "…, all from rooms.", "…, all non-room.", "13 of 12 people booked, 1 over." (warning colour), or "No one booked yet. 12 places open." "From rooms" sums the quantities booked on a reservation; "non-room" sums those booked on an event.
- **Guide** and **Boat** are the Day view's picks (`ActivityCrewCell`), shown when the activity needs them or has a pick, saving with `AssignFacilitySlotCrew` and an optimistic update. "Boat seats 10" warns under the boat as on the Day view.
- **+ Book** (`facilities.book`, and `reservations.view` or `events.view`) closes the Sheet and opens the Timeline's [Book flow](05-timeline-and-report.md#book-from-the-timeline) with the activity, date and session filled in. Closing or saving it brings the Sheet back with the new booking.
- **Print** (`reports.view`, only when there are rows) opens the session's own PDF in a new tab (`GET activities/session.pdf?session=`, landscape). It has the Sheet's title, sentence, guide and boat, and the same seven columns, each wrapping instead of scrolling. Pax prints "A2 C1" (icons may be missing from the PDF fonts), with a Total row. A key that is no session is a 404. **Open full report** (`reports.view`) opens the report for the activity and date. (Until 2026-12-01 Print posted the rows to the Facility bookings report PDF.)
- Empty: "No one has booked this session yet." A key that is no longer a session shows "Session not found".
- **URL**: `?session={facility id}.{Y-m-d}.{H:i}-{H:i}`. The `session` prop is filled only while the key is in the URL, so the page loads without guest data. Opening and closing the Sheet are partial reloads of `session`. Opening shows the title, the sentence (without the room and non-room split) and the Guide and Boat pickers at once from the calendar's slot; only the bookings wait, with skeleton rows when the answer takes longer than 200 ms, so a fast answer never flashes them. Closing keeps the last session on screen while the Sheet slides out, so it never turns into "Session not found" on the way out. A crew pick or a booking redirects back to the same URL, so the Sheet stays current, and a shared link opens it.
- A key that does not parse, a date that does not exist, a time that is no slot of the date, a facility, or another property's activity gives `session = null`, never an error.
- **Who sees it** (decided 2026-12-02, replacing "only `front-desk.view`"): the Sheet shows guest phones, notes, dietary remarks and stays, so it needs `reservations.view` or `events.view` on top of the page's `front-desk.view` (the `viewSessionGuests` gate). Without it the `session` prop stays null, the week cards are not buttons and the Day view has no list button; the calendar itself still shows. Print needs `reports.view` as well. Every default role with `front-desk.view` (Owner, Manager, Front desk) already has both, so only custom roles see a change. A role that should pick guides and boats needs one of the two, because the pickers are in the Sheet.

### Server

- `ActivityRunSheet` takes a date range (one day or one week) and returns `ActivitySlotData` rows with `date`, `needsGuide` and `needsBoat` added. The week costs a constant number of queries, not one per day.
- `ActivitySessionBookings` (Services) returns `ActivitySessionData`: the slot, the split and `ActivitySessionRowData` rows. It reuses `FacilityBookingsReport::rows()` for the activity and date, kept to the slot's times. `FacilityBookingRow` carries `package`, `reservationId`, `eventId`, `reference`, `rooms`, `children`, `private`, `bookingNotes`, `stayFrom`, `stayTo`, `inHouse` and `eventNotes` for it; they are not report columns. `ActivitySessionRowData::fromReportRow()` maps them so every row has the same fields.

## Book Sheet

The Book Sheet keeps one flow. Its title is **Book activity or facility**, and the field label is **Activity or facility** (decided 2026-12-01). The picker groups the options, Activities first, each group in settings order. `FacilityOptionData` sends each option's `kind`; `facilityPickerOptions` groups them in the browser. The picker is `FacilitySelect` (added 2026-12-17, asked for by Tanini): type to filter by name, the headings stay, each option shows its capacity, and the first match is highlighted so Enter picks it. The New event lines use it too.

```
 Activity or facility
 ┌────────────────────────────────┐
 │ Activities                     │
 │   River Safari                 │
 │   Night Walk                   │
 │ Facilities                     │
 │   BBQ pit                      │
 │   Meeting Room                 │
 └────────────────────────────────┘
```

A group with no options is left out. The same grouping and label apply to the lines on the New event page, whose tab and heading are **Activities & facilities**, like the reservation tab and the report (since 2026-12-17).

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
- The [reservation page](../12-reservations/06-reservation-page.md#activity-logs-tab) doc and the other docs now say **Activity logs tab**.

## Timeline View

The Facilities section becomes two sections, **Activities** first, then **Facilities**. `FacilityTimelineRowData` sends each row's `kind`, and `buildFacilityRows` splits them. Each section folds on its own (keys `activities` and `facilities`) and is left out when it has no rows. The cells are unchanged. The peek's button is **+ Book**. (Since 2026-12-02 the cells are day bars and a click opens a menu with the day Sheet: see [Cell menu](05-timeline-and-report.md#cell-menu).) The filter is renamed **Show activities & facilities** and still hides both (decided 2026-12-01).

## Facility bookings report

The report gets **All**, **Activities** and **Facilities** tab links (decided 2026-12-01, in place of the planned Kind filter). Every tab is the same report, `ReportKey::FacilityBookings`, so the saved column layout works on every tab.

```
Activities & facilities
 [ All ]  Activities  Facilities                       ← ?tab=activities, ?tab=facilities
 [1 Dec – 7 Dec ▾]  [ All ▾ ]  [ Tentative, Confirmed ▾ ]              [Export]
```

- **All** is the default and has no `?tab`, so the old URL opens the same report. An unknown `?tab` means All.
- `FacilityBookingsTab` maps the tab to a `FacilityKind`. `ReportFiltersRequest` reads it into `ReportFilters::facilityKind`, and `FacilityBookingsReport` keeps that kind. Export and the PDF send `tab` too, so they hold what the tab shows.
- **Facility filter**: Activities and Facilities list only their own kind ("All activities", "All facilities"). All lists every one, Activities first, with the kind under each name.
- A tab link keeps the dates and statuses and drops the facility picks.
- The tab links show only when the property has both kinds. With one kind the page looks as before.
- The Activity Calendar's **Open full report** opens `?tab=activities`.
- **Filter field** (2026-12-01): the Facility filter is the calendar's [activity filter](#activity-filter) (`FacilityFilterField` and `FacilityPickerSheet` in `components/pms/`), on its own row under the dates and statuses, shown when the tab lists more than one item. It is named for the tab: **Activities**, **Facilities** or **Activities & facilities**. On All the picker groups its rows under **Activities** and **Facilities** header rows (`grouped`), each with a chevron and "n of m" shown, open by default and folding on its own like the amenity picker's category rows; a search keeps both open. Differences from the calendar: the choice lives only in the URL (`?facilities=`, the picked ids, empty for all; `hiddenFromPicked` and `pickedFromHidden` convert), never in the browser; each change reloads the report; and an unavailable item can be picked, because its old bookings still show. The options (`FacilityFilterOptionData`) carry the sessions for the picker.
- The report is named **Activities & facilities** in the sidebar, the page and the PDF (`ReportKey::FacilityBookings` label). The key, URL and saved layouts stay.
- The sidebar entry keeps its place: the report is not a `TabbedReport`, because those skip the Facilities feature check.

### Booked on switch

> **Built** 2026-12-17, asked by Tanini. They asked for tabs; a switch on the filter row was picked instead, so the page has one tab bar.

```
 [ All ]  Activities  Facilities
 [29 Dec ▾]  [ Tentative, Confirmed ▾ ]  [ All | Room bookings | Non-room ]      [Layout] [Export]
```

- **All** shows every booking. **Room bookings** keeps the bookings of room reservations, **Non-room** those of non-room reservations (events). It works on every tab.
- `FacilityBookingOwner` (Room "Room bookings", Event "Non-room"). The URL is `?owner=room` or `?owner=event`; no value or an unknown one is All. `ReportFiltersRequest` reads it into `ReportFilters::facilityBookingOwner`. Export, the PDF and the tab links keep it.
- **The section total stays full.** With Room bookings or Non-room picked, a section's "17 / 20 people" still counts every Tentative and Confirmed booking of the session, from rooms and non-room, so a full boat never looks half empty (`FacilityBookingRow::sessionBooked`).

## Routes

| Route                                               | Name                                     |
| --------------------------------------------------- | ---------------------------------------- |
| `GET/POST /p/{code}/settings/activities`            | `settings.activities.index/store`        |
| `GET/PUT /p/{code}/settings/activities/{facility}`  | `settings.activities.show/update`        |
| `PUT /p/{code}/settings/activities/order`           | `settings.activities.reorder`            |
| `…/settings/activities/{facility}/sessions…`        | `settings.activities.sessions.*`         |
| `PUT /p/{code}/settings/activities/{facility}/kind` | `settings.activities.kind`               |
| `PUT /p/{code}/settings/facilities/{facility}/kind` | `settings.facilities.kind`               |
| `…/settings/activities/guides…`                     | `settings.activities.guides.*`           |
| `…/settings/activities/boats…`                      | `settings.activities.boats.*`            |
| `GET /p/{code}/activities?date=&view=day&session=`  | `activities.index` (unchanged name)      |
| `PUT /p/{code}/activities/{facility}/crew`          | `activities.assign` (unchanged)          |
| `GET /p/{code}/activities/session.pdf?session=`     | `activities.session-pdf`, `reports.view` |

- `settings.facilities.*` routes 404 for an activity, and `settings.activities.*` routes 404 for a facility, so each page edits only its own kind.
- The old `settings.facilities.guides.*` and `settings.facilities.boats.*` routes go. They are settings pages, so no redirect.

## Not in this change

- Sharing boats and crew with Transportation › Vehicles and Crew.
- A guide's own schedule (one guide on two sessions at once is not refused).
- Dragging a booking between sessions on the calendar.
- Selling activities on the booking engine or channels.
