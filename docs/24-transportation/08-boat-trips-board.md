# Boat Trips board

The front desk's boat page for one date: who goes on which boat, the boat and crew in charge, today's time changes, extra trips and boat jobs, and ticks as guests arrive or leave. It also prints and exports the [Boat Manifest](10-manifests.md#boat-manifest) for the jetty and the crew. It works like the [room status board](../19-housekeeping/01-room-status-board.md): groups, row ticks, a bulk bar, export and columns.

There is no separate Boat manifest page. The board reads the manifest rows through `ReportKey::BoatManifest`, as Housekeeping reads `ReportKey::HousekeepingTasks`. Road legs are on the [Transfers page](09-transfers-page.md).

## Where it lives

- Front desk sidebar, after Housekeeping: **Boat Trips** (icon `ship`), while Boats is on and the user has `reservations.view`.
- `GET /p/{code}/boats` (`boats.index`). Query: `date` (default the business date) and `direction`, the open tab (`both` All, `in` Boat in, `out` Boat out, `other` Others; default `both`).
- Archetype: Board, with grouped tables as on Housekeeping ([Page archetypes](../design-system/04-page-archetypes.md)).

## Layout

```
Boat Trips                                       [Columns]  [Export Boat Manifest ▾]
[◀] Tue 11 Nov [▶]  [Today] [Tomorrow]                                [+ Trip or job]
 All   Boat in   Boat out   Others
 ───

[ ] Boat out · 08:00 → 08:45   Resort jetty                                       6 / 20 seats  ⋯
    MV Sand Bay 1 · In charge: Awang · Crew: Daus
     Room  Lead guest     Source         Phone          Pax     Note              Left
 [ ] 101   Tan Wei Ming   Direct booking 012-111 2222   2A 1C   [             ]   ✓ Left [Undo]
 [ ] 104   Sarah Lee      Agoda          —              2A 0C   [Early ferry  ]   [Mark left]

[ ] Boat in · 09:00 → 09:45   Kuala Besut jetty                                  5 / 20 seats  ⋯
    MV Sand Bay 1 · In charge: Awang · Crew: Daus
 [ ] 102   Ahmad Faiz     Borneo Tours   013-333 4444   2A 0C   [             ]   [Mark arrived]

[ ] Boat in · 09:00 → 09:45   Kuala Besut jetty                                  9 / 12 seats  ⋯
    MV Sand Bay 2 · In charge: Din · Crew: Razak
 [✓] 205   Ahmad Faiz     Borneo Tours   013-333 4444   4A 2C   [             ]   [Mark arrived]

[-] Boat out · 14:30 → 15:00 (changed)                                          0 / 12 seats  ⋯
    MV Sand Bay 2 · In charge: Din
          (no guests) No guests on this boat.

    Boat in · 16:00 Kuala Besut jetty · Cancelled                             [Undo]   (muted)

  ⚠ Boat not set: follow up
     302   Ong Siew Lan   Direct booking 012-999 0000   2A 0C   Not set · 15:00  [Set boat]

                ┌ 2 selected   [Move to ▾]  [Mark arrived]  [Export ▾]  ✕ ┐
```

The **Others** tab:

```
[ ] Charter                                                         2 rooms · 4 pax
     Room  Lead guest     Source         Trip            Pax     Note               Done
 [ ] 205   Wong Mei       Agoda          In · 10:30      2A 0C   [Wedding party ]   [Mark arrived]
 [ ] 104   Sarah Lee      Direct booking Out · 15:00     2A 0C   [              ]   [Mark left]

[ ] Own boat                                                        1 room · 3 pax
 [ ] 301   Lim Family     Borneo Tours   Out · 11:30     3A 0C   [Own speedboat ]   [Mark left]

    Boat jobs
     11:00  Diesel       MV Sand Bay 2 · Razak (in charge)  4 drums                     Done [ ]
     16:00  Maintenance  MV Sand Bay 2 · Razak (in charge)  Engine service, Semporna    Done [ ]
```

- Groups come in this order, as on the PDF: one group per [sailing](07-runs.md) in time order across both directions, then **Charter**, then **Own boat**, then **Boat jobs**, then **Boat not set**. Only boat runs show (`TransportRun::ofMode()`).
- **Tabs** sit on their own row under the date toolbar. They are `TabLinks`, so each tab is the `direction` in the URL and a refresh keeps it.

| Tab      | Shows                                                         |
| -------- | ------------------------------------------------------------- |
| All      | Every group                                                   |
| Boat in  | The Boat in sailings, and the Boat in rows with no boat set   |
| Boat out | The Boat out sailings, and the Boat out rows with no boat set |
| Others   | Charter, Own boat and Boat jobs                               |

- The sailing header has two lines. The first: the direction, the leave and arrive times ("(changed)" when the date has its own time), the jetty, then the seat count and ⋯. Over the limit uses the warning tone. The second, muted: the boat, "In charge:" and "Crew:" in plain words, or "No boat or crew set". An extra trip starts it with "Extra trip ·".
- **Charter** and **Own boat** show the room and pax count, with no seat limit. A **Trip** column shows the direction and the time ("In · 10:30"), because one group holds both directions; their tick column is **Done**. They always show on All and Others, even with no rooms ("No charter trips.", "No own boat trips.").
- Every group keeps the tick box space, so the titles line up. A group with no guests shows the box disabled. Boat not set shows its warning icon there.
- The **Arrived** (Boat in) or **Left** (Boat out) column is the [leg tick](10-manifests.md#tick): **Mark arrived** or **Mark left** opens an AlertDialog ("Mark 102 · Hanami Saki as arrived?"), then saves. A ticked row shows "✓ Arrived" or "✓ Left" with **Undo**, which asks the same way.
- **Note** is a text field in every guest row. It saves on blur or Enter; Escape puts the old text back. It is the leg's `note` (at most 255 characters), the same note the Change boat Dialog shows. `SetBoatTripNote` saves it, keeps the tick and logs `reservation.boat_trip_note_set`.
- A user without `reservations.manage` sees ticks and notes as text only.
- **Set boat** on a Boat not set row opens the boat Change Dialog for that unit and direction.
- The **Source** column is the manifest's `agent` value: the company, else "Direct booking", else the source (Agoda).
- At phone width each group becomes a card list: room, guest and pax on the first line, source, phone and note on the second, the tick on the right.
- Past dates are read only except the ticks and the notes. Their ⋯ menus and **+ Trip or job** are hidden.

## Row menu

The **⋯** at the end of each guest row (sailing, Charter and Own boat groups):

| Item             | Shows when                                      | Does                                                                                                                                                                                                                                                    |
| ---------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Change boat      | `reservations.manage`, and the date is not past | Opens the boat Change Dialog ([Units tab](06-legs.md#units-tab)). On the board it lists each boat of the date instead of each departure: Not set, "06:00 · Boat 1 · 4 / 8 seats", "06:00 · Boat 2 · 0 / 8 seats", Charter, Own boat, then Time and Note |
| Open reservation | Always                                          | Goes to the reservation page                                                                                                                                                                                                                            |

- **Change boat** is how staff set Charter or Own boat, or another boat of the same time, from this page. It saves through `SetTransportLeg` with the picked boat as `boat_sailing_id` ([Setting a leg](06-legs.md#setting-a-leg)). Extra trips are not listed: **Move to** puts guests on them. After saving, the row moves to its new group.
- **+ Trip or job** is for boats the resort runs. It does not offer Charter or Own boat, because those belong to one room.

## Group menu

The **⋯** on a sailing header, for users with `reservations.manage`:

| Item                 | Shows when                                    | Does                                                                                                                                                                                        |
| -------------------- | --------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Change boat and crew | Always                                        | The Dialog below (`SaveSailing`)                                                                                                                                                            |
| Change time          | Always                                        | A small Dialog with Leaves and Arrives (`SaveSailing`)                                                                                                                                      |
| Add boat             | A departure sailing                           | Adds a sailing with the same time (`AddSailingBoat`), then opens Change boat and crew for it                                                                                                |
| Remove boat          | An added boat with no guests                  | `RemoveSailing`                                                                                                                                                                             |
| Reset to timetable   | The departure has stored sailings on the date | `ResetDepartureDate`                                                                                                                                                                        |
| Cancel trip          | The main sailing of a departure               | "Cancel the 06:00 trip", or "… (all boats)" when the departure has more boats on the date. An AlertDialog, then `CancelDepartureDate`. With guests: "Move the 6 guests first." and disabled |
| Delete               | An extra trip with no guests                  | `RemoveSailing`                                                                                                                                                                             |

Boat jobs have **Edit** and **Delete** instead, while not done. Delete asks first ("Delete the 16:00 Maintenance job?").

### Boat jobs group

- Comes after Own boat on All and Others, and always shows there, even empty ("No boat jobs."). It is not on Boat in or Boat out.
- Columns: Leaves, Job, Boat and crew, Note, Done. No tick box for the bulk bar.
- **Done** works like the leg tick: **Mark done** opens an AlertDialog ("Mark the 16:00 Maintenance job as done?"), then saves (`SetBoatJobDone`). A done job shows "✓ Done" with **Undo**. It works on past dates too.
- **Edit** opens the Trip or job Dialog with the job's values and no Type choice (`SaveBoatJob`).
- A job's boat and crew count as busy at its leave time, so the Change boat and crew Dialog hides them for a sailing that leaves then.

### Change boat and crew

```
Change boat and crew · Boat in 09:00 · 11 Nov     ×
 Boat         [MV Sand Bay 2           ▾]
 In charge    [Din                     ▾]
 Assistants   [Razak ×]                 ▾
                                [Cancel] [Save]
```

A Dialog (`FormOverlay`, `md`). Boat, In charge and Assistants are type-or-create pickers ([Add by name](05-vehicles-crew.md#add-by-name)), with each crew member's phone under the name. A new boat gets **Reg. no.** and **Seats** columns beside the picker, a new person in charge a **Phone (optional)** column. A new boat or person is added when the Dialog saves.

- A boat or crew member already on another sailing that leaves at the same time on that date, either direction, extra trips included, is not listed. Add boat hides those of every sailing at that time. The board sends each running sailing's boat and crew as `sailingCrews`. The server does not refuse a double booking; this is a picker filter only.

### Trip or job

**+ Trip or job** opens a Dialog (`FormOverlay`, `md`) for the shown date:

```
Add trip or job · 11 Nov                          ×
 Type
 ┌────────────────────────┐ ┌────────────────────────┐
 │ (•) ⛴ Extra trip       │ │ ( ) 🔧 Boat job         │
 │  Takes guests. Not on  │ │  No guests. Diesel,    │
 │  the timetable.        │ │  supplies, staff or    │
 │                        │ │  maintenance.          │
 └────────────────────────┘ └────────────────────────┘
 Direction    [Boat in              ▾]          (extra trip)
 Job          [Diesel               ▾]          (boat job)
 Leaves       [11:00]   Arrives [11:45]         (no Arrives on a job)
 Pick-up point [Kuala Besut jetty          ]    (extra trip, optional)
 Boat         [MV Sand Bay 2        ▾]
 In charge    [Razak                ▾]
 Assistants   [                      ▾]
 Note         [4 drums                     ]
                                [Cancel] [Add]
```

- **Type** is `ChoiceCards` with the `Ship` and `Wrench` icons. The cards sit side by side and stack at phone width. **Edit** of a job shows no Type.
- Boat, In charge and Assistants are type-or-create pickers ([Add by name](05-vehicles-crew.md#add-by-name)).

It calls `AddExtraSailing` or `SaveBoatJob`.

## Bulk bar

`BulkActionBar`, as on Housekeeping. A group header ticks all its rows. Boat jobs and Boat not set rows have no tick box.

| Action       | Does                                                                                                                                                                     |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Move to      | A select of the date's other sailings in the same direction ("09:00 · MV Sand Bay 2 · 9 / 12"). `MoveBoatTrips`. Shows only when every ticked row has the same direction |
| Mark arrived | Ticks the selected legs (`SetBoatTripTick`). Reads **Mark left** when every row is Boat out                                                                              |
| Export       | PDF, CSV or Excel of the ticked rows                                                                                                                                     |

- `boats.trips.move` takes `trip_ids` (at most 200) and `boat_sailing_id`, or `boat_departure_id` and `date` for a departure with no stored sailing. A leg of another property is a 404.
- `boats.trips.tick` takes `trip_ids` and runs `SetBoatTripTick` for each, skipping legs already ticked.
- The selection clears after the action works.

## Export Boat Manifest

**Export Boat Manifest ▾** in the page header is a menu for the shown date and tab: **PDF**, **Excel**, **CSV**.

- **PDF** opens the [manifest sheet](10-manifests.md#pdf) in a new tab. **Excel** and **CSV** download the [manifest rows](10-manifests.md#rows) with the saved columns. On Others, the PDF prints only the Charter, Own boat and Boat jobs blocks.
- With rows ticked, the bulk bar's **Export** has the same three formats for the ticked rows only.
- **Columns** is its own button before the Export menu, for users with `settings.manage`. It opens the shared `ReportLayoutSheet` for `boat-manifest`. The layout is per property. The PDF is a fixed sheet, so the columns change Excel and CSV only. The Sheet says so in one line.
- The browser sends the date, the tab (`direction`, and `boat_group` `scheduled` or `other`) and the ticked leg ids, never row data. The server reads the rows again, so an id from another property is dropped.
- The export routes need `reservations.view`, not `reports.view`, so front desk staff can export without access to Reports.

## Empty states

- Departures on the timetable but no guests: each sailing group keeps its table header, with "No guests on this boat." and "Move guests here with Move to, or pick this boat in Change boat." Staff can still set the boat and crew and export the sheet for the crew. Boat not set is hidden.
- No sailings, jobs or legs on the date: "No boats on 11 Nov." with **+ Trip or job**.
- No departures at all: "No departures yet" and "Add departures to a boat route in Settings, Transportation.", with **Open Transportation settings** (to Settings › Transportation › Routes) for users with `settings.manage`.

## URLs

All need the `boats` middleware. Viewing and export need `reservations.view`; everything else needs `reservations.manage`. The Columns Sheet uses the shared `reports.layout.*` routes, which need `settings.manage`.

| Route                                               | Name                      | Action                                              |
| --------------------------------------------------- | ------------------------- | --------------------------------------------------- |
| `GET /p/{code}/boats`                               | `boats.index`             | `DateSailings`, `BoatBoard` and `BoatManifest`      |
| `PUT /p/{code}/boats/sailings`                      | `boats.sailings.save`     | `SaveSailing` (stores the main sailing when needed) |
| `POST /p/{code}/boats/sailings`                     | `boats.sailings.store`    | `AddSailingBoat` or `AddExtraSailing`               |
| `DELETE /p/{code}/boats/sailings/{sailing}`         | `boats.sailings.destroy`  | `RemoveSailing`                                     |
| `PUT /p/{code}/boats/departures/{departure}/reset`  | `boats.departures.reset`  | `ResetDepartureDate` (`date` in the body)           |
| `PUT /p/{code}/boats/departures/{departure}/cancel` | `boats.departures.cancel` | `CancelDepartureDate` (`date`, `cancelled`)         |
| `POST /p/{code}/boats/jobs`                         | `boats.jobs.store`        | `SaveBoatJob`                                       |
| `PUT /p/{code}/boats/jobs/{sailing}`                | `boats.jobs.update`       | `SaveBoatJob`                                       |
| `DELETE /p/{code}/boats/jobs/{sailing}`             | `boats.jobs.destroy`      | `DeleteBoatJob`                                     |
| `PUT /p/{code}/boats/jobs/{sailing}/done`           | `boats.jobs.done`         | `SetBoatJobDone`                                    |
| `POST /p/{code}/boats/trips/move`                   | `boats.trips.move`        | `MoveBoatTrips`                                     |
| `POST /p/{code}/boats/trips/tick`                   | `boats.trips.tick`        | `SetBoatTripTick` per leg                           |
| `PUT /p/{code}/boats/trips/{trip}/tick`             | `boats.trips.set-tick`    | `SetBoatTripTick` (`ticked` in the body)            |
| `PUT /p/{code}/boats/trips/{trip}/note`             | `boats.trips.note`        | `SetBoatTripNote` (`note` in the body)              |
| `POST /p/{code}/boats/pdf`                          | `boats.pdf`               | `ReportPdf` for `ReportKey::BoatManifest`           |
| `POST /p/{code}/boats/spreadsheet`                  | `boats.spreadsheet`       | `ReportSpreadsheet` for `ReportKey::BoatManifest`   |

A `{sailing}`, `{departure}` or `{trip}` of another property is a 404, and so is a `{sailing}` of the wrong kind for the route.
