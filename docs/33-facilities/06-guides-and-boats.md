# Guides and boats

## Purpose

An activity session (River Safari 06:00, Night Walk 20:00) needs a guide and, on the river, a boat. Staff pick both for each session on a date, and the participant list the guide carries names them. Asked for by Tanini (requirement 4.4) on 2026-11-25.

**Status: built** (2026-11-25).

## Decided

| #   | Decision                                                                                                                                                                                                                                                                                          |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Guides and boats are lists of the Facilities module (Settings › Facilities), not the island Boats module's boats and crew. Activities work without the Boats feature (decided 2026-11-25). From 2026-12-01 they move to Settings › Activities: see [Activities and facilities](07-activities.md). |
| 2   | The pick belongs to a **slot**: one facility on one date at one time. All the bookings of a session share its guide and boat.                                                                                                                                                                     |
| 3   | One guide, one boatman and one boat per slot. A second boat for a big group is a second session. The **boatman** (added 2026-12-08, Tanini) is a person of the Guides list, so one list holds everyone who works the activities.                                                                  |
| 4   | A boat's seats only warn. The facility's How many stays the limit of the clash check.                                                                                                                                                                                                             |

## Data model

```
facility_guides      id, property_id, name (unique per property among rows not deleted, case-insensitive), phone nullable, active, deleted_at
facility_boats       id, property_id, name (unique per property among rows not deleted, case-insensitive), seats nullable (> 0), active, deleted_at
facility_slot_crews  id, property_id, facility_id → facilities (cascade), slot_date, starts_at, ends_at,
                     facility_guide_id → facility_guides (restrict) nullable,
                     facility_boatman_id → facility_guides (restrict) nullable,
                     facility_boat_id → facility_boats (restrict) nullable,
                     UNIQUE (facility_id, slot_date, starts_at, ends_at),
                     CHECK (facility_guide_id IS NOT NULL OR facility_boatman_id IS NOT NULL OR facility_boat_id IS NOT NULL)
```

- The **Available** switch hides a guide or boat from the pickers. A slot keeps a guide or boat that was turned off after it was picked.
- **Delete** ([Soft delete](../soft-delete.md)) turns the row off and soft deletes it (`DeleteFacilityGuide`, `DeleteFacilityBoat`, logging `facility_guide.deleted` and `facility_boat.deleted`). It is off while a session from the business date on has the guide or boat (`FacilityCrewUsage`). Past sessions keep the name: `FacilitySlotCrew::guide()` and `boat()` include deleted rows, and the Activities run sheet lists them as off.
- A `facility_slot_crews` row exists only while a guide, a boatman or a boat is set. Picking **Not set** for all three deletes it.
- **Boatman** (built 2026-12-08). Picked from the Guides list, beside the guide, and shown wherever the boat pick shows (the activity **Needs a boat**, or a boatman already picked). It has no "No boatman" warning. `AssignFacilitySlotCrew` takes `facility_boatman_id`, refuses an off or other property's person as `boatman_not_found` ("That boatman is not available. Pick another."), and logs it with the guide and boat (`facility.slot_crew_assigned`, now "… crew set."). A guide who is the boatman of an upcoming session cannot be deleted, and the Guides tab counts those sessions. The week card shows the boatman after an `Anchor` icon; the Session Sheet, its PDF and the participant list heading say "Boatman: Rosli".

## Settings

Settings › Activities has link tabs: **Activities**, **Guides** and **Boats**, each with its own URL (they were on Settings › Facilities until 2026-12-01). Guides: Available, Name, Phone. Boats: Available, Name, Seats ("Guest seats, not the boatman or guide."). A Dialog adds and edits one; another guide or boat of the property with the same name is refused. Each row has a ⋯ menu (`RowActionsMenu`) with **Edit** and **Delete**; Delete confirms in an AlertDialog (`DeleteConfirmDialog`), and a disabled Delete shows the reason under it. `SaveFacilityGuide` and `SaveFacilityBoat` log `facility_guide.*` and `facility_boat.*`.

## Activities run sheet

