# Transportation

## Purpose

Boats ([01](01-boat-settings.md)–[05](05-boats-board.md)) and [Land transfers](06-land-transfers.md) were built as two modules with their own tables. They record the same thing: how a room's guests travel in and out, at what price, on which vehicle and with which crew. Two modules meant the same facts were typed twice and every change had to be made twice. A lodge that uses both (Kinabatangan: road to the jetty, then a boat) saw them on two tabs and two boards.

Transportation is one module on one set of `transport_*` tables. Boats and Land transfers become two **modes** of it.

**Status: in progress, steps 1–10 built** (decided with the owner 2026-11-30, on `refactor/transportation`). Built one step per commit; see [Build order](#build-order). Until a step is built, the docs 01–06 describe what runs.

## Decisions

| #   | Decision                                                                                                                                                                                                       |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | One module, one set of tables. `TransportMode` (Boat, Road) says which mode a row belongs to.                                                                                                                  |
| 2   | One feature flag, `Transportation`, with child toggles Boats and Land transfers, stored as a list like [Door locks](../27-door-locks/) providers.                                                              |
| 3   | A **route** is where guests travel between, with the default price, time and vehicle. It is two-way: it holds both In and Out.                                                                                 |
| 4   | A **departure** is a fixed time on a route (the timetable). It fills in only what differs from its route. A route with no departures runs on demand (staff type a pick-up time).                               |
| 5   | A **run** is one real trip on one date: a vehicle, its crew and its time. Boat sailings and van runs are both runs. Van runs are stored from now on, not worked out in the browser.                            |
| 6   | A **leg** is one room travelling one way in one mode. A room can have a road leg and a boat leg in the same direction.                                                                                         |
| 7   | Prices: **Per person** (scheduled boat, shared van), **Private** (charter, private vehicle), **Included** (in the package), **Own** (own boat, no charge).                                                     |
| 8   | One list of vehicles (boats and vans) and one list of crew (skippers, crew, drivers). A person can drive in the morning and crew a boat in the afternoon.                                                      |
| 9   | Behaviour that differs by mode lives in strategy classes (`BoatTransport`, `RoadTransport`), chosen by `TransportMode::strategy()`. For example, a boat sets the room's arrival time; a van does not. Step 11. |
| 10  | `feat(transportation): run kinds and the Vans board on stored runs`                                                                                                                                            | `SailingKind` and `BoatJobType` become `RunKind` and `RunJobType`; the Vans board groups transfers by their stored run. Done |
| 10b | `feat(transportation): redesign the Transfers page`                                                                                                                                                            | The run sheet: List and Vans board tabs, a group per van run, the road leg tick and note                                     |
| 11  | Permissions do not change: `settings.manage` for settings, `reservations.view` and `reservations.manage` for legs, runs and boards.                                                                            |
| 12  | A **fare** is a Transport charge item, either per guest or once per trip. Each fare picker lists only the fares that fit it, so rate plan inclusions work the same for road as for boat. See [Fares](#fares).  |

## Feature flag

Built in step 8.

- Pennant feature `Transportation` (`App\Features\Transportation`, `#[Name('transportation')]`), off by default. Its value lists the modes the property uses, like [Door locks](../27-door-locks/) providers: `["boat"]`, `["road"]` or `["boat", "road"]`.
- On the admin Features tab it is one switch with two ticks, Boats and Land transfers (`TransportMode::featureLabel()`). Turning it on ticks both; at least one stays ticked. `PlatformFeature::choiceOptions()` gives the ticks and `SetPropertyFeature` stores them, the same path as Door locks.
- Code asks `Transportation::allows($property, TransportMode::Boat)`. The `boats` and `transfers` middleware, the menus, reports (`ReportKey::transportMode()`, `ReportColumn::$transportMode`) and the booking form check one mode each.
- The step's migration turns each property's `boats` and `transfers` rows into one `transportation` row and deletes them. A stored `false` does not count as on.

## Data model

```
transport_vehicles        id, property_id, mode (TransportMode), name ≤ 60, registration ≤ 30 null,
                          seats int null, active, timestamps
                          UNIQUE (property_id, mode, lower(name)); CHECK seats IS NULL OR seats > 0

transport_crew            id, property_id, name ≤ 60, phone ≤ 30 null,
                          works_for ≤ 60 null (a subcontractor; null = own staff), active, timestamps
                          UNIQUE (property_id, lower(name))

transport_routes          id, property_id, mode, name ≤ 60, place ≤ 120, minutes int null, seats int null,
                          per_person_charge_item_id null → charge_items (restrict),
                          private_charge_item_id null → charge_items (restrict),
                          default_vehicle_id null → transport_vehicles (null on delete), active, timestamps
                          UNIQUE (property_id, mode, lower(name))

transport_departures      id, property_id, transport_route_id → transport_routes (restrict),
                          direction (TransportDirection), leaves_at time, arrives_at time,
                          pickup_point ≤ 150 null, seats int null, charge_item_id null → charge_items (restrict),
                          default_vehicle_id null → transport_vehicles (null on delete), active, timestamps
                          UNIQUE (transport_route_id, direction, leaves_at); CHECK arrives_at > leaves_at

transport_departure_crew  id, transport_departure_id (cascade), transport_crew_id (restrict), in_charge, timestamps
                          UNIQUE (transport_departure_id, transport_crew_id); UNIQUE (transport_departure_id) WHERE in_charge

transport_runs            id, property_id, mode, date, kind (RunKind: guests | job), direction null,
                          transport_departure_id null,
                          leaves_at time null, arrives_at time null, pickup_point null,
                          vehicle_id null → transport_vehicles (restrict), job_type null, note ≤ 500 null,
                          cancelled_at, cancelled_by, done_at, done_by, timestamps
                          (the CHECKs of boat_sailings carry over)

transport_run_crew        id, transport_run_id (cascade), transport_crew_id (restrict), in_charge, timestamps

unit_transport_legs       id, property_id, reservation_unit_id (cascade), mode, direction,
                          charge_type (TransportChargeType), transport_route_id null, transport_departure_id null,
                          transport_run_id null (null on delete), pickup_time time null,
                          flight_number ≤ 10 null, bags 0–99 null, note null, ticked_at, ticked_by, timestamps
                          UNIQUE (reservation_unit_id, mode, direction)

unit_transport_leg_add_ons  id, unit_transport_leg_id (cascade), unit_add_on_id (cascade), timestamps
                            UNIQUE (unit_add_on_id)
```

- A route's `per_person_charge_item_id` and a departure's `charge_item_id` must be a per guest fare; a route's `private_charge_item_id` must be a once per trip fare ([Fares](#fares)).
- A departure's null `seats`, `charge_item_id` and `default_vehicle_id` mean "the route's". One service resolves the effective value, so no screen reads the columns by hand.
- `pickup_point` on a departure is only for a boarding point that is not the route's place, such as "Resort jetty" on a Boat out.
- `transport_run_id` on a leg means two things by mode: on a boat leg null is the date's main sailing of its departure; on a road leg null is "no van yet". Both stay (decided 2026-11-30); the leg model documents it.
- Every boat query on `transport_runs` uses `TransportRun::ofMode(TransportMode::Boat)`. A van run is a guest run with no departure, the same shape as a boat extra trip (step 8b).
- Leg checks by mode: a Road leg needs a route and a pick-up time and is Per person, Private or Included. A Boat leg is Per person, Private or Own; Per person needs a departure.
- No date column on legs or departures, as today: In is on the unit's arrival date, Out on its departure date.

## Enums

| Enum                  | Cases                                              | Notes                                                                                                                                                                                                          |
| --------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `TransportMode`       | Boat, Road                                         | `strategy()`                                                                                                                                                                                                   |
| `TransportDirection`  | In, Out                                            | Replaces `BoatDirection` and `TransferDirection` (step 7d). `label(TransportMode)`: "Boat in", "Transfer in"                                                                                                   |
| `TransportChargeType` | PerPerson, Private, Included, Own                  | The label comes from the mode: Boat "Scheduled boat", "Charter", "Own boat"; Road "Shared", "Private vehicle", "In package". Comes with steps 11–12, which rebuild the request fields and screens that send it |
| `RunKind`             | Guests, Job                                        | Replaced `SailingKind` (step 10)                                                                                                                                                                               |
| `RunJobType`          | Diesel, Linen, Supplies, Staff, Maintenance, Other | Replaced `BoatJobType` (step 10)                                                                                                                                                                               |

## Fares

Fares tab and pickers: built in step 9c. The one charge sync: step 11. Before 9c only the boat departure picker listed Transport items; road and charter pickers listed every priced charge item, of any category or charging unit.

- A fare is a charge item in the Transport category, never added to bookings automatically. It is **per guest** (`PerGuest`) or **once per trip** (`PerItem`, quantity 1).
- Settings › Transportation › Fares (`TransportFareController`) shows for both modes. It lists every Transport charge item with one of those two units, available or not (`TransportFares::query()`). A Transport item of another unit is not listed; it stays on Charge items. **Add fare** (`CreateTransportFare`) fixes the category and the auto-add flag, and offers only the two units as two choice cards, "Per guest" and "Once per trip", each with an icon and a line on when to use it. `UpdateTransportFare` saves the same; the Available switch sends no unit, so the fare keeps its own.
- A once per trip fare has no Children section and shows "—" in the Children column. The price column is "Price", with the unit under the name.
- **Used by** counts available routes and available departures ("1 route, 2 departures"). A fare that either uses cannot be turned off: the switch is disabled with the reason, and `UpdateTransportFare` and the charge item page refuse it ("This fare is used by an available route or departure. Change their fare first."). A fare any route or departure uses cannot be added to every new booking.
- The Charter section shows only when the property uses boats. It lists once per trip fares (`SetCharterChargeItem`, `settings.transportation.charter`; the PUT is a 404 without boats).
- The pickers filter by unit. The labels follow the mode:

| Picker            | Boat label     | Road label      | Lists                         |
| ----------------- | -------------- | --------------- | ----------------------------- |
| Route, Per person | Scheduled boat | Shared          | Per guest fares               |
| Route, Private    | Charter        | Private vehicle | Once per trip fares           |
| Departure fare    | Fare           | (no departures) | Per guest fares, or "Route's" |

- A picker lists available fares of its unit with a fixed price and auto-add off (`TransportFares::options()`). An item a route, departure or the charter already has that does not fit stays until staff change it. Nothing is cleared silently. On a route page it is the field's value but not listed, with a warning under the field (`TransportFares::notFareReason()`, for example "Airport transfer is charged per stay, so it isn't a fare. Pick a fare or create one."); the Routes list marks it ⚠ with the same text on hover. The departure form and the charter list still show it as "(Not a fare)". A save that keeps that item passes; any other item that is not a fare of the unit is refused: "Pick an available fare charged per guest." or "…once per trip."
- Until step 11, `SyncBoatFare` and `SyncTransferCharge` keep their code. Step 9 only changes where they read the price: road from the transport route, boat from the departure (its own columns stay filled).
- Step 11: one charge sync for every leg (replaces `SyncBoatFare` and `SyncTransferCharge`). It skips the fare when the rate plan includes it (`RatePlanIncludes::includesChargeItem`) and when the room already has that item as its own add-on. Road gains that second check; today only boat has it.
- **Included** and **Own** add nothing, as today.

## Data migration

Each step's migration copies the old rows into the new table, checks the counts match, and only then drops the old table. A count mismatch throws and the transaction rolls back.

| Old                                          | New                                                                                                                                                                                                                                                                                                                                                    |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `boats`, `transfer_vehicles`                 | `transport_vehicles` (mode Boat, Road). `plate` becomes `registration`                                                                                                                                                                                                                                                                                 |
| `boat_crew_members`, `transfer_drivers`      | `transport_crew`. A boat crew member and a driver with the same name at one property become one row                                                                                                                                                                                                                                                    |
| `transfer_routes`                            | `transport_routes` (mode Road), in step 9b. An In and an Out route with the same place, minutes and both prices merge into one, named after the In route. A route that does not merge keeps its direction until step 11, so it shows only in its own picker. `shared_charge_item_id` becomes `per_person_charge_item_id`; charge items are not changed |
| `boat_departures`                            | Renamed `transport_departures` (step 5), each on one Boat route per property per pick-up point, whatever the direction. No pick-up point: "Main jetty"                                                                                                                                                                                                 |
| `property_settings.charter_charge_item_id`   | The private price of the property's Boat routes, in step 11 (a charter leg has no route before then). A charter leg uses the route for its direction when the property has one; otherwise staff pick the route on the Transport tab. The column is then dropped                                                                                        |
| `boat_sailings`, `boat_sailing_crew`         | Renamed `transport_runs` (mode Boat), `transport_run_crew` (step 6)                                                                                                                                                                                                                                                                                    |
| Van runs (vehicle and driver per transfer)   | `transport_runs` (mode Road, step 6b): one run per date, direction, pick-up time, vehicle and driver; the driver is in charge. The route stays on the transfer                                                                                                                                                                                         |
| `unit_boat_trips`, `unit_transfers`          | `unit_transport_legs` (boat trips renamed in step 7a, transfers copied in 7c). Scheduled → Per person, Charter → Private, Own → Own; Shared → Per person, Private → Private, Included → Included                                                                                                                                                       |
| `boat_trip_add_ons`, `unit_transfer_add_ons` | `unit_transport_leg_add_ons`                                                                                                                                                                                                                                                                                                                           |

**Step 9b on the dev copy** (2026-11-30): Sand Bay's Sandakan Airport In and Out routes merged into "Sandakan Airport to Resort"; "KK City to Resort" stays In only with its private price; both boat routes got 8 seats and the Speedboat fare; all 8 road legs kept their route.

**Checked on Sand Bay** (local copy, 2026-11-30). Boat in leaves from Terminal Feri Menumbok and Boat out uses Terminal Labuan, so a route per pick-up point fits and a route per property does not. Sand Bay gets two routes. All six departures share 8 seats and the Speedboat fare. Step 9b copies them up to the route and leaves the departure columns filled; step 11 clears them once one resolver reads the route's value everywhere.

Activity log entries keep their old event names (`reservation.boat_trip_set`, `reservation.transfer_set`). New entries use `transport.*` and `reservation.transport_leg_*`.

## Settings

Built in steps 9a, 9b and 9c. Settings sidebar: one **Transportation** item (icon `ship`, `settings.manage`), shown when the feature has at least one mode. It replaces the Boats and Transfers items. One tab bar (`TransportationSettingsTabs`) shows only the tabs of the property's modes:

```
Settings › Transportation
 [ Routes ]  Fares  Vehicles  Crew
 └──────────── shared ────────────┘
```

| Tab      | Mode   | Page                                                 |
| -------- | ------ | ---------------------------------------------------- |
| Routes   | Shared | below; a boat route's departures are on its Schedule |
| Fares    | Shared | [Fares](#fares), built in 9c                         |
| Vehicles | Shared | below                                                |
| Crew     | Shared | below                                                |

`/settings/transportation` opens Routes. Every tab shows for both modes, so the tab bar takes no modes. Old `settings/boats/fares` links redirect to Fares.

### Routes tab

Built in step 9b.

```
Routes                                                                     [+ Add route]
 Available  Name                              Mode  Pick-up and drop-off  Min  Seats  Per person  Private
 [●  ]      Sandakan Airport to Resort        Road  Sandakan Airport …    40   —      —           —         Edit
 [●  ]      KK City to Resort  [Transfer in only]  Road  Kota Kinabalu …  120  —   —     Airport transfer · RM 150  Edit
 [●  ]      Terminal Feri Menumbok            Boat  Terminal Feri …       —    8      Speedboat · RM 50  —  Edit
```

- Every route of the property's modes, by mode, then name. A toolbar searches name and place, and, when the property uses both modes, has All, Boat and Road toggles (each with its icon); both filter in the browser. The Mode column shows only when the property uses both modes, as a toned badge with an icon (`TransportMode::tone()`: Boat info, Road neutral). Seats show with a seat icon. Each price cell has the fare's name, then its plain amount; the currency is in the header. A route of a mode that is off is not listed and its update route is a 404.
- A road route that kept one direction in the move shows a "Transfer in only" or "Transfer out only" badge and is offered only in that direction's picker (`TransportRoute::scopeServing()`). A new route is two-way. Step 11 makes the rest two-way.
- The name and **Edit** open the [route page](#route-page).
- **Add route** opens a Sheet, and saving opens the new route's page: Mode (only on Add, and only when both modes are on; set once), Name, Pick-up and drop-off at, Minutes, Seats, the per person price ("Shared" for road, "Scheduled boat" for boats, from `TransportMode::perPersonPriceLabel()`), the private price (road only, "Private vehicle"), Default vehicle (active vehicles of the route's mode). A name is unique per property and mode. The price pickers list the [fares](#fares) of their unit. The Sheet cannot open the fare Sheet (one overlay level), so a hint under each price says: "No price yet? Add the route, then create one on its page."
- A boat route has no private price until step 11: the charter price stays on the Fares tab.
- `SaveTransportRoute` logs `transport_route.created` or `.updated`. Older entries keep `transfer_route.*`.

### Route page

Like the room type page (`RouteShell`, a Detail workspace with no rail): the header is the route's name with its mode, "… only" and Unavailable badges and a back link to Routes. Its own tabs are links. The breadcrumbs are Transportation › Routes › {route} › {tab}; the route crumb switches to another route on the same tab (`TransportRouteSwitchData`).

| Tab          | URL                         | Content                                                                                                                                                 |
| ------------ | --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Details      | `…/routes/{route}`          | The route's form in one settings section with a save bar, ending in a Prices sub-heading. It sends no `active`: the Available switch stays on the list. |
| Schedule (n) | `…/routes/{route}/schedule` | Boat routes only (a road route's is a 404): the departures, below                                                                                       |

### Route prices

Staff set a route's prices on its page. The Details card ends with a **Prices** sub-heading (the ticket icon of the Fares tab): "What a trip on this route costs. Pick a fare, or create one." Under it, one field per price: "Scheduled boat price" for a boat route; "Shared price" and "Private vehicle price" for a road route.

```
 Default vehicle
 [None                      ▾]
 ──────────────────────────────────────────────────────────
 [🎫] Prices
      What a trip on this route costs. Pick a fare, or create one.
 Shared price                      Private vehicle price
 [No charge                 ▾]     [Airport transfer           ▾]
 Charged per guest when a room     ⚠ Airport transfer is charged per stay,
 takes the shared van.               so it isn't a fare. Pick a fare or create one.
```

- Each field (`RoutePriceField`) lists No charge, the fares of its unit with their amounts, then **New fare**.
- **New fare** opens the fare Sheet over the page with the field's unit picked and the other unit's card disabled (no Children for once per trip), titled "{field} for {route}", and the name "{route} · {field}" to start from. The fare saves at once (`settings.transportation.fares.store` returns to the page it came from and flashes `fareAdded`); the field then picks it. The route itself changes only on **Save details**, and the page keeps its unsaved fields meanwhile.
- One card and one save: two saves on a short page would leave staff unsure which to press.

### Schedule

A boat route's departures: the old Departures tab, one route at a time (`settings/transportation/schedule`). One section per direction (`PanelHeading` with Add departure); a direction with no departures says so in one line instead of an empty table. The Pick-up point column shows only when a departure boards somewhere other than the route's place.

- A new departure goes on the route in the URL. Its pick-up point no longer picks the route; it is only a boarding point that is not the route's place. A route is not removed when it has no departures.
- A departure's empty seats, fare or default boat takes the route's. The form names the route's value ("Route's (Speedboat)"). `DepartureValues` resolves the effective value for the booking form, the Boats board, the main sailing's boat and the fare sync, so no screen reads those columns by hand.
- Two departures of one route cannot leave at the same time in one direction.

### Vehicles

```
Vehicles                                                      [+ Add vehicle]
 Available  Name            Mode   Registration   Seats
 [●  ]      MV Sand Bay 1   Boat   SA10716        20      ✎
 [●  ]      Van 1           Road   SA 1234 B      10      ✎
```

- Every vehicle of the property's modes, boats first, then by name. A vehicle of a mode that is off is not listed and its update route is a 404. The Mode column shows only when the property uses both modes.
- **Add vehicle** and ✎ open a Dialog: Mode (only on Add, and only when both modes are on), Name, Registration (optional, ≤ 30), Seats (optional). **The mode is set once:** an edit keeps it, whatever is sent. A name is unique per property and mode, so a boat and a van may share one.
- The Available switch and toasts work as on the other settings lists ("Van 1 is unavailable.").
- `SaveTransportVehicle` logs `transport_vehicle.created` or `.updated`. Older entries keep `boat.*` and `transfer_vehicle.*`.

### Crew

```
Crew                                                          [+ Add crew member]
 Available  Name    Phone           Works for
 [●  ]      Din     +60132221111    Own staff     ✎
 [●  ]      Jimmy   +60198887766    Kina Tours    ✎
```

- One list of skippers, boat crew and drivers (Decision 8). Who is in charge is set per departure and per run, not here.
- Dialog: Name, Phone (optional, the shared phone field; stored as E.164, a number without a country code is read as one of the property's country), Works for (optional; empty is own staff).
- `SaveTransportCrewMember` logs `transport_crew.created` or `.updated`. Older entries keep `boat_crew_member.*` and `transfer_driver.*`.

### Routes

| Route                                                                                         | Name                                          |
| --------------------------------------------------------------------------------------------- | --------------------------------------------- |
| `GET /p/{code}/settings/transportation`                                                       | `settings.transportation`                     |
| `GET, POST …/settings/transportation/routes`, `GET, PUT …/{transportRoute}`                   | `settings.transportation.routes.*`            |
| `GET …/routes/{transportRoute}/schedule`                                                      | `settings.transportation.routes.schedule`     |
| `POST …/routes/{transportRoute}/departures`, `PUT, DELETE …/{departure}`                      | `settings.transportation.routes.departures.*` |
| `GET, POST …/settings/transportation/vehicles`, `PUT …/{vehicle}`                             | `settings.transportation.vehicles.*`          |
| `GET, POST …/settings/transportation/crew`, `PUT …/{crewMember}`                              | `settings.transportation.crew.*`              |
| `GET …/settings/boats/boats`, `…/transfers/vehicles` (old links)                              | redirect to Vehicles                          |
| `GET …/settings/boats/crew`, `…/transfers/drivers` (old links)                                | redirect to Crew                              |
| `GET …/settings/boats`, `…/boats/departures`, `…/transfers`, `…/transfers/routes` (old links) | redirect to Routes                            |

All need `settings.manage` and the `transportation` middleware (404 while no mode is on). A vehicle, crew member or route of another property is a 404, and so is a departure of another route.

## Screens

The screens change after the tables, from step 8.

| Today                                                            | Transportation                                                                                      |
| ---------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Settings › Boats (4 tabs), Settings › Transfers (3 tabs)         | Settings › Transportation: Routes (each route has Details and Schedule tabs), Vehicles, Crew, Fares |
| Front desk › Boat Trips, Front desk › Transfers                  | Unchanged: two pages, each for its own mode (decided 2026-11-30)                                    |
| Reservation Boats row and Transfers tab                          | One Transport tab, legs in travel order                                                             |
| Boat in, Boat out, Transfer in, Transfer out on the booking form | In and Out, each with one or more legs                                                              |
| Admin Features: Boats, Land transfers                            | Transportation, with Boats and Land transfers ticks                                                 |

## Build order

One commit each, on `refactor/transportation`. Steps 3–7g change the data layer only, step 8 the admin Features tab only. The screens look the same after each one, except that Settings › Boats › Crew and Settings › Transfers › Drivers both list the one shared crew list (Decision 8). The affected tests pass after each step.

Revised 2026-11-30: step 9 had leg work in it (the one charge sync, the charter price) that needs step 11's charge type, so it moved there. A step is not split into smaller commits unless its tests fail.

| #   | Commit                                                                           | Replaces                                                                                                                                                                                                                                                                                                        |
| --- | -------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | `docs(transportation): move the boat and transfer docs into one folder`          | Done                                                                                                                                                                                                                                                                                                            |
| 2   | `docs(transportation): plan the Transportation module`                           | This doc                                                                                                                                                                                                                                                                                                        |
| 3   | `refactor(transportation): share one vehicles table`                             | `boats`, `transfer_vehicles`. Done                                                                                                                                                                                                                                                                              |
| 4   | `refactor(transportation): share one crew table`                                 | `boat_crew_members`, `transfer_drivers`. Done                                                                                                                                                                                                                                                                   |
| 5   | `refactor(transportation): add routes and put boat departures on them`           | `boat_departures` (renamed), `boat_departure_crew` (renamed). Done                                                                                                                                                                                                                                              |
| 6   | `refactor(transportation): turn boat sailings into runs`                         | `boat_sailings`, `boat_sailing_crew` (renamed). Done                                                                                                                                                                                                                                                            |
| 6b  | `refactor(transportation): store van runs`                                       | Van and driver on each transfer. Done                                                                                                                                                                                                                                                                           |
| 7a  | `refactor(transportation): rename boat trips to legs`                            | `unit_boat_trips`, `boat_trip_add_ons` (renamed). Done                                                                                                                                                                                                                                                          |
| 7b  | `refactor(transportation): give legs a mode and a charge type`                   | `unit_transport_legs.mode` (BoatMode) renamed `charge_type`; `mode` boat on every row. Done                                                                                                                                                                                                                     |
| 7c  | `refactor(transportation): move transfers onto legs`                             | `unit_transfers`, `unit_transfer_add_ons` (copied, new ids); the add-on link column becomes `unit_transport_leg_id`. Done                                                                                                                                                                                       |
| 7d  | `refactor(transportation): one direction enum`                                   | `BoatDirection`, `TransferDirection`. Done                                                                                                                                                                                                                                                                      |
| 7e  | `refactor(transportation): one run column on legs and the crew columns`          | Legs' `boat_sailing_id` (into `transport_run_id`); the crew tables' `boat_sailing_id`, `boat_departure_id`, `boat_crew_member_id`. Done                                                                                                                                                                         |
| 7f  | `refactor(transportation): rename the departure columns`                         | `boat_departure_id` on legs and runs. Done                                                                                                                                                                                                                                                                      |
| 7g  | `refactor(transportation): rename the vehicle columns`                           | `boat_id` on runs, `default_boat_id` on departures. Done                                                                                                                                                                                                                                                        |
| 8   | `feat(transportation): one feature with Boats and Land transfers`                | The `Boats` and `Transfers` features. Done                                                                                                                                                                                                                                                                      |
| 8b  | `fix(transportation): keep van runs off the boat board`                          | `DateSailings::extras()`, `RemoveSailing` and `MoveBoatTrips` read boat runs only (`TransportRun::ofMode()`). Done                                                                                                                                                                                              |
| 9a  | `feat(transportation): Settings › Transportation vehicles and crew`              | Settings › Boats › Boats and Crew, Settings › Transfers › Vehicles and Drivers. Done                                                                                                                                                                                                                            |
| 9b  | `feat(transportation): routes and their schedule`                                | Road routes into `transport_routes` ([merge rule](#data-migration)); legs' `transfer_route_id` becomes `transport_route_id` in the database only (request fields keep their names); route prices, seats and default vehicle; departures as the route's Schedule tab; one resolver for "the route's value". Done |
| 9c  | `feat(transportation): the shared Fares tab`                                     | Settings › Boats › Fares; fare pickers filtered by unit, "Not a fare" kept. The charge syncs keep their code. Done                                                                                                                                                                                              |
| 10  | `feat(transportation): the Today list and Runs board`                            | Boat Trips board, Transfers run sheet and Vans board; `SailingKind` and `BoatJobType` become `RunKind` and `RunJobType`                                                                                                                                                                                         |
| 11  | `feat(transportation): the reservation Transport tab`                            | Boats row, Set boats, Transfers tab; `BoatMode` and `TransferMode` become `TransportChargeType`; one leg model; one charge sync; the charter price on routes; strategy classes; two-way routes for the unmerged ones; departure columns that equal the route's cleared                                          |
| 12  | `feat(transportation): legs on the booking form and the portal`                  | Boat and transfer fields                                                                                                                                                                                                                                                                                        |
| 13  | `docs(transportation): fold the old boat and transfer docs into the module docs` | Docs 01–06                                                                                                                                                                                                                                                                                                      |

Before the PR: steps 3–7g are squashed into one data layer commit. Before deploying: the migrations run once on a copy of production Sand Bay.
