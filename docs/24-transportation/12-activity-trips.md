# Activity trips

**Status: built** (2026-12-17, branch `feat/activity-transfers`). Asked for by Tanini: activities such as the Sightseeing van take guests out by road, so they must be on the Transfers page with the trips in and out.

## Purpose

An activity that uses the lodge's van has its booked sessions on the [Transfers page](09-transfers-page.md), so staff put them on a van and driver with every other road trip of the day. The drivers see them on the [Transfer Manifest](10-manifests.md#transfer-manifest), and the van's other runs warn when they overlap.

## Decisions

Decided by the owner on 2026-12-17.

| #   | Decision                                                                                                                                                                                  |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | An activity says it needs a van with a **Needs a van** switch (`facilities.needs_van`), beside Needs a guide and Needs a boat. Only activities with it on are trips.                      |
| 2   | Staff put a trip on a van on the Transfers page, as any other run. The activity's [Session Sheet](../33-facilities/07-activities.md#session-sheet) shows the van and driver as read-only. |
| 3   | The van leaves at the session start until staff change the time on the run.                                                                                                               |
| 4   | Trips print on the Transfer Manifest with the other trips, one row per booking, and follow the page's filters and sort.                                                                   |
| 5   | One van run per session. A second van for a big group is a second session, as for a boat (Facilities Decision 3).                                                                         |
| 6   | A trip charges nothing: the activity's own charge covers it.                                                                                                                              |

## Data model

```
facilities      + needs_van boolean not null default false

transport_runs  + facility_id null → facilities (cascade), slot_starts_at time null, slot_ends_at time null
                kind + 'activity'
                CHECK (kind = 'activity') = (facility_id IS NOT NULL)
                CHECK kind <> 'activity' OR (mode = 'road' AND slot_starts_at IS NOT NULL AND slot_ends_at IS NOT NULL)
                UNIQUE (facility_id, date, slot_starts_at, slot_ends_at) WHERE kind = 'activity'
```

- `RunKind::Activity` ("Activity trip"). An activity run has no direction, departure or job type. `leaves_at` is the van's time; `slot_starts_at` and `slot_ends_at` name the session, so a changed van time never loses it.
- The run's vehicle and crew work as on a van run: the driver is in charge, the guide is the one crew row not in charge.
- A trip is not stored until it goes on a van. With no van it is only its session.

## Which sessions are trips

`ActivityVanSessions` (Facilities) lists every activity with `needs_van` that has a Tentative or Confirmed booking in the dates, one per activity, date and time, by date, start time and activity. The bookings are the [Facility bookings report](../33-facilities/05-timeline-and-report.md#facility-bookings-report)'s rows, so the van list and the participant list never differ. `ActivityTrips` (Transfers) adds each session's run: van, driver, guide and time.

- A session with no live booking is not a trip. A run left behind when its bookings are cancelled is not shown.
- The guest names and phones need `guests.view`, as on the run sheet.

## Transfers page

- **List tab:** each trip is its own group, among the van runs of its date, by pick-up time (or the [sort](09-transfers-page.md#filters-and-sort)). The header reads "08:30 → 12:30 Sightseeing van · Activity", then the van, driver and guide, or **No van yet** in the warning tone, and the activity's own guide. The seats badge reads "5 / 10 seats". Rows: Guest, Booking (opens the reservation or the non-room reservation), Room ("Non-room" for an event), Pax, Phone and the booking's note.
- **Put on a van** (`reservations.manage`, not on past dates) opens the van run Dialog: Vehicle, Driver, Guide and Time, filled with the trip. Its ⋯ menu has **Change van and driver**, **Change time** and **Remove from van** (an AlertDialog: "Remove Sightseeing van 08:30 from Lodge van?").
- Trips have no tick and no bulk selection.
- **Filters:** Time by the van's time; Driver, Guide and Vehicle by the run; Route and Destination are the activity's name.
- **Clashes:** a trip on a van is a run from its time to the session end. It warns "Overlaps another run of this van" against the van's runs and jobs, and they warn against it (`tripTransfers()` in `resources/js/lib/transfer-runs.ts`).
- **Vans board:** a trip on a van is a run on the van's card; with no van it is in the No van yet card.
- The page header counts "1 activity trip" and adds its people to the guests.

## Manifest

Each booking of a trip is a row (key `activity-{booking id}`): Pick-up is the van's time, Direction and Type read "Activity", Route is the activity, Place is the lodge, Room is the rooms or "Non-room", Reservation no. is the reservation or event number, Note is the booking's note. The row joins its van's section. See [Transfer manifest](10-manifests.md#transfer-manifest).

## Action

`AssignActivityTrip` (`PUT /p/{code}/transfers/activity-trip`, `transfers.activity-trip`, `reservations.manage`) takes the session (`facility_id`, `date`, `starts_at`, `ends_at`) and the same picks as Put on a van. It adds or changes the session's run; no vehicle and no driver deletes it. A van or person typed by name is added in the same transaction. It refuses, writing nothing:

| Refusal                                                         | Toast                                                                  |
| --------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `trip_not_found`: no live booking, or the activity needs no van | "This activity has no booking at that time any more. Reload the page." |
| `date_closed`: before the business date                         | "This date is closed. Past dates are read only."                       |
| `vehicle_not_found`, `driver_not_found`, `guide_not_found`      | "Pick an available vehicle." (driver, guide)                           |

It logs `activity_trip.assigned` or `activity_trip.removed` on the property.

## Demo

`DemoActivityTripsSeeder` turns on Needs a van for the Sightseeing van at ES2112 and books it on 17 Dec (two rooms, on the Lodge van with Ali) and 19 Dec (two rooms with no van yet, and a walk-in family on the Lodge 4x4 with Rahman).
