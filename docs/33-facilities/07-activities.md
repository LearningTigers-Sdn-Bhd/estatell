# Activities and facilities

> **Planned** 2026-12-01. Build items are in [checklist.md](../checklist.md#33-facilities).

## Purpose

Settings › Facilities mixes two kinds of things. Halls, a BBQ pit, an onsen and kayaks are places and equipment. A River Safari and a Night Walk are tours that guests join, with a guide and often a boat. Bookinglayer, which our clients know, keeps them apart too: **Activities** for tours, **Items** for things to rent.

This change gives activities their own Settings page and keeps the booking engine shared.

## Decided

| #   | Decision                                                                                                                                                                                                                                          |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | One table. `facilities` gets a `kind` column (Activity or Facility). Bookings, sessions, the clash check, posting, events, the Timeline and the report keep using `facility_id`. No `activities` table.                                           |
| 2   | `kind` does not come from Booked by. A Public onsen is booked by Person but is a facility. A private boat tour can be booked by Item but is an activity. Staff set the kind by the page they add it on.                                           |
| 3   | The word stays **Facility** for halls and equipment. We do not use Bookinglayer's "Items", because Charge items and Booked by Item already use that word.                                                                                         |
| 4   | Guides and boats stay (Tanini 4.4) and move to Settings › Activities. Facilities never show them. This replaces decision 1 of [Guides and boats](06-guides-and-boats.md#decided) on where they live; they stay apart from Transportation's lists. |
| 5   | The `Facilities` feature turns on both pages. No new feature flag.                                                                                                                                                                                |
| 6   | Front desk › Activities shows only when the property has an activity (available or not). A property with none, like Sand Bay today, never sees an empty page.                                                                                     |
| 7   | The reservation's **Activity** tab (the audit log) becomes **Activity logs**, so it is not confused with booked activities (decided by the owner on 2026-12-01).                                                                                  |

## Data model

```
facilities   + kind (FacilityKind) not null
```

- `FacilityKind`: Activity ("Activity"), Facility ("Facility"). `label()`, `options()`.
- The migration fills `kind` from `booked_by`: Person → Activity, Item → Facility. Staff then move the few that are wrong (see [Move between pages](#move-between-pages)). For Sand Bay that is Public onsen and Public sauna.
- A facility created without a kind gets one by the same rule (`FacilityKind::forBookedBy`). The Activities and Facilities settings pages always send the kind.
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
- ↑ ↓ orders activities among themselves. `position` stays one sequence per property, so `ReorderFacilities` takes the ids of one kind and keeps the other kind's order.
- Both pages share `FacilityController` and `FacilitySessionController` and the `settings/facilities/*` pages. Each route carries the page's kind as the `kind` route default; the pages pick their words and routes from `kind` (`facility-kind.ts`).
- A name must be free across both kinds, so the error reads "Another activity or facility already uses this name."
- The charge item page sends an activity's charge item to its activity page.
- The Guides and Boats tabs are the ones in [Guides and boats](06-guides-and-boats.md#settings), moved here unchanged.

## Move between pages

The facility page header gets a ⋯ menu with **Move to Activities** (on a facility) or **Move to Facilities** (on an activity).

- `ChangeFacilityKind` changes `kind`, puts the row at the end of its new list and logs `facility.kind_changed` (from, to). There is no confirm, because nothing is lost.
- Refused with `has_live_bookings` while the facility has a Tentative or Confirmed booking today or later: "Cancel or move its bookings first." Past bookings do not block.
- Moving an activity to Facilities keeps its `facility_slot_crews` rows. The run sheet no longer shows them.
- After the move, the page opens under its new Settings page, with the toast "{name} moved to Facilities."
- The live-bookings check is `FacilityUpcomingBookings`, shared with the Booked by guard of `UpdateFacility`.

## Front desk › Activities

```
Activities                                  [‹] [01 Dec 2026] [›]
Activity sessions of the day, with their guide and boat.

 Time         Activity       Booked           Guide        Boat
 06:00–08:00  River Safari   11 / 12 people   [Jamil ▾]    [Kingfisher ▾]   ☰
 16:00–18:00  River Safari    0 / 12 people   [Not set ▾]  [Not set ▾]      ☰
 20:00–22:00  Night Walk      4 / 20 people   [Rosli ▾]    —                ☰
              Other time
```

- `ActivityRunSheet` takes `kind = activity` in place of `booked_by = Person`. An Item activity (a private boat per boat) now shows too, with "items" in Booked.
- The **Guide** column hides when the property has no guides, and **Boat** when it has no boats.
- Empty state: "No activity sessions on this day. Add sessions in Settings › Activities, or book one for a guest."
- The nav item shows only when the property has an activity ([Decided 6](#decided)).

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

| Route                                               | Name                                   |
| --------------------------------------------------- | -------------------------------------- |
| `GET/POST /p/{code}/settings/activities`            | `settings.activities.index/store`      |
| `GET/PUT /p/{code}/settings/activities/{facility}`  | `settings.activities.show/update`      |
| `PUT /p/{code}/settings/activities/order`           | `settings.activities.reorder`          |
| `…/settings/activities/{facility}/sessions…`        | `settings.activities.sessions.*`       |
| `PUT /p/{code}/settings/activities/{facility}/kind` | `settings.activities.kind`             |
| `PUT /p/{code}/settings/facilities/{facility}/kind` | `settings.facilities.kind`             |
| `…/settings/activities/guides…`                     | `settings.activities.guides.*` (moved) |
| `…/settings/activities/boats…`                      | `settings.activities.boats.*` (moved)  |

- `settings.facilities.*` routes 404 for an activity, and `settings.activities.*` routes 404 for a facility, so each page edits only its own kind.
- The old `settings.facilities.guides.*` and `settings.facilities.boats.*` routes go. They are settings pages, so no redirect.

## Not in this change

- Sharing boats and crew with Transportation › Vehicles and Crew.
- A guide's own schedule (one guide on two sessions at once is not refused).
- Selling activities on the booking engine or channels.
