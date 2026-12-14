# Room types and sell units

## Purpose

A room type is what a property sells: a room or a bed.

## Data model

```
room_types    id, property_id, name, description, sell_unit (SellUnit),
              max_adults, max_children, base_occupancy,
              smoking_allowed, pets_allowed,
              terms_document_id (nullable), position, archived_at, timestamps
```

## Enums

`SellUnit`: Room, Bed. Staff see them as **Private room** and **Shared dorm** (decided 2026-12-04), under the field **Sold as**. Each option has a second line in the menu:

| Value  | Label        | Description                                                              |
| ------ | ------------ | ------------------------------------------------------------------------ |
| `room` | Private room | Guests book the whole room. Also for a dorm sold only as a whole.        |
| `bed`  | Shared dorm  | Guests book one bed at a time. A group can still buy out the whole dorm. |

The label says how the room type is sold, not who shares it. A dorm sold only as a whole is a Private room. A Shared dorm bought out by one group ([Whole dorm](../12-reservations/03-bed-bookings.md#whole-dorm-decided-2026-11-23)) stays a Shared dorm, because its beds are sold.

## Rules

- `sell_unit` is set on the room type, not on the property. A hostel can sell private rooms and dorm beds.
- A Bed room type has rooms with [beds](03-beds.md). Inventory is counted in beds.
- `print_label` (optional, ≤ 12, capitals) is the short label on the [House status](../22-reports/03-house-status-and-items.md#house-status) report (KING, SKING). A room can override it with `rooms.print_label`.
- `base_occupancy` is "Guests included": the number of guests a PerRoom price covers. It lives only on the room type, because a villa and a standard room differ.
- A room type sells many rate plans through `rate_plan_room_types`. A Bed room type links only PerBed and Package plans (see [Rate plans](../08-rates/01-rate-plans.md)).
- A new room type is linked to the first active rate plan (by position) whose pricing basis fits its sell unit, normally "Basic Rate". If none fits, it stays unlinked. Changing the sell unit removes links that no longer fit and links the first plan that does. Restoring an archived room type links it again when it has no active plan.
- A room type must keep at least one active linked plan. The [rate plan guards](../08-rates/01-rate-plans.md#guards) enforce this when a plan unlinks the room type or is archived.
- A room type has no base price. Prices live only in [daily rates](../08-rates/02-daily-rates-and-restrictions.md).
- `terms_document_id` selects the registration terms for guests in this room type. Null means the property default (see [Terms resolution](../16-registration/03-terms-resolution-and-locales.md)).
- Photos use media library. No `photo_order` array columns. Staff upload them on the **Photos** tab of the room type page (`rooms.manage` to change, `rooms.view` to see). Up to 10 photos, JPEG, PNG or WebP, 5 MB each. Drag to reorder; the first photo is the cover. The tab has a Room photos title, and its description lists the file rules for staff who can upload. The upload sits in a dashed card: full width with no photos, then a small card after the last photo, and gone at the limit. Each photo gets a `thumb` (400 px) and a `web` (1600 px) conversion. Photos live on the public media disk (`MEDIA_PUBLIC_DISK`: `public` locally and in production today; `r2-public` moves them to R2). Archived room types are read-only.
- Amenities use the shared list (see [Amenities](../29-booking-engine/06-content-registries.md#amenities)). Staff turn them on with a switch on the **Amenities** tab, which saves at once (`rooms.manage` to change, `rooms.view` to see). Archived room types are read-only.
- Names are unique per property among active room types, ignoring case. An archived room type frees its name.
- `terms_document_id` has a foreign key to `terms_documents` (null on delete). The room type form has a **Terms document** Select, shown when the property has a second document. See [Terms documents](../16-registration/02-terms-documents-and-presets.md#ui).
- Archive hides a room type without deleting it. Restore puts it at the end of the list, and is refused when an active room type has the same name. The guard against future reservations arrives with reservations. A room type mapped on an active OTA cannot be archived (see [Archive guard](../21-channels/02-mappings-and-capability.md#archive-guard)).
- `sell_unit` is locked once the room type has any room (see [Rooms](02-rooms-and-groups.md)).
- **Bed is off by default** (decided 2026-11-16). A new or changed room type can pick Bed only when the property has the `BedRoomTypes` [feature](../01-platform/03-feature-flags.md) on. The pages get `bedsOn`. While it is off, the **Sold as** field is hidden (the form sends the type's current unit), and the list hides the Sold as column unless a room type still sells beds. `RoomTypeRequest` refuses a new `bed` with "Bed room types are not available yet." A room type that already sells beds keeps Bed and saves as before; its Details tab shows "Sold as: Shared dorm" as text. `SellUnit::availableFor($property)` gives the pickable units.
- The migration `turn_on_bed_room_types_where_beds_are_used` turned the feature on for every property that had a bed room type or a PerBed plan, archived ones included.

## Colour and short label

Neither is stored. The browser derives both from data the server sends.

- **Colour**: a room type takes `category-N` by its place among the property's active room types (by `position`): N = ((place − 1) mod 12) + 1. See [Category tokens](../design-system/02-tokens-and-typography.md#tokens). Reordering room types changes colours.
- **Short label**: the first letter of each word of the name, upper case, with `+` kept and the word "Room" dropped. Words split on spaces and hyphens. "Standard Queen Room" gives SQ, "Triple-Sharing Queen + Single Room" gives TSQ+S, "6-Bed Mixed Dorm" gives 6BMD.
- Both live in `resources/js/lib/room-type-display.ts` (`roomTypeColorClass`, `roomTypeShortLabel`), with unit tests, and are used on the onboarding room grid first.

## Permissions

`rooms.view` opens the list and the room type page (read-only). `rooms.manage` creates, edits, reorders, archives, restores and assigns rooms. The Manager default role has both.

## UI

Settings > Room types (`settings.room-types.index`) is one table in the Charge items design: an **Available** switch, the name with Smoking and Pets badges and a one-line description, sell unit, guests included and capacity (max adults and children as icons with counts, `PaxCount`), then **Edit**. Archived room types sort last with the switch off; there is no separate archived table. A search box filters by name and description in the browser.

- Turning **Available** off opens the archive confirm. The switch moves only after the server answers, because archive can queue a channel removal instead, or be refused. Turning it on restores at once; a name clash shows an error toast and the switch stays off.
- Up and down buttons reorder available room types only.
- **New room type** opens a dialog with Name, and Sold as while beds are on. The other fields send their defaults (2 adults, 0 children, 2 included, smoking and pets off, default terms). After create, the new room type's Details tab opens.
- The page gets `canManage`. Staff with only `rooms.view` see the switch disabled, no New or reorder buttons, and **View** in place of Edit.

The list has no edit Sheet. The "N rate plans" link is not built yet; it needs the rate calendar. It has no price fields.

### Room type page

A shell with a header and tab links (`RoomTypeShell`). Each tab is its own URL and loads only its own data. The tab content sits in a fixed-height `Workspace` like Settings › Property, with no rail: the panel scrolls on its own. Each tab's section has an icon heading (Details `FileText`, Rooms `Bed`, Photos `Images`, Amenities `Sparkles`).

| Tab       | Route                                | Page                                      |
| --------- | ------------------------------------ | ----------------------------------------- |
| Details   | `settings.room-types.edit`           | `pages/settings/room-types/edit.tsx`      |
| Rooms     | `settings.room-types.rooms.edit`     | `pages/settings/room-types/rooms.tsx`     |
| Photos    | `settings.room-types.photos.edit`    | `pages/settings/room-types/photos.tsx`    |
| Amenities | `settings.room-types.amenities.edit` | `pages/settings/room-types/amenities.tsx` |

```
Settings › Room types › Deluxe King
Deluxe King                               [⋯ More actions]
[ Details ] [ Rooms (12) ] [ Photos ] [ Amenities ]
```

- **More actions** holds **Archive** (destructive, opens the archive confirm) or **Restore** for an archived room type. An archived room type opens read-only.
- Staff with only `rooms.view` see every tab read-only: fields disabled, no Save and no More actions.

### Details tab

One `SettingsSection` with `guardUnsavedChanges` and the floating Save bar (Discard and Save while there are unsaved changes). Fields in rows: Name and Print label, Sold as, Description, then Max adults, Max children and Guests included in one row, Terms document, then Smoking and Pets. Print label, Description and Terms document show an Optional badge. `PUT settings.room-types.update` saves and returns to this tab.

### Rooms tab

```
Rooms                                [Generate rooms] [+ Add rooms ⌄]
Rooms of this type and their group.
─────────────────────────────────────────────────────────────────────
Room    Group
101     [Floor 1      ⌄]
201     [Ungrouped    ⌄]
305     [Floor 3      ⌄]   From Standard Twin            [Undo]
                              ┌ Unsaved changes  [Discard] [Save] ┐
```

- One `SettingsSection` with `guardUnsavedChanges` and the floating Save bar. Discard also drops rooms picked to add and group changes. **Generate rooms** and **+ Add rooms** sit in the section header (the `actions` slot, which can be a function of the form state so Generate rooms can follow `isDirty`). On a phone they wrap below the description.
- Each active room of this type has a Group select: any group of the property, or Ungrouped.
- **+ Add rooms** is a searchable list of active rooms in other types, shown as "305 · Standard Twin". A picked room joins the list marked "From Standard Twin", with **Undo**. Nothing moves until **Save**.
- There is no Remove. A room always has a type, so it leaves this type only when it is added on another type's page.
- **Generate rooms** opens `GenerateRoomsSheet` with this room type fixed and its select hidden. It is disabled while the form has unsaved changes, with the tooltip "Save or discard your changes first." Rooms are created without beds.
- **Beds** (a Bed room type, while the property has the `BedRoomTypes` [feature](../01-platform/03-feature-flags.md) on): the table gets a Beds column with each saved room's active bed count and a **Beds** button, which opens the same `BedsSheet` as Settings > Rooms. The header gets **Add beds**, which adds one count to the rooms of this type that have no active bed (`room_ids`). Add beds is disabled with "Every room already has beds." when none is left. Bed changes save at once, so both buttons are disabled with "Save or discard your changes first." while the rooms form has unsaved changes. A room picked from another type shows "—". Staff with only `rooms.view` see the counts without buttons. The page gets `beds` (null for a room type that sells rooms, or while the feature is off), `bedPrefixes` and `bedLimit`.
- An empty type shows "No rooms yet. Generate or add rooms." with no buttons of its own.

The Action returns a refusal message for rules 2, 4, 5 and 6, and the page shows it as an error toast; the Form Request covers rule 1 only. Archive and Restore return to the page they were sent from: the list, or the room type page, which then opens read-only or editable again.

`PUT settings.room-types.rooms.update` sends `[{room_id, room_group_id}]` to `AssignRoomTypeRooms`. It saves all rows in one transaction, or none:

| #   | Rule                                                                                                                                                                                                  | Message                                                       |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| 1   | Each room is active and in this property. Each group is in this property, or null.                                                                                                                    | Validation                                                    |
| 2   | Every room now in this type is still in the list.                                                                                                                                                     | "Rooms can't be removed here. Add them on another room type." |
| 3   | A room from another type moves here (`room_type_id` changes).                                                                                                                                         | –                                                             |
| 4   | A room with beds cannot move into a type that sells rooms.                                                                                                                                            | "305 has beds. Choose a room type that sells beds."           |
| 5   | A room cannot change type while it, or one of its beds, has assigned unit nights, or an unreleased day use, on or after the business date. See [Rooms](02-rooms-and-groups.md#changing-a-rooms-type). | "305 has stays assigned from 20 Oct. Move them first."        |
| 6   | An archived room type is refused.                                                                                                                                                                     | ":name is archived. Restore it before editing."               |
| 7   | Rooms are locked; only rooms that differ change; each changed room logs one `room.updated` activity with the changed fields.                                                                          | Toast "Rooms saved."                                          |

## Lessons from wastays

wastays set `sell_mode` on the hotel, could not change it after creation, and had no bed selling. It also stored amenities as jsonb arrays, and kept a `base_price` on the room type that competed with daily rates. Amenities are out of scope for the core; add a pivot table when needed.
