# Room status board

## Purpose

Show housekeeping which rooms need work on the open business date, and let staff update a room in one tap. The board keeps the layout of the wastays Housekeeping Tasks table, with fewer steps and no status that can be refused after it is picked.

## Data model

Uses `room_statuses` (see [Room blocks and statuses](../05-rooms/04-room-blocks-and-statuses.md)) plus the units that arrive, depart or stay on the date. This module adds two columns to `room_statuses`:

```
room_statuses (adds)
  remark              varchar(500), null      written by staff, plain text
  needs_maintenance   bool, default false
```

The system reason (see below) is not stored. It is worked out from the room and its units each time the board loads.

## Rows

- One row for each **active room** (archived rooms are left out) for the open business date (`CurrentBusinessDate`, or `PropertyToday` before business dates exist). There is no date picker, because only today can be worked on.
- The server sends every row field. The browser sorts, filters and groups the rows it holds.

| Field              | Source                                                                                                                                                               |
| ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Room, group, type  | `rooms`, room group, room type                                                                                                                                       |
| Status             | `room_statuses.status`, or **Blocked** (value `out_of_service`) when an open block covers the date                                                                   |
| Housekeeper        | `room_statuses.assigned_to` and the cleaning times, in one column (see [Cleaning times](03-cleaning-times.md))                                                       |
| Guest              | The primary guest of tonight's unit (the one that stays over or arrives, else the one that departs), else its booker                                                 |
| Reservation Status | `HousekeepingStay` badge in its own column after Guest, see below                                                                                                    |
| Pax                | Adults and children of tonight's party: every unit that stays over or arrives (a bed room adds them up), else the departing units. Grey when the stay is Checked out |
| Arrival, Departure | The unit that arrives today and the unit that departs today: date and expected time (not actual)                                                                     |
| Flags              | `is_priority`, `do_not_disturb_on` (today), `needs_maintenance`                                                                                                      |
| Remark, reason     | `remark` written by staff, and the derived system reason                                                                                                             |

A room can have a departure and an arrival on the same day. Both show, each in its own column.

## Status

The status enum is `HousekeepingStatus`: Dirty > Clean > Inspected. Any room can become Dirty again (`canTransitionTo()`).

| State     | Badge tone      | Menu moves to    | Who can pick it                                                 |
| --------- | --------------- | ---------------- | --------------------------------------------------------------- |
| Dirty     | Warning (amber) | Clean            | `housekeeping.update`                                           |
| Clean     | Success (green) | Dirty, Inspected | `housekeeping.update`, and `housekeeping.inspect` for Inspected |
| Inspected | Info (blue)     | Dirty            | `housekeeping.update`                                           |
| Blocked   | Danger (red)    | none             |                                                                 |