> From 2026-12-01 this run sheet becomes the Day view of the [Activity Calendar](07-activities.md#activity-calendar), in the Overview group. The guide and boat picks follow each activity's **Needs a guide** and **Needs a boat**, and ☰ opens the Session Sheet. What follows is the run sheet as built.

Front desk › **Activities** (`activities.index`, after Transfers, with the Facilities feature), one date at a time with the same date bar as Transfers.

```
Time         Activity                   Booked         Guide          Boat
06:00–08:00  River Safari               11 / 12 people [Jamil ▾]      [Kingfisher (10 seats) ▾]   ☑
                                        Boat seats 10
16:00–18:00  River Safari                0 / 12 people [Not set ▾]    [Not set ▾]
20:00–22:00  Night Walk  Other time      4 / 20 people [Rosli ▾]      [Not set ▾]                 ☑
```

- **Rows** (`ActivityRunSheet`): every session of each available activity (`kind = activity`, since 2026-12-01; before, every Person facility), and every other time a Tentative or Confirmed booking of an activity takes ("Other time"). By facility order, then start time. Facilities (halls, kayaks, the public onsen) are left out. The [Day view](07-activities.md#day-view) shows the Guide and Boat picks only on activities that need them.
- **Booked** sums the Tentative and Confirmed quantities against How many, in `warning` when over. When the boat's seats are fewer than the people booked, "Boat seats 10" shows in `warning` under it.
- **Guide** and **Boat** are Selects with **Not set**, the available guides or boats, and the current pick if it was turned off since. A change saves at once with an optimistic update (`AssignFacilitySlotCrew`).
- The list icon opens the [Session Sheet](07-activities.md#session-sheet) (since 2026-12-01; before, the [Facility bookings report](05-timeline-and-report.md#facility-bookings-report) for that facility and date). That report is the participant list: each section heading ends with "Guide: Jamil · Boat: Kingfisher" when set, on screen and in the PDF, the Guide, Boatman and Boat columns carry them on every row (since 2026-12-17), and the Dietary remarks column is on by default.

`AssignFacilitySlotCrew` refuses, with an error toast and nothing written or logged:

| Refusal           | When                                                                                           | Toast                                                          |
| ----------------- | ---------------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| `guide_not_found` | A new guide that is turned off or belongs to another property                                  | "That guide is not available. Pick another."                   |
| `boat_not_found`  | The same for a boat                                                                            | "That boat is not available. Pick another."                    |
| `no_slot`         | The times are no session of the activity and no live booking on that date, or it is a facility | "This session is no longer on the run sheet. Reload the page." |

A pick that changes nothing writes and logs nothing. A change logs `facility.slot_crew_assigned` on the facility.

## Routes

| Route                                              | Name                                     | Needs                                 |
| -------------------------------------------------- | ---------------------------------------- | ------------------------------------- |
| `GET /p/{code}/activities?date=`                   | `activities.index`                       | `front-desk.view`, Facilities feature |
| `PUT /p/{code}/activities/{facility}/crew`         | `activities.assign`                      | `facilities.book`, Facilities feature |
| `GET/POST /p/{code}/settings/activities/guides`    | `settings.activities.guides.index/store` | `settings.manage`, Facilities feature |
| `PUT /p/{code}/settings/activities/guides/{guide}` | `settings.activities.guides.update`      | `settings.manage`, Facilities feature |
| `GET/POST /p/{code}/settings/activities/boats`     | `settings.activities.boats.index/store`  | `settings.manage`, Facilities feature |
| `PUT /p/{code}/settings/activities/boats/{boat}`   | `settings.activities.boats.update`       | `settings.manage`, Facilities feature |

Another property's facility, guide or boat in the URL is a 404 (scoped bindings).

## Not built

- A guide's or boat's own schedule across activities (one guide on two sessions at the same time is not refused).
- Guides and boats on the Timeline View's Facilities rows.

## Tests

`tests/Feature/Facilities/ActivityCrewTest.php`: settings with unique names and the permission; the rows (sessions, other times, places, Cancelled left out, Item facilities left out); picking, the no-change pick, Not set deleting the row, the report heading; the three refusals and another property's facility; the permissions and the feature flag; a constant query count. The dietary column is in `tests/Feature/Reports/FacilityBookingsReportTest.php`.
