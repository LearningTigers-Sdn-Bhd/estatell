# Transportation

## Purpose

Island and jetty properties (Perhentian, Redang, Tioman, Semporna) bring guests in and out by boat. Resorts away from town (Sepilok, Kinabatangan, Kudat, Kundasang) pick them up by road, from the airport, the bus terminal or a jetty. Some do both (Kinabatangan: road to the jetty, then a boat).

Transportation records how each room's guests travel in and out, at what price, on which vehicle and with which crew. Boats and Land transfers are two **modes** of one module on one set of `transport_*` tables.

| File                                             | Covers                                                                    |
| ------------------------------------------------ | ------------------------------------------------------------------------- |
| [Data model](02-data-model.md)                   | Tables, enums, strategy classes, the data migration                       |
| [Routes](03-routes.md)                           | Settings › Transportation › Routes, the route page and a boat's Schedule  |
| [Fares](04-fares.md)                             | What a fare is, the Fares tab, the fare pickers                           |
| [Vehicles and crew](05-vehicles-crew.md)         | The Vehicles and Crew tabs                                                |
| [Legs](06-legs.md)                               | A room's legs: the Transport tab, charges, the booking form, the portal   |
| [Runs](07-runs.md)                               | Boat sailings and van runs on one date                                    |
| [Boat Trips board](08-boat-trips-board.md)       | Front desk › Boat Trips                                                   |
| [Transfers page](09-transfers-page.md)           | Front desk › Transfers                                                    |
| [Manifests](10-manifests.md)                     | The Boat Manifest and the Transfer Manifest exports                       |
| [Multi-leg transfers](11-multi-leg-transfers.md) | Planned: a road journey in parts, each with its own driver and a handover |
| [Activity trips](12-activity-trips.md)           | An activity's booked sessions on the Transfers page, put on a van         |

## Decisions

| #   | Decision                                                                                                                                                                                      |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | One module, one set of tables. `TransportMode` (Boat, Road) says which mode a row belongs to.                                                                                                 |
| 2   | One feature flag, `Transportation`, with child toggles Boats and Land transfers, stored as a list like [Door locks](../27-door-locks/) providers.                                             |
| 3   | A **route** is where guests travel between, with the default price, time and vehicle. It is two-way: it holds both In and Out.                                                                |
| 4   | A **departure** is a fixed time on a route (the timetable). It fills in only what differs from its route. A route with no departures runs on demand (staff type a pick-up time).              |
| 5   | A **run** is one real trip on one date: a vehicle, its crew and its time. Boat sailings and van runs are both runs, and both are stored.                                                      |
| 6   | A **leg** is one room travelling one way in one mode. A room can have a road leg and a boat leg in the same direction.                                                                        |
| 7   | Prices: **Per person** (scheduled boat, shared van), **Private** (charter, private vehicle), **Included** (in the package), **Own** (own boat, no charge).                                    |
| 8   | One list of vehicles (boats and vans) and one list of crew (skippers, crew, drivers). A person can drive in the morning and crew a boat in the afternoon.                                     |
| 9   | Behaviour that differs by mode lives in strategy classes (`BoatTransport`, `RoadTransport`), chosen by `TransportMode::strategy()`. For example, a boat sets the room's time; a van does not. |
| 10  | Activities keep their own guides and boats (`facility_guides`, `facility_boats`) for now. Moving them to the shared lists comes with the Facilities redesign.                                 |
| 11  | Permissions: `settings.manage` for settings, `reservations.view` and `reservations.manage` for legs, runs and boards.                                                                         |
| 12  | A **fare** is a Transport charge item, either per guest or once per trip. Each fare picker lists only the fares that fit it, so rate plan inclusions work the same for road as for boat.      |
| 13  | Boat Trips and Transfers stay two Front desk pages, each for its own mode (decided 2026-11-30). There is no combined page.                                                                    |

## Feature flag

