# Boat trips

## Purpose

Record how each room's guests come in and go out: on a scheduled boat, on a charter, or on their own boat. The trip sets the room's expected time, which then drives meals, the front desk lists, housekeeping order, the boat fare and the [manifest](03-boat-manifest.md).

Needs the `Boats` feature (see [Boat settings](01-boat-settings.md#feature-flag)).

## Data model

```
unit_transport_legs  id, property_id, reservation_unit_id, mode (TransportMode, boat),
                   direction (TransportDirection), charge_type (BoatMode), transport_departure_id null → transport_departures (restrict),
                   transport_run_id null → transport_runs (null on delete),
                   note text null, ticked_at null, ticked_by null, timestamps
                   UNIQUE (reservation_unit_id, mode, direction)
                   CHECK (charge_type = 'scheduled') = (transport_departure_id IS NOT NULL)

unit_transport_leg_add_ons  id, unit_transport_leg_id → unit_transport_legs (cascade),
                   unit_add_on_id → unit_add_ons (cascade), timestamps
                   UNIQUE (unit_add_on_id)
```

Boat trips are stored in `unit_transport_legs` and `unit_transport_leg_add_ons` (renamed from `unit_boat_trips` and `boat_trip_add_ons` on 2026-11-30, ids kept). `UnitBoatTrip` reads the boat legs only (land transfers are the road legs), and the old `mode` column is now `charge_type`; request fields, `BoatTripData` and the activity log still call it `mode`. Land transfers join them next. See [Transportation](07-transportation.md).

- **One trip per unit per direction.** Trips are per unit, not per guest. A guest who travels apart from the rest of the room is booked as a separate unit.
- **No date column.** A Boat in trip is on the unit's arrival date, and a Boat out trip is on its departure date. Changing dates, extending a stay or an early check-out moves the trip with the unit. A sailing belongs to one date, so a trip whose date moves loses its `transport_run_id` and gets the main sailing's time on the new date (`SyncBoatTripsToStay`, called by the stay change Actions in the same transaction).
- **No time column.** The time is the unit's `arrival_time` (In) or `departure_time` (Out) ([Expected times](../12-reservations/01-reservation-shape.md#expected-times)). One fact, one place.
- `unit_transport_leg_add_ons` links a trip to the fare add-on rows it created. A fare with child prices writes several rows (adults, and one per charged age group), so it is a link table, not one column. Boats owns it, so `unit_add_ons` does not change. Like `unit_add_ons`, it has no `property_id`: it is always reached through its trip, which is property scoped (an exception to the models rule).
- A unit with no trip row means "not set yet".
- **`transport_departure_id` is what was booked; `transport_run_id` is the boat it actually goes on** (`boat_departure_id` and `boat_sailing_id` until 2026-11-30; requests and activity properties still use those names). Null means the date's main sailing of that departure ([Sailings](04-sailings.md#main-sailing)). Only the [Boat Trips board](05-boats-board.md) sets it (**Move to** and **Change boat**). The fare, the activity text and the pickers read the departure; the board, the manifest, seats and the unit time read the sailing.

## Enums

| Enum       | Cases (label)                                                       | Notes                                      |
| ---------- | ------------------------------------------------------------------- | ------------------------------------------ |
| `BoatMode` | Scheduled ("Scheduled boat"), Charter ("Charter"), Own ("Own boat") | `needsDeparture()` true for Scheduled only |

## Setting a trip

`SetBoatTrip` (`app/Actions/Boats/`): `(User $actor, ReservationUnit $unit, BoatTripData $data): BoatTripResult`. `BoatTripData`: `direction`, `mode`, `boat_departure_id` (Scheduled), `boat_sailing_id` (Scheduled, optional: the boat of that departure on the trip date, from the [Boat Trips board](05-boats-board.md#row-menu)), `time` (Charter and Own, `H:i`), `note` (optional). It takes a shared lock on the departure, then locks the unit row (the same order as `UpdateBoatDeparture`, so the two cannot deadlock), and does everything in one transaction:

1. Writes or replaces the trip row.
2. Sets the unit time:

| Mode         | Boat in sets `arrival_time` to | Boat out sets `departure_time` to |
| ------------ | ------------------------------ | --------------------------------- |
| Scheduled    | the sailing's `arrives_at`     | the sailing's `leaves_at`         |
| Charter, Own | the time staff typed           | the time staff typed              |

The sailing's time is the timetable time unless the date has a changed time ([Sailing times](04-sailings.md#times)). `SetBoatTrip` reads it with `SailingTimes::forTrip()`. Changing a trip to another departure clears `boat_sailing_id`.

When `boat_sailing_id` is sent, the trip goes on that boat: it is stored as `transport_run_id` (null for the main sailing) and the unit time is that boat's time. A boat that is not a running sailing of the departure on the trip date is refused (`departure_not_found`). Moving to another boat clears the tick, as `MoveBoatTrips` does.

A Scheduled trip sent with no note keeps its note, so a note typed on the board survives a change of departure. Charter and Own save the note as sent.

3. Syncs the fare (see [Fare](#fare)).
4. Logs `reservation.boat_trip_set` on the reservation: "Boat in: Scheduled boat 09:00 (Kuala Besut jetty)."

| Check, in order                                                                                          | Refusal               |
| -------------------------------------------------------------------------------------------------------- | --------------------- |
| The `Boats` feature is on for the unit's property                                                        | `boats_off`           |
| The unit is not day use ("Day use bookings have no boat trips.")                                         | `day_use`             |
| Boat in: the unit is Confirmed. Boat out: the unit is Confirmed or CheckedIn                             | `unit_not_open`       |
| Scheduled: the departure is available, of the property and of the same direction                         | `departure_not_found` |
| Scheduled: the departure is not cancelled on the trip date ("The 09:00 boat in does not run on 12 Oct.") | `departure_cancelled` |
| Charter and Own: a time is given                                                                         | `time_required`       |
| The fare can be added (`AddUnitAddOn` accepts it)                                                        | `fare_not_found`      |

- Seats are **never** a refusal. A full departure is a warning in the form (see [Seats](#seats)).
- `ClearBoatTrip` removes the trip ("Not set"), with the same unit checks. It removes the unposted fare rows and leaves the unit time as it is. Logs `reservation.boat_trip_cleared`.

## Fare

When the trip is Scheduled and its departure has a fare, the trip adds the fare as an add-on through `AddUnitAddOn` and links the rows in `unit_transport_leg_add_ons`. `SyncBoatFare` (`app/Actions/Boats/`) does this inside the `SetBoatTrip` or `ClearBoatTrip` transaction. A refused fare refuses the trip (`fare_not_found`, "This boat's fare is not available. Turn it on or change the departure's fare.") and nothing of the trip is saved, so a trip never goes without its fare.

- **One fare per trip.** The fare is one way, per guest: Boat in and Boat out each add their own. "Boat in by speedboat, own boat out" pays one fare.
- **Undated.** The fare add-on has no `service_date`, so it posts at check-in like other undated add-ons. A Boat out trip set after check-in gets the business date and posts in that night's audit (the existing [add-on rule](../12-reservations/04-add-ons.md#addunitaddon)). A fare dated on the departure day would post after the guest has left.
- **Child prices** apply: the rows split by age group as for any per-guest item.
- **Label.** A fare row names its trip's direction after its name and age group: "Speedboat Fare · Boat out", "Speedboat Fare · Child 4–11 · Boat in" (`AddOnLabel`, through `boat_trip_add_ons`). Both fares post at check-in on the arrival date, so the direction tells them apart on the folio. A charter charge linked to a trip gets the same suffix. The label has no date: a posted line keeps its description, and a trip's date moves with the stay. Lines posted before this change keep their old description.
- **Package skip.** No fare is added when the unit's rate plan has an inclusion for the same charge item (an island package that includes the boat). The check reads the plan through a Rates service (`RatePlanIncludes::includesChargeItem`), not the Rates models. Any inclusion row counts, whatever its amount or dates. It is read when the trip is set; a later plan change does not re-sync fare rows. The inclusion line itself goes where the room goes ([Inclusions follow their room](../13-folio/03-routing.md#rules)), so on an agent booking under MasterPays the agent pays the boat with the package.
- **Changing or clearing a trip** first removes the trip's unposted fare rows with `RemoveUnitAddOn`, then adds the new fare if there is one. A posted fare row is kept, and its link stays. The success toast then says, as a warning: "The old fare is already posted. Reverse it on the folio if needed." (the Dialog closes on success; Set boats shows the same). The fix is `ReverseLine` on the folio. Nothing is reversed automatically.
- **Charter** adds the property's charter charge once (`charter_charge_item_id`, set on the [Fares tab](01-boat-settings.md#charter)), as an undated add-on linked to the trip in `boat_trip_add_ons`, so changing or clearing the trip removes it while it is not posted. With no item set, or when a posted charter charge is kept, nothing is added. **Own** adds nothing.
- **Guest counts and stay changes** leave fare rows alone. Guest counts cannot change after booking, and stay changes leave undated rows as they are ([Add-ons rules](../12-reservations/04-add-ons.md#rules)), so fare rows keep their link. A future guest count change must link any new age-group fare row to its trip.
- Cancel, no-show and reinstate treat fare rows like any add-on: they stay as history and come back on reinstate. With **Also remove add-ons**, unposted fare rows are removed with the others and their links go with them. Reinstate then brings back the trip without its fare; staff add it again with **Change**.
- A departure's new fare applies to new trips only. Booked trips keep the fare rows they have.

## Seats

- A departure's seat count for a date is the adults and children of every Confirmed, CheckedIn and CheckedOut unit with a Scheduled trip on that departure and date, whichever of its sailings they are on. Every guest takes a seat, infants included.
- The limit is the departure's seats, or the sum of its sailings' seats on a date with more than one boat ([Seats](04-sailings.md#seats)).
- Pickers show "09:00 · 14 / 20 seats". A departure cancelled on the date is left out of the pickers for that date. Over the limit shows the count in the warning tone ("22 / 20") and the form says "This boat is over its 20 seats." Staff can still save.
- A departure with no seat limit shows no count in the picker.
- `BoatSeats` (`app/Services/Boats/`) counts for one date and one or more departures.

## Booking form

> **Step 12 (2026-12-01):** the staff booking form and the portal now send `legs.*` in one Transport block, and Add unit copies road legs too. See [Booking form](07-transportation.md#booking-form). This section is history until step 13 folds it in.

With the feature on, the booking form Stay row gets **Boat in** and **Boat out** after the times. Like the times, they apply to every line.

```
Arrival   [12 Oct 2026 | 14:00]   3 nights   Departure  [15 Oct 2026 | 12:00]
Boat in   [Scheduled · 09:00 Kuala Besut → 09:45 ▾]
Boat out  [Not set ▾]
```

- Each select lists **Not set**, the available departures of that direction with seats, **Charter** and **Own boat**.
- Picking a departure fills the matching time input with its property-side time and locks it. Picking Charter or Own unlocks the time and shows a **Note** input.
- Seats are counted for the form's arrival and departure dates. The form reads `GET /p/{code}/reservations/boat-seats?direction=in&date=2026-10-12` (`reservations.boat-seats`, `reservations.manage`, `boats`), which returns `{"seats": {"<departure id>": 14}}` from `BoatSeats::forDate`. The picker label shows the saved count. The over-seats warning also adds this booking's guests, in the browser only.
- A Scheduled trip sends no time: `SetBoatTrip` takes it from the departure. Charter and Own send the Stay row's arrival time (In) or departure time (Out).
- A refused trip refuses the whole booking (`AddUnit` throws `ReservationRefused`). The error shows on `boat_in` or `boat_out` on the Stay row, not on a line.
- **Day use has no boat trips.** A day use unit's times are its start and end, and a trip would overwrite them. The Boat row is hidden on day use, the request refuses `boat_in` and `boat_out` there, and Add unit copies no trips onto a day use reservation.
- The request sends `boat_in` and `boat_out` (each `BoatTripData` or null). `NewUnitData` gains `boat_trips`. `AddUnit` calls `SetBoatTrip` for each trip inside its transaction, so a booking stays all or nothing, as with add-ons.
- **Add unit** on the reservation page copies the first unit's trips, as it copies the times. A trip whose departure is now unavailable is skipped, and the toast says so ("Boat in 09:00 was skipped. It is no longer available."). Add unit is not refused. The copy is read by `CopyableBoatTrips` in the controller; `AddUnit` stays strict.
- Channel bookings arrive without trips, and a company portal booking without them when the agent leaves Boat in and Boat out on Not set. The [dashboard](#dashboard) lists them.

## Reservation page

The unit panel gets a **Boat** detail row under Stay, with the `ship` icon, on one line:

```
Boat   In 09:00 boat ✎ · Out Own 11:30 ✎
```

- Each direction shows its short text (`UnitBoatTripData::$short`): a scheduled boat by the time it leaves ("09:00 boat"), so Boat in does not repeat the arrival time that Stay shows; a charter or own boat by the unit's time ("Charter 10:30", "Own 11:30"); or "Not set". The full line ("Scheduled boat · 09:00 Kuala Besut → 09:45") is its tooltip (`summary`). The place is left out to keep the row short (Sand Bay feedback 2).
- The Units tab All view shows the same short texts as a second line under Stay: "In 09:00 boat · Out Own 11:30". It is read only; a row click opens the unit to change it.
- **✎** (an icon button, "Change boat in" or "Change boat out") opens a Dialog (`FormOverlay`, `md`) for that direction with the booking form's boat select: one list of Not set, the available departures with seats, Charter and Own boat, then **Time** and **Note** for Charter and Own. The button is "Save boat in" or "Save boat out". The [Boat Trips board](05-boats-board.md#row-menu) opens the same Dialog from **⋯ › Change boat** and **Set boat**.
- **✎** shows only while `SetBoatTrip` would accept the unit (Boat in while Confirmed, Boat out while Confirmed or CheckedIn) and the user has `reservations.manage`. Otherwise the row is read only. The server sends this as `canSetBoatIn` and `canSetBoatOut` (`BoatTripAccess`), and never for a day use unit.
- A trip on a departure that is now unavailable shows on the row with "unavailable" in the warning colour. The Dialog lists only available departures, so staff pick another.
- **⋯ More › Set boats** on the reservation header opens one Dialog with Boat in and Boat out for **every open unit** (Confirmed and CheckedIn). Boat in is read only on a CheckedIn unit. Day use units are left out. `SetBoatTrips` (`PUT …/reservations/{reservation}/boat-trips`, `reservations.boat-trips.set-many`) locks every departure involved (shared, by id), then the units (by id), and calls `SetBoatTrip` or `ClearBoatTrip` per unit and direction in one transaction. One refusal saves nothing and names the unit ("Double · 104: …"). Afterwards each unit can still differ.
- Trip changes show on the Activity tab with the `ship` icon.

## Meals

When the feature is on, kitchen counts use the unit times on the first and last day ([Meal entitlements](../07-meals/02-meal-entitlements.md#arrival-and-departure-times)):

| Day           | A meal counts when                               |
| ------------- | ------------------------------------------------ |
| Arrival day   | `arrival_time` is before the meal's `ends_at`    |
| Departure day | `departure_time` is after the meal's `starts_at` |
| Days between  | Always, as now                                   |

- This trims the inclusion dates. It never adds a meal the plan does not include.
- It changes the **kitchen counts** only (`MealCounts`). Folio postings and prices do not change.
- An island full-board plan sets Lunch and Dinner to start on the arrival day and lets the boat time trim them.
- Example: a boat in that arrives 12:45 counts lunch (ends 14:30). A boat out that leaves 12:00 does not count lunch (starts 12:00).
- The two checks live in `MealTimeRule`. The [Meals column](01-boat-settings.md#meals-column) on Departures shows the result for each departure.

## Front desk

- **Arrivals and Departures** (the reports; the dashboard lists follow with the dashboard) show a **Boat** column after the time column: Arrivals reads Boat in, Departures reads Boat out. It shows "09:00 boat", "Charter 10:30", "Own 11:30" or "—" (`BoatTimeLabel`). The time is the unit's expected time. A day use unit shows "—". The column is visible by default and is left out of the layout while the feature is off (`ReportColumn::$feature`).
- The **reservations list card** shows a boat line under Arrival and Departure when the feature is on: a ship icon (tooltip "Boat in" or "Boat out") and the label. `ReservationBoatSummary` reads the units the card counts, leaves day use out, shows one label when every unit agrees, "Mixed" when they differ and "—" when none has a trip. A day use only reservation has no line. The List view is unchanged.
- Both reports order rows by date, then expected time, then id, for every property. So they come out in boat order.

### Dashboard

With the feature on, the [To do today](../18-front-desk/04-dashboard.md#to-do-today) list gets one more row type after Arrival:

| Row         | When                                                                                  | Button        |
| ----------- | ------------------------------------------------------------------------------------- | ------------- |
| **No boat** | A Confirmed unit arriving on the business date or the day after, with no Boat in trip | **Set boats** |

One row per reservation ("2 rooms"). Today or Tomorrow shows as its own part of the row. **Set boats** goes to the reservation page, where the boats Dialog lives.

## Housekeeping

The [room status board](../19-housekeeping/01-room-status-board.md) sorts departures by `departure_time` and arrivals by `arrival_time`. This works for every property. With boats, it follows the boat order.

## Permissions

`reservations.manage` sets and clears trips. `reservations.view` sees them. No new permission.

## Lessons from wastays

wastays stored `boat_in_at`, `boat_out_at`, `boat_in_type` and `boat_out_type` on each `booking_guest`, copied again on `reservation_import_rows`, with times as strings in some places. The date lived inside the datetime, so a date change needed `Boats::ResolveTimes` to rebuild it. estatell stores one trip per unit and direction, keeps the time on the unit and takes the date from the stay.

## Automatic fare items

A room that already has the departure's fare item as its own add-on, such as one added automatically, is not charged the fare again when a trip is set.

## Company portal

An agent sets boats when it books (one pick for every room) and on the booking (per room). It uses the same Actions and rules as staff, and it does not see seat counts. See [Company portal](../23-company-portal/01-company-portal.md#booking).
