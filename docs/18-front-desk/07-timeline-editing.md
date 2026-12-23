# Timeline editing

## Purpose

Change stays straight from the [Timeline View](03-stay-view.md#timeline-view-screen): drag a bar to another room, drag its edges to change dates, click an empty cell or [drag along empty cells](#pick-nights) to book or block one or more nights, and [change rates](#rate-editing) for one night or a range. Every write goes through the Actions the reservation page or the rate calendar already uses, so the rules and refusals are the same.

## Gestures

| Gesture                                       | Units                    | Server                                                                                       |
| --------------------------------------------- | ------------------------ | -------------------------------------------------------------------------------------------- |
| Click or drag along empty cells               | —                        | `CellActions`: `reservations.new` with the rooms and nights filled in, or `CreateRoomBlock`  |
| Drag a bar up or down                         | Confirmed and Checked-in | `reservations.units.move-preview`, then `MoveUnit`                                           |
| Drag a bar from the Unassigned lane to a room | Confirmed                | `MoveUnit` as a first assignment, so no reason                                               |
| Drag the right edge                           | Confirmed and Checked-in | `reservations.units.dates-preview`, then `ChangeUnitDates` (`ExtendStay` when later)         |
| Drag the left edge                            | Confirmed only           | `reservations.units.dates-preview`, then `ChangeUnitDates`                                   |
| Drag a bar sideways or diagonally             | Confirmed only           | `reservations.units.move-stay-preview`, then `reservations.units.move-stay` (`MoveUnitStay`) |
| Click or drag along prices in the rate row    | —                        | `RateRangeSheet`, then `rates.calendar.bulk.save`. See [Rate editing](#rate-editing)         |

- A drag changes the room or the dates, never both, except the sideways and diagonal drag of a Confirmed unit.
- **A Confirmed bar drags free in both directions.** The whole columns the pointer moved since the drag began are the date shift: arrival and departure move by the same number of days. The row under the pointer is the room or bed.

| Confirmed drag           | What it does                                                                                                                                                            |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shift 0, another row     | A plain room move (`MoveUnit` and `TimelineMoveDialog`). **From** starts at the first movable night, so the whole stay moves. **From** can be changed to split the stay |
| Shift 0, same row        | Nothing                                                                                                                                                                 |
| Shift not 0, same row    | A sideways shift that keeps the room (`MoveUnitStay`)                                                                                                                   |
| Shift not 0, another row | Dates and room together (`MoveUnitStay`)                                                                                                                                |

- A **Checked-in** bar keeps the vertical lock (`lockToVerticalAxis`) and the night under the pointer as **From**. A Package plan bar and a bar cut by either edge of the window are also up or down only.
- With a shift, the dashed outline shows the new dates in the row under the pointer and no row is greyed out: the start-of-drag targets are for the current dates. A shift is dropped on a room or bed row only, so a drop in the Unassigned lane or on a group heading does nothing. A lane bar is Confirmed with no room, so a shifted drop on a room is the new dates and a first assignment.
- `MoveUnitStay` runs `ChangeUnitDates` and then `MoveUnit` to the target from the new arrival, in one transaction. A refusal from either rolls both back and writes nothing, not even activity rows (the refusal is raised inside the transaction and caught outside, as `UnitStayRefused` is). `MoveUnit` saying `unchanged` counts as done. Moving the arrival is a new booking of the unit, so it has no fee. Only a Confirmed unit is accepted (`invalid_status`).
- A room change needs a **Reason**. When every night is already in the target, a blank reason becomes "Stay dates moved on the Timeline". A unit with no room yet needs none (first assignment).
- The ARI outbox rows and the delayed flush job that `ChangeUnitDates` starts through `ReservationChanged` are written on the default database queue inside the transaction, so a rollback removes them too. A Redis queue would keep the job, and it would find no rows to send.
- `@dnd-kit/core` is already a dependency. The bars snap to half cells, as they are drawn (see [Half cells](03-stay-view.md#timeline-view-screen)).

## Who can drag

| Bar                                  | Drag                                                         |
| ------------------------------------ | ------------------------------------------------------------ |
| User without `reservations.manage`   | None. Click opens the peek sheet as before                   |
| Checked out, cancelled, no-show      | None                                                         |
| Day use marker, block bar            | None                                                         |
| Package plan unit                    | Up or down only (`package_plan`, `StayData::$isPackagePlan`) |
| Bar cut by either edge of the window | Up or down only                                              |
| Phone width (below `md`) or keyboard | None. The reservation page dialogs do the same work          |

## Past dates

"Today" is the **business date**, not the clock. Between midnight and the night audit, today is still the day before.

- Past columns have a light grey wash. They are not drop targets and an empty past cell takes no click.
- While dragging, a bar or edge stops at the business date. It does not follow the pointer into the past, so a drop never fails for a past date.

| Drag or drop                         | Confirmed                                       | Checked-in                                          |
| ------------------------------------ | ----------------------------------------------- | --------------------------------------------------- |
| Up or down, dropped on a past column | Cannot happen: no past nights                   | Moves from tonight. Past nights keep the old room   |
| Left edge into the past              | Stops at today                                  | No handle                                           |
| Right edge into the past             | Stops at today + 1                              | Stops at today: leaving today is an early departure |
| Sideways or diagonal into the past   | The new arrival stops at today (`clampShift()`) | Not allowed                                         |

The server checks again. If the night audit moves the business date during a drag, the refusal shows as a toast and the bar goes back. A stay that really happened in the past uses the **Past stay** or **Migrated stay** booking form, not the Timeline.

## Room move

- **Checked-in:** the column under the pointer at the drop is the first night in the new room. A past column means tonight. The Dialog shows it as **From** and staff can change it.
- **Confirmed:** the pointer column is the date shift (see [Gestures](#gestures)), so a drop with no shift starts on the first movable night (`movableNights().first`: the arrival, or the business date when the arrival is past). A row that is free only from a later night starts there. **From** in the Dialog can be changed for a split.
- Earlier nights keep their room, so the bar splits at that night.
- A Checked-in guest moves from tonight or later (`night_in_past`). Dropping on tomorrow's column keeps the guest in the old room tonight. Another room type needs the whole stay (`whole_stay_required`), so a guest in house can change room type only on the arrival night.
- A Confirmed unit can move to another room type that its rate plan sells with the same sell unit. The move is for the whole stay, so **From** is fixed to the arrival. A shifted drop can also change room type, with the same rule.
- Beds move to beds and rooms move to rooms. Each unit of a group moves alone.
- On drag start one `move-preview` request with `targets` returns every room or bed the unit can move to (`MoveTargetData`: row key, room type, `freeFrom`, from `FreeUnits::freeFrom()`). `freeFrom` is the first night from which the row is free to the departure, so a drop on a later night is checked without another request. Rows of another room type are listed only when the move can start on the arrival, and only when free from it. Other rows are greyed out and are not drop targets.
- The row under the pointer comes from `data-row-key` on the `DateGrid` row, and the night from the pointer's column. While dragging, a dashed outline shows the nights the unit takes in that row.
- A Dirty room for tonight is allowed, with a warning in the Dialog.

## Date change

- Added nights are priced by `RateQuoteService` for the added stretch only. Kept nights keep their booked prices.
- An added night keeps the neighbouring room when it is free, also when the new dates do not overlap the old ones. If not, the dates still save and the Dialog warns "2 nights without a room" (`unassignedNights`).
- The right edge cannot pass the arrival: a stay is at least one night (`invalid_stay`).
- A Checked-in unit has no left edge (`arrival_locked`).
- **Early departure fee.** Only a Checked-in unit with a shorter departure gets the early departure policy fee. A Confirmed unit that has not arrived changes dates with no fee. See [Check-in and check-out](01-check-in-and-check-out.md#how-the-forms-work).
- Sold out (`not_available`) or no price on an added night: toast, and the bar goes back. `dates-preview` quotes the added nights, so a missing price shows before the Dialog. It does not check availability: a sold out night is refused when **Save dates** is pressed, and the Dialog closes with the toast and reloads the grid.
- `dates-preview` does not return `unassignedNights` yet, so the Dialog cannot warn "2 nights without a room" before saving. The reservation page toast reports it after the save.

## Restrictions

`dates-preview` returns `restricted` before anything saves.

| User                                  | What happens                                                                                                           |
| ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Without `rates.override-restrictions` | Error toast with the refusal message. The bar goes back. No Dialog                                                     |
| With `rates.override-restrictions`    | The Dialog shows the warning and a required **Override reason** ("e.g. Regular guest, manager approved"). It is logged |

A room move adds no nights, so it never checks restrictions. Later the preview may name the rule ("Min stay 2 nights from 14 Jun") from `RestrictionCheck::violations()`.

## Confirm Dialog

Every drop opens a small Dialog. Nothing saves until **Save**. Cancel or Esc puts the bar back. Enter saves.

| Drop                     | Content                                                                                                                                        |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Room move                | Old and new room, **From**, **Reason** (required; optional for a first assignment)                                                             |
| Extend                   | Old and new departure, price difference, override reason when restricted                                                                       |
| Shorter stay, Checked-in | Old and new departure, price difference, early departure fee with **Do not charge** and a reason. The fee block is hidden when the fee is 0    |
| Shorter stay, Confirmed  | Old and new departure, price difference                                                                                                        |
| Left edge                | Old and new dates, price difference, a warning for nights without a room                                                                       |
| Sideways or diagonal     | Old and new room and dates, nights, price was/now/difference, **Reason** (required when the room changes), **Override reason** when restricted |

- **Edge drag.** The handle is a thin strip at the bar's edge (a sibling of the bar button, `aria-hidden`, resize cursor). The column under the pointer is the new date, clamped by `clampEdgeDate()`: right edge, Confirmed at least arrival + 1 and business date + 1; right edge, Checked-in at least the business date and arrival + 1; left edge at least the business date and the first loaded date, at most departure − 1; the right edge stops at the last loaded date + 1. A drop on the same date does nothing. A dashed outline shows the new span in the bar's row while dragging and while the Dialog is open. A stay that changes room has handles only on the bar that holds the arrival (left) or the last night (right).
- **Sideways or diagonal drop.** `move-stay-preview` (POST, `reservations.manage`) is read once on the drop. It takes `arrival_date`, `departure_date` and `room_id` or `bed_id` and returns `UnitMoveStayPreviewData`: `dates` (the `dates-preview` figures and `restricted`), `targetFree` with `firstTakenNight` (`FreeUnits::firstTakenNight()` with the unit itself excepted), `roomTypeAllowed` (the target can be picked, and is the unit's own type or one its rate plan sells with the same sell unit), `reasonRequired` and `error`. An `error`, `restricted` for a user without `rates.override-restrictions` (same toast as the edge drag), a target that is not free ("Room 204 is not free on 17 Oct 2026.") or a room type that is not allowed shows as a toast, opens no Dialog and the bar goes back. Otherwise `TimelineMoveStayDialog` opens, and **Move stay** posts to `move-stay` with `arrival_date`, `departure_date`, `room_id` or `bed_id`, `reason` and `restriction_override_reason` (passed on only for a user with `rates.override-restrictions`). A refusal on **Reason** or **Override reason** shows on the field. Any other (room taken, sold out, no price) closes the Dialog with a toast and reloads the grid. A room or bed of another property is refused as `room_id` or `bed_id`. After a save the props `stays`, `blocks` and `rooms` reload.
- **Move or edge.** Both drags share one `DndContext`. The draggable's data `kind` tells them apart: `move` for the bar, `edge` for a handle. Each hook ignores the other's kind.
- On a drop `dates-preview` is read once. An `error`, or `restricted` for a user without `rates.override-restrictions`, shows as a toast and opens no Dialog. The Dialog sends `arrival_date`, `departure_date`, `do_not_charge`, `reason`, `restriction_override_reason` and `expected_fee`, and reads the preview again on `fee_changed`.
- It is a `FormOverlay` Dialog, not a Sheet: it opens from the grid with nothing else open, so it is the only overlay.
- Save is disabled while saving. A refusal shows on its field, or as a toast for `room_not_free` and `bed_not_free` ("Room 204 was just taken"), then the grid reloads.
- After a save the Action redirects back with a partial reload of `stays`, `blocks` and `rooms`.

## Unassigned lane

A unit can have no room: auto-assign is off, nothing was free when it was booked, or a date change left a night without one. Many Confirmed units can be in this state. Without a lane the Timeline shows those rooms as free.

- A segment with no room or bed gets the row key `unassigned-{roomTypeId}` (the unit's room type), and consecutive nights form one segment. `StayViewQuery` does this with no extra query.
- The lane rows come from the browser, not the `rooms` prop. A lane shows only when a visible stay has an `unassigned-{roomTypeId}` segment in the window, and only for room types that pass the Room type filter. The Room group and Status filters are about physical rooms, so they never hide a lane or a stay with no room.
- **Placement.**

| Group by   | Where the lanes sit                                                                                                                        |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Room type  | At the top of that room type's group. A room type with a lane but no room on screen still gets its group                                   |
| Room group | One **Unassigned** group at the top of the grid, with one lane for each room type, in room type order                                      |
| None       | The same **Unassigned** group at the top, then an **All rooms** group heading above the room list, so the heading does not claim the rooms |

- The label reads "Unassigned · {room type name}", with the count of units on its first row. Room type order is the order the room types first appear in the rooms. The **Unassigned** and **All rooms** groups collapse like other groups. A lane inside a room type group has no fold of its own: it folds with the group.
- A lane has as many rows as it needs. `packUnassigned()` packs the bars into the fewest sub-rows so none overlap (unit tested). A bar may begin on the day another ends, as with half cells elsewhere. Each sub-row is a normal grid row with the key `unassigned-{roomTypeId}-{n}`. A bar is drawn in its sub-row only for display: the stay keeps its `unassigned-{roomTypeId}` segment.
- A lane row is never a drop target, and its cells take no click for a new booking. The hover card shows "Not assigned" as the room.
- The footer counts an unassigned night as sold for that date, so Available drops by one for each unit. It counts only while a row of that room type is on screen.
- Dragging a bar from the lane to a room row is a first assignment through `MoveUnit`: the Dialog omits the "from" room and the reason is optional (`reasonRequired` is false for a night with no room).
- The query count stays fixed. The Pest test asserts it with unassigned units in the data.

## Empty cell

```
            Mon 26  Tue 27  Wed 28
202 Deluxe │       │   ✚   │       │
                       │ click, or drag along the row
                       ▼
               ┌ 202 · Tue 27 Oct ─┐
               │ ＋ New booking     │   reservations.manage
               │ ⊘  Block room      │   rooms.block
               └───────────────────┘
```

- An empty cell on or after the business date takes a click or the start of a [pick](#pick-nights) for a user with `reservations.manage` or `rooms.block`. A cell that a stay or a block holds that night takes no click.
- A cell whose left half holds a departure can still be clicked: the new arrival or block takes that night.
- **`CellActions`** is a menu at the picked nights, titled with the pick's label. It lists the actions the user may take:

| Action      | Needs                 | Shown when                        | Does                                                                                                   |
| ----------- | --------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------ |
| New booking | `reservations.manage` | Always                            | Opens the booking form with arrival = the first night, departure = the last night + 1, room or bed set |
| Block room  | `rooms.block`         | The first night is today or later | Opens the Block room Dialog on the Timeline with the picked nights                                     |

- With only one action to show, the click or release runs it at once and no menu opens.
- Block room starts on the property's calendar date (`window.today`), not the business date, because room blocks use `PropertyToday`. So before the night audit runs, yesterday's cell offers only New booking.
- `reservations.new` reads `arrival`, `departure`, `rooms[]` and `beds[]` from the query. The Room View's New booking sends one room or bed the same way. A bad or foreign value is ignored and the form opens blank.
- The booking link also carries `back=timeline` and `back_query` (this window and its filters), so the form's back arrow and Cancel return here. See [Back link](../12-reservations/05-booking-form.md#back-link).
- Availability is checked by the booking form when it is saved, as for any booking.

### Block room Dialog

- The Dialog holds `RoomBlockForm`, the same form and Dialog as the [Room blocks page](../05-rooms/04-room-blocks-and-statuses.md#ui). The room is fixed and shown as text. On a bed row the bed select starts on that bed and also offers **Whole room** and the other beds. On a room row of a dorm it starts on **Whole room**.
- Nights start as the picked nights (first = last = the clicked date for a click). Staff can change them with the `DateRangePicker`.
- A pick of several rooms shows **Rooms** as text ("106, 107") and blocks each as a whole room, through the same `room_ids` the Room blocks page posts.
- Save posts to `front-desk.room-blocks.store`, which redirects back to the Timeline. A refusal shows as a toast: another open block on these nights, or a stay on these nights (`has_stay`). On success the Dialog closes and the new block bar shows.
- The menu closes before the Dialog opens, so there is one overlay level. When version polling is built, it pauses while the Dialog is open.
- The Timeline sends `canBlockRooms`, `blockReasons` (`RoomBlockReason::options()`) and `maxBlockNights` (`RoomBlockRequest::MAX_NIGHTS`).

## Cursor modes

> **Decided 2026-12-02, changed the same day:** there are no cursor modes and no toolbar toggle. A click or drag on empty cells picks nights and opens `CellActions` ([Pick nights](#pick-nights)); a click or drag on a block bar unblocks it ([Unblock](#unblock)).

### Pick nights

```
            Mon 26  Tue 27  Wed 28  Thu 29
202 Deluxe │       │░░░░░░░░░░░░░░░░░░░░░░░│       press on Tue 27, release on Thu 29
                    └ 202 · 27 – 30 Oct · 3 nights  →  CellActions

            Sun 22  Mon 23  Tue 24
D1 Bed 1   │░░░░░░░░░░░░░░░░░░░░░░░│       press on Sun 22 in Bed 1, release on Tue 24 in Bed 2
D1 Bed 2   │░░░░░░░░░░░░░░░░░░░░░░░│
            └ 2 beds · 22 – 25 Nov · 3 nights  →  CellActions
```

- Press on an empty cell and drag. Across picks nights; down or up adds rows, so the pick is a box of rows and nights.
- Rows: only room and bed rows count. A lane row, a heading, a folded row and an activity or facility row inside the box are left out, and a pick never starts on one. Rows are taken from the pressed row towards the pointer until a row whose pressed night is taken.
- Nights: the box stops at the business date (`window.today` for a user who can only block), at the window edge, and at the first night a stay or a block holds in **any** of its rows. So a pick never covers a taken night.
- The row under the pointer comes from the fixed row heights (`rowIndexAt()`), walked from the pressed row.
- A dashed outline shows the picked nights in each row. The first row carries the label "{place} · {first night} – {departure} · {n} nights". The place is the room or bed for one row, else "3 rooms", "2 beds" or "1 room, 2 beds".
- A click without a drag picks one night. On release the [cell menu](#empty-cell) opens at the outline, titled with the label. Esc during the drag drops the pick.
- A pick needs a mouse. A touch or pen tap picks one night, so the grid still scrolls by touch on a phone.
- Bars keep their drag, edges and peek: a press on a bar goes to the bar.
- **New booking:** opens `reservations.new` with `arrival` = the first night, `departure` = the last night + 1, `rooms[]` and `beds[]`, with `back=timeline` as for the empty cell. The form makes one line per room, and one line per room type of the beds with those beds (`BookingPrefill`, at most 20 lines, the most a booking takes). Each room or bed is checked alone: a foreign, archived or wrong-kind id is left out. The booking form gets a `departure` query value, read like `arrival`: a bad value, one not after the arrival, or one more than 365 nights after it (the longest stay the departure menu offers) is ignored. Without a good arrival the departure is ignored too.
- **Block room:** opens the [Block room Dialog](#block-room-dialog) with the picked rooms and the picked nights as first and last night. It is offered only when the first night is today or later, and for one row or whole rooms only: a block takes several rooms or one bed, so a box with two beds, or rooms and beds mixed, offers New booking alone.
- Booking and blocking keep their own checks. The pick only fills the form.

### Unblock

> **Built** (decided 2026-12-02): a gesture on a block bar, with no mode.

```
            Mon 26  Tue 27  Wed 28  Thu 29  Fri 30  Sat 31
203 Deluxe │░░░░░░░░░ Maintenance ░░░░░░░░░░░░░░░░░░░░░░│       drag Thu 29 → Fri 30 (today Tue 27)
                            ┌╌╌╌╌╌╌╌╌╌╌╌╌╌╌╌┐
                            └ 203 · Unblock 29 – 30 Oct · 2 nights

┌ Unblock Room 203? ─────────────────────────────────┐
│ The block will end on Wed 28 Oct.                  │
│                                                    │
│ Block      Maintenance                             │
│ Nights     26 – 30 Oct (5)  →  26 – 28 Oct (3)     │   old muted and struck through
│ Unblock    Thu 29 – Fri 30 Oct · 2 nights          │
│                    [Keep blocked] [Shorten block]  │
└────────────────────────────────────────────────────┘

┌ Unblock 3 blocks? ─────────────────────────────────┐
│ Each block is unblocked whole, from today.         │
│ ┌────────────────────────────────────────────────┐ │
│ │ Room 203  Maintenance  26 – 30 Oct  Ends today │ │
│ │ Room 204  Renovation   28 – 29 Oct  Deleted    │ │
│ └────────────────────────────────────────────────┘ │
│ Rooms are  (•) Dirty  ( ) Clean                    │
│               [Keep blocked] [Unblock 3 blocks]    │
└────────────────────────────────────────────────────┘
```

| Gesture on a block bar          | Picks                                                                                        | Then                                    |
| ------------------------------- | -------------------------------------------------------------------------------------------- | --------------------------------------- |
| Click (a touch tap)             | The whole block from today, or from its first night when that is later                       | The confirm Dialog                      |
| Drag along it (mouse)           | The nights dragged over, inside that block, from today on                                    | The confirm Dialog, or the middle toast |
| Drag down or up over other bars | Every open block on those rows that shares a night with the box, each once, whole from today | One confirm Dialog for all of them      |

- Needs `rooms.block`. Without it the bar keeps only its hover card. The hover card stays closed during a drag.
- A drag keeps to the pressed block while the box is one row, or while the rows hold only that block (a whole-room block on the bed rows of a dorm). It stops at `window.today`. A drag to the edge of the loaded dates takes the rest of the block that way, so a block that runs past the window can be unblocked to its end.
- A dashed outline over the bar shows the nights, with a label "{room or bed} · Unblock {first night} – {last night} · {n} nights", or "Unblock {n} blocks". Nights are counted with both ends included, as the Room blocks page reads a block.
- The confirm Dialog is an AlertDialog, like the [Room blocks page](../05-rooms/04-room-blocks-and-statuses.md#ui). Its description says what saving does in one line ("The block will end on Wed 28 Oct."). For one block, rows show **Block** (the reason), **Nights** (before, muted and struck through, → after, or "none") and **Unblock** (the picked nights), as the dates Dialog of a stay shows a change. For several blocks, a bordered list shows each room or bed, reason, nights and an "Ends today" or "Deleted" badge. Dates are `en-GB`, like `DateText`.
- The button names the action: **Shorten block** (an earlier end or a later start; primary), **End block** and **Delete block** (destructive), or **Unblock {n} blocks** (destructive). **Keep blocked** closes it. Nothing saves before.
- Ending a whole-room block asks how the room was left, **Dirty** (default) or **Clean**, as the Room blocks page's End does. A bed block asks nothing.

One block (`unblockPlan()`). A block has started when its first night is today or earlier.

| Pick                                            | Block not started                                                          | Block started                                                  |
| ----------------------------------------------- | -------------------------------------------------------------------------- | -------------------------------------------------------------- |
| Every night                                     | `CancelRoomBlock` (deleted)                                                | Not possible: past nights are not picked                       |
| From today to the last night                    | —                                                                          | `EndRoomBlock`. A whole-room block asks **Clean** or **Dirty** |
| A later night to the last night (the end)       | `UpdateRoomBlock`: earlier end                                             | `UpdateRoomBlock`: earlier end                                 |
| The first night to an earlier night (the start) | `UpdateRoomBlock`: later start                                             | Not possible: the start is past                                |
| Nights in the middle                            | Toast "Unblock the start or the end of a block, not the middle." No Dialog | The same toast                                                 |

- `UpdateRoomBlock` gets the block's reason and notes back unchanged, so `BlockData` carries `notes`.

Several blocks (`bulkUnblockPlan()`): each is unblocked whole, from today. Started blocks end through `front-desk.room-blocks.bulk-end` (one Clean or Dirty for the whole rooms), then the rest are deleted through `.bulk-cancel`. The box's columns only choose which blocks; they do not trim nights, because each block would need its own dates.

- These are the routes the [Room blocks page](../05-rooms/04-room-blocks-and-statuses.md#ui) uses (`front-desk.room-blocks.update`, `.end`, `.destroy`, `.bulk-end`, `.bulk-cancel`). Each redirects back with a toast, which reloads the grid; a refusal is that toast.
- Splitting a block in two, and trimming the nights of several blocks at once, are out of scope for now.

## Rate editing

> **Built** (decided 2026-12-02, changed 2026-12-03). First asked for: "Able to change room rates from timeline view." Then: bulk update by start and end date, pick the dates by dragging, and change several plans (for example the OTA plans) at once. Decided 2026-12-03: one price per picked plan, and one sheet for a click and a drag.

Staff with `rates.manage` change prices and restrictions of one room type over a range of nights, for one or more of its plans, from the [rate row](03-stay-view.md#timeline-view-screen). Prices by weekday and by adults stay in the rate calendar's [Bulk edit](../08-rates/02-daily-rates-and-restrictions.md#bulk-edit); the sheet links to it.

### Who can edit

| Rule                  | Detail                                                                                                                                              |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Permission            | `rates.manage`. The page gets `canEditRates`. Without it the rate row is read-only, as today, and the switch below is hidden                        |
| **Edit rates** switch | In the [Settings sheet](03-stay-view.md#timeline-settings), inside the Show rates card. Off by default. Remembered in the browser, per staff member |
| Server                | The save route keeps its own `rates.manage` check. The switch only shows or hides the pencil                                                        |

Some clients do not want rates changed from the Timeline, so it is off until a staff member turns it on.

### Which prices

- The row shows the picked **Rate plans** (see [Several plans](#several-plans)). While prices show, the corner of the date header holds a plan menu (`RatePlanMenu`): an outline button in the grid's colours, `Rate plans: Room Only ▾` or `Rate plans: 3 plans ▾`, like the toolbar's **Group by** menu. Staff can change plans without opening Settings. It is one menu for all room type headings, so the headings keep their own labels. The menu and Settings change the same choice, which lasts for the visit; a reload goes back to the property's **Default prices from** (see [Timeline settings](03-stay-view.md#timeline-settings)). Everyone sees it, not only `rates.manage`. On a phone the corner has no menu: staff pick plans in Settings, and the Show rates card there gives the reason when no price fits.
- Prices show only where they show today:

| Group by                                    | Rate row                                                                                                                                                          | Editable            |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Room type                                   | One plan: each heading. With Occupancy or Availability, total over price. Several plans: a row per plan under each heading                                        | Yes, the price only |
| Room group or None, one room type on screen | One plan: one "Nightly rate" row under the date header. Several plans: a row per plan at the top of the rooms                                                     | Yes                 |
| Room group or None, several room types      | No rate row. The plan menu is disabled, and its tooltip reads "Several room types are on screen, so no one price fits. Group by Room type to see and edit rates." | No                  |

- With one plan, a folded heading keeps its prices, and they stay editable. With several plans, folding a heading hides its plan rows.
- A "–" price can be clicked too, so a night with no price can be priced, as in the rate calendar.
- A night before today is read-only: it sells nothing, and the sheet's dates start at today.
- Package and day use plans are not on the Timeline, so they are not edited here.

### Several plans

> **Built** (decided 2026-12-03). Asked for: show rate plans on the Timeline without crowding it when a property has 20+ plans. Decided: the corner menu becomes a multi-select, not a **Cell value** option, so plans and Occupancy can show together. No cap on how many.

```
│[Rate plans: 3 plans ▾]   │ Fri 4 │ Sat 5 │ Sun 6 │
├ River View Chalet ⌄ ─────┼───────┼───────┼───────┤  ← heading keeps its Occupancy or Availability totals
│   Room Only              │  232  │  232  │  232  │  ← a row per picked plan
│   River View Chalet · MYR│       │       │       │
│   Licensed TG            │  195  │  195  │  195  │
│ RV1 River View Chalet    │▐ Claire Du… ████▌     │
```

- **The menu** is a Popover with a search box and every plan in the property's order (`Command`). A click picks or unpicks a plan and keeps the menu open. The last picked plan cannot be unpicked. The label reads the plan's name for one plan, else "{n} plans".
- **Settings** has the same choice as a **Rate plans** multi-select inside the Show rates card.
- **One plan** looks as before: the price sits in the heading, or in the pinned "Nightly rate" row.
- **Several plans**: each picked plan that sells the room type gets its own row (`withRatePlanRows()`, `ratePlanRows()`, unit tested), in the property's plan order, labelled with the plan, the room type and the currency. A derived plan shows 🔗. The heading keeps only its totals. With Group by Room group or None and one room type on screen, the plan rows sit at the top of the grid in place of the pinned row.
- Each plan row's prices work as the heading's do: the hover card, a click, and a drag open the rate sheet with that row's plan.
- The choice is saved in the browser as `rateChoice.ratePlanIds` (`resolveChoice()` keeps the plans that still exist, and reads a choice saved with only `ratePlanId`). It makes no request: the `rates` prop already has every plan.

### Pick nights on the rate row

```
│[Rate plans: Room Only ▾] │ Fri 4 │ Sat 5 │ Sun 6 │ Mon 7 │
├ River View Chalet ⌄ ─────┼╌╌╌╌╌╌╌┼╌╌╌╌╌╌╌┼╌╌╌╌╌╌╌┼╌╌╌╌╌╌╌┤   press on Fri 4, release on Mon 7
│                          ┆  232     232     232     232  ┆   → the sheet, 4 – 7 Dec, Room Only
```

- With a mouse, press on a price and drag along the row. A dashed outline shows the picked nights. Release opens the sheet with those nights and that row's plan.
- A click without a drag picks that one night. Enter on a focused price, and a touch or pen tap, do the same, so the grid still scrolls by touch.
- The pick stops at the loaded dates and leaves out nights before today (`ratePickSpan()`). Esc during the drag drops it.
- **Several rows** (decided 2026-12-03): with [several plans](#several-plans) showing, a drag down or up across plan rows picks those plans too, as a box of plans and nights. The box keeps to the pressed room type: it stops at the room type's heading, its rooms and the next room type (`ratePickPlans()`, unit tested). Release opens the sheet with those plans picked, top first, each with its own price. A heading's price (one plan) picks nights only.
- The hover card stays closed during a drag.
- The nights and plans are read from the release itself, so a fast drag keeps its last night and row.

```
├ River View Chalet ⌄ ─────┼───────┼───────┼───────┤
│   Room Only              │┌╌232╌╌╌╌232╌╌╌╌232╌┐   press on Room Only, Fri 4
│   Additional night       │┆ 232     232    232┆   release on Licensed TG, Sun 6
│   Licensed TG            │└╌195╌╌╌╌195╌╌╌╌195╌┘   → the sheet, 4 – 6 Dec, 3 plans
│ RV1 River View Chalet    │                       ← the box never reaches the rooms
```

### Any plan from the hover card

Hovering a price shows every plan of that room type for the night (`NightlyRateHoverCard`). With Edit rates on and `rates.manage`, each plan in the card is a button (`onEditPlan`) that opens the sheet on that night with that plan picked.

```
┌ Garden Room ─────────────────────┐
│ Wed, Dec 2 · MYR                 │
│ Room Only (Current)     200      │  ← Current badge: the plan the row shows
│ Bed & Breakfast         240   ✎  │  ← soft grey row and ✎ on hover; click opens the sheet
│ Half Board −10% 🔗      315      │  ← derived: restrictions only in the sheet
│ ──────────────────────────────── │
│ Click a plan to edit its rate.   │
└──────────────────────────────────┘
```

- 🔗 marks a derived plan (`RatePriceRowData.derived`): its price follows another plan, so the sheet changes only its restrictions.
- Hovering a derived plan's row shows a tooltip such as "Follows Half Board: 350 −10%": the followed plan, its price that night, and the change (`followsText()`, unit tested).
- Without the switch or the permission, the card stays read-only.

### The sheet

`RateRangeSheet` (`components/pms/rate-plans/`). The page composes it, because `stay-view/` must not import `rate-plans/`.

```
┌ Edit rates ───────────────────────── ✕ ┐
│ River View Chalet. Save changes these  │
│ nights straight away.                  │
│                                        │
│ Dates  [ 04 Dec 2026 – 07 Dec 2026 ]   │
│ 4 nights, both dates included.         │
│ Rate plans [Room Only ×][Agoda ×]      │
│                                        │
│ Prices                                 │
│ Room Only   [ MYR 232.00           ]   │  ← placeholder: the first night's price
│ Agoda       [ MYR 210              ]   │
│ Half Board  [ disabled ] Follows ...   │
│                                        │
│ Restrictions                           │
│ Stop sell        [ Leave as is ▾ ]     │
│ Closed to arrival [ Leave as is ▾ ]    │
│ ...                                    │
│ Prices by weekday or by adults? Open   │
│ Bulk edit                              │
├────────────────────────────────────────┤
│ [Cancel] [Save]                        │
└────────────────────────────────────────┘
```

- **Dates**: a date range picker, from today, up to 731 nights, as in Bulk edit. The first and last night are both included.
- **Rate plans**: every plan on the Timeline that sells the room type. It starts with the plan of the clicked row, or the one clicked in the hover card.
- **Prices**: one price per picked plan, for every night of the range. Blank keeps the saved price. A derived plan's price is disabled. A new price replaces the prices by adults of those nights, as Bulk edit's does; the field says so.
- **Restrictions**: Bulk edit's `RestrictionsSection` (Leave as is, Turn on, Turn off; Set to or No limit). Only the changed ones are sent, to every picked plan.
- **Save** is on when there are dates and at least one plan with a price or a restriction change. It sends `rates.calendar.bulk.save` with `back=timeline` and `only: ['rates']`. The request leaves out a picked plan with no price unless a restriction changes (`rangePayload()`, unit tested). The route goes back to the Timeline with the toast "Rates saved for N dates." (one per plan and night), the sheet closes and the rate row reloads.
- A refusal keeps the sheet open and lists the server's messages above the buttons.
- On a property with a channel manager (synced or paused), a note under **Save** reads "A plan linked to your channel manager also updates on your OTAs within a minute." The page gets `ratesReachChannels`.

### Data

- The rate row's `rates` prop stays small: a price per room type, plan and night. The sheet reads its plans and placeholders from it (`rangePlans()`), so opening it makes no request.
- The save is the rate calendar's Bulk edit save (`SaveBulkRates`), so all plans save or none, and they reach the channel flush together as one call.
- `back` takes only `timeline` or `calendar` (the [rate calendar](../08-rates/02-daily-rates-and-restrictions.md#the-rate-calendar) opens the same sheet); any other value is refused.

## Window edge

A bar or edge stops at the edge of the loaded window. There is no auto-scroll, because other windows load with a visit. For a longer change, move the window first or use Change dates on the reservation page.

## Liveness

- Version polling is planned, not built (see [Liveness](03-stay-view.md#liveness)). When it is built, it pauses while a drag or a Dialog is open, and runs once when it closes. Until then, the Timeline refreshes after an Action or a reload.
- Two staff dropping on the same room and night: the unique indexes on `unit_nights` let one save. The other gets the "just taken" toast.

## Code layout

```
resources/js/components/pms/stay-view/
├── use-timeline-drag.ts     dnd-kit sensors, drag state, preview request (kind `move`), column shift, move-stay-preview
├── drop-target.ts           column under the pointer, business date stop, drop check, allowed rows; tested
├── timeline-move-dialog.tsx the confirm Dialog for a room move
├── use-edge-drag.ts         edge drag state (kind `edge`), outline, one dates-preview on drop
├── resize-target.ts         handle rules, clampEdgeDate(), resizedDates(), canShiftDates(), clampShift(), shiftedDates(); tested
├── edge-handle.tsx          the handle on a bar edge
├── timeline-dates-dialog.tsx the confirm Dialog for a date change
├── timeline-move-stay-dialog.tsx the confirm Dialog for dates and room together
├── unassigned-lane.ts       packUnassigned(); tested
├── cell-actions.tsx         openBooking(), the CellActions menu (PickMenu) and the Block room Dialog
├── pick-nights.ts           pickLimit(), rowIndexAt(), pickNights() (a box; stops at taken nights and the date limit), pickActions(), pickLabel(); tested
├── pick-cell.tsx            an empty room or bed cell: mouse press, drag with pointer capture, release; touch tap
├── rate-plan-rows.ts         ratePlanRows(), withRatePlanRows(): a row per picked plan under each heading; tested
├── ../grid/rate-pick.ts     ratePickSpan(), inSpan(), ratePickPlans(): the nights and plan rows a drag picks; tested
├── unblock-plan.ts          unblockSpan(), unblockNights(), unblockPlan(), nightsLeft(), nightsRange(), blocksInBox(), bulkUnblockPlan(); tested
├── use-unblock-pick.ts      press, drag, release and tap on a block bar; the outlines; the Dialog's request
└── unblock-dialog.tsx       the confirm Dialog for Unblock

resources/js/components/pms/room-block-form.tsx  the block form, shared with the Room blocks page
resources/js/components/pms/rate-plans/rate-range-sheet.tsx  the rate sheet for one room type and a range of nights
resources/js/components/pms/rate-plans/rate-range.ts         rangePlans(), rangePayload(), canSaveRange(), nightsIn(); tested

app/Actions/FrontDesk/MoveUnitStay.php         dates and room in one transaction
app/Actions/FrontDesk/MoveUnitStayRefused.php  raised inside it to roll back; never leaves the Action
UnitActionPreview::moveStay()                  the read-only preview (UnitMoveStayPreviewData)
```

## Tests

- Pest (`FrontDeskMoveStayTest`): `MoveUnitStay` saves a shift with a room change, keeps the room with no reason, rolls back when the room, the reason or the dates are refused (restriction, sold out, past arrival) with no activity rows left, refuses a unit that is not Confirmed; the `move-stay` route needs `reservations.manage` and refuses another property's room; `move-stay-preview` reports `targetFree`, `roomTypeAllowed`, `restricted` and `reasonRequired`.
- Pest: `ChangeUnitDates` charges no early departure fee for a Confirmed unit; `StayViewQuery` returns unassigned segments with a fixed query count; `move-preview` returns every drag target with its `freeFrom`; the booking form prefill ignores bad values.
- Pest: `StayData::$isPackagePlan` is true for a unit on a Package plan; the Timeline page carries `canOverrideRestrictions` and `canWaiveFees`.
- Pest (`RoomBlockTest`): a block over a night with a stay is refused on create and on edit, for a room, a bed and the whole room over a bed, and a Cancelled stay does not count; the store route redirects back; the Timeline carries `canBlockRooms`, `blockReasons` and `maxBlockNights`, with `canBlockRooms` false without `rooms.block`.
- Browser unit tests (`vp test`): `isCellBookable()` with only `rooms.block`, with neither permission, and `cellActions()` (which actions a cell offers), `drop-target.ts` (half-cell snap, business date stop, in-house rules, Confirmed starts on the first movable night), `resize-target.ts` (handles, clamp rules, `clampShift()`) and `packUnassigned()`.
- Browser unit tests (`pick-nights.test.ts`): the date limit per permission, the row under the pointer from row heights, a box that stops at the first night taken in any row and at the first row whose pressed night is taken, Block room for one row or whole rooms only, the label counts, and `pickNights()` (drag right and left, one-night click, stops at a taken night, the date limit and the loaded dates, no pick from a taken or early night).
- Pest (`BookingPrefillTest`): rooms give a line each and beds of one room type share a line; foreign, archived and dorm rooms are left out; at most 20 lines; a good `departure` prefills the form; one on or before the arrival, more than 365 nights after it, not a date, or without a good arrival is ignored.
- Pest (`RateCalendarTest`): a bulk save with `back=timeline` goes back to the Timeline; another `back` is refused and saves nothing.
- Browser unit tests (`rate-plan-rows.test.ts`, `nightly-rate.test.ts`): plan rows in the picked order, only for plans that sell the room type, under open room type headings only, none for one plan; several saved plans keep the property order and drop the missing; the last plan cannot be unpicked.
- Browser unit tests (`rate-pick.test.ts`, `rate-range.test.ts`): a click picks one night, a drag picks either way, stops at the loaded dates and leaves out nights before today; a drag down or up picks the plan rows between and stops at the room type; each plan sends its own price for every weekday, a plan with no price is left out unless a restriction changes, a derived plan never sends a price.
- Browser unit tests (`unblock-plan.test.ts`): the nights to unblock start today or at a later first night; `nightsRange()` and `nightsIn()`; the nights left for each plan; a drag stays inside its block and a drag to the window edge takes the rest; each row of the one-block table; the middle; a box takes each open block on its rows once; several blocks end or are cancelled by whether they started.

## Build order

1. Book from an empty cell.
2. Drag to another room.
3. Unassigned lane.
4. Drag edges to change dates.
5. Sideways and diagonal drag.
6. Pick nights with a drag in the normal cursor.
7. Unblock from a block bar.
8. Edit a rate from the rate row.
9. Edit rates over a range and several plans, with a drag along the rate row.
10. Show several rate plans, a row each.

The no-fee rule before arrival lands first, on its own, because it also changes Change dates on the reservation page.
