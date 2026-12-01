# Land transfers

## Purpose

Resorts away from town (Sepilok, Kinabatangan, Kudat, Kundasang) pick guests up by road: from the airport, the bus terminal or a jetty, and back. Land transfers record, for each room, how its guests travel in and out by road, what it costs, and who drives. The **run sheet** lists each day's transfers for the drivers.

Built like [Boats](../24-transportation/01-boat-settings.md), but on its own tables, so a property can use both (Kinabatangan: road to the jetty, then a boat). Decided with Tanini on 2026-11-23:

- Both own vans and drivers, and subcontractors. For a subcontractor, record only who drove (no payables yet).
- Three ways to charge: **Shared** (per person, on a shared van), **Private** (per vehicle) and **Included** (in the package, no charge).
- A flight number on each transfer.

## Feature flag

- The Land transfers tick of the `Transportation` feature (mode `road`; see [Transportation](07-transportation.md#feature-flag)). It replaced the `Transfers` feature on 2026-11-30. "The Transfers feature" in these docs means that tick.
- With the feature off, the settings item, the reservation Transfers tab and the run sheet are hidden, and their routes return 404 (`transfers` middleware, as for Boats). Turning it off keeps all data.

## Data model

```
transfer_routes    id, property_id, direction (TransportDirection), name ≤ 60, place ≤ 120,
                   minutes int null, shared_charge_item_id null → charge_items (restrict),
                   private_charge_item_id null → charge_items (restrict), active (default true), timestamps
                   UNIQUE (property_id, lower(name)); CHECK minutes IS NULL OR minutes > 0

transport_vehicles id, property_id, mode road, name ≤ 60, registration ≤ 30 null (the form's Plate), seats int null,
                   active, timestamps (shared with boats since 2026-11-30, see 07-transportation.md)

transport_crew     id, property_id, name ≤ 60, phone ≤ 30 null, works_for ≤ 60 null (the form's Subcontractor),
                   active, timestamps; UNIQUE (property_id, lower(name)). One list with the boat crew since 2026-11-30

unit_transport_legs  (road legs) id, property_id, reservation_unit_id → reservation_units (cascade),
                   mode 'road', direction (TransportDirection), charge_type (TransferMode),
                   transfer_route_id → transfer_routes (restrict), pickup_time time,
                   flight_number ≤ 10 null, bags 0–99 null (added 2026-11-25), note null,
                   transport_run_id null → transport_runs (null on delete), timestamps
                   UNIQUE (reservation_unit_id, mode, direction)

unit_transport_leg_add_ons  id, unit_transport_leg_id → unit_transport_legs (cascade),
                       unit_add_on_id → unit_add_ons (cascade), timestamps; UNIQUE (unit_add_on_id)
```

Transfers are the road legs of `unit_transport_legs`, beside the boat trips, since 2026-11-30 (moved from `unit_transfers` and `unit_transfer_add_ons` with new ids). `UnitTransfer` reads road legs only, and the request fields, `UnitTransferInputData` and the activity log still call the charge type `mode`. `unit_transport_legs_shape_check` keeps a road leg's route and pick-up time set and a boat leg's road fields empty. See [Transportation](07-transportation.md).

- A **route** is one way: In (to the property) or Out (from it). `place` is where the guest is picked up (In) or dropped (Out), such as "Sandakan Airport". `minutes` is the usual drive, shown on the run sheet.
- A route's two prices are charge items. The item's charging unit decides the quantity, so the shared item is normally Per guest and the private item Per stay.
- A **driver** with a `subcontractor` name is not on the staff. Leave it empty for own staff. Vehicles are only the property's own; a subcontractor's van is not recorded.
- **One transfer per room and direction**, like boat trips. A guest who travels apart is booked as a separate room.
- **No date column.** In is on the unit's arrival date, Out on its departure date, so a date change moves the transfer.
- `pickup_time` is when the driver collects the guest. It does not change the unit's arrival or departure time: a road transfer may be followed by a boat, which owns those times.
- No transfer row means "none" (own transport or not set).

## Enums

| Enum                 | Cases (label)                                                              |
| -------------------- | -------------------------------------------------------------------------- |
| `TransportDirection` | In ("Transfer in"), Out ("Transfer out") with `label(TransportMode::Road)` |
| `TransferMode`       | Shared ("Shared"), Private ("Private vehicle"), Included ("In package")    |

## Settings

Since step 9b, road routes are `transport_routes` (mode Road) on the shared [Routes tab](07-transportation.md#routes-tab); since 9a, Vehicles and Drivers are the shared [Vehicles and Crew](07-transportation.md#settings) tabs. A route's shared price is its `per_person_charge_item_id`. A new route is two-way; a route that did not merge in the move keeps one direction until step 11.

## Reservation Transfers tab

A tab after Facilities on the reservation page, shown when the feature is on. One row per room and direction:

```
Room            Direction      Type             Route                    Pick-up  Flight  Vehicle · Driver
Double · 104    Transfer in    Shared           Sandakan Airport → Hotel 10:30    AK 6231 Van 1 · Ali          ✎
Double · 104    Transfer out   Not set                                                                         ✎
```

- **✎** opens a Dialog: Type, Route (available routes of that direction), Pick-up time, Flight number, Bags and Note. Each Type option shows the price it adds on the picked route. Type **No transfer** removes the transfer (`ClearUnitTransfer`).
- A cancelled or no-show room shows only the transfers it kept.
- The flight number is stored in capitals and takes letters, digits and spaces ("AK 6231").
- Edit shows only with `reservations.manage` while the unit is open: In while Confirmed; Out while Confirmed or CheckedIn (`TransferAccess`).

### SetUnitTransfer

`(User $actor, ReservationUnit $unit, UnitTransferData $data): UnitTransferResult`. Locks the unit, then in one transaction writes the row, syncs the charge and logs `reservation.transfer_set` ("Transfer in: Shared, Sandakan Airport → Hotel at 10:30.").

| Check, in order                                                   | Refusal            |
| ----------------------------------------------------------------- | ------------------ |
| In: the unit is Confirmed. Out: Confirmed or CheckedIn            | `unit_not_open`    |
| The route is available, of the property and of the same direction | `route_not_found`  |
| The charge can be added (`AddUnitAddOn` accepts it)               | `charge_not_found` |

`ClearUnitTransfer` removes the row and its unposted charges, with the same unit check, and logs `reservation.transfer_cleared`.

### Charge

`SyncTransferCharge` works like the boat fare:

1. Removes the transfer's unposted charge rows. A posted row is kept, and the toast warns: "The old transfer charge is already posted. Reverse it on the folio if needed."
2. Adds the route's shared item (Shared) or private item (Private) as an undated add-on through `AddUnitAddOn`, and links the rows in `unit_transport_leg_add_ons`. Included adds nothing.
3. Adds nothing when the route has no item for that type ("charge by hand"), or when the unit's rate plan includes the item (`RatePlanIncludes`), so a package that includes the transfer is not charged twice.

Changing the vehicle or driver does not touch the charge.

## Booking form

> **Step 12 (2026-12-01):** the staff booking form and the portal now send `legs.*` in one Transport block, and Add unit copies road legs too. See [Booking form](07-transportation.md#booking-form). This section is history until step 13 folds it in.

Added 2026-11-26 (Tanini). The staff booking form (New booking and Walk-in, not past stays) and the [company portal](../23-company-portal/01-company-portal.md#booking) show **Transfer in** and **Transfer out** under the boats while the feature is on and the property has an available route (`transferRoutes` prop, `ReservationTransfers::routes()`).

- One select per direction: **No transfer**, then each route with each type, "Airport to Kopi Lane · Shared", with what it adds as the second line (`transfer-picks.ts`, `transfer-pick-field.tsx` in `components/pms`, shared by both forms). A pick shows **Pick-up**, **Flight** and **Bags**.
- Pick-up starts at the arrival time less the route's drive (Transfer in) or the departure time (Transfer out). The portal has no stay time, so the agent types it.
- The request sends `transfer_in` and `transfer_out` (`TransferPickRules`: the Transfers tab rules). They are ignored while the feature is off, and refused on a day use booking.
- `CreateBooking` runs `SetUnitTransfer` on **every overnight unit**, after the rooms are assigned, in the booking's transaction. A refusal rolls the whole booking back and shows on the field (`BookingResult::transferDirection`, `BookingErrorKeys`); the portal shows it as a form error (`PortalBookingMessages`).
- With more than one room, a **Private** pick is charged for each room, as on the Transfers tab. The form says so. To share one private van, set it on one room on the Transfers tab after saving.

## Run sheet

**Front desk › Transfers** (`transfers.index`, `reservations.view`, icon `bus`): one date (`?date=`, default the business date) with every transfer of open units on it. It is a Board like [Boat Trips](05-boats-board.md); Boat Trips and Transfers stay two pages (decided 2026-11-30). Redesigned 2026-11-30.

```
Transfers                                    [Columns]  [Export Transfer Manifest ▾]
[◀] Mon 24 Nov [▶]  [Today] [Tomorrow]
 ☰ List   🚐 Vans board
 ──────

[ ] Transfer in · 09:40 → 11:10   KK Airport → Resort                  7 / 10 seats  ⋯
    Van 1 · SA 1234 B · Driver: Razak
     Room  Lead guest     Booking   Pax     Flight   Bags  Type     Note         Arrived
 [ ] 102   Tan Wei Ling   TAN-0042  2A 1C   AK 6231  3     Shared   [        ]   [Mark arrived]
 [ ] 104   Ahmad Faiz     TAN-0040  2A 0C   AK 6231  2     Shared   [        ]   ✓ Arrived [Undo]

[ ] ⚠ No van yet: follow up                                       1 transfer · 4 pax
     Room  Lead guest     Booking   Trip          Pax    Flight  Bags  Type     Note
 [ ] 305   Lee Family     TAN-0044  Transfer in   2A 2C  MH 2041 —     Shared   [    ]   [Put on a van]

            ┌ 2 selected  5 pax   [Put on a van]  [Mark arrived]  [Export ▾]  ✕ ┐
```

- **Tabs:** **List** and **Vans board** (`TabLinks`, `?view=list` or `?view=vans`), so a refresh keeps the tab. Columns, Export and the bulk bar show on List only.
- **Rows** are units arriving (In) or departing (Out) that day with status Confirmed, CheckedIn or CheckedOut. Cancelled and no-show units are left out.
- **Groups.** One group per stored van run (`runId`), in pick-up order, then **No van yet** (transfers on no run, or on a run with a driver but no vehicle). The run header: the direction, the pick-up and end time (pick-up plus the longest route time), the route; then the van, "Driver: …" or "No driver set", and "Overlaps another run of this van" in the warning tone. The seats badge reads "7 / 10 seats" (only pax when the van has no seats), in the warning tone over the seats. No van yet has a **Trip** column on two lines (the direction, then the pick-up time) and shows only when it has rows.
- **Columns:** Room (number or bed of the night the direction needs, else the room type), Lead guest (primary guest, else first guest, else booker; empty without `guests.view`), Booking (links to the reservation's Transfers tab), Pax as adult and child icons, Flight, Bags, Type, Note, and the tick.
- **Run ⋯ menu** (`reservations.manage`): **Change van and driver** and **Change time** open the van run Dialog filled with the run; **Remove from van** asks first ("Remove 2 transfers from Van 1?") and sends the run's transfers to `transfers.run` with no vehicle and driver ("2 transfers removed from the van.").
- **Arrived / Left tick** (run groups): **Mark arrived** (In) or **Mark left** (Out) opens an AlertDialog, then saves through `SetTransferTick` (`transfers.set-tick`), which records who and when, logs `reservation.transfer_ticked` once, and does not check anyone in or out. A ticked row shows "✓ Arrived" with **Undo**. Text only without `reservations.manage`.
- **Note:** a text field in every row (at most 200 characters), the same note as on the reservation's Transfers tab. It saves on blur or Enter; Escape puts the old text back. `SetTransferNote` (`transfers.note`) logs `reservation.transfer_note_set`; an unchanged note logs nothing.
- **Bulk bar** (`reservations.manage`): the count and pax, **Put on a van**, **Mark arrived** (Mark left when every picked row is Out; `transfers.tick`), and **Export** of the picked rows.
- At phone width each group becomes a card list.
- **Export Transfer Manifest ▾** (PDF, CSV, Excel) shows when the date has transfers. **Columns** opens the shared Columns Sheet with `settings.manage`. See [Transfer manifest](#transfer-manifest).

| Case                            | Shows                                                                                                      |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| No road route set up            | "No routes yet" · **Open Transportation settings** (`settings.manage`)                                     |
| Nothing on the date (List)      | "No transfers on 24 Nov." · "Set a room's transfers on the Transfers tab of its booking." No table header. |
| No vans set up (Vans board)     | "No vans yet" · **Open Vehicles settings** (`settings.manage`)                                             |
| A van with no runs (Vans board) | "Free all day"                                                                                             |

## Transfer manifest

The run sheet for the drivers, as a file. It is **not a page**: staff export it from the run sheet, like the [Boat manifest](../24-transportation/03-boat-manifest.md) from the Boat Trips board.

`ReportKey::TransferManifest` (`transfer-manifest`) sits in the [core reports](../22-reports/01-core-reports.md) registry with no page and no Reports menu entry, so the shared column layout (`ReportLayoutResolver`), PDF (`ReportPdf`, the shared `pdf/report.blade.php` with the letterhead) and spreadsheet (`ReportSpreadsheet`) serve it. One date, Landscape by default, needs the `Transfers` feature.

- **Rows** are the run sheet's transfers (`TransferRunSheet::query()`), in the same order: pick-up time, then id. The browser sends only the date (and row keys); the server reads the rows again.
- **Sections:** one per vehicle and driver, in the order of their first pick-up, titled "Van 1 · SA 1234 B · Ali" ("Vehicle not set" or "Driver not set" for a missing half). Transfers with neither set come last in **Vehicle and driver not set** (warning tone). Each subtotal reads "2 transfers · 7 pax". The PDF prints each section as its own table; the spreadsheet is flat.
- The total row sums adults, children, pax and bags.
- **Emergency phones** (added 2026-11-25, Tanini's "emergency contact"): the PDF prints "In an emergency, call: Duty manager +60 12 111 2222 · Emergency 999" under the title, from the duty manager and emergency phones in the hotel information settings (`HasNote`). Nothing prints when neither is set. No guest emergency contact is stored.
- **Guests:** Lead guest and Phone are the unit's primary guest, else its first guest, else the booker (the Boat manifest rule). **Guests** (`party`, added 2026-11-26) is everyone named in the room, primary first, with the nationality code and the age on the date: "Hannah Müller (DE, 34) · Tom Lee (GB) · +1 not named" (`GuestParty`). All three are empty for a user without `guests.view`, as on the run sheet.

| Column          | Key           | Default visible | Content                                                                |
| --------------- | ------------- | --------------- | ---------------------------------------------------------------------- |
| Pick-up         | `pickup`      | Yes             | "10:30"                                                                |
| Direction       | `direction`   | Yes             | Transfer in, Transfer out                                              |
| Route           | `route`       | Yes             | The route name                                                         |
| Place           | `place`       | Yes             | Where the guest is picked up (In) or dropped (Out)                     |
| Room            | `unit`        | Yes             | Room number or bed (first night for In, last night for Out), else type |
| Lead guest      | `lead_guest`  | Yes             | See Guests above                                                       |
| Phone           | `phone`       | Yes             | The lead guest's phone                                                 |
| Guests          | `party`       | Yes             | Everyone in the room, with nationality and age (see Guests above)      |
| Adults          | `adults`      | No              |                                                                        |
| Children        | `children`    | No              |                                                                        |
| Pax             | `total`       | Yes             | Adults + children                                                      |
| Bags            | `bags`        | Yes             | The bags set on the transfer, empty when not set                       |
| Flight          | `flight`      | Yes             | The flight number                                                      |
| Type            | `mode`        | Yes             | Shared, Private vehicle, In package                                    |
| Vehicle         | `vehicle`     | Yes             | "Van 1 · SA 1234 B"                                                    |
| Driver          | `driver`      | Yes             | "Ah Seng (Kinabatangan Tours)" for a subcontractor                     |
| Reservation no. | `reservation` | Yes             | Reservation number                                                     |
| Note            | `note`        | Yes             | The transfer note                                                      |

`TransferExportController` (`transfers.pdf`, `transfers.spreadsheet`) calls the shared services behind `transfers` and `reservations.view`, so front desk staff need no `reports.view`. The spreadsheet needs `format` (`csv` or `xlsx`). A transfer id of another property in `rowKeys` is dropped. The shared `reports.transfer-manifest` export routes also work, behind `reports.view`, and return 404 with the feature off (`EnsureReportIsAvailable`).

## Vans board

Built 2026-11-25 (Tanini 5.3 and 5.5). A **run** is one van trip: a row of `transport_runs` with mode road, holding the date, direction, pick-up time (`leaves_at`), vehicle (`vehicle_id`) and driver (in charge in `transport_run_crew`). Stored since 2026-11-30; before that it was worked out from each transfer's vehicle and pick-up time.

- **Placing.** `PlaceTransferOnRun` puts a transfer on the run of its date, direction, pick-up time, vehicle and driver, adding the run when there is none, and removes a run left with no transfer. With no vehicle and no driver the transfer is on no run. `AssignTransfer` and `AssignTransferRun` call it, `SetUnitTransfer` calls it when a transfer on a run changes route or time, `ClearUnitTransfer` removes an emptied run, and `SyncTransfersToStay` (called by `ChangeUnitDates`, `ProcessEarlyDeparture` and `CheckOutAsDayUse`) moves transfers to the run of their new date.

- **Put on a van.** On the List tab, staff with `reservations.manage` tick transfers and press **Put on a van** (or the button on a No van yet row). The Dialog sets one **Vehicle**, one **Driver** and, optionally, one **Pick-up time** for all of them, and warns "11 pax on 10 seats" before saving. `AssignTransferRun` runs `AssignTransfer` on each, so the same availability checks apply; a new time keeps the charge and logs `reservation.transfer_time_changed` ("Transfer in pick-up time 09:40 → 10:00."). One refusal rolls every change back. An id of another property is refused as `transfer_not_found`.
- **Vans board tab.** It shows one card per available vehicle (and any turned-off vehicle with a run): its runs by time with the end time (pick-up plus the longest route time), the route, pax against seats, the driver and the guests. A run over the seats shows its pax in `warning`. Two runs of one van that overlap in time each show "Overlaps another run of this van"; a run with no route time overlaps only a run at the same minute. A **No van yet** card lists the transfers without a vehicle. A van with no run reads "Free all day".
- The Vans board groups the transfers by their stored run (`runId` on each row; `resources/js/lib/transfer-runs.ts`, with unit tests), which adds the end time, pax against seats and overlaps. A run with a driver but no vehicle shows under **No van yet**. The Transfer manifest prints one section per vehicle and driver.

## Routes

| Route                                                                         | Name                                         | Permission            |
| ----------------------------------------------------------------------------- | -------------------------------------------- | --------------------- |
| `GET /p/{code}/settings/transfers`                                            | `settings.transfers`                         | `settings.manage`     |
| `GET, POST /p/{code}/settings/transfers/routes`, `PUT …/{route}`              | `settings.transfers.routes.*`                | `settings.manage`     |
| `GET …/settings/transfers/vehicles`, `…/transfers/drivers` (old links)        | redirect to Transportation Vehicles and Crew | `settings.manage`     |
| `GET /p/{code}/reservations/{reservation}/transfers`                          | `reservations.transfers`                     | `reservations.view`   |
| `PUT, DELETE …/reservations/{reservation}/units/{unit}/transfers/{direction}` | `reservations.units.transfers.set`, `.clear` | `reservations.manage` |
| `GET /p/{code}/transfers`                                                     | `transfers.index`                            | `reservations.view`   |
| `PUT /p/{code}/transfers/run`                                                 | `transfers.run`                              | `reservations.manage` |
| `PUT /p/{code}/transfers/tick`                                                | `transfers.tick`                             | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/tick`, `PUT …/{transfer}/note`            | `transfers.set-tick`, `transfers.note`       | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/assign`                                   | `transfers.assign`                           | `reservations.manage` |
| `POST /p/{code}/transfers/pdf`, `POST …/transfers/spreadsheet`                | `transfers.pdf`, `transfers.spreadsheet`     | `reservations.view`   |

A route, unit or transfer of another property is a 404.

## Not built yet

- Subcontractor payables.
