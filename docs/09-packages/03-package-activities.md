# Package activities

## Purpose

A package can suggest the tours and activities it comes with, such as a river safari on day 2 and a night walk on day 3. The booking form pre-fills them; staff tick or untick each one and change its day, session and places. Nothing is booked until the booking saves. Works for any property with the Facilities feature, not one customer.

**Status: built** (2026-11-30, branch `feat/tanini-cross-property-packages`).

## Decisions

| Decision         | Rule                                                                                                                                                       |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pre-fill only    | A suggestion never books on its own. Only ticked rows are booked, when the booking saves.                                                                  |
| No double charge | A ticked activity is booked **In package**: no price, never posted. Its revenue is the plan's [inclusion](01-inclusions.md) of the activity's charge item. |
| Which plans      | Package plans only (`pricing_basis = Package`). The tab is on every package; it explains when the Facilities feature is off.                               |
| Capacity         | `BookFacility` checks the session and the places left. A full session refuses the whole booking, with the error on its row.                                |
| Permission       | Settings: `settings.manage`. Booking: the booking form's own permission (`reservations.manage`); no `facilities.book` needed, as the package sets them.    |
| Past and day use | A past, migrated or old stay and a day use booking get no activities.                                                                                      |
| Booking engine   | Not offered online yet. `CreateBooking` books activities only with a staff actor.                                                                          |

## Data model

```
rate_plan_activities  id, property_id (FK cascade), rate_plan_id (FK cascade), facility_id (FK restrict),
                      facility_session_id (nullable FK, null on delete), day_offset (0 = arrival day, CHECK <= 60),
                      is_default_selected (ticked on the form), position, timestamps
facility_bookings     + included_in_package boolean default false
                      CHECK (NOT included_in_package OR unit_amount IS NULL)
```

## Settings

Settings › Rate plans › {package} › **Activities** (icon `Compass`, after Inclusions). One row per activity: Activity, Stay day (Day 1 is the arrival day), Session (or "Pick on booking"), Ticked on booking, move up and down, remove. `SaveRatePlanActivities` replaces the list like `SaveRatePlanInclusions`: rows with an `id` change, new rows are added, rows left out are removed, and one `rate_plan.activities_updated` is logged when anything changed.

Refused (error toast, nothing written): an archived plan, a plan that is not a package, an `id` of another plan, a session of another facility, and an inactive facility the plan did not already use. A facility of another property fails validation.

| Route                                                     | Name                                    | Middleware                          |
| --------------------------------------------------------- | --------------------------------------- | ----------------------------------- |
| `GET /p/{property}/settings/rate-plans/{plan}/activities` | `settings.rate-plans.activities.edit`   | `can:settings.manage`               |
| `PUT /p/{property}/settings/rate-plans/{plan}/activities` | `settings.rate-plans.activities.update` | `can:settings.manage`, `facilities` |

## Booking form

The [booking form](../12-reservations/05-booking-form.md) gets an **Activities** tab (icon `Compass`, count of ticked rows) when a line's plan suggests activities. The server sends `packageActivities` (`PackageActivityOptionData`, from `PackageActivityOptions`): the suggestions of active package plans whose facility is active. The browser builds the rows (`activityRows()` in `package-activities.ts`): one per suggestion of a plan on a line, on arrival + its day (the last stay day when later), at its session or the first, with one place per guest for a per-person activity, else one. What staff change is kept by suggestion id. Only ticked rows are sent, as `activities[]` (`facility_id`, `booking_date`, `starts_at`, `ends_at`, `quantity`).

`CreateBooking` calls `BookPackageActivities` after the transfers. It books each pick through `BookFacility::forReservation` with `includedInPackage`, charged to the first overnight unit whose plan suggests it and whose stay covers the date (arrival to departure day). It refuses `activity_not_in_package` for any other pick, or with the Facilities feature off. A refused pick rolls back the whole booking; the error is keyed `activities.{n}` (the n-th ticked row).

## Where it shows

- Reservation **Activities** tab and the Front desk **Activities** run sheet: the booking, with an **In package** badge in place of a price. Editing it keeps no price (the price field is hidden).
- Night audit and **Post now**: never posted (`unit_amount` is null).
