# Room and bed assignment

## Purpose

Put units into physical rooms or beds, per night.

## Actions

- `AssignRoom` / `AssignBed`: sets `room_id` or `bed_id` on the unit's nights. The whole-stay version ships with the [booking form](../12-reservations/05-booking-form.md#room--bed-column) in module 12.
- `MoveUnit`: changes the room or bed from a given night onward. It takes the first night, the room or bed and a reason. The reason is required for a move and optional for a first assignment, when the first night has no room or bed yet.
- `SwapUnitRooms`: two units change places in one step. See [Swap rooms](#swap-rooms).
- `AutoAssignRooms`: gives a unit with no room or bed a free one for the whole stay. With `property_settings.auto_assign_rooms` on (the default), it runs when a booking is saved, not only at check-in (decided 2026-10-27, as in wastays). `AutoAssignBookedUnit` is the entry point for bookings: it reads the setting and runs `AutoAssignRooms` only for a Confirmed overnight unit with a night that has no room or bed. `AddUnit` returns the added unit (`ReservationResult::$unit`) for it.
    - `CreateBooking` runs it after the staff picks, for each overnight unit still without a room or bed. A staff pick always wins. A past or migrated stay (`$allowPastArrival`) is skipped, and so is the wastays replay (`$autoAssignRooms: false`), which sets its own rooms.
    - `IngestChannelBooking` runs it for each unit of a new OTA booking and for each unit a Modified revision adds or replaces. After a Modified date change, a Confirmed unit with a night left without a room (`unassignedNights` > 0) runs it for the whole stay, so the unit moves to one free room; with none free the unit stays as it is. A CheckedIn unit is left alone.
    - The reservation page's **Add unit** runs it after `AddUnit`.
    - `CheckInUnit` still runs it when tonight has no room, as the last chance.
    - A unit still without a room reads **Assigned when you check in** on the reservation page (**At check-in** in the unit list of a group), the same words as the Check in form. With the setting off it reads **Not assigned**.
    - Nothing free is not a refusal: the booking saves with no room, shows in the Unassigned lane, and check-in tries again. Assignment never refuses or rolls back a booking.
    - A day use unit is skipped: its room is picked in the form.

## Rules

- Assignment is per night on `unit_nights`.
- A room or bed cannot be assigned twice on the same night. `AssignRoom`, `AssignBed` and `MoveUnit` lock the unit and the room type and check the nights. Two partial unique indexes on `unit_nights` enforce it in the database: `(room_id, date)` and `(bed_id, date)`, both where the column is not null.
- A cancelled or no-show unit releases its room or bed by clearing `room_id` and `bed_id` (`ReleaseUnitRooms`), so the indexes need no extra flag. A checked-out unit keeps its past nights.
- An in-house unit without a room or bed is a hard blocker for the night audit.
- `MoveUnit` runs on a Confirmed or Checked-in unit. The first night must be inside the stay and not before the business date. A reason is required unless the first night has no room or bed yet (a first assignment). Earlier nights keep their room.
- `MoveUnit` to another room type is allowed only when that room type is linked to the unit's rate plan (`rate_plan_room_types`) and has the same sell unit. Because a unit has one room type, it must start on the arrival night, and it changes `room_type_id`. The nights keep their booked prices. A price change is a separate step (price override or discount).
- `AutoAssignRooms` tries the free rooms or beds in this order: a room with a door lock linked first (so a guest gets a room they can open with a PIN or card when one is free, even if it is Dirty; a day use walk-in on the Concierge page holds one the same way), then a Clean or Inspected room before a Dirty one, then room group position, room position, and bed position. Each try goes through `AssignRoom` or `AssignBed`, so a pick that was taken meanwhile is skipped. With nothing free it returns `no_free_unit`. A booking save ignores that; check-in is refused as `no_room_assigned`.
- Refusal codes: `unit_not_open`, `reason_required`, `night_invalid`, `night_in_past`, `room_not_found`, `bed_not_found`, `room_not_free`, `bed_not_free`, `room_type_not_allowed`, `whole_stay_required`, `unchanged`, `no_free_unit`.

## Swap rooms

Two guests swap rooms or beds in one step, so it works in a full hotel and while the last guest is still in one of the rooms (decided 2026-12-11 15:42 GMT+8). `SwapUnitRooms` writes; `UnitSwapRule` decides, for the form and for the Action.

- Both units are Confirmed or Checked-in, overnight, in the same property. They can be in the same booking or not.
- Each unit swaps its nights from the business date (or its arrival, when later) to its departure. Nights already slept keep their room.
- The dates may differ. The swap is refused (`swap_room_taken`) when another stay, a room block or a day use has one of those nights in the other's room. The message names the room and the date.
- Each unit needs one room or bed for all of those nights (`swap_no_room`).
- Another room type follows the rules of `MoveUnit`: sold on the unit's rate plan, the same sell unit and the whole stay. The prices stay.
- A bed of a whole dorm booking (`swap_whole_dorm`) and a day use unit cannot swap.
- A reason is required. Each booking logs `reservation.room_swapped`, and door PINs and webhooks follow as for a move.

**Swap room** is in the unit **⋯** menu, next to Move room, with the same permission. On the Timeline and the Rooms board, the stay panel of a Confirmed or Checked-in stay has a **Swap room** button that opens the same form, for `reservations.manage`. On the Timeline, dropping a bar on another guest's bar asks for a swap, not a move: the target bar is ringed and the drag reads "Swap with …". On the drop `swap-preview` is read once; a swap it refuses shows its reason as a toast and nothing changes, otherwise the Swap room form opens with that guest picked (changed 2026-12-12 08:08 GMT+8). A drop on a free night is a move as before (changed 2026-12-12 07:57 GMT+8). The form lists every guest of the same sell unit whose stay shares a night with this one (`reservations.units.swap-preview`). It is a search box: type a guest name or a room. Guests who can swap come first, the same dates first among them. The others are greyed out, cannot be picked, and show the reason under the name: no single room, a room type that does not fit, or the room and night that clash (changed 2026-12-12 07:41 GMT+8). A room block or day use shows when the guest is picked.

## UI

**Move room** (**Move bed** for a bed unit) is a Dialog in the unit **⋯** menu on the reservation page. It uses `FormOverlay` and has a first night, a room type (only when the plan sells more than one), the free room or bed and a reason. When the first night has no room or bed yet, the title and the button read **Assign room** (**Assign bed**) and the reason is optional. The list comes from `reservations.units.move-preview`, which reads the free rooms or beds from the first night to the departure and leaves out the unit itself. The menu shows the action for a Confirmed or Checked-in unit before its departure date, to users with `reservations.manage`. Assigning a room to a unit that has none uses the same Dialog.
