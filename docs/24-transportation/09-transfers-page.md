# Transfers page

**Front desk › Transfers** (`transfers.index`, `reservations.view`, icon `bus`, while Land transfers is on): a date range (`?date=` to `?to=`, both included, at most 31 days; default the business date alone) with every road leg of open units on those dates. The Vans board shows one date and ignores `to`. It is a Board like the [Boat Trips board](08-boat-trips-board.md). The two stay separate pages (Decision 13). It also exports the [Transfer Manifest](10-manifests.md#transfer-manifest) for the drivers.

```
Transfers                                    [Columns]  [Export Transfer Manifest ▾]
[◀] 24 Nov – 26 Nov [▶]  [Today] [Tomorrow]                              [+ Add job]
[Time: All] [Driver: All] [Guide: All] [Vehicle: All] [Route: All] [Destination: All] [Sort by: Time] [✕ Clear filters]
 ☰ List   🚐 Vans board
 ──────
```

- **Tabs:** **List** and **Vans board** (`TabLinks`, `?view=list` or `?view=vans`), so a refresh keeps the tab. Columns, Export and the bulk bar show on List only.
- **Dates.** The List tab has a range picker; the Vans board has a one-day picker. ◀ and ▶ move the whole range by its length. Today and Tomorrow pick one day. Changing the dates keeps the filters and sort.
- **Rows** are road legs of units arriving (In) or departing (Out) on a date of the range with status Confirmed, CheckedIn or CheckedOut (`TransferRunSheet`). Cancelled and no-show units are left out.

## List tab

```
[ ] 09:40 → 11:10   KK Airport → Resort   Transfer in                 7 / 10 seats  ⋯
    Van Van 1 · SA 1234 B   Driver Razak
     Room  Lead guest     Booking   Pax     Flight   Bags  Type     Note         Arrived
 [ ] 102   Tan Wei Ling   TAN-0042  2A 1C   AK 6231  3     Shared   [        ]   [Mark arrived]
 [ ] 104   Ahmad Faiz     TAN-0040  2A 0C   AK 6231  2     Shared   [        ]   ✓ Arrived [Undo]

[ ] ⚠ No van yet: follow up                                       1 transfer · 4 pax
     Room  Lead guest     Booking   Trip          Pax    Flight  Bags  Type     Note
 [ ] 305   Lee Family     TAN-0044  Transfer in   2A 2C  MH 2041 —     Shared   [    ]   [Put on a van]
                                    10:00

            ┌ 2 selected  5 pax   [Put on a van]  [Mark arrived]  [Export ▾]  ✕ ┐
```

- **Days.** Over more than one date, the list shows each date under a heading ("Tue 24 Nov · 6 guests"), and each date has its own groups, Van jobs and No van yet. A date with nothing to show is left out. One date has no heading.
- **Activity trips.** The booked sessions of activities that need a van are groups too, among the runs ([Activity trips](12-activity-trips.md)).
- **Groups.** One group per stored [van run](07-runs.md#van-runs) (`runId`), in pick-up order (or the [sort](#filters-and-sort)), then **Van jobs** ([Van jobs](#van-jobs)), then **No van yet** (legs on no run, or on a run with the hotel's own driver but no vehicle). The run header: the pick-up and end time and the route in focus, then the direction and part in muted text. The second line has the facts, each a muted label and its value (Outsourced, Van, Driver, Guide, Meet, Next), and "Overlaps another run of this van" in the warning tone. The seats badge reads "7 / 10 seats" (only pax when the van has no seats), in the warning tone over the seats. No van yet has a **Trip** column on two lines (the direction, then the pick-up time) and shows only when it has rows.
- **Transfers in parts** ([Multi-leg transfers](11-multi-leg-transfers.md)): each part is its own row and can go on its own van. The run header says "Part 2 of 2", "Meet Mile 32 Shell station" and, when everyone goes on together, "Next Lodge van (Ali) collects at 12:30". A row says its own part and Meet note above its Note when the run's rows differ. A run whose driver works for a subcontractor says **Outsourced Kina Tours** in its header. With no van set it is still a run ("Outsourced Kina Tours, Driver Ah Seng"), not No van yet: the outside driver brings one.
- **Page header:** "4 guests · 2 trips", plus "1 transfer with no van yet", and "filtered from 12" while a filter is on. It counts what the list shows. A room on two parts counts its guests once a day.
- **Columns:** Room (number or bed of the night the direction needs, else the room type), Lead guest (primary guest, else first guest, else booker; empty without `guests.view`), Booking (opens the reservation's Transport tab), Pax as adult and child icons, Flight, Bags, Type, Note, and the tick.
- **Run ⋯ menu** (`reservations.manage`): **Change van and driver** and **Change time** open the van run Dialog filled with the run. **Remove from van** asks first ("Remove 2 transfers from Van 1?") and sends the run's legs to `transfers.run` with no vehicle and driver ("2 transfers removed from the van.").
- **Bulk bar** (`reservations.manage`): the count and pax, **Put on a van**, **Mark arrived** (Mark left when every picked row is Out; `transfers.tick`), and **Export** of the picked rows.
- At phone width each group becomes a card list.

### Filters and sort

- **Filters** (List tab, shown when the dates have transfers): **Type** (Transfer in, Transfer out, Activity, Van job), **Time** (Morning, before 12:00; Afternoon, 12:00 to 17:59; Evening, from 18:00, by pick-up time; plus a custom **From** and **To**), **Driver**, **Guide**, **Vehicle**, **Route** and **Destination**, each a tick menu (`FilterTickMenu`) of the values in the loaded transfers. Driver, Guide and Vehicle also offer **No driver**, **No guide** and **No van** when a transfer has none. Values in one menu match any; menus combine.
- **Time** is a popover (`TimeFilterMenu`): the three ticks, then From and To time inputs. A trip passes when its time is in a ticked time of day or in the custom range. Both ends of the range count, and either can be left empty (From 14:00 alone is "from 14:00"). The button reads "Time: 08:00–10:00" for a range alone, or a count with more.
- **Type** keeps transfers by direction, activity trips ([Activity trips](12-activity-trips.md)) as Activity, and van jobs as Van job.
- **Destination** is where the van ends: the lodge going in, the route's place going out (`destination` on `TransferRunRowData`).
- A van run shows whole when one of its transfers passes, so its pax and seats stay true. No van yet keeps only the transfers that pass. A van job has no guide, route or destination: a filter on any of those hides the jobs; Type, Time, Driver and Vehicle filter them as a Van job, by leave time, driver and van.
- **Sort by** (`FilterMenu`): Time (default), Driver, Guide, Vehicle, Route or Destination. It orders the van runs of each date by that name, then by pick-up time; a run with no name for it goes last. The guests inside a run keep their order. No van yet stays last.
- **Clear filters** shows while a filter is on, and in the empty state.
- Filters and sort run in the browser on the loaded transfers and make no request (`resources/js/lib/transfer-filters.ts`, with unit tests). They live in the URL (`type[]`, `time[]`, `time_from`, `time_to`, `driver[]`, `guide[]`, `vehicle[]`, `route[]`, `destination[]`, `sort`), so a reload or a shared link keeps them. Ticks are dropped when the filters change.
- **Export** prints what the list shows. With a filter or a sort other than Time, the page sends the shown transfers in their order (at most 500; past that the export menu says "Narrow the filters or dates to export at most 500 transfers."). Without them, the server prints every transfer of the dates. See [Transfer manifest](10-manifests.md#transfer-manifest).

### Put on a van

Staff with `reservations.manage` tick legs and press **Put on a van** (or the button on a No van yet row). The Dialog sets one **Vehicle**, one **Driver**, optionally one **Guide** and optionally one **Pick-up time** for all of them, and warns "11 pax on 10 seats" before saving.

```
Put on a van                                   ×
1 transfer · 2 pax
 Vehicle                     Plate          Seats
 [Van rent Ali  New   ▾]     [SAB 1234 A]   [No limit]
 Driver                           Phone (optional)
 [Ahmad  New               ▾]     [012-345 6789  ]
 Guide (optional)
 [Siti                     ▾]
 Pick-up time (optional)  [--:--]
                          [Cancel] [Put on van]
```

- Vehicle, Driver and Guide are type-or-create pickers ([Add by name](05-vehicles-crew.md#add-by-name)), so a part-timer or a rented van can be typed in. A new van gets **Plate** and **Seats** columns beside it, a new driver or guide a **Phone** column. Driver and Guide pick from the same crew list. The new row is added when the Dialog saves. The Dialog is `FormOverlay`, `md`.
- When the picked van has a job during the run, the Dialog warns "Van 1 is on a job at 08:00 (Diesel)." It does not refuse ([Van jobs](#van-jobs)).

- `AssignTransferRun` runs `AssignTransfer` on each, so the same availability checks apply. A new time keeps the charge and logs `reservation.transfer_time_changed` ("Transfer in pick-up time 09:40 → 10:00."). One refusal rolls every change back. An id of another property is refused as `transfer_not_found`.
- The leg then sits on the run of its date, direction, time, vehicle and driver ([Van runs](07-runs.md#van-runs)).
- **Guide** (built 2026-12-08). The guide is a crew member of the run who is not in charge (`transport_run_crew.in_charge` false), so it needs no new table. `AssignTransferRun` takes the Dialog's picks as `VanRunData`, loads the guide once and sets it on each run through `SetTransportRunGuide`. The guide is not part of what makes a run: legs put on an existing run change that run's guide to the one in the Dialog, and an empty Guide removes it. A guide who is also the driver is not added twice. A guide who is off or of another property is refused (`guide_not_found`, "Pick an available guide."). A change logs `van_run.guide_set` on the run ("Guide set: Siti." or "Guide removed from the van run."). The request sends `transfer_guide_id`, or `transfer_guide_name` with an optional `transfer_guide_phone`. The List tab's run heading reads "Van 1 · Driver: Ali · Guide: Siti", and the Vans board card adds "· Guide: Siti".

## Van jobs

A van and driver going out without guests, such as for fuel, supplies or staff ([Jobs](07-runs.md#jobs)).

```
    Van jobs                                                           2 jobs
     Leaves  Job        Van and driver       Note                     Done
     08:00   Diesel     Van 1 · Din          Shell Semporna           [Mark done]
     14:00   Supplies   Van 1 · Din          Groceries, 2 gas tanks   ✓ Done [Undo]
```

- **+ Add job** (`reservations.manage`, not on past dates, only when one date is picked; beside Tomorrow) opens a Dialog (`FormOverlay`, `md`, `VanJobDialog`): Job, Leaves, Vehicle, Driver, Note. There is no Type choice: vans have no extra trips ([Van runs](07-runs.md#van-runs)). Vehicle and Driver are type-or-create pickers, with **Plate** and **Seats**, or **Phone**, columns for a new one. It calls `SaveVanJob`.
- **Van jobs group** on the List tab: after the van runs and before No van yet, shown only when the date has a job (`RunJobsSection`, shared with Boat jobs). Columns: Leaves, Job, Van and driver ("Van 1 · Din", or "No van or driver set"), Note, Done. No tick box for the bulk bar. A date with jobs and no transfers shows the group in place of the empty state.
- The page gets `jobs` (`VanJobData`, from `TransferRunSheet::jobs()`) and `jobTypes`. A deleted driver is never offered in the pickers, not even to turn back on.
- **Done** works like the boat job tick: **Mark done** opens an AlertDialog ("Mark the 08:00 Diesel job as done?"), then saves (`SetVanJobDone`). It works on past dates too.
- The row ⋯ menu has **Edit** (the same Dialog, filled) and **Delete** (asks first: "Delete the 08:00 Diesel job?"), while the job is not done.
- **Vans board:** a job shows in its van's card among the runs by time, with a dashed border: "08:00 Diesel", the driver and the note, and Done. A van with only jobs does not read "Free all day".
- **Overlaps.** A job clashes with a run of its van that is on the road when the job leaves (from the pick-up up to the end; a run with no route time only at its own minute). The run shows "The van has a job during this run" and the job "The van is on a run at this time", in the warning tone. Put on a van and Change van run warn "Van 1 is on a job at 08:00 (Diesel)." for the same clash, using the Dialog's pick-up time or each transfer's own.
- Van jobs are not on the Transfer Manifest yet.

## Tick and note

- **Arrived / Handed over / Left** (run groups): **Mark arrived** (In), **Mark handed over** (an In part that another part follows) or **Mark left** (Out) opens an AlertDialog, then saves through `SetTransferTick` (`transfers.set-tick`). It records who and when on the leg (`ticked_at`, `ticked_by`), logs `reservation.transfer_ticked` once, and does not check anyone in or out. A ticked row shows "✓ Arrived" with **Undo**.
- **Note:** a text field in every row (at most 200 characters), the same note as on the Transport tab. It saves on blur or Enter; Escape puts the old text back. `SetTransferNote` (`transfers.note`) logs `reservation.transfer_note_set`; an unchanged note logs nothing.
- A user without `reservations.manage` sees both as text only.

## Vans board tab

- One card per available vehicle (and any turned-off vehicle with a run): its runs by time with the end time, the route, pax against seats, the driver and the guests. A run over the seats shows its pax in the warning tone. Two runs of one van that overlap each show "Overlaps another run of this van".
- An **Outside vehicles** card lists the runs of outside drivers with no van set.
- A **No van yet** card lists the legs without a vehicle, with "Part 2 of 2" on a later part. A van with no run reads "Free all day". A run whose driver works for a subcontractor reads "Outsourced: Kina Tours".
- The browser groups the rows by their stored run (`runId` on each `TransferRunRowData`; `resources/js/lib/transfer-runs.ts`, with unit tests) and adds the end time, pax against seats and overlaps.

## Empty states

| Case                            | Shows                                                                                                                                  |
| ------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| No road route set up            | "No routes yet" · "Add routes in Settings, Transportation." · **Open Transportation settings** (`settings.manage`)                     |
| Nothing on the date (List)      | "No transfers on 24 Nov." (or "on 24 Nov to 26 Nov.") · "Set a room's transfers on the Transport tab of its booking." No table header. |
| Filters match nothing (List)    | "No transfers match these filters." · "Nothing on 24 Nov has the picked values." · **Clear filters**                                   |
| No vans set up (Vans board)     | "No vans yet" · "Add your vans in Settings, Transportation, Vehicles." · **Open Vehicles settings**                                    |
| A van with no runs (Vans board) | "Free all day"                                                                                                                         |

## URLs

All need the `transfers` middleware.

| Route                                                              | Name                                     | Permission            |
| ------------------------------------------------------------------ | ---------------------------------------- | --------------------- |
| `GET /p/{code}/transfers`                                          | `transfers.index`                        | `reservations.view`   |
| `PUT /p/{code}/transfers/run`                                      | `transfers.run`                          | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/assign`                        | `transfers.assign`                       | `reservations.manage` |
| `PUT /p/{code}/transfers/tick`                                     | `transfers.tick`                         | `reservations.manage` |
| `PUT /p/{code}/transfers/{transfer}/tick`, `PUT …/{transfer}/note` | `transfers.set-tick`, `transfers.note`   | `reservations.manage` |
| `POST /p/{code}/transfers/jobs`, `PUT …/jobs/{run}`                | `transfers.jobs.store`, `.update`        | `reservations.manage` |
| `DELETE /p/{code}/transfers/jobs/{run}`                            | `transfers.jobs.destroy`                 | `reservations.manage` |
| `PUT /p/{code}/transfers/jobs/{run}/done`                          | `transfers.jobs.done`                    | `reservations.manage` |
| `POST /p/{code}/transfers/pdf`, `POST …/transfers/spreadsheet`     | `transfers.pdf`, `transfers.spreadsheet` | `reservations.view`   |

`{transfer}` is a road leg and `{run}` a van job. One of another property, or a `{run}` that is not a road job, is a 404.