- Pennant feature `Transportation` (`App\Features\Transportation`, `#[Name('transportation')]`), off by default. Its value lists the modes the property uses, like [Door locks](../27-door-locks/) providers: `["boat"]`, `["road"]` or `["boat", "road"]`. "Boats is on" in these docs means the list has `boat`; "Land transfers is on" means it has `road`.
- On the admin Features tab it is one switch with two ticks, Boats and Land transfers (`TransportMode::featureLabel()`). Turning it on ticks both; at least one stays ticked. `PlatformFeature::choiceOptions()` gives the ticks and `SetPropertyFeature` stores them, the same path as Door locks.
- Code asks `Transportation::allows($property, TransportMode::Boat)`. The `boats` and `transfers` middleware, the menus, reports (`ReportKey::transportMode()`, `ReportColumn::$transportMode`) and the booking form check one mode each. The `transportation` middleware (settings, the Transport tab) needs at least one mode. A route behind them returns 404 while its mode is off. We use small middleware, not Pennant's `EnsureFeaturesAreActive`, whose inactive handler is global and is kept for the Channels upsell (see [Feature flags](../01-platform/03-feature-flags.md)).
- Turning a mode off keeps all its data. Turning it on again shows it as it was.

## Screens

| Where                                  | What                                                                                 |
| -------------------------------------- | ------------------------------------------------------------------------------------ |
| Settings › Transportation              | Routes (each route has Details and, for a boat, Schedule), Fares, Vehicles, Crew     |
| Front desk › Boat Trips                | The boat board for one date ([Boat Trips board](08-boat-trips-board.md))             |
| Front desk › Transfers                 | The road run sheet for one date ([Transfers page](09-transfers-page.md))             |
| Reservation › Transport tab            | Every leg of every room, in travel order ([Transport tab](06-legs.md#transport-tab)) |
| Reservation › Units tab                | The Boat row and a Transfer line per room ([Units tab](06-legs.md#units-tab))        |
| Booking form, company portal, Add unit | In and Out, each with its legs ([Booking form](06-legs.md#booking-form))             |
| Admin › Features                       | Transportation, with Boats and Land transfers ticks                                  |

## Permissions

| Permission            | Can                                                                              |
| --------------------- | -------------------------------------------------------------------------------- |
| `settings.manage`     | Settings › Transportation, the manifest Columns Sheets                           |
| `reservations.view`   | See legs, the boards and the run sheet; export the manifests                     |
| `reservations.manage` | Set and clear legs; ticks, notes, vans, boats, crew, times, extra trips and jobs |

No permission is new for this module.

## Lessons from wastays

- wastays stored `boat_in_at`, `boat_out_at`, `boat_in_type` and `boat_out_type` on each `booking_guest`, copied again on `reservation_import_rows`, with times as strings in some places. The date lived inside the datetime, so a date change needed `Boats::ResolveTimes` to rebuild it. estatell stores one leg per room, mode and direction, keeps a boat's time on the unit and takes the date from the stay.
- wastays kept boat times in `hotel_boat_schedules` with `has_breakfast`, `has_lunch`, `has_dinner` and `has_hi_tea` booleans. They were pre-ticked from the meal start times, then kept apart from them. At Sand Bay, the 12:30 boat in needed Lunch ticked by hand, and changing a meal time never updated the slots. estatell has no meal booleans: meals follow the boat time ([Meals column](03-routes.md#meals-column)).
- wastays had no fare, no seat limit and no pick-up point on a boat. estatell adds fares as charge items, seats and a pick-up point.

## Not built yet

- **Set transport.** Transfer in and Transfer out in the Set boats Dialog, for a group on one van. Only if staff ask (checklist §24). The bulk request already takes `transfer_in` and `transfer_out`. Until then Set boats, the Change boat Dialog and the portal's Set boats keep the old boat pickers (`BookingBoatSelect`, `PortalBoatField`, `boat-trips.ts`) and the old request keys (`TransportLegData::fromBoatInput()`, `fromRoadInput()`).
- Subcontractor payables. For a subcontractor's driver, we record only who drove.
- The user docs (estatell-docs) still have a Boats chapter and its screenshot tests (`tests/Browser/Docs/Boats/`) show the old screens. They are updated after this module ships.
- Which guest of a room is on which boat or van. Legs are per room; a guest who travels apart is booked as a separate room.
- Crew rosters, hours and pay. Fuel quantities and costs.

## Before deploying

The migrations of `refactor/transportation` run once on a copy of production Sand Bay first. Each one checks its row counts and rolls back on a mismatch ([Data migration](02-data-model.md#data-migration)).
