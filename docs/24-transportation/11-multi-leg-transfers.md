# Multi-leg transfers

**Status: approved** (2026-12-09, decisions 1–8 by the owner). Asked for by Tanini. All four steps of the build order are built (branch `feat/multi-leg-transfers`, 2026-12-09).

## Purpose

A guest's road journey can have more than one part, each driven by someone else, with a handover between them. Tanini's example, guests coming in:

| Part | From → To                | Who drives                         |
| ---- | ------------------------ | ---------------------------------- |
| 1    | Kota Kinabalu → Sandakan | An outside company (Kina Tours)    |
| 2    | Sandakan → Kinabatangan  | Tanini's own van, driver and guide |

Each part shows on the Transfers page at its own time, so each driver sees their part, and part 2's driver knows where and when to collect the guests from part 1. It is for operations only: no vendor costs or bills.

## What changes, in plain words

- On a booking's Transport tab, **Transfer in** gets **+ Add next part**. Each part has its own route, pick-up time and charge type, as a transfer has today. Part 2 and on also have a **Handover** note ("Meet at Mile 32 Shell station, 11:30").
- On the Transfers page, each part is its own row and can go on its own van. The row says "Part 1 of 2", and part 2 shows the handover note.
- **Outsourced** needs no new field. Put the part on a run whose driver is a crew member with **Works for** set (Settings › Transportation › Crew, already built). The row and the Vans board then read "Outsourced: Kina Tours". A part can also have no van at all, for a vendor who brings their own.
- Transfer out works the same way in reverse: part 1 leaves the lodge, part 2 continues to the airport.
- **Between two lodges** of a cross-property package, each lodge keeps its own reservation. The lodge the guest leaves sets its Transfer out up to the handover point; the next lodge sets its Transfer in from there. Each lodge's driver sees only their part. The handover point is a route at both lodges.

## Decisions

Approved by the owner on 2026-12-09.

| #   | Decision                                                                                                                                                                                                                             | Approved |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------- |
| 1   | Replace the rule **"one leg per room, mode and direction"** ([Data model](02-data-model.md#legs)) with "one leg per room, mode, direction and **part**". Boat legs stay one part.                                                    | Yes      |
| 2   | All parts are on the same date as the transfer (arrival day In, departure day Out). A journey over two days is out of scope.                                                                                                         | Yes      |
| 3   | Each part charges like a transfer today, by its own charge type. Staff set a part to **Included** when the guest pays once. No vendor cost.                                                                                          | Yes      |
| 4   | Outsourced is a run whose driver **works for** a subcontractor. No provider column on the leg.                                                                                                                                       | Yes      |
| 5   | The Transfer Manifest lists each part as its own row, with the part and the handover note. A per-vendor export comes later if asked.                                                                                                 | Yes      |
| 6   | The guest portal and the booking engine show the parts read-only; guests cannot add parts.                                                                                                                                           | Yes      |
| 7   | A journey with a night at a third-party hotel between two drives is out of scope. A leg has no date, so the drive before that night has no stay to sit on; staff put it in the itinerary row's notes.                                | Yes      |
| 8   | On a partner lodge's stay of a [cross-property package](../09-packages/04-cross-property-packages.md) (0.00, complimentary plan), a new part starts as **In package**, so no fare posts to the partner's folio. Staff can change it. | Yes      |

## Schema

```
unit_transport_legs  + part smallint not null default 1, CHECK (part BETWEEN 1 AND 5)
                     + handover_note varchar(200) null
                     CHECK (mode = 'road' OR (part = 1 AND handover_note IS NULL))
                     UNIQUE (reservation_unit_id, mode, direction)  →  UNIQUE (reservation_unit_id, mode, direction, part)
```

Existing rows become part 1. No data is copied or moved.

- Parts have no gaps: part 2 needs part 1 (`previous_part_missing`). Clearing a part moves the parts after it down by one.
- The handover note is allowed on any road part. The Transport tab Dialog shows it on part 2 on and on every Transfer in (guests may come off another lodge's van); the booking form shows it on part 2 on.
- The limit of five parts is a safety cap, not a business rule. Raising it is one migration (`unit_transport_legs_part_check`) and `SetTransportLeg::MAX_PARTS`.

## Where it touches the code

About 50 files read or write `unit_transport_legs`. The ones that assume one road leg per direction:

| Area                                                                          | Change                                                                        |
| ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `TransportLegData`                                                            | `+ part` (default 1), `+ handover_note`                                       |
| `SetTransportLeg`, `ClearTransportLeg`                                        | Find the leg by part. Clearing part 1 of 2 moves part 2 down to part 1        |
| `SetTransportLegs::travelOrder()`                                             | In: road parts 1…n, then boat. Out: boat, then road parts 1…n                 |
| Transport tab, booking form                                                   | **+ Add next part** and the Handover field under each transfer                |
| `CopyableLegs` (Add unit)                                                     | Copies every part                                                             |
| `SyncTransfersToStay`                                                         | Moves every part to the new date                                              |
| Transfers page, Vans board                                                    | One row per part, "Part 1 of 2", the handover note, "Outsourced: {works for}" |
| Transfer Manifest                                                             | One row per part, with Part and Handover columns                              |
| `ReservationUnitData`, `TransferLabel`, guest portal, concierge, house status | Read every part, in order, where they read one transfer today                 |

## Build order

1. Migration and `TransportLegData`, with the Actions and their tests (one PR). **Built** 2026-12-09: the migration, `SetTransportLeg` and `ClearTransportLeg` by part, `SetTransportLegs` with `road.in.2` keys (clears from the last part down, then sets from the first up), and `CopyableLegs` copying every part. No screen sends a part yet.
2. Transport tab and booking form. **Built**: a row per part, **+ Add next part**, the Handover field, `?part=` on clear, `legs.road.{in|out}_parts` on the staff form, In package on a partner stay. Set transport's "No transfer" removes every part.
3. Transfers page, Vans board, manifest. **Built**: a row per part with "Part 2 of 2" and the handover, "Outsourced: Kina Tours" on a run, Part and Handover manifest columns.
4. Portal, concierge and the read-only places. **Built**: the portal refuses parts; Concierge lists each part with "Change vehicles: …"; the one-line labels (Units tab, Arrivals, group peek) read the first part and "2 parts"; a charge names its part ("KK van · Transfer in, part 2"). The portal's booking pages show no transfers, so there is nothing to show read-only there.

## Simulation

`tests/Feature/Transfers/PackageTransferPartsSimulationTest.php` runs a package over two lodges: Sepilok (partner) drives to the Mile 32 handover, Kinabatangan (seller) collects there, then drives to Sandakan where Kina Tours (a subcontracted driver) takes the last part to the airport. It checks each lodge's run sheet, the partner's In package default and no fare at the partner, the seller's one fare for the outsourced part, and the manifest's parts, handovers and sections. A third-party hotel night is out of scope (decision 7), so two estatell lodges cover every case the code has. The Tanini demo seeder does not seed transfer parts yet.

## Open

- Tanini's real routes and times for the KK → Sandakan part, to seed a demo.
- A cancelled partner stay's transfers leave the Transfers page: the run sheet lists only Confirmed, CheckedIn and CheckedOut rooms (covered by the Transfer Manifest tests).
- Not changed by this work: moving one lodge's dates does not move another lodge's transfers, and transfers are not pre-filled from the package.
