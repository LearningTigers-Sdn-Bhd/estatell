# Transportation data model

See [Overview](01-overview.md) for the decisions behind these tables.

## Tables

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
                          default_vehicle_id null → transport_vehicles (null on delete), active, timestamps, deleted_at
                          UNIQUE (property_id, mode, lower(name)) WHERE deleted_at IS NULL

transport_departures      id, property_id, transport_route_id → transport_routes (restrict),
                          direction (TransportDirection), leaves_at time, arrives_at time,
                          pickup_point ≤ 150 null, seats int null, charge_item_id null → charge_items (restrict),
                          default_vehicle_id null → transport_vehicles (null on delete), active, timestamps
                          UNIQUE (transport_route_id, direction, leaves_at)
                          CHECK arrives_at > leaves_at; CHECK seats IS NULL OR seats > 0

transport_departure_crew  id, transport_departure_id (cascade), transport_crew_id (restrict), in_charge, timestamps
                          UNIQUE (transport_departure_id, transport_crew_id); UNIQUE (transport_departure_id) WHERE in_charge

transport_runs            id, property_id, mode, date, kind (RunKind), direction null,
                          facility_id null → facilities (cascade), slot_starts_at, slot_ends_at time null (activity trips),
                          transport_departure_id null → transport_departures (restrict),
                          leaves_at time null, arrives_at time null, pickup_point null,
                          vehicle_id null → transport_vehicles (restrict),
                          job_type (RunJobType) null, note ≤ 500 null,
                          cancelled_at, cancelled_by, done_at, done_by (→ users, null on delete), timestamps
                          INDEX (property_id, date)
                          CHECK (kind = 'guests') = (direction IS NOT NULL)
                          CHECK (kind = 'job') = (job_type IS NOT NULL)
                          CHECK kind = 'guests' OR transport_departure_id IS NULL
                          CHECK transport_departure_id IS NOT NULL OR leaves_at IS NOT NULL
                          CHECK arrives_at IS NULL OR leaves_at IS NULL OR arrives_at > leaves_at
                          CHECK done_at IS NULL OR kind = 'job'
                          CHECK mode = 'boat' OR (transport_departure_id IS NULL AND leaves_at IS NOT NULL)
                          CHECK (kind = 'activity') = (facility_id IS NOT NULL), and an activity run is road with its slot times
                          UNIQUE (facility_id, date, slot_starts_at, slot_ends_at) WHERE kind = 'activity'

transport_run_crew        id, transport_run_id (cascade), transport_crew_id (restrict), in_charge, timestamps
                          UNIQUE (transport_run_id, transport_crew_id); UNIQUE (transport_run_id) WHERE in_charge

unit_transport_legs       id, property_id, reservation_unit_id (cascade), mode, direction, part (1–5, default 1),
                          charge_type (TransportChargeType), transport_route_id null, transport_departure_id null,
                          transport_run_id null (null on delete), pickup_time time null,
                          flight_number ≤ 10 null, bags 0–99 null, note null, handover_note ≤ 200 null,
                          ticked_at null, ticked_by null (→ users, null on delete), timestamps
                          UNIQUE (reservation_unit_id, mode, direction, part)
                          CHECK (mode = 'road' OR (part = 1 AND handover_note IS NULL))

unit_transport_leg_add_ons  id, unit_transport_leg_id (cascade), unit_add_on_id (cascade), timestamps
                            UNIQUE (unit_add_on_id)
