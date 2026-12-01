# Transfers page

**Front desk › Transfers** (`transfers.index`, `reservations.view`, icon `bus`, while Land transfers is on): one date (`?date=`, default the business date) with every road leg of open units on it. It is a Board like the [Boat Trips board](08-boat-trips-board.md). The two stay separate pages (Decision 13). It also exports the [Transfer Manifest](10-manifests.md#transfer-manifest) for the drivers.

```
Transfers                                    [Columns]  [Export Transfer Manifest ▾]
[◀] Mon 24 Nov [▶]  [Today] [Tomorrow]
 ☰ List   🚐 Vans board
 ──────
```

- **Tabs:** **List** and **Vans board** (`TabLinks`, `?view=list` or `?view=vans`), so a refresh keeps the tab. Columns, Export and the bulk bar show on List only.
- **Rows** are road legs of units arriving (In) or departing (Out) that day with status Confirmed, CheckedIn or CheckedOut (`TransferRunSheet`). Cancelled and no-show units are left out.

## List tab

```
[ ] Transfer in · 09:40 → 11:10   KK Airport → Resort                  7 / 10 seats  ⋯
    Van 1 · SA 1234 B · Driver: Razak
     Room  Lead guest     Booking   Pax     Flight   Bags  Type     Note         Arrived
 [ ] 102   Tan Wei Ling   TAN-0042  2A 1C   AK 6231  3     Shared   [        ]   [Mark arrived]
 [ ] 104   Ahmad Faiz     TAN-0040  2A 0C   AK 6231  2     Shared   [        ]   ✓ Arrived [Undo]

[ ] ⚠ No van yet: follow up                                       1 transfer · 4 pax
     Room  Lead guest     Booking   Trip          Pax    Flight  Bags  Type     Note
 [ ] 305   Lee Family     TAN-0044  Transfer in   2A 2C  MH 2041 —     Shared   [    ]   [Put on a van]
                                    10:00

            ┌ 2 selected  5 pax   [Put on a van]  [Mark arrived]  [Export ▾]  ✕ ┐
```

- **Groups.** One group per stored [van run](07-runs.md#van-runs) (`runId`), in pick-up order, then **No van yet** (legs on no run, or on a run with a driver but no vehicle). The run header: the direction, the pick-up and end time, the route; then the van, "Driver: …" or "No driver set", and "Overlaps another run of this van" in the warning tone. The seats badge reads "7 / 10 seats" (only pax when the van has no seats), in the warning tone over the seats. No van yet has a **Trip** column on two lines (the direction, then the pick-up time) and shows only when it has rows.
- **Columns:** Room (number or bed of the night the direction needs, else the room type), Lead guest (primary guest, else first guest, else booker; empty without `guests.view`), Booking (opens the reservation's Transport tab), Pax as adult and child icons, Flight, Bags, Type, Note, and the tick.
- **Run ⋯ menu** (`reservations.manage`): **Change van and driver** and **Change time** open the van run Dialog filled with the run. **Remove from van** asks first ("Remove 2 transfers from Van 1?") and sends the run's legs to `transfers.run` with no vehicle and driver ("2 transfers removed from the van.").
- **Bulk bar** (`reservations.manage`): the count and pax, **Put on a van**, **Mark arrived** (Mark left when every picked row is Out; `transfers.tick`), and **Export** of the picked rows.
- At phone width each group becomes a card list.

### Put on a van

Staff with `reservations.manage` tick legs and press **Put on a van** (or the button on a No van yet row). The Dialog sets one **Vehicle**, one **Driver** and, optionally, one **Pick-up time** for all of them, and warns "11 pax on 10 seats" before saving.

- `AssignTransferRun` runs `AssignTransfer` on each, so the same availability checks apply. A new time keeps the charge and logs `reservation.transfer_time_changed` ("Transfer in pick-up time 09:40 → 10:00."). One refusal rolls every change back. An id of another property is refused as `transfer_not_found`.
- The leg then sits on the run of its date, direction, time, vehicle and driver ([Van runs](07-runs.md#van-runs)).

## Tick and note

- **Arrived / Left** (run groups): **Mark arrived** (In) or **Mark left** (Out) opens an AlertDialog, then saves through `SetTransferTick` (`transfers.set-tick`). It records who and when on the leg (`ticked_at`, `ticked_by`), logs `reservation.transfer_ticked` once, and does not check anyone in or out. A ticked row shows "✓ Arrived" with **Undo**.
- **Note:** a text field in every row (at most 200 characters), the same note as on the Transport tab. It saves on blur or Enter; Escape puts the old text back. `SetTransferNote` (`transfers.note`) logs `reservation.transfer_note_set`; an unchanged note logs nothing.
- A user without `reservations.manage` sees both as text only.

## Vans board tab

- One card per available vehicle (and any turned-off vehicle with a run): its runs by time with the end time, the route, pax against seats, the driver and the guests. A run over the seats shows its pax in the warning tone. Two runs of one van that overlap each show "Overlaps another run of this van".
- A **No van yet** card lists the legs without a vehicle. A van with no run reads "Free all day".
- The browser groups the rows by their stored run (`runId` on each `TransferRunRowData`; `resources/js/lib/transfer-runs.ts`, with unit tests) and adds the end time, pax against seats and overlaps.

## Empty states

| Case                            | Shows                                                                                                              |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| No road route set up            | "No routes yet" · "Add routes in Settings, Transportation." · **Open Transportation settings** (`settings.manage`) |
| Nothing on the date (List)      | "No transfers on 24 Nov." · "Set a room's transfers on the Transport tab of its booking." No table header.         |
| No vans set up (Vans board)     | "No vans yet" · "Add your vans in Settings, Transportation, Vehicles." · **Open Vehicles settings**                |
| A van with no runs (Vans board) | "Free all day"                                                                                                     |

## URLs

All need the `transfers` middleware.

| Route                                                              | Name                                     | Permission            |
| ------------------------------------------------------------------ | ---------------------------------------- | --------------------- |
| `GET /p/{code}/transfers`                                          | `transfers.index`                        | `reservations.view`   |
| `PUT /p/{code}/transfers/run`                                      | `transfers.run`                          | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/assign`                        | `transfers.assign`                       | `reservations.manage` |
| `PUT /p/{code}/transfers/tick`                                     | `transfers.tick`                         | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/tick`, `PUT …/{transfer}/note` | `transfers.set-tick`, `transfers.note`   | `reservations.manage` |
| `POST /p/{code}/transfers/pdf`, `POST …/transfers/spreadsheet`     | `transfers.pdf`, `transfers.spreadsheet` | `reservations.view`   |

`{transfer}` is a road leg. One of another property is a 404.
