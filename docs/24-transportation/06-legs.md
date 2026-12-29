# Legs

A **leg** is one room travelling one way in one mode: Boat in, Boat out, Transfer in, Transfer out. A boat leg sets the room's expected time, which then drives meals, the front desk lists, housekeeping order and the [Boat Manifest](10-manifests.md#boat-manifest). A road leg holds the pick-up time, flight and bags for the [Transfers page](09-transfers-page.md). Table and checks: [Data model](02-data-model.md#legs).

## Setting a leg

`SetTransportLeg` (`app/Actions/Transportation/`): `(User $actor, ReservationUnit $unit, TransportLegData $data): TransportLegResult`. `TransportLegData`: `mode`, `direction`, `charge_type`, `transport_route_id`, `transport_departure_id`, `boat_sailing_id` (a boat of that departure on the date, from the [Boat Trips board](08-boat-trips-board.md#row-menu)), `time`, `flight_number`, `bags`, `note`. It locks the unit row and does everything in one transaction:

1. Checks the unit can change the leg (`TransportLegAccess`).
2. Asks the mode's strategy to plan it (`TransportStrategy::plan`, [Strategy classes](02-data-model.md#strategy-classes)).
3. Writes or replaces the leg row.
4. Syncs the charge when the charge type, route or departure changed ([Charge](#charge)).
5. Logs `reservation.transport_leg_set` on the reservation: "Boat in: Scheduled boat 09:00 (Kuala Besut jetty)." or "Transfer in: Shared, Airport to hotel at 10:30."

**Boat legs** set the unit time:

| Charge type    | Boat in sets `arrival_time` to | Boat out sets `departure_time` to |
| -------------- | ------------------------------ | --------------------------------- |
| Scheduled boat | the sailing's `arrives_at`     | the sailing's `leaves_at`         |
| Charter, Own   | the time staff typed           | the time staff typed              |

- The sailing's time is the timetable time unless the date has a changed time ([Times](07-runs.md#times)), read with `SailingTimes::forTrip()`.
- With `boat_sailing_id`, the leg goes on that boat: stored as `transport_run_id` (null for the main sailing), and the unit time is that boat's time. A boat that is not a running sailing of the departure on the date is refused. Changing to another departure clears the run.
- A scheduled leg sent with no note keeps its note, so a note typed on the board survives a change of departure.
- A charter names its boat route. With one boat route, or one that serves the direction, the server takes it; with several and none picked, the leg keeps no route and the Transport tab shows ⚠ "Pick a route".

**Road legs** keep the unit time. A road leg on a van run that changes route or time stays on the run of the new time (`PlaceTransferOnRun`, [Van runs](07-runs.md#van-runs)).

**Moving to another departure, sailing or charge type clears the tick**, because the old tick no longer says anything. A note change keeps it.

| Check, in order                                                                               | Refusal               |
| --------------------------------------------------------------------------------------------- | --------------------- |
| The mode is on for the property ("Boats is not on for this property.")                        | `mode_off`            |
| The unit is open: In while Confirmed, Out while Confirmed or CheckedIn                        | `unit_not_open`       |
| Boat: the unit is not day use ("Day use bookings have no boat trips.")                        | `day_use`             |
| The charge type is one of the mode's                                                          | `charge_type`         |
| Scheduled boat: the departure is available, of the property and of the direction              | `departure_not_found` |
| Scheduled boat: it is not cancelled on the date ("The 09:00 boat in does not run on 12 Oct.") | `departure_cancelled` |
| Road, or a picked charter route: the route is available and of the mode                       | `route_not_found`     |
| Charter and Own: a time is given; Road: a pick-up time is given                               | `time_required`       |
| The charge can be added (`AddUnitAddOn` accepts it)                                           | `charge_not_found`    |

- `TransportLegRefusals` puts the words on the field.
- Seats are **never** a refusal. A full departure is a warning in the form ([Seats](#seats)).
- `ClearTransportLeg` removes the leg ("Not set" or "No transfer"), with the same unit checks. It removes the unposted charge rows, removes an emptied van run, and leaves the unit time as it is. Logs `reservation.transport_leg_cleared`.
- `SetTransportLegs` sets several legs in one transaction, in travel order (`SetTransportLegs::travelOrder()`: in by road then boat, out by boat then road). It locks every departure involved (shared, by id), then the units (by id). One refusal saves nothing and names the room ("Double · 104: …").
- When the stay moves, `SyncBoatTripsToStay` clears a boat leg's run and resets the time from the new date's main sailing, and `SyncTransfersToStay` moves road legs to the run of their new date. The stay change Actions call both in their transaction.

## Charge

`SyncLegCharge` is the one charge sync for every leg. It runs inside `SetTransportLeg` or `ClearTransportLeg`.

1. Removes the leg's unposted charge rows (`RemoveUnitAddOn`). A posted row is kept, with its link, and the toast warns: "The old charge is already posted. Reverse it on the folio if needed." The fix is `ReverseLine` on the folio. Nothing is reversed automatically.
2. Takes the fare from the mode's strategy (`chargeItemId`): Per person takes the departure's fare (boat, through `DepartureValues`) or the route's per person fare (road); Private takes the route's private fare (the charter price for a boat). **Included** and **Own** add nothing.
3. Adds it as an undated add-on through `AddUnitAddOn` and links the rows in `unit_transport_leg_add_ons`. A refused charge refuses the leg (`charge_not_found`), so a leg never goes without its charge.

- **Package skip.** No charge is added when the unit's rate plan includes the same charge item (`RatePlanIncludes::includesChargeItem`, any inclusion row). The inclusion line goes where the room goes ([Inclusions follow their room](../13-folio/03-routing.md#rules)).
- **Own add-on skip.** No charge is added when the room already has that item as its own add-on, such as one added automatically.
- **One charge per leg.** Boat in and Boat out each add their own. "Boat in by speedboat, own boat out" pays one fare. A Private road leg is charged per room; to share one private van, set it on one room.
- **Undated.** The add-on has no `service_date`, so it posts at check-in like other undated add-ons. An Out leg set after check-in gets the business date and posts in that night's audit ([add-on rule](../12-reservations/04-add-ons.md#addunitaddon)).
- **Child prices** apply to a per guest fare: the rows split by age group.
- **Label.** A charge row names its leg after its name and age group: "Speedboat · Child 4–11 · Boat in", "Airport van · Transfer in" (`AddOnLabel`). The label has no date: a posted line keeps its description, and a leg's date moves with the stay.
- **Party changes.** `ResyncLegCharges` writes the per person charges of both modes again when the party changes. A leg whose charge is already posted is left alone.
- Cancel, no-show and reinstate treat charge rows like any add-on. With **Also remove add-ons**, unposted charge rows go with their links; reinstate then brings back the leg without its charge, and staff set it again.
- A route's or departure's new fare applies to new legs only.

## Seats

- A departure's seat count for a date is the adults and children of every Confirmed, CheckedIn and CheckedOut unit with a scheduled leg on that departure and date, whichever of its sailings they are on. Every guest takes a seat, infants included.
- The limit is the departure's seats (or the route's), or the sum of its sailings' seats on a date with more than one boat ([Seats](07-runs.md#seats)).
- Pickers show "09:00 · 14 / 20 seats". A departure cancelled on the date is left out. Over the limit shows the count in the warning tone ("22 / 20") and the form says "This boat is over its 20 seats." Staff can still save.
- `BoatSeats` (`app/Services/Boats/`) counts for one date and one or more departures. The booking form reads `GET /p/{code}/reservations/boat-seats?direction=in&date=…` (`reservations.boat-seats`).
- Van seats are shown on the Transfers page only, against the vehicle's seats.

## Reservation page

### Transport tab

The reservation page's **Transport** tab (`reservations.transport`, `transportation` middleware), shown while the property uses at least one mode. The old `…/transfers` URL redirects to it.

```
 Leg                Type            Route                                Time   Flight · Bags   Boat or van      Fare
 ── Double · 104 ───────────────────────────────────────────────────────────────────────────────────────────────────
 🚐 Transfer in     Shared          Airport to jetty                     07:30  AK 6231 · 2 bags Van 1 · Razak    Airport van · 40.00   ✎
 ⛴ Boat in          Scheduled boat  Terminal Feri Menumbok · 09:00 → 09:45 09:45                MV Sand Bay 1    Speedboat · 50.00     ✎
 ⛴ Boat out         Not set         —                                    —      —               —                —                     ✎
 🚐 Transfer out    Not set         —                                    —      —               —                —                     ✎
```

- A row per room, mode and direction, in travel order. Only the modes the property uses. A cancelled or no-show room shows only the legs it kept; a day use room shows no boat rows (`ReservationTransport`, `TransportLegRowData`).
- Time is the boat's property-side time (the room's arrival or departure time) or the van's pick-up time. "Boat or van" is the van and driver of the van run, or the boat of the leg's sailing, else the departure's default boat. Fare is what the leg adds. A charter with no route shows ⚠ "Pick a route".
- ✎ shows only with `reservations.manage` while `TransportLegAccess` allows the leg. It opens the boat Change Dialog (a Route select for a charter when the property has several boat routes) or the transfer Dialog (`RoadLegDialog`: Type, Route, Pick-up time, Flight, Bags, Note; each Type shows the price it adds). "Not set" or "No transfer" removes the leg.
- Changes show on the Activity logs tab.
- **Transfer in parts** (2026-12-09, [Multi-leg transfers](11-multi-leg-transfers.md)). A road transfer has a row per part, with "Part 1 of 2" under the leg name and "Handover: …" under the route. The last part of a set transfer, below five parts, has **+ Add next part**: it opens the transfer Dialog for the next part. The Dialog's title names the part ("Transfer in, part 2 · Double · 104") and it has **Handover (optional)** on part 2 on and on every Transfer in. "No transfer" on a part removes that part (`DELETE …?part=2`) and moves the later parts down. The toast names the part ("Transfer in, part 2 saved.").
- On a partner lodge's stay of a [cross-property package](../09-packages/04-cross-property-packages.md), a new transfer or part starts as **In package** (`newTransferChargeType`, from `ReservationPackage::isPartnerStay()`).

### Units tab

- The unit panel has a **Boat** detail row under Stay, with the `ship` icon: "Boat In 09:00 boat ✎ · Out Own 11:30 ✎" (`UnitBoatTripData`). A scheduled boat shows by the time it leaves, so Boat in does not repeat the arrival time; a charter or own boat by the unit's time; or "Not set". The full line ("Scheduled boat · 09:00 Kuala Besut → 09:45") is its tooltip. Sand Bay asked to keep this row.
- **✎** ("Change boat in", "Change boat out") opens the same boat Change Dialog: Not set, the available departures with seats, Charter and Own boat, then Time and Note for Charter and Own.
- A leg on a departure that is now unavailable shows "unavailable" in the warning colour. The Dialog lists only available departures.
- A room with a road leg also shows a **Transfer** line ("In 07:30 Shared · Out Not set") with ✎ to the Transport tab. A transfer in parts shows its first part and the count: "In 06:00 Shared · 2 parts".
- The Units tab All view shows the boat texts as a second line under Stay. It is read only.

### Set boats

**⋯ More › Set boats** on the reservation header opens one Dialog with Boat in and Boat out for every open unit (Confirmed and CheckedIn). Boat in is read only on a CheckedIn unit. Day use units are left out. It sends `PUT …/reservations/{reservation}/transport` (`reservations.transport.set-many`, `TransportLegsRequest`) to `SetTransportLegs`. The request also takes `transfer_in` and `transfer_out`, but the Dialog has no transfer section yet ([Not built yet](01-overview.md#not-built-yet)). A transfer sets part 1 and keeps the other parts; `transfer_in: null` removes every part.

## Booking form

The staff booking form (New booking and Walk-in), the company portal and Add unit. Both forms pick the legs in two panels, **In** and **Out**, each with Boat then Transfer so the rows line up. One component (`TransportLegsField` and `transport-legs.ts`, in `components/pms/reservations/`) serves both forms. On the staff form the block is the **Transport** section of the **Rooms & guests** tab, under Guests (moved from Stay on 2026-12-29 after Tanini feedback).

```
Transport
How the guests get in and out. It applies to every room.

In · Arrival Mon 12 Oct                  Out · Departure Thu 15 Oct
┌──────────────────────────────────────┐ ┌──────────────────────────────────────┐
│ ⛴ Boat      [09:00 → 09:45 ▾]        │ │ ⛴ Boat      [Charter ▾]              │
│              12 of 20 seats left     │ │              Route [Menumbok ▾]      │
├──────────────────────────────────────┤ │              RM 600.00 per trip      │
│ 🚐 Transfer  [Airport to jetty ▾]     │ │              Note [            ]     │
│              Pick-up  Flight  Bags   │ ├──────────────────────────────────────┤
│              [07:30]  [AK 6231] [2]  │ │ 🚐 Transfer  [No transfer ▾]          │
└──────────────────────────────────────┘ └──────────────────────────────────────┘
```

- Each panel is a bordered, muted box with one row per leg. The row's icon and name sit on the left; the pick and its details sit on the right. On a phone the name goes above the pick.
- The heading names the stay date the direction belongs to (Arrival or Departure). The portal has no dates (`stayDates` left out), so it shows only In and Out.
- Both panels show Boat then Transfer. Saving still sets the legs in travel order (In: road then boat; Out: boat then road). A mode the property does not use has no row. On a phone the panels stack, In first.
- Seats are counted for the form's dates. A scheduled boat fills and locks the Stay time. On the staff form a line under the pick says so ("Sets the arrival time to 09:45."), because the Stay row is far above. Pick-up starts at the arrival time less the route's drive (In) or the departure time (Out). A Private transfer with several rooms says it is charged per room.
- On the staff form Transfer is type-to-search (`searchable`). The portal keeps a plain select.
- A charter shows **Route** when the property has more than one boat route, with the route's charter price under it. With one boat route the price shows under the Boat select. Without a picked route the server takes the one that serves the direction, else refuses with "Pick an available route."
- On the staff form a charter or own boat takes the Stay row time (In: arrival, Out: departure), so it has no Time field of its own.
- Day use hides the block: it takes no boat legs, and road legs are refused there too.
- The request sends `legs.{boat|road}.{in|out}` with the Transport tab's fields, checked by `TransportLegRules` (`StoreBookingRequest`, `StorePortalBookingRequest`). A road leg is ignored while Land transfers is off; a boat leg sent while Boats is off is refused. A past stay takes no legs (`StorePastStayRequest::takesLegs()`).
- One write path: `NewUnitData::$legs` holds both modes and `AddUnit` sets them in travel order, inside its transaction, so a booking stays all or nothing. A refused leg refuses the whole booking; the error shows under its leg (`legs.boat.in`), not on a room line (`ReservationResult::$leg`, `BookingResult::$leg`).
- **Parts** (staff form only). Under a set Transfer, **+ Add next part** adds a row "Part 2" with the same pick, Pick-up, Flight and Bags, and **Handover (optional)**, with "Remove part 2". Up to five parts. "No transfer" on part 1 drops the parts. The request sends them as `legs.road.{in|out}_parts` (parts 2 on, in order); a refused part shows under its own row (`legs.road.in_parts.0`). The portal may not send parts (`TransportLegRules::rules(allowsParts: false)`).
- Channel bookings arrive without legs. The [dashboard](#dashboard) lists rooms with no boat in.

### Company portal

- An agent sets legs when it books (one pick for every room) and on the booking (per room, Set boats, `portal.bookings.boats.update`). It uses the same Actions and rules as staff. See [Company portal](../23-company-portal/01-company-portal.md#booking).
- The portal has no stay time (`stayTimes` null): a charter or own boat shows **Boat time**, Pick-up starts empty, and no seats or over-seats warning show. The boat rows show while the property has a boat departure. One line under the block says the legs apply to every room and a private vehicle is charged for each. The page gets `transportRoutes`.
- `PortalBookingResult::$leg` names a refused leg, and `PortalBookingMessages` puts the portal's words on `legs.{mode}.{direction}` (for example "This transfer route is no longer offered. Pick another or leave it out."). A leg of a mode the property does not use is dropped.

### Add unit

**Add unit** on the reservation page copies the first unit's legs in travel order (`CopyableLegs`). A road leg keeps its route, charge type, pick-up time, flight, bags and note, and a transfer in parts copies every part with its handover; once one part is skipped, the parts after it are too ("Transfer in, part 2"). A scheduled boat whose departure is off, or a road leg whose route is off, is skipped and the toast names it ("Unit added. Transfer out was skipped. It is no longer available."). Add unit is not refused. A mode the property does not use, and boat legs on a day use reservation, are skipped silently.

## Meals

While Boats is on, kitchen counts use the unit times on the first and last day ([Meal entitlements](../07-meals/02-meal-entitlements.md#arrival-and-departure-times)):

| Day           | A meal counts when                               |
| ------------- | ------------------------------------------------ |
| Arrival day   | `arrival_time` is before the meal's `ends_at`    |
| Departure day | `departure_time` is after the meal's `starts_at` |
| Days between  | Always                                           |

- This trims the inclusion dates. It never adds a meal the plan does not include.
- It changes the kitchen counts only (`MealCounts`). Folio postings and prices do not change.
- An island full-board plan sets Lunch and Dinner to start on the arrival day and lets the boat time trim them.
- The two checks live in `MealTimeRule`. The [Meals column](03-routes.md#meals-column) on the Schedule shows the result for each departure.

## Front desk

- **Arrivals and Departures** (the reports) show a **Boat** column after the time column: Arrivals reads Boat in, Departures reads Boat out. It shows "09:00 boat", "Charter 10:30", "Own 11:30" or "—" (`BoatTimeLabel`). A day use unit shows "—". It is left out while Boats is off (`ReportColumn::$transportMode`).
- The **reservations list card** shows a boat line under Arrival and Departure while Boats is on (`ReservationBoatSummary`): one label when every unit agrees, "Mixed" when they differ and "—" when none has a leg. Day use is left out.
- Both reports order rows by date, then expected time, then id, so they come out in boat order.
- The [room status board](../19-housekeeping/01-room-status-board.md) sorts departures by `departure_time` and arrivals by `arrival_time`, so it follows the boat order.

### Dashboard

While Boats is on, the [To do today](../18-front-desk/04-dashboard.md#to-do-today) list gets one more row type after Arrival (`MissingBoatArrivals`):

| Row         | When                                                                                 | Button        |
| ----------- | ------------------------------------------------------------------------------------ | ------------- |
| **No boat** | A Confirmed unit arriving on the business date or the day after, with no Boat in leg | **Set boats** |

One row per reservation ("2 rooms"). **Set boats** goes to the reservation page.

## URLs

| Route                                                                                | Name                                         | Permission            |
| ------------------------------------------------------------------------------------ | -------------------------------------------- | --------------------- |
| `GET /p/{code}/reservations/{reservation}/transport`                                 | `reservations.transport`                     | `reservations.view`   |
| `GET …/reservations/{reservation}/transfers` (old link)                              | redirects to the Transport tab               | `reservations.view`   |
| `PUT, DELETE …/reservations/{reservation}/units/{unit}/transport/{mode}/{direction}` | `reservations.units.transport.set`, `.clear` | `reservations.manage` |
| `PUT …/reservations/{reservation}/transport`                                         | `reservations.transport.set-many`            | `reservations.manage` |
| `GET /p/{code}/reservations/boat-seats`                                              | `reservations.boat-seats`                    | `reservations.manage` |
| `PUT /portal/{code}/bookings/{reservation}/boats`                                    | `portal.bookings.boats.update`               | the company's user    |

`ReservationTransportController` uses `TransportLegRequest`. A unit of another reservation or property is a 404.