```

Models: `TransportVehicle`, `TransportCrewMember`, `TransportRoute`, `TransportDeparture`, `TransportRun`, `UnitTransportLeg`, `UnitTransportLegAddOn`.

### Routes and departures

- A route is two-way. `place` is where guests are picked up (In) or dropped (Out), such as "Sandakan Airport" or "Terminal Feri Menumbok". `minutes` is the usual trip time.
- A route's `per_person_charge_item_id` and a departure's `charge_item_id` must be a per guest fare; a route's `private_charge_item_id` must be a once per trip fare ([Fares](04-fares.md)).
- A departure's null `seats`, `charge_item_id` and `default_vehicle_id` mean "the route's". `DepartureValues` resolves the effective value, so no screen reads those columns by hand.
- A departure's `pickup_point` is only for a boarding point that is not the route's place, such as "Resort jetty" on a Boat out.
- `leaves_at` and `arrives_at` are times of day in the property time zone. A departure cannot cross midnight. For **In**, `leaves_at` is at the jetty and `arrives_at` is at the property. For **Out**, `leaves_at` is at the property and `arrives_at` is at the jetty.
- Only boat routes have departures. A road route runs on demand.

### Runs

| Run        | Mode | `kind` | `transport_departure_id` | `direction` | Times                                   |
| ---------- | ---- | ------ | ------------------------ | ----------- | --------------------------------------- |
| Sailing    | Boat | guests | set                      | set         | Null = the timetable time, else its own |
| Extra trip | Boat | guests | null                     | set         | Required                                |
| Boat job   | Boat | job    | null                     | null        | `leaves_at` required, no `arrives_at`   |
| Van run    | Road | guests | null                     | set         | `leaves_at` is the pick-up time         |
| Van job    | Road | job    | null                     | null        | `leaves_at` required, no `arrives_at`   |

- `date` and the times are in the property time zone. A run cannot cross midnight.
- Every boat query on `transport_runs` uses `TransportRun::ofMode(TransportMode::Boat)`, so a van run, which has the same shape as an extra trip, never shows on the boat board.
- See [Runs](07-runs.md).

### Legs

- **One leg per room, mode, direction and part** (parts since 2026-12-09, [Multi-leg transfers](11-multi-leg-transfers.md)). A boat leg is always part 1. A road transfer has parts 1 to 5 in travel order, with no gaps: `SetTransportLeg` refuses part 2 without part 1 (`previous_part_missing`) and a boat or sixth part (`part_not_allowed`), and `ClearTransportLeg` moves the later parts down. Each part has its own route, pick-up time, charge and van, and a `handover_note`. A guest who travels apart from the rest of the room is booked as a separate room. No leg row means "not set" (boat) or "no transfer" (road).
- **No date column.** In is on the unit's arrival date, Out on its departure date. A date change moves the leg with the unit.
- **No boat time column.** A boat leg's time is the unit's `arrival_time` (In) or `departure_time` (Out) ([Expected times](../12-reservations/01-reservation-shape.md#expected-times)). A road leg's `pickup_time` is when the driver collects the guest; it does not change the unit's time, because a boat may follow.
- `transport_departure_id` is what was booked; `transport_run_id` is the run the leg is really on. On a boat leg, null is the date's [main sailing](07-runs.md#main-sailing) of its departure. On a road leg, null is "no van yet". The fare, the activity text and the pickers read the departure; the board, the manifest, seats and the unit time read the run.
- Leg checks by mode (`unit_transport_legs_shape_check`, `unit_transport_legs_charge_type_check`): a Road leg needs a route and a pick-up time, has no departure, and is Per person, Private or Included. A Boat leg is Per person, Private or Own and has no road fields; Per person needs a departure and no route (the departure names the route); Private (charter) names its boat route, or none until staff pick one; Own has neither.
- `unit_transport_leg_add_ons` links a leg to the add-on rows its charge created. A fare with child prices writes several rows (adults, and one per charged age group), so it is a link table, not one column. Like `unit_add_ons`, it has no `property_id`: it is always reached through its leg, which is property scoped.
- `flight_number` is stored in capitals and takes letters, digits and spaces ("AK 6231").

## Enums

| Enum                  | Cases                                                                                                                                       | Notes                                                                                                                                                                                    |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `TransportMode`       | Boat, Road                                                                                                                                  | `strategy()`, `tone()` (Boat info, Road neutral), `featureLabel()` (Boats, Land transfers), `perPersonPriceLabel()`, `privatePriceLabel()`                                               |
| `TransportDirection`  | In, Out                                                                                                                                     | `label(TransportMode)`: "Boat in", "Transfer in". `propertyTime()`: `arrives_at` for In, `leaves_at` for Out                                                                             |
| `TransportChargeType` | PerPerson, Private, Included, Own                                                                                                           | `label(TransportMode)`: Boat "Scheduled boat", "Charter", "Own boat"; Road "Shared", "Private vehicle", "In package". `options(TransportMode)`. `fromStored()` reads old activity values |
| `RunKind`             | Guests ("Guest trip"), Job ("Boat job" or "Van job" by mode), Activity ("Activity trip", road only: [Activity trips](12-activity-trips.md)) |                                                                                                                                                                                          |
| `RunJobType`          | Diesel, Linen, Supplies, Staff, Maintenance, Other                                                                                          | `needsNote()` true for Other. A fixed list, not types each property defines                                                                                                              |
| `TransactionCategory` | Transport ("Transport")                                                                                                                     | In `chargeItemCases()`, so also a folio routing category. Marks a charge item as a fare                                                                                                  |

## Strategy classes

What differs by mode lives in `TransportStrategy` (`app/Services/Transportation/`), picked by `TransportMode::strategy()`. The strategies read only; the leg Actions write what the plan says.

| Method                 | `BoatTransport`                                                                         | `RoadTransport`                                              |
| ---------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| `chargeTypes()`        | Per person, Private, Own                                                                | Per person, Private, Included                                |
| `setsUnitTime()`       | Yes, so no boat legs on day use                                                         | No                                                           |
| `runEndsWithLastLeg()` | No: a sailing stays without guests                                                      | Yes: a van run exists only for its legs                      |
| `plan()`               | Checks the departure, the sailing and a charter's route; works out the unit's time      | Checks the route; keeps a leg on its van run at the new time |
| `chargeItemId()`       | Per person: the departure's fare (`DepartureValues`). Private: the route's private fare | Per person or Private: the route's fare of that type         |

## Data migration

The module was built on `refactor/transportation` (2026-11-30 to 2026-12-01). Each migration copies the old rows into the new table, checks the counts match, and only then drops the old table. A count mismatch throws and the transaction rolls back. Migration tests use `tests/Feature/Support/TransportMigrationHelpers.php`.

| Old                                          | New                                                                                                                                                                                                                                                                  |
| -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `boats`, `transfer_vehicles`                 | `transport_vehicles` (mode Boat, Road). `plate` becomes `registration`                                                                                                                                                                                               |
| `boat_crew_members`, `transfer_drivers`      | `transport_crew`. A boat crew member and a driver with the same name at one property become one row                                                                                                                                                                  |
| `boat_departures`, `boat_departure_crew`     | `transport_departures`, `transport_departure_crew` (renamed), each departure on one Boat route per property per pick-up point, whatever the direction. No pick-up point: "Main jetty"                                                                                |
| `transfer_routes`                            | `transport_routes` (mode Road). An In and an Out route with the same place, minutes and both prices merge into one, named after the In route. `shared_charge_item_id` becomes `per_person_charge_item_id`. Every route is now two-way                                |
| `property_settings.charter_charge_item_id`   | The private price of the property's Boat routes that had none. A charter leg took the one active boat route with an active departure in its direction, else the property's only boat route; with several it kept no route and the Transport tab shows "Pick a route" |
| `boat_sailings`, `boat_sailing_crew`         | `transport_runs` (mode Boat), `transport_run_crew` (renamed, ids kept)                                                                                                                                                                                               |
| Van and driver on each transfer              | `transport_runs` (mode Road): one run per date, direction, pick-up time, vehicle and driver; the driver is in charge                                                                                                                                                 |
| `unit_boat_trips`, `unit_transfers`          | `unit_transport_legs` (boat trips renamed with ids kept, transfers copied with new ids). Charge types: Scheduled → Per person, Charter → Private, Own → Own; Shared → Per person, Private → Private, Included → Included                                             |
| `boat_trip_add_ons`, `unit_transfer_add_ons` | `unit_transport_leg_add_ons`                                                                                                                                                                                                                                         |
| `boats`, `transfers` features                | One `transportation` row per property with the modes that were on. A stored `false` does not count as on                                                                                                                                                             |

- A departure value that equalled its route's (seats, fare, default boat) was cleared, so `DepartureValues` reads the route's.
- Activity log entries keep their old event names (`reservation.boat_trip_set`, `reservation.transfer_set`, `boat.*`, `transfer_vehicle.*`, `transfer_route.*`, `boat_crew_member.*`, `transfer_driver.*`), and an old boat entry's `mode` (scheduled, charter) reads through `TransportChargeType::fromStored()`. New entries use `transport_*` and `reservation.transport_leg_set` / `reservation.transport_leg_cleared` (with `mode`, `direction` and `charge_type`).
- Request fields and activity properties on the boat board and the Set boats Dialog keep some old names (`boat_departure_id`, `boat_sailing_id`).

**Checked on Sand Bay** (local copy, 2026-11-30). Boat in leaves from Terminal Feri Menumbok and Boat out uses Terminal Labuan, so a route per pick-up point fits. Sand Bay got two boat routes, each with 8 seats and the Speedboat fare. Its Sandakan Airport In and Out road routes merged into "Sandakan Airport to Resort"; "KK City to Resort" kept its private price. All 8 road legs kept their route.

**Older boat crew text.** An earlier boats migration split the free-text crew of `boat_departure_runs.crew` and `boat_departures.default_crew` on "/" and "," into crew rows, the first name in charge. Check the real crew text before that migration first runs on a production copy.