- Every badge shows an icon and the word, so colour is never the only signal. The tones come from `HousekeepingStatus::tone()`; Blocked uses `Tone::Danger` in the board only. The word on the badge is **Blocked**, like the Room blocks page. The stored value and the docs still say "out of service" for the concept.
- The badge is the control: it opens a dropdown that lists only the legal moves (`canTransitionTo()` and the viewer's permissions). The server sends them as `moves`, so the browser holds no rules. Each option is drawn as a badge in its own tone, so the menu matches the badge that will replace the current one. A room with no move (Blocked, or a user without `housekeeping.update`) shows a plain badge.
- The menu never offers a status the room cannot take, so a refusal is rare. A refusal (a race, a room blocked a moment ago) shows as a plain sentence in a toast and the row goes back to its old state.

| Refusal code         | Sentence (English)                   |
| -------------------- | ------------------------------------ |
| `out_of_service`     | Room 203 is out of service.          |
| `invalid_transition` | Room 102 cannot move to that status. |

Sentences come from `lang/en.json` and `lang/ms.json`. A repeated click on a room that is already in the wanted status is not an error.

## System reason

## Stay badge

`HousekeepingStay` is derived, never stored, and shown as a badge in the **Reservation Status** column, after Guest. Its tones follow `UnitStatus`. The first match wins:

| Badge       | Tone    | When                                                                 |
| ----------- | ------- | -------------------------------------------------------------------- |
| Due out     | Warning | A unit departs today and is still checked in. Do not go in yet       |
| In house    | Success | A checked-in unit sleeps in the room tonight (stays over or arrived) |
| Checked out | Neutral | A unit checked out of the room today. The room is free to clean      |
| Arriving    | Info    | A confirmed unit arrives today                                       |
| none        |         | No unit touches the room today                                       |

On the board, Start on a Due out room is quiet (ghost) with the tooltip "Guest hasn't checked out". It still works, because some hotels clean early.

## System reason

`HousekeepingReason` is derived and read only. The board no longer shows it, because the stay badge says the same. It stays in the printed sheet and the spreadsheet remarks while the room is **Dirty**:

| Reason    | When                                                     |
| --------- | -------------------------------------------------------- |
| Departed  | A unit checked out of the room on the business date      |
| Stay-over | A checked-in unit sleeps in the room and does not depart |

It disappears when the room is Clean, so it can never be stale. For a Blocked room the Notes cell shows the block notes.

## Remark

- One remark for each room, plain text, 500 characters. Click the cell, type, and it saves when the cell loses focus. An empty value removes it.
- A remark is **kept until someone removes it**. Making the room Clean does not clear it.
- **Booking note** (added 2026-11-26): the Notes cell also shows, read only, the [housekeeping remark](../12-reservations/16-remarks.md) of the bookings sleeping in the room tonight (or arriving), each once (`HousekeepingRoomData.guestRemark`). Staff write it on the reservation, not here. A dorm shows it on each bed instead ([dorm beds](04-dorm-beds.md#board)). The printed sheet's Notes add "Booking: Extra pillow".
- `SetRoomRemark` is the only writer, and the activity log keeps the old and new value.

## Needs maintenance

- A flag for "something is broken here" that housekeeping can raise without `rooms.block`. It shows as an amber **Maintenance** tag and prints as `Maint.` in the Flags cell.
- Raise: `housekeeping.update`. Dismiss: `rooms.block` (Owner, Manager, Front desk).
- `CreateRoomBlock` clears the flag of the room it blocks (it calls `SetNeedsMaintenance`, not the model).
- The flag does not change the status or the availability.
- Raising it sends an in-app notification to staff with `rooms.block`, except the person who raised it. A bulk flag sends one message for all its rooms. See [In-app notifications](../04-notifications/05-in-app-notifications.md#notification-list).

## Maintenance blocks on the board

An open `room_blocks` row that covers the business date makes the room **Blocked** (out of service). The board only reads it.

- The red badge replaces the status badge. The status cell also shows the reason and the last night, for example "Maintenance · until 18 Oct", and the block notes show as the grey line.
- The stored room status stays under the block and comes back when the block ends.
- A **bed block** does not take the room out of service. The room row stays workable and shows a neutral badge in the Status cell, for example "Bed A3 blocked", with the reason and last night on hover. The blocked bed cannot change status.
- A **dorm** has a status per bed; its room status is their summary. See [Dorm beds](04-dorm-beds.md).
- The **Needs maintenance** flag shows as an amber badge with a wrench under the status, in the same cell.
- The row ⋯ menu has **Block room** for a user with `rooms.block`. It opens the Room blocks sheet and calls `CreateRoomBlock`. Ending a block stays on the Room blocks page.
- Blocked rows have no tick box, and the bulk bar skips them.

## Guest requests on the board

**Status: planned** (phase 1b of [Guest requests](../25-guest-requests/01-guest-requests.md#phases)).

- A room with Open or InProgress **Housekeeping** or **Maintenance** requests shows a 🛎 tag with the count in the Flags cell, for staff with `guest-requests.view`. It prints as `Req 2`. Complaints and Other do not show on the board.
- The tag opens a popover: each request's type, details, age and assignee, with **Start** and **Resolve** for `guest-requests.resolve`. Resolve asks for the optional note in the popover.
- The row ⋯ menu has **New request** for `guest-requests.manage`. It opens the shared Sheet with the room and its stay filled in.
- `HousekeepingBoardBuilder` reads the counts from `OpenGuestRequestCounts`. It never reads the guest requests model.
- A request does not change the room status, and the Needs maintenance flag stays separate: housekeeping raises the flag for a fault no guest reported.

## Views, filters and order

| Part    | Behavior                                                                                                                                                                                                                                                                                                                 |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| View    | All, Grouped by room group, Grouped by room type. A group header shows the room count and the Dirty count, and can be collapsed.                                                                                                                                                                                         |
| Filters | Status (including Blocked), Assigned (including Unassigned), and a movement toggle: Arrivals, Departures and Stay-overs. Several can be on; a room shows when it matches any of them, and none on shows every room.                                                                                                      |
| Sort    | Default **due**: departures by `departure_time`, then arrivals by `arrival_time`, then other rooms by room number. With boats, the boat order (see the Boats items in the checklist). A column header overrides it: click once for ascending, again for descending, a third time to go back to due. Empty cells go last. |
| Browser | The view and collapsed groups are remembered in the browser. They are not saved on the server and are not part of the report layout.                                                                                                                                                                                     |

## Columns

The **Columns** menu on the board has two entries. They are two layouts, for different people:

| Entry                   | Who                         | Affects                                   | Options                                                            | Saved in                                                       |
| ----------------------- | --------------------------- | ----------------------------------------- | ------------------------------------------------------------------ | -------------------------------------------------------------- |
| Screen columns…         | Everyone who sees the board | Only that viewer, in that browser         | On/off and order of the board columns. Room and Status stay on     | Browser storage (`housekeeping.screen-columns`), like the view |
| Print & export columns… | `settings.manage`           | Every PDF and spreadsheet of the property | Everything, see [Print, export and layout](02-print-and-layout.md) | `report_layouts`                                               |

- The board columns are Room, Status, Guest, Reservation Status, Pax, Arrival, Departure, Housekeeper and Notes. Their keys are the print column keys (`room`, `status`, `guest`, `stay`, `pax`, `arrival`, `departure`, `assigned`, `remarks`).
- Both layouts start from the same defaults, so the board and the sheet match until someone changes one.
- **Match screen** in the print sheet copies the viewer's screen order and on/off onto those print columns, in the places they hold. Print-only columns stay as they are. It changes the draft; Save stores it.
- A screen column added in code later goes right after the column before it, as in the print layout.
- The checkbox and the ⋯ menu are not columns and always show.

## Bulk bar

`BulkActionBar` (`resources/js/components/pms/bulk-action-bar.tsx`) floats at the bottom while rows are ticked. A group header ticks all its rooms, and the table header ticks every room that can be picked. A room that is out of service has no tick box.

| Bulk action       | Calls                 | Notes                                                                                         |
| ----------------- | --------------------- | --------------------------------------------------------------------------------------------- |
| Assign to         | `AssignHousekeeper`   | Staff with `housekeeping.update`, or Unassign                                                 |
| Mark clean        | `UpdateRoomStatus`    | Dirty rooms move. A Clean room counts as done. Other rooms are skipped.                       |
| Mark inspected    | `UpdateRoomStatus`    | Clean rooms move. Needs `housekeeping.inspect`, or the request is refused.                    |
| Set priority      | `SetRoomPriority`     | Keeps the room's priority note                                                                |
| Clear priority    | `SetRoomPriority`     | Clears the flag and the note                                                                  |
| Add remark        | `SetRoomRemark`       | A Dialog asks for the text. It is added on a new line, cut at 500 characters.                 |
| Needs maintenance | `SetNeedsMaintenance` | Set only, because dismissing needs `rooms.block`                                              |
| Export selected   | the export routes     | PDF, CSV or Excel of the ticked rooms, see [Print, export and layout](02-print-and-layout.md) |

- `POST /p/{code}/housekeeping/bulk` (`housekeeping.bulk`, `housekeeping.update`) takes `room_ids` (at most 200), `action` (`HousekeepingBulkAction`), and `assigned_to` or `remark` for those actions. A room of another property or an archived room makes the whole request a 404.
- `BulkUpdateRooms` runs the single-room Action for each room. It is not one transaction. A refused room is skipped and does not stop the others, and running the same action twice changes nothing the second time.
- The result lists the rooms done and the rooms skipped with their refusal code. The toast reads, for example, "2 rooms updated. 1 skipped: Room 104 is out of service." It shows the first three reasons and then "and N more".
- The selection clears after the action works, so a second click cannot repeat it.

## Actions

All in `app/Actions/Housekeeping/`. Each logs activity and returns a result for an expected refusal (see the Actions rule).

| Action                | Does                                                                              | Logs                                                      |
| --------------------- | --------------------------------------------------------------------------------- | --------------------------------------------------------- |
| `UpdateRoomStatus`    | Moves a room to a legal next status, sets `last_changed_by` and `last_changed_at` | `room_status.changed`                                     |
| `AssignHousekeeper`   | Sets or clears `assigned_to`; tells the new assignee in-app                       | `room_status.assigned`                                    |
| `SetRoomPriority`     | Sets `is_priority` and `priority_note`                                            | `room_status.priority_set`                                |
| `SetDoNotDisturb`     | Sets or clears `do_not_disturb_on` (the business date)                            | `room_status.dnd_set`                                     |
| `SetRoomRemark`       | Sets or clears `remark`                                                           | `room_status.remark_set`                                  |
| `SetNeedsMaintenance` | Sets or clears `needs_maintenance`                                                | `room_status.maintenance_flagged`, `.maintenance_cleared` |
| `BulkUpdateRooms`     | Runs the Actions above for many rooms and collects the result                     | one entry for each room                                   |

`HousekeepingBoardBuilder` (`app/Services/Housekeeping/`) reads the rows. It never writes.

## Rules

- The night audit marks occupied rooms Dirty (see [Audit run](../20-night-audit/03-audit-run.md)).
- Check-out marks the room Dirty.
- A room that is Blocked refuses a status change. The bulk bar skips it.
- Every query is scoped by `property_id`, and a room id from another property is a 404.

## Permissions

| Permission             | Guards                                                                      | Owner | Manager | Front desk | Housekeeping |
| ---------------------- | --------------------------------------------------------------------------- | ----- | ------- | ---------- | ------------ |
| `housekeeping.view`    | The board, print and export                                                 | ✓     | ✓       | ✓          | ✓            |
| `housekeeping.update`  | Mark clean or dirty, assign, priority, DND, remark, raise Needs maintenance | ✓     | ✓       | ✓          | ✓            |
| `housekeeping.inspect` | Mark a room Inspected                                                       | ✓     | ✓       | ✓          | –            |

Each module adds its permissions with a syncing migration (see [Roles and permissions](../03-staff/02-roles-and-permissions.md#seeding-and-syncing)).

## UI

Front desk context > Housekeeping (`housekeeping.index`, `/p/{code}/housekeeping`).

```
Housekeeping Tasks · Mon 12 Oct                          [ Columns ] [ Export v ]
View: ( All ) ( Grouped by room group ) ( Grouped by room type )   Status v  Assigned v  Arr · Dep · Stay

 ☐  Room  Status          Guest            Reservation     Pax    Arrival       Departure     Housekeeper                    Notes
 ▼ Floor 1                                                   6 rooms · 2 dirty
 ☑  101   [● Dirty ⌄]    Tan Mei Ling     [Checked out]   2 · 0  –             12 Oct 11:00  Siti · since 10:05  [Done]     Extra towels
 ☐  102   [● Dirty ⌄]    Ahmad Faiz       [Due out]       1 · 0  –             12 Oct 12:00  [Aminah ▾]  (Start)            Add remark…
 ☐  103   [● Clean ⌄]    Sarah Tan        [Arriving]      2 · 0  12 Oct 15:00  14 Oct 12:00  Aminah · 09:10–09:40 · 30 min
 –  203   [● Blocked]    –                –               –      –             –             [Unassigned ▾]                 Aircon

 ╔═ 2 selected  [ Assign to v ] [ Mark clean ] [ Mark inspected ] [ Priority ] [ Add remark ] [ Print selected ] [ Clear ] ═╗
```

- The status badge menu and the remark cell update at once (an optimistic update) and go back if the server refuses, with the sentence in a toast. The Inertia v3 optimistic API is checked with `search-docs` before the build.
- **Columns** shows only for users with `settings.manage`. **Export** has Print sheet (PDF), Excel and CSV.
- On a narrow screen the table keeps Room and Status, and the rest moves into the row detail.

## Out of scope

- Complaints and the request list. They live in [Guest requests](../25-guest-requests/01-guest-requests.md); the board only shows the tag below.
- A room checklist, with digital ticks or printed boxes, and a gate on Inspected.
- A corridor mobile app, and per-user column layouts.
