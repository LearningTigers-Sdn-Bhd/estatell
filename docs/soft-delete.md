# Soft delete

Planned on 2026-12-01. Not built yet. Branch `feat/delete-and-code-rename`. Items: [checklist](checklist.md#delete-and-code-rename).

Settings items that old records point at are never removed from the database. Today staff can only turn them off, so the list fills up with items they no longer want. Soft delete lets staff delete an item: it leaves the list and the pickers, and old records keep their link. This page is the shared pattern; each module doc says which of its items can be deleted.

## Scope

The first branch covers only items that few tables point at. POS is out.

| Area         | Table                    | Tables that point at it                          |
| ------------ | ------------------------ | ------------------------------------------------ |
| Reservations | `booking_sources`        | `reservations`                                   |
| Reservations | `market_segments`        | `reservations`                                   |
| Property     | `amenities`              | `property_amenities`, `room_type_amenities`      |
| Property     | `property_bank_accounts` | `payment_proofs`                                 |
| Property     | `property_faqs`          | none                                             |
| Property     | `property_info_topics`   | none                                             |
| Property     | `property_nearby_places` | none                                             |
| Property     | `property_wifi_networks` | none                                             |
| Facilities   | `facility_guides`        | `facility_slot_crews`                            |
| Facilities   | `facility_boats`         | `facility_slot_crews`                            |
| Transport    | `transport_crew`         | `transport_departure_crew`, `transport_run_crew` |
| Transport    | `transport_routes`       | `transport_departures`, `unit_transport_legs`    |

Left for later: discounts, taxes, meal periods, payment methods, facilities, transport vehicles and departures, beds, charge items, rooms, room types, rate plans and POS. Transaction codes, companies, OTA channels, properties and partners stay off only.

## Off and Delete

| Action | List                | Pickers | Old records   | Undo           |
| ------ | ------------------- | ------- | ------------- | -------------- |
| Off    | Stays, shown as off | Hidden  | Keep the item | Turn it on     |
| Delete | Removed             | Hidden  | Keep the item | None in the UI |

Off stays as a pause. Delete is for items staff never want again.

## How

- Laravel's own `SoftDeletes` trait (`Illuminate\Database\Eloquent\SoftDeletes`), as `PosTable` already uses. No new package.
- Each table gets a `deleted_at` timestamp. A unique index on a code or name becomes a partial index `WHERE deleted_at IS NULL`, so a new item can reuse a deleted item's code or name.
- Each history relation that points at a deleted item uses `withTrashed()`, so old bookings, proofs and trips still show its name. Examples: reservation → booking source and market segment, payment proof → bank account, slot crew → guide or boat, departure and leg → route.
- One Delete action per table in the module's `app/Actions/{Module}/` folder, a `destroy` route under the existing settings route, and a confirm popover on the row: "Delete {name}? It leaves this list. Old records keep it."
- A list filter that offers off items for past records (for example the booking source filter) also offers deleted items that past records use.
- Delete is refused while an upcoming booking, departure or session uses the item: "{name} is used by upcoming bookings. Turn it off instead." Past use does not block it.

## Tests

For each table:

- The item leaves the list and the pickers.
- An old record still shows its name.
- A new item can reuse its code or name.
- An upcoming use refuses the delete.
- Another property's item cannot be deleted.

## Docs to update when built

| Doc                                                      | Line that changes              |
| -------------------------------------------------------- | ------------------------------ |
| [Booking sources](12-reservations/11-booking-sources.md) | A used source is never deleted |
| [Market segments](12-reservations/15-market-segments.md) | Never deleted                  |
| [Bank accounts](06-catalogues/07-bank-accounts.md)       | Accounts are never deleted     |
| [Guides and boats](33-facilities/06-guides-and-boats.md) | Never deleted                  |
| Property content, transport crew and routes docs         | Add Delete beside Off          |
