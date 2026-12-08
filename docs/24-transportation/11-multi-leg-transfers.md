# Multi-leg transfers

**Status: planned** (2026-12-08). Asked for by Tanini. Nothing is built yet: this page is for the owner to approve before the schema changes.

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

## Decisions to approve

| #   | Decision                                                                                                                                                                          | Recommended |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| 1   | Replace the rule **"one leg per room, mode and direction"** ([Data model](02-data-model.md#legs)) with "one leg per room, mode, direction and **part**". Boat legs stay one part. | Yes         |
| 2   | All parts are on the same date as the transfer (arrival day In, departure day Out). A journey over two days is out of scope.                                                      | Yes         |
| 3   | Each part charges like a transfer today, by its own charge type. Staff set a part to **Included** when the guest pays once. No vendor cost.                                       | Yes         |
| 4   | Outsourced is a run whose driver **works for** a subcontractor. No provider column on the leg.                                                                                    | Yes         |
| 5   | The Transfer Manifest lists each part as its own row, with the part and the handover note. A per-vendor export comes later if asked.                                              | Yes         |
| 6   | The guest portal and the booking engine show the parts read-only; guests cannot add parts.                                                                                        | Yes         |

## Schema

```
unit_transport_legs  + part smallint not null default 1, CHECK (part BETWEEN 1 AND 5)
                     + handover_note varchar(200) null
                     CHECK (mode = 'road' OR part = 1)
                     UNIQUE (reservation_unit_id, mode, direction)  →  UNIQUE (reservation_unit_id, mode, direction, part)
```

Existing rows become part 1. No data is copied or moved.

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

1. Migration and `TransportLegData`, with the Actions and their tests (one PR).
2. Transport tab and booking form.
3. Transfers page, Vans board, manifest.
4. Portal, concierge and the read-only places.

## Open

- Tanini's real routes and times for the KK → Sandakan part, to seed a demo.
